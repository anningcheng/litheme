<?php
namespace Litheme\Commerce;

use Litheme\Core\Account;
use Litheme\Core\Notifications;

defined( 'ABSPATH' ) || exit;

/** Membership plans and subscription lifecycle. */
final class Memberships {
	private const REMINDER_HOOK = 'lt_membership_expiry_reminders';
	public const SAAS_LIMITS = [
		'max_pages'          => [ '落地页上限（-1 不限）', -1, 2147483647 ],
		'commission_rate'    => [ '平台服务费率（%）', 0, 80 ],
		'monthly_ai_credits' => [ '每月 AI 点数', 0, 2147483647 ],
	];
	public const SAAS_SWITCHES = [
		'skip_review'   => '免人工审核',
		'remove_badge'  => '隐藏品牌角标',
		'pro_templates' => '解锁高级模板',
	];
	private const PLAN_FORMATS = [
		'title'          => '%s',
		'subtitle'       => '%s',
		'description'    => '%s',
		'price'          => '%d',
		'original_price' => '%d',
		'duration_days'  => '%d',
		'group_id'       => '%d',
		'badge'          => '%s',
		'features'       => '%s',
		'saas_meta'      => '%s',
		'discount_rate'  => '%d',
		'status'         => '%s',
		'sort_order'     => '%d',
		'created_at'     => '%s',
		'updated_at'     => '%s',
	];

	public static function boot(): void {
		add_action( 'init', [ self::class, 'schedule_reminders' ] );
		add_action( self::REMINDER_HOOK, [ self::class, 'send_reminders' ] );
		add_action( 'switch_theme', static fn() => wp_unschedule_hook( self::REMINDER_HOOK ) );
	}

	public static function schedule_reminders(): void {
		if ( ! wp_next_scheduled( self::REMINDER_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'daily', self::REMINDER_HOOK );
		}
	}

	public static function send_reminders( int $after_id = 0 ): void {
		global $wpdb;
		if ( ! Installer::ready() || '1' !== self::setting( 'membership_enabled', '1' ) ) {
			return;
		}
		$subs  = Db::table( 'subs' );
		$plans = Db::table( 'plans' );
		$now   = time();
		// Renewals create another active subscription. Only the last expiry matters.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT s.id, s.user_id, s.expires_at, s.reminder_notice, s.reminder_email, p.title
				FROM {$subs} s INNER JOIN {$plans} p ON p.id = s.plan_id
				WHERE s.id > %d AND s.status = 'active' AND s.expires_at > %s AND s.expires_at <= %s
				AND NOT EXISTS (
					SELECT 1 FROM {$subs} n WHERE n.user_id = s.user_id AND n.status = 'active'
					AND (n.expires_at > s.expires_at OR (n.expires_at = s.expires_at AND n.id > s.id))
				)
				ORDER BY s.id LIMIT 50",
				$after_id, gmdate( 'Y-m-d H:i:s', $now ), gmdate( 'Y-m-d H:i:s', $now + 7 * DAY_IN_SECONDS )
			)
		);
		foreach ( $rows ?: [] as $row ) {
			$expiry = strtotime( $row->expires_at . ' UTC' );
			$left   = $expiry - $now;
			$days   = $left <= DAY_IN_SECONDS ? 1 : ( $left <= 3 * DAY_IN_SECONDS ? 3 : 7 );
			$user   = get_userdata( (int) $row->user_id );
			if ( ! $user ) {
				continue;
			}
			$title = sprintf( '会员将在 %d 天内到期', $days );
			$body  = sprintf( '您的「%s」将于 %s 到期。续费可延长现有会员有效期。', $row->title, wp_date( 'Y-m-d H:i T', $expiry ) )
				. "\n" . Account::url( 'membership' );
			foreach ( [ 'reminder_notice', 'reminder_email' ] as $column ) {
				$previous = (int) $row->$column;
				if ( $previous > 0 && $previous <= $days ) {
					continue;
				}
				// Claim each channel separately so overlapping cron jobs cannot send it twice.
				$where = [ 'id' => (int) $row->id, 'status' => 'active', 'expires_at' => $row->expires_at, $column => $previous ];
				if ( 1 !== $wpdb->update( $subs, [ $column => $days ], $where ) ) {
					continue;
				}
				$sent = 'reminder_notice' === $column
					? Notifications::send( (int) $row->user_id, $title, $body )
					: is_email( $user->user_email ) && wp_mail( $user->user_email, $title, $body );
				if ( ! $sent ) {
					$where[ $column ] = $days;
					$wpdb->update( $subs, [ $column => $previous ], $where );
				}
			}
		}
		if ( count( $rows ?: [] ) === 50 ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::REMINDER_HOOK, [ (int) end( $rows )->id ] );
		}
	}

	public static function has_expired( int $user_id ): bool {
		global $wpdb;
		$subs = Db::table( 'subs' );
		return $user_id > 0 && (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$subs} WHERE user_id = %d AND status IN ('active','expired') AND expires_at <= %s LIMIT 1",
				$user_id, Db::now()
			)
		);
	}

	/**
	 * @return array<int,array>
	 */
	public static function plans( bool $active_only = true ): array {
		global $wpdb;
		$table = Db::table( 'plans' );
		$sql   = "SELECT * FROM {$table}";
		if ( $active_only ) {
			$sql .= " WHERE status = 'active'";
		}
		$sql .= ' ORDER BY sort_order ASC, id ASC';
		$rows = $wpdb->get_results( $sql );
		return array_map( [ self::class, 'format_plan' ], $rows ?: [] );
	}

	public static function plan( int $id ): ?array {
		global $wpdb;
		if ( $id <= 0 ) {
			return null;
		}
		$table = Db::table( 'plans' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
		return $row ? self::format_plan( $row ) : null;
	}

	/**
	 * Create or update a plan. Money values are integer cents.
	 *
	 * @return int|\WP_Error
	 */
	public static function save_plan( array $data ): int|\WP_Error {
		global $wpdb;
		$table = Db::table( 'plans' );
		$id    = isset( $data['id'] ) ? max( 0, (int) $data['id'] ) : 0;
		if ( $id > 0 && ! self::plan( $id ) ) {
			return new \WP_Error( 'not_found', '会员方案不存在。' );
		}
		$now    = Db::now();
		$fields = [];

		if ( 0 === $id || array_key_exists( 'title', $data ) ) {
			$title = isset( $data['title'] ) && is_scalar( $data['title'] ) ? sanitize_text_field( (string) $data['title'] ) : '';
			if ( trim( $title ) === '' ) {
				return new \WP_Error( 'invalid_title', '请填写会员方案标题。' );
			}
			$fields['title'] = mb_substr( $title, 0, 120 );
		}
		if ( 0 === $id || array_key_exists( 'subtitle', $data ) ) {
			$subtitle           = isset( $data['subtitle'] ) && is_scalar( $data['subtitle'] ) ? sanitize_text_field( (string) $data['subtitle'] ) : '';
			$fields['subtitle'] = mb_substr( $subtitle, 0, 190 );
		}
		if ( 0 === $id || array_key_exists( 'description', $data ) ) {
			$fields['description'] = isset( $data['description'] ) && is_scalar( $data['description'] ) ? wp_kses_post( (string) $data['description'] ) : '';
		}
		if ( 0 === $id || array_key_exists( 'price', $data ) ) {
			$price = self::to_cents( $data['price'] ?? 0 );
			if ( null === $price || $price < 0 ) {
				return new \WP_Error( 'invalid_price', '会员方案价格无效。' );
			}
			$fields['price'] = $price;
		}
		if ( 0 === $id || array_key_exists( 'original_price', $data ) ) {
			$original = self::to_cents( $data['original_price'] ?? 0 );
			if ( null === $original || $original < 0 ) {
				return new \WP_Error( 'invalid_price', '会员方案原价无效。' );
			}
			$fields['original_price'] = $original;
		}
		if ( 0 === $id || array_key_exists( 'duration_days', $data ) ) {
			$duration = isset( $data['duration_days'] ) && is_numeric( $data['duration_days'] ) ? (int) $data['duration_days'] : 30;
			if ( $duration < 1 ) {
				return new \WP_Error( 'invalid_duration', '会员时长至少为 1 天。' );
			}
			$fields['duration_days'] = $duration;
		}
		if ( 0 === $id || array_key_exists( 'group_id', $data ) ) {
			$fields['group_id'] = isset( $data['group_id'] ) && is_numeric( $data['group_id'] ) ? max( 0, (int) $data['group_id'] ) : 0;
		}
		if ( 0 === $id || array_key_exists( 'badge', $data ) ) {
			$badge           = isset( $data['badge'] ) && is_scalar( $data['badge'] ) ? sanitize_text_field( (string) $data['badge'] ) : '';
			$fields['badge'] = mb_substr( $badge, 0, 32 );
		}
		if ( 0 === $id || array_key_exists( 'features', $data ) ) {
			$features = $data['features'] ?? '';
			if ( is_array( $features ) ) {
				$lines = [];
				foreach ( $features as $line ) {
					if ( is_scalar( $line ) ) {
						$line = trim( (string) $line );
						if ( '' !== $line ) {
							$lines[] = $line;
						}
					}
				}
				$features = implode( "\n", $lines );
			} elseif ( is_scalar( $features ) ) {
				$features = (string) $features;
			} else {
				$features = '';
			}
			$fields['features'] = $features;
		}
		if ( 0 === $id || array_key_exists( 'discount_rate', $data ) ) {
			$discount = isset( $data['discount_rate'] ) && is_numeric( $data['discount_rate'] ) ? (int) $data['discount_rate'] : 100;
			if ( $discount < 1 || $discount > 100 ) {
				return new \WP_Error( 'invalid_discount_rate', '会员折扣比例需在 1 到 100 之间。' );
			}
			$fields['discount_rate'] = $discount;
		}
		if ( array_key_exists( 'saas_meta', $data ) ) {
			$benefits = self::normalize_benefits( $data['saas_meta'] );
			if ( is_wp_error( $benefits ) ) {
				return $benefits;
			}
			$fields['saas_meta'] = wp_json_encode( (object) $benefits );
		}
		if ( 0 === $id || array_key_exists( 'status', $data ) ) {
			$status = isset( $data['status'] ) && is_scalar( $data['status'] ) ? strtolower( trim( (string) $data['status'] ) ) : 'active';
			if ( ! in_array( $status, [ 'active', 'inactive' ], true ) ) {
				return new \WP_Error( 'invalid_status', '会员方案状态无效。' );
			}
			$fields['status'] = $status;
		}
		if ( 0 === $id || array_key_exists( 'sort_order', $data ) ) {
			$fields['sort_order'] = isset( $data['sort_order'] ) && is_numeric( $data['sort_order'] ) ? (int) $data['sort_order'] : 0;
		}

		if ( 0 === $id ) {
			$fields['created_at'] = $now;
			$fields['updated_at'] = $now;
			$inserted             = $wpdb->insert( $table, $fields, self::formats( $fields ) );
			if ( false === $inserted ) {
				return new \WP_Error( 'db_error', '保存会员方案失败，请稍后重试。' );
			}
			return (int) $wpdb->insert_id;
		}
		if ( empty( $fields ) ) {
			return $id;
		}
		$fields['updated_at'] = $now;
		$updated              = $wpdb->update( $table, $fields, [ 'id' => $id ], self::formats( $fields ), [ '%d' ] );
		if ( false === $updated ) {
			return new \WP_Error( 'db_error', '保存会员方案失败，请稍后重试。' );
		}
		return $id;
	}

	/**
	 * Delete a plan without subscriptions; plans with any subscription are disabled instead.
	 */
	public static function delete_plan( int $id ): bool {
		global $wpdb;
		if ( $id <= 0 ) {
			return false;
		}
		$plans = Db::table( 'plans' );
		$subs  = Db::table( 'subs' );
		try {
			return (bool) Db::tx(
				function () use ( $wpdb, $plans, $subs, $id ) {
					$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$plans} WHERE id = %d FOR UPDATE", $id ) );
					if ( ! $exists ) {
						return false;
					}
					$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$subs} WHERE plan_id = %d", $id ) );
					if ( $count > 0 ) {
						$updated = $wpdb->update(
							$plans,
							[
								'status'     => 'inactive',
								'updated_at' => Db::now(),
							],
							[ 'id' => $id ],
							[ '%s', '%s' ],
							[ '%d' ]
						);
						if ( false === $updated ) {
							throw new \RuntimeException( '会员方案下架失败。' );
						}
						return false;
					}
					$deleted = $wpdb->delete( $plans, [ 'id' => $id ], [ '%d' ] );
					if ( false === $deleted ) {
						throw new \RuntimeException( '删除会员方案失败。' );
					}
					return true;
				}
			);
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * The subscription with the furthest expiry among currently valid active plans.
	 */
	public static function active_for_user( int $user_id ): ?array {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return null;
		}
		$subs  = Db::table( 'subs' );
		$plans = Db::table( 'plans' );
		$now   = Db::now();
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT s.* FROM {$subs} s
				INNER JOIN {$plans} p ON p.id = s.plan_id
				WHERE s.user_id = %d AND s.status = 'active' AND s.expires_at > %s
				ORDER BY s.expires_at DESC, s.id DESC
				LIMIT 1",
				$user_id,
				$now
			)
		);
		if ( ! $row ) {
			return null;
		}
		$subscription = self::format_sub( $row );
		$plan         = self::plan( (int) $subscription['plan_id'] );
		if ( ! $plan ) {
			return null;
		}
		$expires_ts = strtotime( $subscription['expires_at'] . ' UTC' );
		$days_left  = false === $expires_ts ? 0 : max( 0, (int) ceil( ( $expires_ts - time() ) / 86400 ) );
		return [
			'subscription' => $subscription,
			'plan'         => $plan,
			'expires_at'   => $subscription['expires_at'],
			'days_left'    => $days_left,
		];
	}

	public static function is_member( int $user_id ): bool {
		return null !== self::active_for_user( $user_id );
	}

	/**
	 * Best (lowest) discount percentage among valid active subscriptions.
	 */
	public static function discount_rate( int $user_id ): int {
		global $wpdb;
		if ( $user_id <= 0 || '1' !== self::setting( 'membership_enabled', '1' ) ) {
			return 100;
		}
		$subs  = Db::table( 'subs' );
		$plans = Db::table( 'plans' );
		$now   = Db::now();
		$rate  = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MIN(p.discount_rate) FROM {$subs} s
				INNER JOIN {$plans} p ON p.id = s.plan_id
				WHERE s.user_id = %d AND s.status = 'active' AND s.expires_at > %s",
				$user_id,
				$now
			)
		);
		if ( null === $rate || '' === $rate ) {
			return 100;
		}
		return max( 1, min( 100, (int) $rate ) );
	}

	/**
	 * Activate a plan. Renewals extend from the latest valid expiry date.
	 *
	 * @return array|\WP_Error New subscription row.
	 */
	public static function activate( int $user_id, int $plan_id, int $order_id = 0 ): array|\WP_Error {
		global $wpdb;
		if ( $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return new \WP_Error( 'invalid_user', '用户不存在。' );
		}
		$plan = self::plan( $plan_id );
		if ( ! $plan || 'active' !== $plan['status'] ) {
			return new \WP_Error( 'invalid_plan', '会员方案不存在或已下架。' );
		}
		$duration = (int) $plan['duration_days'];
		if ( $duration < 1 ) {
			return new \WP_Error( 'invalid_plan', '会员方案时长无效。' );
		}
		$subs = Db::table( 'subs' );
		try {
			return Db::tx(
				function () use ( $wpdb, $subs, $user_id, $plan_id, $order_id, $duration ) {
					$now = Db::now();
					// Serialise concurrent activations for the same user.
					$wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE ID = %d FOR UPDATE", $user_id ) );
					$latest = $wpdb->get_var(
						$wpdb->prepare(
							"SELECT MAX(expires_at) FROM {$subs} WHERE user_id = %d AND status = 'active' AND expires_at > %s",
							$user_id,
							$now
						)
					);
					$base = ( is_string( $latest ) && $latest > $now ) ? $latest : $now;
					try {
						$base_dt = new \DateTimeImmutable( $base, new \DateTimeZone( 'UTC' ) );
					} catch ( \Throwable $e ) {
						throw new \RuntimeException( '会员到期时间无效。' );
					}
					$expires_at = $base_dt->modify( '+' . $duration . ' days' )->format( 'Y-m-d H:i:s' );
					$inserted   = $wpdb->insert(
						$subs,
						[
							'user_id'    => $user_id,
							'plan_id'    => $plan_id,
							'order_id'   => max( 0, $order_id ),
							'starts_at'  => $now,
							'expires_at' => $expires_at,
							'status'     => 'active',
							'created_at' => $now,
						],
						[ '%d', '%d', '%d', '%s', '%s', '%s', '%s' ]
					);
					if ( false === $inserted ) {
						throw new \RuntimeException( '会员订阅写入失败。' );
					}
					$new_id = (int) $wpdb->insert_id;
					$row    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$subs} WHERE id = %d", $new_id ) );
					if ( ! $row ) {
						throw new \RuntimeException( '会员订阅读取失败。' );
					}
					return self::format_sub( $row );
				}
			);
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'activation_failed', '会员开通失败，请稍后重试。' );
		}
	}

	/** Missing and blank fields inherit site defaults. Explicit zero and false must survive. */
	private static function normalize_benefits( mixed $input ): array|\WP_Error {
		if ( ! is_array( $input ) ) {
			return new \WP_Error( 'invalid_saas_meta', '落地页会员权益格式不正确。' );
		}
		$values = [];
		foreach ( self::SAAS_LIMITS as $key => [ $label, $min, $max ] ) {
			$raw = $input[ $key ] ?? '';
			if ( '' === $raw ) {
				continue;
			}
			$value = filter_var( $raw, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => $min, 'max_range' => $max ] ] );
			if ( ( ! is_string( $raw ) && ! is_int( $raw ) ) || false === $value ) {
				return new \WP_Error( 'invalid_saas_meta', "{$label}需为 {$min} 至 {$max} 的整数。" );
			}
			$values[ $key ] = $value;
		}
		foreach ( self::SAAS_SWITCHES as $key => $label ) {
			$raw = $input[ $key ] ?? '';
			if ( '' === $raw ) {
				continue;
			}
			if ( ! in_array( $raw, [ 0, 1, '0', '1', true, false ], true ) ) {
				return new \WP_Error( 'invalid_saas_meta', "请正确设置「{$label}」。" );
			}
			$values[ $key ] = (bool) $raw;
		}
		return $values;
	}

	private static function format_plan( $row ): array {
		$plan = is_object( $row ) ? get_object_vars( $row ) : (array) $row;
		foreach ( [ 'id', 'price', 'original_price', 'duration_days', 'group_id', 'discount_rate', 'sort_order' ] as $key ) {
			$plan[ $key ] = (int) ( $plan[ $key ] ?? 0 );
		}
		$raw               = isset( $plan['features'] ) && is_string( $plan['features'] ) ? $plan['features'] : '';
		$plan['features']  = $raw;
		$list              = [];
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) ?: [] as $line ) {
			$line = trim( $line );
			if ( '' !== $line ) {
				$list[] = $line;
			}
		}
		$plan['feature_list'] = $list;
		$benefits            = self::normalize_benefits( json_decode( $plan['saas_meta'] ?? '{}', true ) );
		$plan['saas_meta']   = is_array( $benefits ) ? $benefits : [];
		$plan['title']        = (string) ( $plan['title'] ?? '' );
		$plan['subtitle']     = (string) ( $plan['subtitle'] ?? '' );
		$plan['description']  = (string) ( $plan['description'] ?? '' );
		$plan['badge']        = (string) ( $plan['badge'] ?? '' );
		$plan['status']       = (string) ( $plan['status'] ?? 'active' );
		return $plan;
	}

	private static function format_sub( $row ): array {
		$sub = is_object( $row ) ? get_object_vars( $row ) : (array) $row;
		foreach ( [ 'id', 'user_id', 'plan_id', 'order_id' ] as $key ) {
			$sub[ $key ] = (int) ( $sub[ $key ] ?? 0 );
		}
		foreach ( [ 'starts_at', 'expires_at', 'status', 'created_at' ] as $key ) {
			$sub[ $key ] = (string) ( $sub[ $key ] ?? '' );
		}
		return $sub;
	}

	private static function formats( array $fields ): array {
		$formats = [];
		foreach ( array_keys( $fields ) as $key ) {
			$formats[] = self::PLAN_FORMATS[ $key ] ?? '%s';
		}
		return $formats;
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

	private static function setting( string $key, string $default = '' ): string {
		$value = \Litheme\Core\Settings::get( $key, $default );
		return is_scalar( $value ) ? (string) $value : $default;
	}
}
