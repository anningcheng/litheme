<?php
namespace Litheme\Commerce;

defined( 'ABSPATH' ) || exit;

/** Internal error wrapper used to roll back a transaction while preserving WP_Error. */
final class WalletRollback extends \RuntimeException {
	public \WP_Error $error;

	public function __construct( \WP_Error $error ) {
		parent::__construct( $error->get_error_message() );
		$this->error = $error;
	}
}

/** User wallet, vouchers and withdrawal requests. All amounts are integer cents. */
final class Wallet {
	private const LABELS = [
		'commission'       => '推广佣金',
		'landing_income'   => '落地页收款收益',
		'landing_refund'   => '落地页退款扣回',
		'voucher'          => '代金券充值',
		'withdraw_hold'    => '提现冻结',
		'withdraw_refund'  => '提现退回',
		'order_pay'        => '订单支付',
		'order_refund'     => '订单退款',
		'points_exchange'  => '积分兑换',
		'admin_adjust'     => '后台调整',
		'admin_credit'     => '后台入账',
		'admin_debit'      => '后台扣款',
		'adjust'           => '后台调整',
		'refund'           => '退款',
	];

	public static function boot(): void {
		// No hooks required.
	}

	public static function balance( int $user_id ): int {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return 0;
		}
		$wallets = Db::table( 'wallets' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT balance FROM {$wallets} WHERE user_id = %d", $user_id ) );
	}

	/**
	 * Add balance. Repeated calls with the same idempotency key do not double-credit.
	 *
	 * @return int|\WP_Error New balance.
	 */
	public static function credit( int $user_id, int $cents, string $type, string $ref_type = '', int $ref_id = 0, string $note = '', ?string $idempotency = null ): int|\WP_Error {
		global $wpdb;
		if ( ! self::user_ok( $user_id ) ) {
			return new \WP_Error( 'invalid_user', '用户不存在。' );
		}
		if ( $cents <= 0 ) {
			return new \WP_Error( 'invalid_amount', '金额必须大于 0。' );
		}
		$idempotency = self::normalize_idempotency( $idempotency );
		if ( null !== $idempotency && mb_strlen( $idempotency ) > 120 ) {
			return new \WP_Error( 'invalid_idempotency', '幂等键过长。' );
		}
		$type     = self::clean_key( $type, 32, 'adjust' );
		$ref_type = self::clean_key( $ref_type, 32, '' );
		$ref_id   = max( 0, $ref_id );
		$note     = self::clean_note( $note );
		$wallets  = Db::table( 'wallets' );
		$logs     = Db::table( 'wallet_log' );

		try {
			return Db::tx(
				function () use ( $wpdb, $wallets, $logs, $user_id, $cents, $type, $ref_type, $ref_id, $note, $idempotency ) {
					if ( null !== $idempotency ) {
						$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$logs} WHERE idempotency = %s LIMIT 1", $idempotency ) );
						if ( $existing ) {
							return self::balance( $user_id );
						}
					}
					$created = $wpdb->query(
						$wpdb->prepare(
							"INSERT IGNORE INTO {$wallets} (user_id, balance, updated_at) VALUES (%d, 0, %s)",
							$user_id,
							Db::now()
						)
					);
					if ( false === $created ) {
						throw new \RuntimeException( '钱包初始化失败。' );
					}
					$balance = $wpdb->get_var( $wpdb->prepare( "SELECT balance FROM {$wallets} WHERE user_id = %d FOR UPDATE", $user_id ) );
					if ( null === $balance ) {
						throw new \RuntimeException( '钱包不存在。' );
					}
					$balance = (int) $balance;
					if ( null !== $idempotency ) {
						$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$logs} WHERE idempotency = %s FOR UPDATE", $idempotency ) );
						if ( $existing ) {
							return $balance;
						}
					}
					$new_balance = $balance + $cents;
					$updated     = $wpdb->query(
						$wpdb->prepare(
							"UPDATE {$wallets} SET balance = %d, updated_at = %s WHERE user_id = %d",
							$new_balance,
							Db::now(),
							$user_id
						)
					);
					if ( false === $updated ) {
						throw new \RuntimeException( '钱包余额更新失败。' );
					}
					$inserted = $wpdb->insert(
						$logs,
						[
							'user_id'       => $user_id,
							'type'          => $type,
							'amount'        => $cents,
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
						throw new \RuntimeException( '钱包流水写入失败。' );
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
			return new \WP_Error( 'db_error', '钱包入账失败，请稍后重试。' );
		}
	}

	/**
	 * Deduct balance atomically, rejecting insufficient funds.
	 *
	 * @return int|\WP_Error New balance.
	 */
	public static function debit( int $user_id, int $cents, string $type, string $ref_type = '', int $ref_id = 0, string $note = '', ?string $idempotency = null ): int|\WP_Error {
		global $wpdb;
		if ( ! self::user_ok( $user_id ) ) {
			return new \WP_Error( 'invalid_user', '用户不存在。' );
		}
		if ( $cents <= 0 ) {
			return new \WP_Error( 'invalid_amount', '金额必须大于 0。' );
		}
		$idempotency = self::normalize_idempotency( $idempotency );
		if ( null !== $idempotency && mb_strlen( $idempotency ) > 120 ) {
			return new \WP_Error( 'invalid_idempotency', '幂等键过长。' );
		}
		$type     = self::clean_key( $type, 32, 'adjust' );
		$ref_type = self::clean_key( $ref_type, 32, '' );
		$ref_id   = max( 0, $ref_id );
		$note     = self::clean_note( $note );
		$wallets  = Db::table( 'wallets' );
		$logs     = Db::table( 'wallet_log' );

		try {
			return Db::tx(
				function () use ( $wpdb, $wallets, $logs, $user_id, $cents, $type, $ref_type, $ref_id, $note, $idempotency ) {
					if ( null !== $idempotency ) {
						$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$logs} WHERE idempotency = %s LIMIT 1", $idempotency ) );
						if ( $existing ) {
							return self::balance( $user_id );
						}
					}
					$created = $wpdb->query(
						$wpdb->prepare(
							"INSERT IGNORE INTO {$wallets} (user_id, balance, updated_at) VALUES (%d, 0, %s)",
							$user_id,
							Db::now()
						)
					);
					if ( false === $created ) {
						throw new \RuntimeException( '钱包初始化失败。' );
					}
					$balance = $wpdb->get_var( $wpdb->prepare( "SELECT balance FROM {$wallets} WHERE user_id = %d FOR UPDATE", $user_id ) );
					$balance = (int) $balance;
					if ( null !== $idempotency ) {
						$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$logs} WHERE idempotency = %s FOR UPDATE", $idempotency ) );
						if ( $existing ) {
							return $balance;
						}
					}
					if ( $balance < $cents ) {
						return new \WP_Error( 'insufficient_balance', '钱包余额不足。' );
					}
					$new_balance = $balance - $cents;
					$updated     = $wpdb->query(
						$wpdb->prepare(
							"UPDATE {$wallets} SET balance = %d, updated_at = %s WHERE user_id = %d AND balance >= %d",
							$new_balance,
							Db::now(),
							$user_id,
							$cents
						)
					);
					if ( 1 !== (int) $updated ) {
						throw new \RuntimeException( '钱包扣减失败。' );
					}
					$inserted = $wpdb->insert(
						$logs,
						[
							'user_id'       => $user_id,
							'type'          => $type,
							'amount'        => -$cents,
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
						throw new \RuntimeException( '钱包流水写入失败。' );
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
			return new \WP_Error( 'db_error', '钱包扣款失败，请稍后重试。' );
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
		$logs   = Db::table( 'wallet_log' );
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
			foreach ( [ 'id', 'user_id', 'amount', 'balance_after', 'ref_id' ] as $key ) {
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
		$logs = Db::table( 'wallet_log' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$logs} WHERE user_id = %d", $user_id ) );
	}

	public static function label( string $type ): string {
		return self::LABELS[ $type ] ?? '其他';
	}

	/**
	 * Redeem a voucher into the wallet, locking the voucher inside a transaction.
	 *
	 * @return array{amount:int,balance:int,title:string}|\WP_Error
	 */
	public static function redeem_voucher( int $user_id, string $code ): array|\WP_Error {
		global $wpdb;
		if ( ! self::user_ok( $user_id ) ) {
			return new \WP_Error( 'invalid_user', '用户不存在。' );
		}
		$code = strtoupper( (string) preg_replace( '/\s+/u', '', trim( $code ) ) );
		if ( '' === $code ) {
			return new \WP_Error( 'invalid_code', '请输入代金券码。' );
		}
		$vouchers = Db::table( 'vouchers' );
		try {
			return Db::tx(
				function () use ( $wpdb, $vouchers, $user_id, $code ) {
					$voucher = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$vouchers} WHERE code = %s FOR UPDATE", $code ) );
					if ( ! $voucher ) {
						return new \WP_Error( 'voucher_not_found', '代金券不存在。' );
					}
					if ( 'available' !== $voucher->status ) {
						return new \WP_Error( 'voucher_unavailable', '代金券已使用或已停用。' );
					}
					$now = Db::now();
					if ( ! empty( $voucher->expires_at ) && $voucher->expires_at <= $now ) {
						return new \WP_Error( 'voucher_expired', '代金券已过期。' );
					}
					$amount = (int) $voucher->amount;
					if ( $amount <= 0 ) {
						return new \WP_Error( 'voucher_invalid', '代金券面额无效。' );
					}
					$updated = $wpdb->query(
						$wpdb->prepare(
							"UPDATE {$vouchers} SET status = 'used', used_by = %d, used_at = %s WHERE id = %d AND status = 'available'",
							$user_id,
							$now,
							(int) $voucher->id
						)
					);
					if ( 1 !== (int) $updated ) {
						throw new \RuntimeException( '代金券状态更新失败。' );
					}
					$balance = self::credit(
						$user_id,
						$amount,
						'voucher',
						'voucher',
						(int) $voucher->id,
						'代金券充值 ' . $code,
						'voucher_' . (int) $voucher->id
					);
					if ( is_wp_error( $balance ) ) {
						throw new WalletRollback( $balance );
					}
					return [
						'amount'  => $amount,
						'balance' => (int) $balance,
						'title'   => (string) $voucher->title,
					];
				}
			);
		} catch ( WalletRollback $e ) {
			return $e->error;
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'voucher_failed', '代金券兑换失败，请稍后重试。' );
		}
	}

	/**
	 * Request a withdrawal. The amount is frozen immediately via wallet debit.
	 *
	 * @return array{id:int,amount:int}|\WP_Error
	 */
	public static function request_withdrawal( int $user_id, int $cents, string $method, string $account ): array|\WP_Error {
		global $wpdb;
		if ( ! self::user_ok( $user_id ) ) {
			return new \WP_Error( 'invalid_user', '用户不存在。' );
		}
		$withdraw_open = '1' === self::setting( 'affiliate_enabled', '1' )
			|| ( class_exists( \Litheme\Saas\Config::class ) && \Litheme\Saas\Config::enabled() && \Litheme\Saas\Config::withdraw_enabled() );
		if ( ! $withdraw_open ) {
			return new \WP_Error( 'withdraw_disabled', '钱包提现功能未开启。' );
		}
		if ( class_exists( \Litheme\Saas\Settlements::class ) ) {
			$clawback = \Litheme\Saas\Settlements::clawback_pending_for_user( $user_id );
			if ( $clawback > 0 ) {
				return new \WP_Error( 'clawback_pending', '您有 ' . Money::format( $clawback ) . ' 退款待冲正金额尚未结清，暂无法申请提现，请联系管理员处理。' );
			}
		}
		$min_setting = self::setting( 'affiliate_min_withdraw', '10' );
		$min_cents   = Money::parse( $min_setting );
		if ( null === $min_cents ) {
			$min_cents = (int) round( (float) $min_setting * 100 );
		}
		$min_cents = max( 1, $min_cents );
		if ( $cents < $min_cents ) {
			return new \WP_Error( 'below_minimum', '提现金额不能低于 ' . Money::format( $min_cents ) . '。' );
		}
		$method = strtolower( trim( $method ) );
		if ( ! in_array( $method, [ 'wechat', 'alipay', 'bank', 'paypal' ], true ) ) {
			return new \WP_Error( 'invalid_method', '不支持的提现方式。' );
		}
		$account = trim( sanitize_text_field( $account ) );
		if ( '' === $account || mb_strlen( $account ) > 200 ) {
			return new \WP_Error( 'invalid_account', '请填写正确的收款账号（不超过 200 字）。' );
		}
		$withdrawals = Db::table( 'withdrawals' );
		try {
			$created = Db::tx(
				function () use ( $wpdb, $withdrawals, $user_id, $cents, $method, $account ) {
					$now   = Db::now();
					$route = class_exists( Payouts\PayoutQueue::class )
						? Payouts\PayoutQueue::classify( $user_id, $cents, $method, $account )
						: [
							'auto'            => false,
							'status'          => 'pending',
							'account_info'    => $account,
							'note'            => '',
							'payout_no'       => null,
							'payout_merchant' => '',
							'payout_day'      => null,
							'payout_check_at' => null,
						];
					$data    = [
						'user_id'      => $user_id,
						'amount'       => $cents,
						'method'       => $method,
						'account_info' => $route['account_info'],
						'status'       => $route['status'],
						'note'         => $route['note'],
						'created_at'   => $now,
					];
					$formats = [ '%d', '%d', '%s', '%s', '%s', '%s', '%s' ];
					if ( null !== $route['payout_no'] ) {
						$data['payout_no']       = $route['payout_no'];
						$data['payout_merchant'] = $route['payout_merchant'];
						$data['payout_day']      = $route['payout_day'];
						$data['payout_check_at'] = $route['payout_check_at'];
						$formats[]               = '%s';
						$formats[]               = '%s';
						$formats[]               = '%s';
						$formats[]               = '%s';
					}
					$inserted = $wpdb->insert( $withdrawals, $data, $formats );
					if ( false === $inserted ) {
						throw new \RuntimeException( '提现申请写入失败。' );
					}
					$id      = (int) $wpdb->insert_id;
					$balance = self::debit(
						$user_id,
						$cents,
						'withdraw_hold',
						'withdrawal',
						$id,
						'提现申请冻结',
						'withdrawal_hold_' . $id
					);
					if ( is_wp_error( $balance ) ) {
						throw new WalletRollback( $balance );
					}
					return [
						'id'     => $id,
						'amount' => $cents,
						'status' => $route['status'],
						'note'   => $route['note'],
					];
				}
			);
		} catch ( WalletRollback $e ) {
			return $e->error;
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'withdraw_failed', '提现申请失败，请稍后重试。' );
		}
		if ( ! is_wp_error( $created ) && 'queued' === ( $created['status'] ?? '' ) && class_exists( Payouts\PayoutQueue::class ) ) {
			Payouts\PayoutQueue::schedule( 0 );
		}
		return $created;
	}

	/**
	 * Create a voucher. Amount is integer cents.
	 *
	 * @return int|\WP_Error Voucher id.
	 */
	public static function add_voucher( array $data ): int|\WP_Error {
		global $wpdb;
		$code = isset( $data['code'] ) && is_scalar( $data['code'] ) ? strtoupper( (string) preg_replace( '/\s+/u', '', trim( (string) $data['code'] ) ) ) : '';
		if ( '' === $code || mb_strlen( $code ) > 64 ) {
			return new \WP_Error( 'invalid_code', '代金券码无效。' );
		}
		$amount = self::to_cents( $data['amount'] ?? null );
		if ( null === $amount || $amount <= 0 ) {
			return new \WP_Error( 'invalid_amount', '代金券面额必须大于 0。' );
		}
		$title = isset( $data['title'] ) && is_scalar( $data['title'] ) ? sanitize_text_field( (string) $data['title'] ) : '';
		$title = '' === $title ? '代金券' : mb_substr( $title, 0, 160 );
		$batch = isset( $data['batch_no'] ) && is_scalar( $data['batch_no'] ) ? sanitize_text_field( (string) $data['batch_no'] ) : '';
		$batch = mb_substr( $batch, 0, 64 );
		$status = isset( $data['status'] ) && in_array( $data['status'], [ 'available', 'disabled' ], true ) ? $data['status'] : 'available';
		$expires_at = null;
		if ( ! empty( $data['expires_at'] ) && is_string( $data['expires_at'] ) ) {
			$raw = trim( $data['expires_at'] );
			if ( '' !== $raw ) {
				$ts = strtotime( $raw );
				if ( false === $ts ) {
					return new \WP_Error( 'invalid_expiry', '代金券有效期格式无效。' );
				}
				$expires_at = gmdate( 'Y-m-d H:i:s', $ts );
			}
		}
		$table = Db::table( 'vouchers' );
		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE code = %s", $code ) );
		if ( $exists ) {
			return new \WP_Error( 'duplicate_code', '代金券码已存在。' );
		}
		$inserted = $wpdb->insert(
			$table,
			[
				'code'       => $code,
				'batch_no'   => $batch,
				'title'      => $title,
				'amount'     => $amount,
				'status'     => $status,
				'used_by'    => 0,
				'used_at'    => null,
				'expires_at' => $expires_at,
				'created_at' => Db::now(),
			],
			[ '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%s' ]
		);
		if ( false === $inserted ) {
			return new \WP_Error( 'db_error', '代金券创建失败。' );
		}
		return (int) $wpdb->insert_id;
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

	private static function to_cents( mixed $value ): ?int {
		if ( is_int( $value ) ) {
			return $value;
		}
		if ( is_float( $value ) ) {
			return (int) round( $value );
		}
		if ( is_string( $value ) ) {
			$value = trim( $value );
			if ( preg_match( '/^-?\d+$/', $value ) ) {
				return (int) $value;
			}
			return Money::parse_signed( $value );
		}
		return null;
	}
}
