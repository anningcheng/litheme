<?php
namespace Litheme\Commerce;

use Litheme\Core\Account;
use Litheme\Core\Notifications;
use Litheme\Core\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Phone number verification codes plus phone based register / login / bind.
 *
 * Codes are stored hashed in transients (never in plain text) and are single use.
 * Rate limits: 1 per phone / 60s, 5 per phone / 10min, 20 per IP / hour.
 */
final class PhoneAuth {
	private const CODE_TTL          = 300;
	private const CODE_MAX_ATTEMPTS = 5;
	private const CODE_PREFIX       = 'lt_sms_code_';
	private const COOLDOWN_PREFIX   = 'lt_sms_cd_';
	private const PHONE_WINDOW      = 'lt_sms_phone_';
	private const IP_WINDOW         = 'lt_sms_ip_';

	/** Boot hook kept for a uniform service lifecycle; no hooks are needed. */
	public static function boot(): void {}

	public static function enabled_login(): bool {
		return (string) Settings::get( 'account_phone_login', '0' ) === '1';
	}

	public static function enabled_register(): bool {
		return (string) Settings::get( 'account_phone_register', '0' ) === '1';
	}

	/**
	 * Normalize a mainland China mobile number to 11 digits without prefix.
	 * Accepts +86 / 86 / 0086 prefixes, spaces (incl. full width) and hyphens.
	 */
	public static function normalize_phone( string $phone ): string|WP_Error {
		$raw = trim( $phone );
		if ( $raw === '' ) {
			return new WP_Error( 'invalid_phone', '请输入手机号。' );
		}
		// Full width digits / plus / hyphen are common when copying from chat apps.
		$raw = strtr(
			$raw,
			[
				'０' => '0', '１' => '1', '２' => '2', '３' => '3', '４' => '4',
				'５' => '5', '６' => '6', '７' => '7', '８' => '8', '９' => '9',
				'＋' => '+', '－' => '-', '﹣' => '-', '　' => ' ',
			]
		);
		$clean = preg_replace( '/[\s\x{00A0}\-\x{2010}-\x{2015}\x{2212}()（）]/u', '', $raw );
		if ( ! is_string( $clean ) || $clean === '' ) {
			return new WP_Error( 'invalid_phone', '请输入正确的 11 位手机号。' );
		}
		if ( str_starts_with( $clean, '+' ) ) {
			if ( str_starts_with( $clean, '+86' ) ) {
				$clean = substr( $clean, 3 );
			} else {
				return new WP_Error( 'invalid_phone', '仅支持中国大陆手机号（+86）。' );
			}
		} elseif ( str_starts_with( $clean, '0086' ) ) {
			$clean = substr( $clean, 4 );
		} elseif ( str_starts_with( $clean, '86' ) && strlen( $clean ) === 13 ) {
			$clean = substr( $clean, 2 );
		}
		if ( ! preg_match( '/^1[3-9]\d{9}$/D', $clean ) ) {
			return new WP_Error( 'invalid_phone', '请输入正确的 11 位手机号。' );
		}
		return $clean;
	}

	/** Mask a normalized phone number for display in messages. */
	public static function mask_phone( string $phone ): string {
		return strlen( $phone ) === 11 ? substr( $phone, 0, 3 ) . '****' . substr( $phone, -4 ) : '***';
	}

	/**
	 * Send a verification code.
	 *
	 * @param string $phone Raw phone input.
	 * @param string $scene register|login|bind.
	 * @return array{sent:bool,expires:int,message:string,debug_code?:string}|WP_Error
	 */
	public static function send_code( string $phone, string $scene ): array|WP_Error {
		$scene = strtolower( trim( $scene ) );
		if ( ! in_array( $scene, [ 'register', 'login', 'bind' ], true ) ) {
			return new WP_Error( 'invalid_scene', '验证码使用场景无效。' );
		}
		$phone = self::normalize_phone( $phone );
		if ( is_wp_error( $phone ) ) {
			return $phone;
		}
		$ip = self::client_ip();

		$wait = (int) get_transient( self::COOLDOWN_PREFIX . hash( 'sha256', $phone ) );
		if ( $wait > 0 ) {
			return new WP_Error( 'sms_too_frequent', '验证码发送过于频繁，请 ' . $wait . ' 秒后再试。', [ 'retry_after' => $wait ] );
		}
		$limited = self::window_check( self::PHONE_WINDOW, $phone, 5, 600 );
		if ( $limited ) {
			return $limited;
		}
		$limited = self::window_check( self::IP_WINDOW, $ip, 20, 3600 );
		if ( $limited ) {
			return $limited;
		}

		$code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
		$sent = Sms::send( $phone, $code, $scene );
		if ( is_wp_error( $sent ) ) {
			return $sent;
		}

		$now = time();
		set_transient(
			self::transient_key( $phone, $scene ),
			[
				'hash'     => self::code_hash( $phone, $scene, $code ),
				'attempts' => 0,
				'created'  => $now,
				'expires'  => $now + self::CODE_TTL,
			],
			self::CODE_TTL
		);
		set_transient( self::COOLDOWN_PREFIX . hash( 'sha256', $phone ), 60, 60 );
		self::window_bump( self::PHONE_WINDOW, $phone, 600 );
		self::window_bump( self::IP_WINDOW, $ip, 3600 );

		$result = [
			'sent'    => true,
			'expires' => self::CODE_TTL,
			'message' => '验证码已发送。',
		];
		if ( isset( $sent['debug_code'] ) && is_string( $sent['debug_code'] ) ) {
			$result['debug_code'] = $sent['debug_code'];
		}
		return $result;
	}

	/**
	 * Verify and consume a code. Success deletes the transient (single use).
	 *
	 * @return bool|WP_Error True on success.
	 */
	public static function verify_code( string $phone, string $code, string $scene ): bool|WP_Error {
		$scene = strtolower( trim( $scene ) );
		if ( ! in_array( $scene, [ 'register', 'login', 'bind' ], true ) ) {
			return new WP_Error( 'invalid_scene', '验证码使用场景无效。' );
		}
		$phone = self::normalize_phone( $phone );
		if ( is_wp_error( $phone ) ) {
			return $phone;
		}
		$code = trim( $code );
		$key  = self::transient_key( $phone, $scene );
		$data = get_transient( $key );
		if ( ! is_array( $data ) || ! isset( $data['hash'] ) || ! is_string( $data['hash'] ) ) {
			return new WP_Error( 'code_expired', '验证码已过期，请重新获取。' );
		}
		$attempts = (int) ( $data['attempts'] ?? 0 );
		if ( $attempts >= self::CODE_MAX_ATTEMPTS ) {
			return new WP_Error( 'code_attempts', '验证码错误次数过多，请重新获取。' );
		}
		if ( ! preg_match( '/^\d{6}$/D', $code ) || ! hash_equals( $data['hash'], self::code_hash( $phone, $scene, $code ) ) ) {
			$data['attempts'] = $attempts + 1;
			$ttl              = max( 1, (int) ( $data['expires'] ?? ( time() + self::CODE_TTL ) ) - time() );
			set_transient( $key, $data, $ttl );
			if ( $data['attempts'] >= self::CODE_MAX_ATTEMPTS ) {
				return new WP_Error( 'code_attempts', '验证码错误次数过多，请重新获取。' );
			}
			return new WP_Error( 'invalid_code', '验证码不正确，请重新输入。' );
		}
		delete_transient( $key );
		return true;
	}

	/** Find a user by the exact stored `lt_phone` profile field. */
	public static function user_by_phone( string $phone ): int {
		$phone = self::normalize_phone( $phone );
		if ( is_wp_error( $phone ) ) {
			return 0;
		}
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT u.ID FROM {$wpdb->usermeta} m INNER JOIN {$wpdb->users} u ON u.ID = m.user_id WHERE m.meta_key = %s AND m.meta_value = %s ORDER BY u.ID ASC LIMIT 1",
				'lt_phone',
				$phone
			)
		);
	}

	/** Log a user in and fire the standard wp_login action. */
	public static function login( int $user_id, bool $remember = true ): void {
		$user = get_userdata( $user_id );
		if ( ! $user instanceof \WP_User ) {
			return;
		}
		wp_set_current_user( $user_id, $user->user_login );
		wp_set_auth_cookie( $user_id, $remember, is_ssl() );
		do_action( 'wp_login', $user->user_login, $user );
	}

	/**
	 * Register a subscriber with phone verification.
	 *
	 * @param array $data username,password,phone,code,email?,invite?.
	 * @return int|WP_Error New user id.
	 */
	public static function register( array $data ): int|WP_Error {
		if ( ! self::enabled_register() ) {
			return new WP_Error( 'register_disabled', '手机号注册暂未开启。' );
		}
		if ( ! Account::can_register() ) {
			return new WP_Error( 'register_disabled', '站点暂未开放新用户注册。' );
		}

		$username = isset( $data['username'] ) && is_string( $data['username'] ) ? trim( $data['username'] ) : '';
		$password = isset( $data['password'] ) && is_string( $data['password'] ) ? $data['password'] : '';
		$email    = isset( $data['email'] ) && is_string( $data['email'] ) ? trim( $data['email'] ) : '';
		$code     = isset( $data['code'] ) && is_string( $data['code'] ) ? trim( $data['code'] ) : '';
		$invite   = '';
		foreach ( [ 'invite', 'lt_invite' ] as $invite_key ) {
			if ( isset( $data[ $invite_key ] ) && is_string( $data[ $invite_key ] ) && trim( $data[ $invite_key ] ) !== '' ) {
				$invite = trim( $data[ $invite_key ] );
				break;
			}
		}
		if ( $username === '' || mb_strlen( $username ) < 3 || mb_strlen( $username ) > 60 ) {
			return new WP_Error( 'invalid_username', '用户名长度需为 3 至 60 个字符。' );
		}
		if ( ! validate_username( $username ) ) {
			return new WP_Error( 'invalid_username', '用户名只能包含字母、数字、空格以及 _ . - @ 等字符。' );
		}
		if ( username_exists( $username ) ) {
			return new WP_Error( 'username_exists', '该用户名已被使用，请更换一个。' );
		}
		if ( mb_strlen( $password ) < 8 || mb_strlen( $password ) > 128 || str_contains( $password, "\0" ) ) {
			return new WP_Error( 'invalid_password', '密码长度需为 8 至 128 个字符。' );
		}
		$phone = self::normalize_phone( isset( $data['phone'] ) && is_string( $data['phone'] ) ? $data['phone'] : '' );
		if ( is_wp_error( $phone ) ) {
			return $phone;
		}
		if ( self::user_by_phone( $phone ) > 0 ) {
			return new WP_Error( 'phone_taken', '该手机号已绑定其他账号。' );
		}
		if ( $email !== '' ) {
			if ( ! is_email( $email ) ) {
				return new WP_Error( 'invalid_email', '请输入正确的邮箱地址。' );
			}
			$email = sanitize_email( $email );
			if ( $email === '' || ! is_email( $email ) ) {
				return new WP_Error( 'invalid_email', '请输入正确的邮箱地址。' );
			}
			if ( email_exists( $email ) ) {
				return new WP_Error( 'email_exists', '该邮箱已被使用，请更换一个。' );
			}
		}

		$verified = self::verify_code( $phone, $code, 'register' );
		if ( is_wp_error( $verified ) ) {
			return $verified;
		}

		// Referrals reads $_POST['lt_invite'] from its user_register hook; pass it through.
		$had_invite     = array_key_exists( 'lt_invite', $_POST );
		$previous_invite = $had_invite ? $_POST['lt_invite'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- restored below.
		if ( $invite !== '' ) {
			$_POST['lt_invite'] = $invite; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- internal hand-off to Referrals.
		}
		try {
			$user_id = wp_insert_user(
				[
					'user_login'   => $username,
					'user_pass'    => $password,
					'user_email'   => $email,
					'display_name' => $username,
					'nickname'     => $username,
					'role'         => 'subscriber',
				]
			);
		} finally {
			if ( $invite !== '' ) {
				if ( $had_invite ) {
					$_POST['lt_invite'] = $previous_invite; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- restore previous value.
				} else {
					unset( $_POST['lt_invite'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- restore previous value.
				}
			}
		}
		if ( is_wp_error( $user_id ) ) {
			return self::map_insert_error( $user_id );
		}
		$user_id = (int) $user_id;

		update_user_meta( $user_id, 'lt_phone', $phone );
		if ( (string) get_user_meta( $user_id, 'lt_phone', true ) !== $phone ) {
			self::delete_user( $user_id );
			return new WP_Error( 'register_failed', '手机号绑定失败，请稍后重试。' );
		}

		// The user_register hook normally attributes already; this is a safe fallback (first attribution only).
		if ( $invite !== '' && class_exists( '\Litheme\Commerce\Referrals' ) && is_callable( [ '\Litheme\Commerce\Referrals', 'attribute' ] ) ) {
			try {
				\Litheme\Commerce\Referrals::attribute( $user_id, $invite );
			} catch ( \Throwable $e ) {
				// Referral attribution must never block account creation.
				unset( $e );
			}
		}

		self::login( $user_id, true );
		return $user_id;
	}

	/**
	 * Bind (or replace) the phone number of an existing account.
	 *
	 * @return bool|WP_Error True on success.
	 */
	public static function bind( int $user_id, string $phone, string $code ): bool|WP_Error {
		$user = get_userdata( $user_id );
		if ( ! $user instanceof \WP_User ) {
			return new WP_Error( 'invalid_user', '用户不存在。' );
		}
		$phone = self::normalize_phone( $phone );
		if ( is_wp_error( $phone ) ) {
			return $phone;
		}
		$owner = self::user_by_phone( $phone );
		if ( $owner > 0 && $owner !== $user_id ) {
			return new WP_Error( 'phone_taken', '该手机号已绑定其他账号。' );
		}
		$verified = self::verify_code( $phone, $code, 'bind' );
		if ( is_wp_error( $verified ) ) {
			return $verified;
		}
		update_user_meta( $user_id, 'lt_phone', $phone );
		if ( (string) get_user_meta( $user_id, 'lt_phone', true ) !== $phone ) {
			return new WP_Error( 'bind_failed', '手机号绑定失败，请稍后重试。' );
		}
		if ( class_exists( Notifications::class ) && is_callable( [ Notifications::class, 'send' ] ) ) {
			Notifications::send(
				$user_id,
				'手机号已绑定',
				'你的账号已绑定手机号 ' . self::mask_phone( $phone ) . '。如果不是你本人操作，请及时修改密码并联系站点管理员。'
			);
		}
		return true;
	}

	private static function transient_key( string $phone, string $scene ): string {
		return self::CODE_PREFIX . hash( 'sha256', $scene . '|' . $phone );
	}

	private static function code_hash( string $phone, string $scene, string $code ): string {
		return hash_hmac( 'sha256', $scene . '|' . $phone . '|' . $code, wp_salt( 'auth' ) . '|lt_sms' );
	}

	/** The IP used for rate limiting. Empty (CLI) environments share an "unknown" bucket. */
	private static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '';
		$ip = apply_filters( 'lt_sms_client_ip', $ip );
		return is_string( $ip ) && $ip !== '' ? $ip : 'unknown';
	}

	/** @return WP_Error|null Error when the sliding window is exhausted. */
	private static function window_check( string $prefix, string $subject, int $limit, int $window ): ?WP_Error {
		$data = get_transient( $prefix . hash( 'sha256', $subject ) );
		if ( ! is_array( $data ) || (int) ( $data['reset'] ?? 0 ) <= time() ) {
			return null;
		}
		if ( (int) ( $data['count'] ?? 0 ) >= $limit ) {
			$retry = max( 1, (int) $data['reset'] - time() );
			return new WP_Error( 'sms_too_frequent', '验证码发送过于频繁，请稍后再试。', [ 'retry_after' => $retry ] );
		}
		return null;
	}

	private static function window_bump( string $prefix, string $subject, int $window ): void {
		$key  = $prefix . hash( 'sha256', $subject );
		$now  = time();
		$data = get_transient( $key );
		if ( ! is_array( $data ) || (int) ( $data['reset'] ?? 0 ) <= $now ) {
			$data = [
				'count' => 0,
				'reset' => $now + $window,
			];
		}
		$data['count'] = (int) ( $data['count'] ?? 0 ) + 1;
		set_transient( $key, $data, max( 1, (int) $data['reset'] - $now ) );
	}

	private static function map_insert_error( WP_Error $error ): WP_Error {
		$code    = (string) $error->get_error_code();
		$message = match ( $code ) {
			'existing_user_login'          => '该用户名已被使用，请更换一个。',
			'existing_user_email'          => '该邮箱已被使用，请更换一个。',
			'illegal_user_login'           => '该用户名不可用，请更换后重试。',
			'empty_user_login', 'invalid_username' => '用户名不合法。',
			'user_login_too_long'          => '用户名过长。',
			default                        => '账号创建失败，请稍后重试。',
		};
		return new WP_Error( $code !== '' ? $code : 'register_failed', $message, [ 'wp_error' => $error->get_error_message() ] );
	}

	private static function delete_user( int $user_id ): void {
		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		wp_delete_user( $user_id );
	}
}
