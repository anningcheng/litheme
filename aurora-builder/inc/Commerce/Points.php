<?php
namespace Litheme\Commerce;

defined( 'ABSPATH' ) || exit;

/** Internal error wrapper used to roll back a transaction while preserving WP_Error. */
final class PointsRollback extends \RuntimeException {
	public \WP_Error $error;

	public function __construct( \WP_Error $error ) {
		parent::__construct( $error->get_error_message() );
		$this->error = $error;
	}
}

/** Reward points ledger and wallet exchange. */
final class Points {
	private const LABELS = [
		'order_reward' => '消费奖励',
		'exchange'     => '积分兑换',
		'invite_bonus' => '邀请奖励',
		'admin_adjust' => '后台调整',
		'admin_credit' => '后台赠送',
		'admin_debit'  => '后台扣减',
		'adjust'       => '后台调整',
		'refund'       => '积分退回',
		'register'     => '注册奖励',
	];

	public static function boot(): void {
		// No hooks required.
	}

	public static function enabled(): bool {
		return '1' === self::setting( 'points_enabled', '1' );
	}

	public static function balance( int $user_id ): int {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return 0;
		}
		$accounts = Db::table( 'point_accounts' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT balance FROM {$accounts} WHERE user_id = %d", $user_id ) );
	}

	/**
	 * Award points. Repeated calls with the same idempotency key do not double-credit.
	 *
	 * @return int|\WP_Error New points balance.
	 */
	public static function credit( int $user_id, int $points, string $type, string $ref_type = '', int $ref_id = 0, string $note = '', ?string $idempotency = null ): int|\WP_Error {
		global $wpdb;
		if ( ! self::user_ok( $user_id ) ) {
			return new \WP_Error( 'invalid_user', '用户不存在。' );
		}
		if ( $points <= 0 ) {
			return new \WP_Error( 'invalid_points', '积分必须大于 0。' );
		}
		$idempotency = self::normalize_idempotency( $idempotency );
		if ( null !== $idempotency && mb_strlen( $idempotency ) > 120 ) {
			return new \WP_Error( 'invalid_idempotency', '幂等键过长。' );
		}
		$type     = self::clean_key( $type, 32, 'adjust' );
		$ref_type = self::clean_key( $ref_type, 32, '' );
		$ref_id   = max( 0, $ref_id );
		$note     = self::clean_note( $note );
		$accounts = Db::table( 'point_accounts' );
		$logs     = Db::table( 'point_log' );

		try {
			return Db::tx(
				function () use ( $wpdb, $accounts, $logs, $user_id, $points, $type, $ref_type, $ref_id, $note, $idempotency ) {
					if ( null !== $idempotency ) {
						$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$logs} WHERE idempotency = %s LIMIT 1", $idempotency ) );
						if ( $existing ) {
							return self::balance( $user_id );
						}
					}
					$created = $wpdb->query(
						$wpdb->prepare(
							"INSERT IGNORE INTO {$accounts} (user_id, balance, updated_at) VALUES (%d, 0, %s)",
							$user_id,
							Db::now()
						)
					);
					if ( false === $created ) {
						throw new \RuntimeException( '积分账户初始化失败。' );
					}
					$balance = $wpdb->get_var( $wpdb->prepare( "SELECT balance FROM {$accounts} WHERE user_id = %d FOR UPDATE", $user_id ) );
					if ( null === $balance ) {
						throw new \RuntimeException( '积分账户不存在。' );
					}
					$balance = (int) $balance;
					if ( null !== $idempotency ) {
						$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$logs} WHERE idempotency = %s FOR UPDATE", $idempotency ) );
						if ( $existing ) {
							return $balance;
						}
					}
					$new_balance = $balance + $points;
					$updated     = $wpdb->query(
						$wpdb->prepare(
							"UPDATE {$accounts} SET balance = %d, updated_at = %s WHERE user_id = %d",
							$new_balance,
							Db::now(),
							$user_id
						)
					);
					if ( false === $updated ) {
						throw new \RuntimeException( '积分余额更新失败。' );
					}
					$inserted = $wpdb->insert(
						$logs,
						[
							'user_id'       => $user_id,
							'type'          => $type,
							'points'        => $points,
							'balance_after' => $new_balance,
							'ref_type'      => $ref_type,
							'ref_id'        => $ref_id,
							'note'          => $note,
							'idempotency'   => $idempotency,
							'created_at'    => Db::now(),
						],
						[ '%d', '%s', '%d', '%d', '%s', '%d', '%s', '%s', '%s' ]
					);
					if ( false === $inserted ) {
						throw new \RuntimeException( '积分流水写入失败。' );
					}
					return $new_balance;
				}
			);
		} catch ( \Throwable $e ) {
			if ( null !== $idempotency ) {
				$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$logs} WHERE idempotency = %s LIMIT 1", $idempotency ) );
				if ( $existing ) {
					return self::balance( $user_id );
				}
			}
			return new \WP_Error( 'db_error', '积分入账失败，请稍后重试。' );
		}
	}

	/**
	 * Deduct points atomically, rejecting insufficient balance.
	 *
	 * @return int|\WP_Error New points balance.
	 */
	public static function debit( int $user_id, int $points, string $type, string $ref_type = '', int $ref_id = 0, string $note = '', ?string $idempotency = null ): int|\WP_Error {
		global $wpdb;
		if ( ! self::user_ok( $user_id ) ) {
			return new \WP_Error( 'invalid_user', '用户不存在。' );
		}
		if ( $points <= 0 ) {
			return new \WP_Error( 'invalid_points', '积分必须大于 0。' );
		}
		$idempotency = self::normalize_idempotency( $idempotency );
		if ( null !== $idempotency && mb_strlen( $idempotency ) > 120 ) {
			return new \WP_Error( 'invalid_idempotency', '幂等键过长。' );
		}
		$type     = self::clean_key( $type, 32, 'adjust' );
		$ref_type = self::clean_key( $ref_type, 32, '' );
		$ref_id   = max( 0, $ref_id );
		$note     = self::clean_note( $note );
		$accounts = Db::table( 'point_accounts' );
		$logs     = Db::table( 'point_log' );

		try {
			return Db::tx(
				function () use ( $wpdb, $accounts, $logs, $user_id, $points, $type, $ref_type, $ref_id, $note, $idempotency ) {
					if ( null !== $idempotency ) {
						$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$logs} WHERE idempotency = %s LIMIT 1", $idempotency ) );
						if ( $existing ) {
							return self::balance( $user_id );
						}
					}
					$created = $wpdb->query(
						$wpdb->prepare(
							"INSERT IGNORE INTO {$accounts} (user_id, balance, updated_at) VALUES (%d, 0, %s)",
							$user_id,
							Db::now()
						)
					);
					if ( false === $created ) {
						throw new \RuntimeException( '积分账户初始化失败。' );
					}
					$balance = $wpdb->get_var( $wpdb->prepare( "SELECT balance FROM {$accounts} WHERE user_id = %d FOR UPDATE", $user_id ) );
					$balance = (int) $balance;
					if ( null !== $idempotency ) {
						$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$logs} WHERE idempotency = %s FOR UPDATE", $idempotency ) );
						if ( $existing ) {
							return $balance;
						}
					}
					if ( $balance < $points ) {
						return new \WP_Error( 'insufficient_points', '积分余额不足。' );
					}
					$new_balance = $balance - $points;
					$updated     = $wpdb->query(
						$wpdb->prepare(
							"UPDATE {$accounts} SET balance = %d, updated_at = %s WHERE user_id = %d AND balance >= %d",
							$new_balance,
							Db::now(),
							$user_id,
							$points
						)
					);
					if ( 1 !== (int) $updated ) {
						throw new \RuntimeException( '积分扣减失败。' );
					}
					$inserted = $wpdb->insert(
						$logs,
						[
							'user_id'       => $user_id,
							'type'          => $type,
							'points'        => -$points,
							'balance_after' => $new_balance,
							'ref_type'      => $ref_type,
							'ref_id'        => $ref_id,
							'note'          => $note,
							'idempotency'   => $idempotency,
							'created_at'    => Db::now(),
						],
						[ '%d', '%s', '%d', '%d', '%s', '%d', '%s', '%s', '%s' ]
					);
					if ( false === $inserted ) {
						throw new \RuntimeException( '积分流水写入失败。' );
					}
					return $new_balance;
				}
			);
		} catch ( \Throwable $e ) {
			if ( null !== $idempotency ) {
				$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$logs} WHERE idempotency = %s LIMIT 1", $idempotency ) );
				if ( $existing ) {
					return self::balance( $user_id );
				}
			}
			return new \WP_Error( 'db_error', '积分扣减失败，请稍后重试。' );
		}
	}

	/**
	 * Exchange points for wallet balance. Remainder cents are not credited.
	 *
	 * @return array{points:int,amount:int,balance:int,points_balance:int}|\WP_Error
	 */
	public static function exchange_for_wallet( int $user_id, int $points ): array|\WP_Error {
		global $wpdb;
		if ( ! self::enabled() ) {
			return new \WP_Error( 'points_disabled', '积分功能未开启。' );
		}
		if ( ! self::user_ok( $user_id ) ) {
			return new \WP_Error( 'invalid_user', '用户不存在。' );
		}
		if ( $points <= 0 ) {
			return new \WP_Error( 'invalid_points', '兑换积分必须大于 0。' );
		}
		$min = max( 1, (int) self::setting( 'points_min_exchange', '100' ) );
		if ( $points < $min ) {
			return new \WP_Error( 'below_minimum', '最低需要 ' . $min . ' 积分才能兑换。' );
		}
		$rate = (int) self::setting( 'points_exchange_rate', '100' );
		if ( $rate < 1 ) {
			return new \WP_Error( 'exchange_disabled', '积分兑换比例未配置。' );
		}
		if ( $points > intdiv( PHP_INT_MAX, 100 ) ) {
			return new \WP_Error( 'invalid_points', '兑换积分数量过大。' );
		}
		$cents = intdiv( $points * 100, $rate );
		if ( $cents <= 0 ) {
			return new \WP_Error( 'invalid_points', '兑换积分过少，无法兑换为余额。' );
		}

		$now = Db::now();
		try {
			return Db::tx(
				function () use ( $wpdb, $user_id, $points, $cents, $now ) {
					$accounts = Db::table( 'point_accounts' );
					$logs     = Db::table( 'point_log' );
					$created  = $wpdb->query(
						$wpdb->prepare(
							"INSERT IGNORE INTO {$accounts} (user_id, balance, updated_at) VALUES (%d, 0, %s)",
							$user_id,
							$now
						)
					);
					if ( false === $created ) {
						throw new \RuntimeException( '积分账户初始化失败。' );
					}
					$balance = $wpdb->get_var( $wpdb->prepare( "SELECT balance FROM {$accounts} WHERE user_id = %d FOR UPDATE", $user_id ) );
					$balance = (int) $balance;
					if ( $balance < $points ) {
						return new \WP_Error( 'insufficient_points', '积分余额不足。' );
					}
					$new_balance = $balance - $points;
					$updated     = $wpdb->query(
						$wpdb->prepare(
							"UPDATE {$accounts} SET balance = %d, updated_at = %s WHERE user_id = %d AND balance >= %d",
							$new_balance,
							$now,
							$user_id,
							$points
						)
					);
					if ( 1 !== (int) $updated ) {
						throw new \RuntimeException( '积分扣减失败。' );
					}
					$inserted = $wpdb->insert(
						$logs,
						[
							'user_id'       => $user_id,
							'type'          => 'exchange',
							'points'        => -$points,
							'balance_after' => $new_balance,
							'ref_type'      => 'wallet',
							'ref_id'        => 0,
							'note'          => '积分兑换余额',
							'idempotency'   => null,
							'created_at'    => $now,
						],
						[ '%d', '%s', '%d', '%d', '%s', '%d', '%s', '%s', '%s' ]
					);
					if ( false === $inserted ) {
						throw new \RuntimeException( '积分流水写入失败。' );
					}
					$log_id   = (int) $wpdb->insert_id;
					$credited = Wallet::credit(
						$user_id,
						$cents,
						'points_exchange',
						'point_log',
						$log_id,
						'积分兑换余额',
						'points_exchange_' . $log_id
					);
					if ( is_wp_error( $credited ) ) {
						throw new PointsRollback( $credited );
					}
					return [
						'points'         => $points,
						'amount'         => $cents,
						'balance'        => (int) $credited,
						'points_balance' => $new_balance,
					];
				}
			);
		} catch ( PointsRollback $e ) {
			return $e->error;
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'exchange_failed', '积分兑换失败，请稍后重试。' );
		}
	}

	/**
	 * @return array<int,array>
	 */
	public static function transactions( int $user_id, int $limit = 20, int $offset = 0 ): array {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return [];
		}
		$limit  = max( 1, min( 200, $limit ) );
		$offset = max( 0, $offset );
		$logs   = Db::table( 'point_log' );
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$logs} WHERE user_id = %d ORDER BY id DESC LIMIT %d OFFSET %d",
				$user_id,
				$limit,
				$offset
			)
		);
		$out = [];
		foreach ( $rows ?: [] as $row ) {
			$item = get_object_vars( $row );
			foreach ( [ 'id', 'user_id', 'points', 'balance_after', 'ref_id' ] as $key ) {
				$item[ $key ] = (int) ( $item[ $key ] ?? 0 );
			}
			$item['type_label'] = self::label( (string) $item['type'] );
			$out[]              = $item;
		}
		return $out;
	}

	public static function count_transactions( int $user_id ): int {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return 0;
		}
		$logs = Db::table( 'point_log' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$logs} WHERE user_id = %d", $user_id ) );
	}

	public static function label( string $type ): string {
		return self::LABELS[ $type ] ?? '其他';
	}

	private static function user_ok( int $user_id ): bool {
		return $user_id > 0 && false !== get_userdata( $user_id );
	}

	private static function normalize_idempotency( ?string $idempotency ): ?string {
		if ( null === $idempotency ) {
			return null;
		}
		$idempotency = trim( $idempotency );
		return '' === $idempotency ? null : $idempotency;
	}

	private static function clean_key( string $value, int $max, string $fallback ): string {
		$value = trim( $value );
		if ( '' === $value ) {
			return $fallback;
		}
		return mb_substr( $value, 0, $max );
	}

	private static function clean_note( string $note ): string {
		$note = trim( sanitize_text_field( $note ) );
		return mb_substr( $note, 0, 255 );
	}

	private static function setting( string $key, string $default = '' ): string {
		$value = \Litheme\Core\Settings::get( $key, $default );
		return is_scalar( $value ) ? (string) $value : $default;
	}
}
