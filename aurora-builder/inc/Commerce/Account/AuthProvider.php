<?php
namespace Litheme\Commerce\Account;

use Litheme\Commerce\PhoneAuth;
use Litheme\Commerce\QrLogin;
use Litheme\Commerce\Referrals;
use Litheme\Core\Account;
use Litheme\Core\Settings;

defined( 'ABSPATH' ) || exit;

/** 用户中心的手机号登录、注册、扫码与绑定能力。 */
final class AuthProvider extends AbstractProvider {
	public function guest_sections(): array {
		$sections = [];
		if ( self::phone_login_enabled() ) $sections[] = 'phone';
		if ( self::phone_register_enabled() ) $sections[] = 'register_phone';
		if ( self::qr_enabled() ) $sections[] = 'qr';
		return $sections;
	}

	public function view_extras( string $section, int $user_id, int $page, array $data, array $context ): array {
		if ( 'security' !== $section ) return [];
		$phone = (string) get_user_meta( $user_id, 'lt_phone', true );
		$old = is_array( $context['old'] ?? null ) ? $context['old'] : [];
		return [
			'phone' => $phone,
			'phoneMasked' => self::mask_phone( $phone ),
			'phoneEnabled' => self::service( 'PhoneAuth' ) && method_exists( PhoneAuth::class, 'bind' ),
			'phoneDraft' => (string) ( $old['phone'] ?? '' ),
		];
	}

	public function guest_view( string $section, array $context ): array {
		$phone_login = self::phone_login_enabled();
		$phone_register = self::phone_register_enabled();
		$qr = self::qr_enabled();
		$old = is_array( $context['old'] ?? null ) ? $context['old'] : [];
		$extras = [
			'invite' => self::invite_code_input(),
			'inviteRequired' => self::invite_required(),
			'phoneLoginUrl' => $phone_login ? self::url( 'phone' ) : '',
			'phoneRegisterUrl' => $phone_register ? self::url( 'register_phone' ) : '',
			'qrLoginUrl' => $qr ? self::url( 'qr' ) : '',
		];
		if ( in_array( $section, [ 'phone', 'register_phone' ], true ) ) {
			$extras = array_merge( $extras, [
				'nonce' => wp_create_nonce( 'lt_' . $section ),
				'return_to' => Account::destination(),
				'phone' => (string) ( $old['phone'] ?? '' ),
				'username' => (string) ( $old['username'] ?? '' ),
				'email' => (string) ( $old['email'] ?? '' ),
				'invite' => (string) ( $old['invite'] ?? self::invite_code_input() ),
				'phoneLoginEnabled' => $phone_login,
				'phoneRegisterEnabled' => $phone_register,
			] );
		}
		return $extras;
	}

	public function handle_post( string $section, int $user_id, string $action, array $context ): ?array {
		$old = is_array( $context['old'] ?? null ) ? $context['old'] : [];
		if ( 0 === $user_id ) {
			if ( 'phone' === $section ) return self::handle_phone_login( $action, $old );
			if ( 'register_phone' === $section ) return self::handle_phone_register( $action, $old );
			return null;
		}
		if ( 'security' !== $section ) return null;
		if ( 'send_phone_code' === $action ) {
			$phone = trim( self::field( 'phone' ) );
			$old = [ 'phone' => $phone ];
			if ( $phone === '' ) return [ 'error' => '请输入要绑定的手机号。', 'old' => $old ];
			$result = self::call( 'PhoneAuth', 'send_code', [ $phone, 'bind' ] );
			if ( is_wp_error( $result ) ) return [ 'error' => $result->get_error_message(), 'old' => $old ];
			return [ 'send_code' => $result, 'old' => $old ];
		}
		if ( 'bind_phone' === $action ) {
			$phone = trim( self::field( 'phone' ) );
			$code = trim( self::field( 'code' ) );
			$old = [ 'phone' => $phone ];
			if ( $phone === '' ) return [ 'error' => '请输入要绑定的手机号。', 'old' => $old ];
			if ( $code === '' ) return [ 'error' => '请输入短信验证码。', 'old' => $old ];
			$result = self::call( 'PhoneAuth', 'bind', [ $user_id, $phone, $code ] );
			if ( is_wp_error( $result ) ) return [ 'error' => $result->get_error_message(), 'old' => $old ];
			if ( false === $result ) return [ 'error' => '手机号绑定失败，请稍后重试。', 'old' => $old ];
			return [ 'notice' => '手机号已绑定。', 'saved' => 'bind', 'old' => $old ];
		}
		return null;
	}

	private static function handle_phone_login( string $action, array $old ): ?array {
		if ( ! self::phone_login_enabled() ) return [ 'error' => '手机号登录暂未开启。', 'old' => $old ];
		$phone = trim( self::field( 'phone' ) );
		$old = [ 'phone' => $phone ];
		if ( 'send_code' === $action ) {
			$result = self::call( 'PhoneAuth', 'send_code', [ $phone, 'login' ] );
			if ( is_wp_error( $result ) ) return [ 'error' => $result->get_error_message(), 'old' => $old ];
			return [ 'send_code' => $result, 'old' => $old ];
		}
		if ( $action !== '' && $action !== 'login' ) return [ 'error' => '无效的操作。', 'old' => $old ];
		$code = trim( self::field( 'code' ) );
		if ( $phone === '' ) return [ 'error' => '请输入手机号。', 'old' => $old ];
		if ( $code === '' ) return [ 'error' => '请输入短信验证码。', 'old' => $old ];
		$normalized = self::call( 'PhoneAuth', 'normalize_phone', [ $phone ] );
		if ( is_wp_error( $normalized ) ) return [ 'error' => $normalized->get_error_message(), 'old' => $old ];
		$uid = (int) self::call( 'PhoneAuth', 'user_by_phone', [ $normalized ] );
		if ( $uid < 1 ) return [ 'error' => '该手机号尚未注册账号，请先注册。', 'old' => $old ];
		$verified = self::call( 'PhoneAuth', 'verify_code', [ $normalized, $code, 'login' ] );
		if ( is_wp_error( $verified ) ) return [ 'error' => $verified->get_error_message(), 'old' => $old ];
		$login = self::call( 'PhoneAuth', 'login', [ $uid, true ] );
		if ( is_wp_error( $login ) ) return [ 'error' => $login->get_error_message(), 'old' => $old ];
		return [ 'guest_success' => 'logged_in', 'redirect' => Account::destination() ];
	}

	private static function handle_phone_register( string $action, array $old ): ?array {
		if ( ! self::phone_register_enabled() ) return [ 'error' => '手机号注册暂未开启。', 'old' => $old ];
		$phone = trim( self::field( 'phone' ) );
		$invite = trim( self::field( 'lt_invite' ) );
		if ( $invite === '' ) $invite = trim( self::field( 'invite' ) );
		$old = [
			'phone' => $phone,
			'username' => trim( self::field( 'username' ) ),
			'email' => trim( self::field( 'email' ) ),
			'invite' => $invite,
		];
		if ( 'send_code' === $action ) {
			$result = self::call( 'PhoneAuth', 'send_code', [ $phone, 'register' ] );
			if ( is_wp_error( $result ) ) return [ 'error' => $result->get_error_message(), 'old' => $old ];
			return [ 'send_code' => $result, 'old' => $old ];
		}
		if ( $action !== '' && $action !== 'register' ) return [ 'error' => '无效的操作。', 'old' => $old ];
		$data = [
			'username' => $old['username'],
			'password' => self::field( 'password' ),
			'phone' => $phone,
			'code' => trim( self::field( 'code' ) ),
		];
		if ( $old['email'] !== '' ) $data['email'] = $old['email'];
		if ( $invite !== '' ) $data['invite'] = $invite;
		$result = self::call( 'PhoneAuth', 'register', [ $data ] );
		if ( is_wp_error( $result ) ) return [ 'error' => $result->get_error_message(), 'old' => $old ];
		$new_id = (int) $result;
		$code = $invite !== '' ? $invite : self::invite_from_cookie();
		if ( $new_id > 0 && $code !== '' && self::service( 'Referrals' ) && method_exists( Referrals::class, 'attribute' ) ) {
			try {
				if ( method_exists( Referrals::class, 'referred_by' ) && (int) Referrals::referred_by( $new_id ) === 0 ) {
					Referrals::attribute( $new_id, $code );
				}
			} catch ( \Throwable $e ) {
				// 推荐归属也会在 user_register 时执行；这里绝不能让注册失败。
			}
		}
		return [ 'guest_success' => 'registered', 'redirect' => Account::destination() ];
	}

	private static function phone_login_enabled(): bool {
		if ( ! self::service( 'PhoneAuth' ) || ! method_exists( PhoneAuth::class, 'enabled_login' ) ) return false;
		try {
			return (bool) PhoneAuth::enabled_login();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	private static function phone_register_enabled(): bool {
		if ( ! Account::can_register() || ! self::service( 'PhoneAuth' ) || ! method_exists( PhoneAuth::class, 'enabled_register' ) ) return false;
		try {
			return (bool) PhoneAuth::enabled_register();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	private static function qr_enabled(): bool {
		if ( ! self::service( 'QrLogin' ) || ! method_exists( QrLogin::class, 'enabled' ) ) return false;
		try {
			return (bool) QrLogin::enabled();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	private static function invite_required(): bool {
		return self::service( 'Referrals' ) && (string) Settings::get( 'affiliate_require_invite', '0' ) === '1';
	}

	private static function invite_code_input(): string {
		$candidates = [];
		if ( isset( $_POST['lt_invite'] ) && is_string( $_POST['lt_invite'] ) ) $candidates[] = wp_unslash( $_POST['lt_invite'] );
		if ( isset( $_GET['invite'] ) && is_string( $_GET['invite'] ) ) $candidates[] = wp_unslash( $_GET['invite'] );
		if ( isset( $_COOKIE['lt_invite_code'] ) && is_string( $_COOKIE['lt_invite_code'] ) ) $candidates[] = wp_unslash( $_COOKIE['lt_invite_code'] );
		foreach ( $candidates as $candidate ) {
			$candidate = sanitize_text_field( trim( $candidate ) );
			if ( $candidate !== '' && strlen( $candidate ) <= 32 ) return strtoupper( $candidate );
		}
		return '';
	}

	private static function invite_from_cookie(): string {
		if ( ! isset( $_COOKIE['lt_invite_code'] ) || ! is_string( $_COOKIE['lt_invite_code'] ) ) return '';
		$code = sanitize_text_field( trim( wp_unslash( $_COOKIE['lt_invite_code'] ) ) );
		return strlen( $code ) <= 32 ? strtoupper( $code ) : '';
	}

	private static function mask_phone( string $phone ): string {
		$length = strlen( $phone );
		if ( $length === 0 ) return '';
		if ( $length <= 4 ) return str_repeat( '*', $length );
		if ( $length <= 7 ) return substr( $phone, 0, 1 ) . str_repeat( '*', $length - 3 ) . substr( $phone, -2 );
		return substr( $phone, 0, 3 ) . str_repeat( '*', $length - 7 ) . substr( $phone, -4 );
	}
}
