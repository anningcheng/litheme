<?php
namespace Litheme\Commerce;

defined( 'ABSPATH' ) || exit;

/** Affiliate attribution, invite codes, commission queries and withdrawal records. */
final class Referrals {
	private const COOKIE = 'lt_invite_code';
	private static bool $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'init', [ self::class, 'capture_invite' ], 1 );
		add_action( 'user_register', [ self::class, 'on_register' ], 10, 1 );
		add_filter( 'registration_errors', [ self::class, 'registration_errors' ], 10, 3 );
	}

	public static function enabled(): bool {
		return '1' === self::setting( 'affiliate_enabled', '1' );
	}

	public static function commission_rate( string $item_type ): int {
		if ( 'membership' === $item_type ) {
			$rate = (int) self::setting( 'affiliate_membership_rate', '-1' );
			if ( $rate >= 0 ) {
				return $rate;
			}
		}
		return (int) self::setting( 'affiliate_rate', '10' );
	}

	/**
	 * Capture ?invite=CODE into the attribution cookie.
	 */
	public static function capture_invite(): void {
		if ( ! isset( $_GET['invite'] ) || ! is_string( $_GET['invite'] ) ) {
			return;
		}
		$code = self::normalize_code( wp_unslash( $_GET['invite'] ) );
		if ( '' === $code || strlen( $code ) > 64 ) {
			return;
		}
		$days = max( 1, (int) self::setting( 'affiliate_cookie_days', '30' ) );
		self::set_cookie( self::COOKIE, $code, $days );
	}

	/**
	 * Intercept registration when an invite code is required.
	 *
	 * @param \WP_Error $errors       Registration errors.
	 * @param string    $sanitize_user Sanitised username.
	 * @param string    $user_login   User login.
	 * @return \WP_Error
	 */
	public static function registration_errors( $errors, $sanitize_user = '', $user_login = '' ) {
		if ( ! is_wp_error( $errors ) ) {
			$errors = new \WP_Error();
		}
		if ( ! self::enabled() || '1' !== self::setting( 'affiliate_require_invite', '0' ) ) {
			return $errors;
		}
		$code = self::incoming_code();
		if ( '' === $code ) {
			$errors->add( 'lt_invite_required', '请填写邀请码。' );
			return $errors;
		}
		if ( self::find_user_by_code( $code ) <= 0 ) {
			$errors->add( 'lt_invite_invalid', '邀请码无效，请核对后重试。' );
		}
		return $errors;
	}

	/**
	 * Attribute a newly registered user and grant the invite bonus to the inviter.
	 */
	public static function on_register( int $user_id ): void {
		if ( $user_id <= 0 ) {
			return;
		}
		$code = self::incoming_code();
		if ( '' === $code ) {
			return;
		}
		$attributed = self::attribute( $user_id, $code );
		$inviter    = self::referred_by( $user_id );
		if ( ! $attributed ) {
			// Only continue for an existing relation that matches the submitted code.
			$code_owner = self::find_user_by_code( $code );
			if ( $inviter <= 0 || $code_owner <= 0 || $inviter !== $code_owner ) {
				return;
			}
		}
		if ( $inviter <= 0 ) {
			return;
		}

		$bonus = max( 0, (int) self::setting( 'affiliate_invite_bonus', '0' ) );
		if ( $bonus > 0 && $attributed ) {
			try {
				Points::credit(
					$inviter,
					$bonus,
					'invite_bonus',
					'user',
					$user_id,
					'邀请新用户注册奖励',
					'invite_bonus_' . $user_id
				);
			} catch ( \Throwable $e ) {
				// A points failure must never break registration.
			}
		}

		if ( $attributed ) {
			$message = $bonus > 0
				? '你邀请的好友已注册成功，获得 ' . $bonus . ' 积分奖励。'
				: '你邀请的好友已注册成功。';
			try {
				\Litheme\Core\Notifications::send( $inviter, '邀请注册成功', $message );
			} catch ( \Throwable $e ) {
				// Notifications are best-effort.
			}
		}
	}

	/**
	 * Get (or lazily generate) a user's unique invite code.
	 */
	public static function invite_code( int $user_id ): string {
		global $wpdb;
		if ( $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return '';
		}
		$existing = get_user_meta( $user_id, '_lt_invite_code', true );
		if ( is_string( $existing ) && '' !== trim( $existing ) ) {
			return trim( $existing );
		}
		$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		$max      = strlen( $alphabet ) - 1;
		for ( $attempt = 0; $attempt < 30; $attempt++ ) {
			$code = '';
			for ( $i = 0; $i < 8; $i++ ) {
				$code .= $alphabet[ random_int( 0, $max ) ];
			}
			$taken = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
					'_lt_invite_code',
					$code
				)
			);
			if ( $taken ) {
				continue;
			}
			update_user_meta( $user_id, '_lt_invite_code', $code );
			$saved = (string) get_user_meta( $user_id, '_lt_invite_code', true );
			return '' !== $saved ? $saved : $code;
		}
		// Extremely unlikely fallback: keep the code unique with extra entropy.
		$code = strtoupper( substr( Db::random( 8 ), 0, 12 ) );
		update_user_meta( $user_id, '_lt_invite_code', $code );
		return $code;
	}

	public static function invite_url( int $user_id ): string {
		return add_query_arg( 'invite', self::invite_code( $user_id ), home_url( '/' ) );
	}

	/**
	 * Resolve an invite code to its owner. Only the _lt_invite_code meta is consulted.
	 */
	public static function find_user_by_code( string $code ): int {
		global $wpdb;
		$raw        = trim( $code );
		$normalized = self::normalize_code( $code );
		if ( '' === $normalized || strlen( $normalized ) > 64 ) {
			return 0;
		}
		$candidates = array_values( array_unique( array_filter( [ $normalized, $raw, strtolower( $normalized ) ], static fn( $value ) => '' !== $value && strlen( $value ) <= 64 ) ) );
		foreach ( $candidates as $candidate ) {
			$uid = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s ORDER BY umeta_id ASC LIMIT 1",
					'_lt_invite_code',
					$candidate
				)
			);
			if ( $uid ) {
				return (int) $uid;
			}
		}
		return 0;
	}

	/**
	 * Attribute an invitee to an inviter. Only the first attribution takes effect.
	 */
	public static function attribute( int $invitee_id, string $code ): bool {
		if ( ! self::enabled() || $invitee_id <= 0 || ! get_userdata( $invitee_id ) ) {
			return false;
		}
		$inviter = self::find_user_by_code( $code );
		if ( $inviter <= 0 || $inviter === $invitee_id || ! get_userdata( $inviter ) ) {
			return false;
		}
		if ( self::referred_by( $invitee_id ) > 0 ) {
			return false;
		}
		update_user_meta( $invitee_id, '_lt_referred_by', $inviter );
		return self::referred_by( $invitee_id ) === $inviter;
	}

	public static function referred_by( int $user_id ): int {
		if ( $user_id <= 0 ) {
			return 0;
		}
		return (int) get_user_meta( $user_id, '_lt_referred_by', true );
	}

	/**
	 * @return array<int,array{id:int,name:string,avatar:string,joined:string,orders:int,commission:int}>
	 */
	public static function invitees( int $user_id, int $limit = 20, int $offset = 0 ): array {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return [];
		}
		$limit  = max( 1, min( 200, $limit ) );
		$offset = max( 0, $offset );
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT u.ID, u.display_name, u.user_registered
				FROM {$wpdb->users} u
				INNER JOIN {$wpdb->usermeta} um
					ON um.user_id = u.ID AND um.meta_key = %s AND um.meta_value = %s
				ORDER BY um.umeta_id DESC
				LIMIT %d OFFSET %d",
				'_lt_referred_by',
				(string) $user_id,
				$limit,
				$offset
			)
		);
		$orders_t = Db::table( 'orders' );
		$refs     = Db::table( 'referrals' );
		$out      = [];
		foreach ( $rows ?: [] as $row ) {
			$id         = (int) $row->ID;
			$avatar     = get_avatar_url( $id, [ 'size' => 64 ] );
			$orders     = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$orders_t} WHERE user_id = %d AND status = 'paid'", $id )
			);
			$commission = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(commission), 0) FROM {$refs} WHERE inviter_id = %d AND invitee_id = %d",
					$user_id,
					$id
				)
			);
			$out[] = [
				'id'         => $id,
				'name'       => (string) $row->display_name,
				'avatar'     => is_string( $avatar ) ? $avatar : '',
				'joined'     => (string) $row->user_registered,
				'orders'     => $orders,
				'commission' => $commission,
			];
		}
		return $out;
	}

	public static function count_invitees( int $user_id ): int {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return 0;
		}
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s",
				'_lt_referred_by',
				(string) $user_id
			)
		);
	}

	/**
	 * @return array<int,array>
	 */
	public static function commissions( int $user_id, int $limit = 20, int $offset = 0 ): array {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return [];
		}
		$limit  = max( 1, min( 200, $limit ) );
		$offset = max( 0, $offset );
		$refs   = Db::table( 'referrals' );
		$orders = Db::table( 'orders' );
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.*, u.display_name AS invitee_name, o.order_no AS order_no, o.title AS title
				FROM {$refs} r
				LEFT JOIN {$wpdb->users} u ON u.ID = r.invitee_id
				LEFT JOIN {$orders} o ON o.id = r.order_id
				WHERE r.inviter_id = %d
				ORDER BY r.id DESC
				LIMIT %d OFFSET %d",
				$user_id,
				$limit,
				$offset
			)
		);
		$out = [];
		foreach ( $rows ?: [] as $row ) {
			$item = get_object_vars( $row );
			foreach ( [ 'id', 'inviter_id', 'invitee_id', 'order_id', 'order_amount', 'rate', 'commission' ] as $key ) {
				$item[ $key ] = (int) ( $item[ $key ] ?? 0 );
			}
			$item['invitee_name'] = (string) ( $item['invitee_name'] ?? '' );
			$item['order_no']     = (string) ( $item['order_no'] ?? '' );
			$item['title']        = (string) ( $item['title'] ?? '' );
			$out[]                = $item;
		}
		return $out;
	}

	public static function count_commissions( int $user_id ): int {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return 0;
		}
		$refs = Db::table( 'referrals' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$refs} WHERE inviter_id = %d", $user_id ) );
	}

	/**
	 * @return array{code:string,url:string,invitees:int,orders:int,commission_total:int,commission_month:int,withdraw_pending:int,withdraw_paid:int}
	 */
	public static function stats( int $user_id ): array {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return [
				'code'             => '',
				'url'              => '',
				'invitees'         => 0,
				'orders'           => 0,
				'commission_total' => 0,
				'commission_month' => 0,
				'withdraw_pending' => 0,
				'withdraw_paid'    => 0,
			];
		}
		$refs        = Db::table( 'referrals' );
		$withdrawals = Db::table( 'withdrawals' );
		$code        = self::invite_code( $user_id );
		$orders      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$refs} WHERE inviter_id = %d", $user_id ) );
		$total       = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COALESCE(SUM(commission), 0) FROM {$refs} WHERE inviter_id = %d", $user_id )
		);
		$month_start = gmmktime( 0, 0, 0, (int) gmdate( 'n' ), 1, (int) gmdate( 'Y' ) );
		$month_end   = gmmktime( 0, 0, 0, (int) gmdate( 'n' ) + 1, 1, (int) gmdate( 'Y' ) );
		$month       = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(commission), 0) FROM {$refs}
				WHERE inviter_id = %d AND created_at >= %s AND created_at < %s",
				$user_id,
				gmdate( 'Y-m-d H:i:s', $month_start ),
				gmdate( 'Y-m-d H:i:s', $month_end )
			)
		);
		$pending     = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(amount), 0) FROM {$withdrawals} WHERE user_id = %d AND status IN ('pending', 'queued', 'processing')",
				$user_id
			)
		);
		$paid        = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(amount), 0) FROM {$withdrawals} WHERE user_id = %d AND status = 'paid'",
				$user_id
			)
		);
		return [
			'code'             => $code,
			'url'              => add_query_arg( 'invite', $code, home_url( '/' ) ),
			'invitees'         => self::count_invitees( $user_id ),
			'orders'           => $orders,
			'commission_total' => $total,
			'commission_month' => $month,
			'withdraw_pending' => $pending,
			'withdraw_paid'    => $paid,
		];
	}

	/**
	 * @return array<int,array>
	 */
	public static function withdrawals( int $user_id, int $limit = 20, int $offset = 0 ): array {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return [];
		}
		$limit  = max( 1, min( 200, $limit ) );
		$offset = max( 0, $offset );
		$table  = Db::table( 'withdrawals' );
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE user_id = %d ORDER BY id DESC LIMIT %d OFFSET %d",
				$user_id,
				$limit,
				$offset
			)
		);
		$labels = [
			'wechat' => '微信',
			'alipay' => '支付宝',
			'bank'   => '银行卡',
			'paypal' => 'PayPal',
		];
		$out = [];
		foreach ( $rows ?: [] as $row ) {
			$item = get_object_vars( $row );
			foreach ( [ 'id', 'user_id', 'amount', 'handled_by' ] as $key ) {
				$item[ $key ] = (int) ( $item[ $key ] ?? 0 );
			}
			$item['method_label'] = $labels[ (string) $item['method'] ] ?? (string) $item['method'];
			$out[]                = $item;
		}
		return $out;
	}

	public static function count_withdrawals( int $user_id ): int {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return 0;
		}
		$table = Db::table( 'withdrawals' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d", $user_id ) );
	}

	/**
	 * Invite code submitted via registration form, falling back to the cookie.
	 */
	private static function incoming_code(): string {
		$raw = '';
		if ( isset( $_POST['lt_invite'] ) && is_string( $_POST['lt_invite'] ) ) {
			$raw = wp_unslash( $_POST['lt_invite'] );
		}
		if ( '' === trim( $raw ) && isset( $_COOKIE[ self::COOKIE ] ) && is_string( $_COOKIE[ self::COOKIE ] ) ) {
			$raw = wp_unslash( $_COOKIE[ self::COOKIE ] );
		}
		return self::normalize_code( $raw );
	}

	private static function normalize_code( string $code ): string {
		$code = preg_replace( '/\s+/u', '', trim( $code ) );
		return strtoupper( is_string( $code ) ? $code : '' );
	}

	private static function set_cookie( string $name, string $value, int $days ): void {
		if ( headers_sent() ) {
			return;
		}
		$options = [
			'expires'  => time() + $days * 86400,
			'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		];
		if ( defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ) {
			$options['domain'] = COOKIE_DOMAIN;
		}
		setcookie( $name, $value, $options );
		$_COOKIE[ $name ] = $value;
	}

	private static function setting( string $key, string $default = '' ): string {
		$value = \Litheme\Core\Settings::get( $key, $default );
		return is_scalar( $value ) ? (string) $value : $default;
	}
}
