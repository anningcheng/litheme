<?php
namespace Litheme\Commerce;

use Litheme\Core\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * 微信公众号（WeChat Official Account）扫码登录。
 *
 * - 通过微信公众平台 API 构建临时的字符串场景二维码。
 * - 处理 `?lt_wechat=callback` 服务端 URL：GET 请求做签名校验，POST 请求处理
 *   subscribe / SCAN 事件（明文 XML 模式；加密模式会返回成功应答）。
 * - 将 openid 映射到本地订阅者（首次扫码时自动创建账号），并确认匹配的扫码登录请求。
 */
final class WeChat {
	private const TOKEN_TRANSIENT = 'lt_wx_mp_token';
	private const HTTP_TIMEOUT    = 10;
	private const MAX_XML_BYTES   = 1048576;

	private static bool $booted  = false;
	private static bool $handled = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'template_redirect', [ self::class, 'maybe_handle_callback' ], 0 );
	}

	public static function appid(): string {
		return trim( (string) Settings::get( 'wechat_mp_appid', '' ) );
	}

	public static function secret(): string {
		return trim( (string) Settings::get( 'wechat_mp_secret', '' ) );
	}

	public static function token(): string {
		return trim( (string) Settings::get( 'wechat_mp_token', '' ) );
	}

	public static function enabled(): bool {
		if ( (string) Settings::get( 'account_wechat_login', '0' ) !== '1' ) {
			return false;
		}
		return self::appid() !== '' && self::secret() !== '' && self::token() !== '';
	}

	/** 二维码有效期（秒），限制在临时字符串场景二维码允许的范围内。 */
	public static function qr_expire(): int {
		$expire = (int) Settings::get( 'wechat_mp_qr_expire', 300 );
		if ( $expire <= 0 ) {
			$expire = 300;
		}
		return max( 60, min( 2592000, $expire ) );
	}

	public static function callback_url(): string {
		return add_query_arg( 'lt_wechat', 'callback', home_url( '/' ) );
	}

	/** 对 token/timestamp/nonce 排序后计算 sha1（微信服务器签名）。 */
	public static function signature_for( string $token, string $timestamp, string $nonce ): string {
		$parts = [ $token, $timestamp, $nonce ];
		sort( $parts, SORT_STRING );
		return sha1( implode( '', $parts ) );
	}

	public static function signature( string $timestamp, string $nonce ): string {
		return self::signature_for( self::token(), $timestamp, $nonce );
	}

	public static function verify_signature( string $signature, string $timestamp, string $nonce ): bool {
		$token = self::token();
		if ( $token === '' || $signature === '' || $timestamp === '' || $nonce === '' ) {
			return false;
		}
		return hash_equals( self::signature_for( $token, $timestamp, $nonce ), $signature );
	}

	/**
	 * 为登录令牌创建临时的字符串场景二维码。
	 *
	 * @return array{image:string,expire:int}|WP_Error
	 */
	public static function create_scene_qr( string $token ): array|WP_Error {
		if ( ! self::enabled() ) {
			return new WP_Error( 'wechat_disabled', '微信公众号登录暂未开启或未配置完整。' );
		}
		$token = trim( $token );
		if ( $token === '' ) {
			return new WP_Error( 'invalid_token', '无效的登录令牌。' );
		}
		$expire  = self::qr_expire();
		$payload = (string) wp_json_encode(
			[
				'expire_seconds' => $expire,
				'action_name'    => 'QR_STR_SCENE',
				'action_info'    => [ 'scene' => [ 'scene_str' => $token ] ],
			]
		);

		$last_message = '未知错误';
		for ( $attempt = 1; $attempt <= 2; $attempt++ ) {
			$access_token = self::access_token( $attempt > 1 );
			if ( is_wp_error( $access_token ) ) {
				return $access_token;
			}
			$response = wp_remote_post(
				'https://api.weixin.qq.com/cgi-bin/qrcode/create?access_token=' . rawurlencode( $access_token ),
				[
					'timeout'     => self::HTTP_TIMEOUT,
					'redirection' => 0,
					'headers'     => [ 'Content-Type' => 'application/json; charset=utf-8' ],
					'body'        => $payload,
				]
			);
			if ( is_wp_error( $response ) ) {
				return new WP_Error( 'wechat_network', '微信服务网络异常，请稍后重试。', [ 'provider' => 'wechat' ] );
			}
			$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			if ( is_array( $data ) && ! empty( $data['ticket'] ) && is_string( $data['ticket'] ) ) {
				$image = 'https://mp.weixin.qq.com/cgi-bin/showqrcode?ticket=' . rawurlencode( $data['ticket'] );
				set_transient(
					'lt_wx_scene_' . sha1( $token ),
					[
						'token'   => $token,
						'expire'  => $expire,
						'created' => time(),
					],
					$expire
				);
				return [
					'image'  => $image,
					'expire' => $expire,
				];
			}
			$errcode = is_array( $data ) ? (int) ( $data['errcode'] ?? 0 ) : 0;
			$last_message = is_array( $data ) && isset( $data['errmsg'] ) && is_string( $data['errmsg'] ) && $data['errmsg'] !== '' ? $data['errmsg'] : '未知错误';
			// 40001/40014/42001：access_token 无效或已过期 → 刷新后重试一次。
			if ( $attempt === 1 && in_array( $errcode, [ 40001, 40014, 42001 ], true ) ) {
				delete_transient( self::TOKEN_TRANSIENT );
				continue;
			}
			return new WP_Error( 'wechat_qr_failed', '生成微信登录二维码失败：' . $last_message, [ 'provider' => 'wechat', 'provider_code' => (string) $errcode ] );
		}
		return new WP_Error( 'wechat_qr_failed', '生成微信登录二维码失败：' . $last_message, [ 'provider' => 'wechat' ] );
	}

	/**
	 * 将微信 openid 映射到本地用户，首次扫码时自动创建订阅者账号。
	 */
	public static function user_for_openid( string $openid ): int {
		$openid = self::clean_openid( $openid );
		if ( $openid === '' ) {
			return 0;
		}
		$existing = get_users(
			[
				'meta_key'   => '_lt_wechat_openid', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- 映射所必需。
				'meta_value' => $openid, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- 映射所必需。
				'number'     => 1,
				'fields'     => 'ID',
				'orderby'    => 'ID',
				'order'      => 'ASC',
			]
		);
		if ( ! empty( $existing ) ) {
			return (int) $existing[0];
		}
		// 过期的临时缓存锁可能导致刚创建的用户仅在之后重试时才可见。
		$salt     = wp_salt( 'auth' );
		$username = '';
		for ( $i = 0; $i < 6; $i++ ) {
			$candidate = 'wx_' . substr( hash( 'sha256', $openid . '|' . $i . '|' . $salt ), 0, 8 );
			if ( ! username_exists( $candidate ) ) {
				$username = $candidate;
				break;
			}
		}
		if ( $username === '' ) {
			return 0;
		}
		$display = '微信用户' . strtoupper( substr( hash( 'sha256', $openid . '|name|' . $salt ), 0, 4 ) );
		$user_id = wp_insert_user(
			[
				'user_login'   => $username,
				'user_pass'    => wp_generate_password( 32, true, true ),
				'user_email'   => '',
				'display_name' => $display,
				'nickname'     => $display,
				'role'         => 'subscriber',
			]
		);
		if ( is_wp_error( $user_id ) ) {
			return 0;
		}
		$user_id = (int) $user_id;
		update_user_meta( $user_id, '_lt_wechat_openid', $openid );
		return $user_id;
	}

	/**
	 * 处理已解析的微信事件：尽可能确认匹配的扫码登录请求。
	 * 仅当 subscribe / SCAN 事件携带有效且待确认的 "wechat" 二维码令牌时才会执行操作。
	 */
	public static function process_event( string $openid, string $msg_type, string $event, string $event_key ): bool {
		if ( ! self::enabled() || ! QrLogin::enabled() ) {
			return false;
		}
		$openid = self::clean_openid( $openid );
		if ( $openid === '' ) {
			return false;
		}
		if ( strtolower( trim( $msg_type ) ) !== 'event' ) {
			return false;
		}
		$event = strtolower( trim( $event ) );
		if ( ! in_array( $event, [ 'subscribe', 'scan' ], true ) ) {
			return false;
		}
		$key = trim( $event_key );
		if ( $event === 'subscribe' && str_starts_with( $key, 'qrscene_' ) ) {
			$key = substr( $key, 8 );
		}
		$token = strtolower( $key );
		if ( ! preg_match( '/^[a-f0-9]{32}$/D', $token ) ) {
			return false;
		}
		$qr = get_transient( 'lt_qr_' . sha1( $token ) );
		if ( ! is_array( $qr ) || ( $qr['mode'] ?? '' ) !== 'wechat' || ( $qr['status'] ?? '' ) !== 'pending' ) {
			return false;
		}
		$user_id = self::user_for_openid( $openid );
		if ( $user_id <= 0 ) {
			return false;
		}
		$confirmed = QrLogin::confirm( $token, $user_id );
		return true === $confirmed;
	}

	public static function maybe_handle_callback(): void {
		if ( self::$handled ) {
			return;
		}
		if ( ! isset( $_GET['lt_wechat'] ) || ! is_string( $_GET['lt_wechat'] ) ) {
			return;
		}
		if ( wp_unslash( $_GET['lt_wechat'] ) !== 'callback' ) {
			return;
		}
		self::$handled = true;
		self::handle_callback();
	}

	/**
	 * 处理微信服务器回调并终止请求。
	 * 签名有效后的每个 POST 请求都会以 "success" 结束，以阻止微信重试，
	 * 即使场景未知、已过期或登录功能已禁用也是如此。
	 */
	public static function handle_callback(): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( $_SERVER['REQUEST_METHOD'] ) : 'GET';
		$token  = self::token();

		if ( $method !== 'POST' ) {
			$signature = self::query_string( 'signature' );
			$timestamp = self::query_string( 'timestamp' );
			$nonce     = self::query_string( 'nonce' );
			$echostr   = self::query_string( 'echostr' );
			if ( $token === '' || ! self::verify_signature( $signature, $timestamp, $nonce ) ) {
				self::reply_text( 'invalid signature', 403 );
			}
			self::reply_text( substr( $echostr, 0, 512 ) );
		}

		$signature = self::query_string( 'signature' );
		$timestamp = self::query_string( 'timestamp' );
		$nonce     = self::query_string( 'nonce' );
		if ( $token === '' || ! self::verify_signature( $signature, $timestamp, $nonce ) ) {
			self::reply_text( 'invalid signature', 403 );
		}
		// 不支持加密消息；返回确认应答，避免微信持续重试。
		if ( self::query_string( 'encrypt_type' ) !== '' ) {
			self::reply_text( 'success' );
		}
		if ( ! self::enabled() ) {
			self::reply_text( 'success' );
		}

		$raw = file_get_contents( 'php://input', false, null, 0, self::MAX_XML_BYTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- 原始微信 XML 请求体。
		$raw = is_string( $raw ) ? trim( $raw ) : '';
		if ( $raw === '' ) {
			self::reply_text( 'success' );
		}
		// 绝不允许解析器处理 DTD / 外部实体。
		if ( stripos( $raw, '<!DOCTYPE' ) !== false || stripos( $raw, '<!ENTITY' ) !== false ) {
			self::reply_text( 'success' );
		}
		$previous = libxml_use_internal_errors( true );
		$xml      = simplexml_load_string( $raw, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		if ( ! $xml instanceof \SimpleXMLElement ) {
			self::reply_text( 'success' );
		}

		try {
			self::process_event(
				self::xml_value( $xml, 'FromUserName' ),
				self::xml_value( $xml, 'MsgType' ),
				self::xml_value( $xml, 'Event' ),
				self::xml_value( $xml, 'EventKey' )
			);
		} catch ( \Throwable $e ) {
			// 场景异常或数据库短暂故障绝不能引发微信的重试风暴。
			unset( $e );
		}
		self::reply_text( 'success' );
	}

	/** @return string|WP_Error 缓存的公众号 access_token（临时缓存键 lt_wx_mp_token）。 */
	private static function access_token( bool $force = false ): string|WP_Error {
		if ( ! $force ) {
			$cached = get_transient( self::TOKEN_TRANSIENT );
			if ( is_string( $cached ) && $cached !== '' ) {
				return $cached;
			}
		}
		$url      = add_query_arg(
			[
				'grant_type' => 'client_credential',
				'appid'      => self::appid(),
				'secret'     => self::secret(),
			],
			'https://api.weixin.qq.com/cgi-bin/token'
		);
		$response = wp_remote_get(
			$url,
			[
				'timeout'     => self::HTTP_TIMEOUT,
				'redirection' => 0,
			]
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'wechat_network', '微信服务网络异常，请稍后重试。', [ 'provider' => 'wechat' ] );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( is_array( $data ) && ! empty( $data['access_token'] ) && is_string( $data['access_token'] ) ) {
			$ttl = isset( $data['expires_in'] ) ? (int) $data['expires_in'] - 200 : 7000;
			set_transient( self::TOKEN_TRANSIENT, $data['access_token'], max( 60, min( 7000, $ttl ) ) );
			return $data['access_token'];
		}
		$message = is_array( $data ) && isset( $data['errmsg'] ) && is_string( $data['errmsg'] ) && $data['errmsg'] !== '' ? $data['errmsg'] : '未知错误';
		return new WP_Error( 'wechat_token_failed', '获取微信公众号接口凭证失败：' . $message, [ 'provider' => 'wechat' ] );
	}

	private static function query_string( string $key ): string {
		$value = $_GET[ $key ] ?? '';
		return is_string( $value ) ? trim( wp_unslash( $value ) ) : '';
	}

	private static function xml_value( \SimpleXMLElement $xml, string $name ): string {
		return isset( $xml->{$name} ) ? trim( (string) $xml->{$name} ) : '';
	}

	private static function clean_openid( string $openid ): string {
		$openid = preg_replace( '/[\x00-\x1F\x7F]/', '', trim( $openid ) );
		return is_string( $openid ) ? substr( $openid, 0, 128 ) : '';
	}

	private static function reply_text( string $text, int $status = 200 ): never {
		if ( ! headers_sent() ) {
			status_header( $status );
			header( 'Content-Type: text/plain; charset=utf-8' );
			nocache_headers();
		}
		echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 纯文本协议应答（签名已校验或为固定字符串）。
		exit;
	}
}
