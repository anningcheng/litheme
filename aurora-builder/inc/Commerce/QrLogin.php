<?php
namespace Litheme\Commerce;

use Litheme\Core\Account;
use Litheme\Core\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * QR login ("扫码登录"):
 * - POST  litheme/v1/auth/qr          create a pending login token (public)
 * - GET   litheme/v1/auth/qr/status   poll state; logs the browser in once confirmed
 * - POST  litheme/v1/auth/qr/confirm  confirm a scanned token as a logged-in user
 * - ?lt_qr=TOKEN                      standalone confirmation page (login required)
 */
final class QrLogin {
	public const TTL = 300;
	private const NS       = 'litheme/v1';
	private const QR_TTL   = 'lt_qr_';
	private const RATE_KEY = 'lt_qr_rl_';

	private static bool $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'rest_api_init', [ self::class, 'register_routes' ] );
		add_action( 'template_redirect', [ self::class, 'route' ], 0 );
		add_action( 'wp_enqueue_scripts', [ self::class, 'enqueue' ], 30 );
		WeChat::boot();
	}

	public static function enabled(): bool {
		return (string) Settings::get( 'account_qr_login', '1' ) === '1';
	}

	/** Whether the WeChat Official Account tab can be offered. */
	public static function wechat_available(): bool {
		return (string) Settings::get( 'account_wechat_login', '0' ) === '1' && WeChat::enabled();
	}

	/**
	 * Create a pending QR login request.
	 *
	 * @param string $mode generic|wechat.
	 * @return array{token:string,key:string,mode:string,expires:int,qr:string,image:bool,poll:string}|WP_Error
	 */
	public static function create( string $mode = 'generic' ): array|WP_Error {
		if ( ! self::enabled() ) {
			return new WP_Error( 'qr_login_disabled', '扫码登录暂未开启。' );
		}
		$mode = strtolower( trim( $mode ) );
		if ( $mode === '' ) {
			$mode = 'generic';
		}
		if ( ! in_array( $mode, [ 'generic', 'wechat' ], true ) ) {
			return new WP_Error( 'invalid_mode', '不支持的扫码登录方式。' );
		}
		$expire = self::TTL;
		if ( $mode === 'wechat' ) {
			if ( ! self::wechat_available() ) {
				return new WP_Error( 'wechat_disabled', '微信公众号登录暂未开启或未配置完整。' );
			}
			$expire = WeChat::qr_expire();
		}

		$token   = Db::random( 16 );
		$key     = Db::random( 24 );
		$scene   = null;
		if ( $mode === 'wechat' ) {
			$scene = WeChat::create_scene_qr( $token );
			if ( is_wp_error( $scene ) ) {
				return $scene;
			}
			if ( isset( $scene['expire'] ) && (int) $scene['expire'] > 0 ) {
				$expire = (int) $scene['expire'];
			}
		}
		$now = time();
		set_transient(
			self::QR_TTL . sha1( $token ),
			[
				'key_hash'   => hash( 'sha256', $key ),
				'user_id'    => 0,
				'status'     => 'pending',
				'mode'       => $mode,
				'created'    => $now,
				'expires_at' => $now + $expire,
			],
			$expire
		);

		$qr = 'wechat' === $mode
			? (string) ( $scene['image'] ?? '' )
			: add_query_arg( 'lt_qr', $token, home_url( '/' ) );

		return [
			'token'   => $token,
			'key'     => $key,
			'mode'    => $mode,
			'expires' => $expire,
			'qr'      => $qr,
			'image'   => 'wechat' === $mode,
			'poll'    => rest_url( 'litheme/v1/auth/qr/status' ),
		];
	}

	/**
	 * Confirm a scanned token as a logged-in user.
	 *
	 * @return bool|WP_Error True on success.
	 */
	public static function confirm( string $token, int $user_id ): bool|WP_Error {
		$token = self::clean_token( $token );
		if ( ! self::is_token( $token ) ) {
			return new WP_Error( 'qr_expired', '二维码无效或已过期，请刷新后重试。' );
		}
		if ( $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return new WP_Error( 'invalid_user', '登录用户无效，请重新登录后再试。' );
		}
		$name      = self::QR_TTL . sha1( $token );
		$data      = get_transient( $name );
		if ( ! is_array( $data ) || ! isset( $data['status'], $data['key_hash'] ) ) {
			return new WP_Error( 'qr_expired', '二维码已过期，请刷新后重试。' );
		}
		if ( 'confirmed' === $data['status'] ) {
			return (int) ( $data['user_id'] ?? 0 ) === $user_id
				? true
				: new WP_Error( 'qr_used', '二维码已被使用，请刷新后重试。' );
		}
		if ( 'pending' !== $data['status'] ) {
			return new WP_Error( 'qr_expired', '二维码已过期，请刷新后重试。' );
		}
		$expires_at = (int) ( $data['expires_at'] ?? 0 );
		$ttl        = $expires_at > 0
			? $expires_at - time()
			: self::TTL - ( time() - (int) ( $data['created'] ?? time() ) );
		if ( $ttl <= 0 ) {
			delete_transient( $name );
			return new WP_Error( 'qr_expired', '二维码已过期，请刷新后重试。' );
		}
		$data['status']       = 'confirmed';
		$data['user_id']      = $user_id;
		$data['confirmed_at'] = time();
		set_transient( $name, $data, $ttl );
		return true;
	}

	/**
	 * Poll state for the browser that created the QR.
	 * On confirmed, the transient is deleted and (optionally) the user is logged in.
	 *
	 * @return array{status:string,redirect?:string}|WP_Error
	 */
	public static function consume( string $token, string $key, bool $login = true ): array|WP_Error {
		$token = self::clean_token( $token );
		$key   = trim( $key );
		if ( ! self::is_token( $token ) || $key === '' ) {
			return [ 'status' => 'expired' ];
		}
		$name = self::QR_TTL . sha1( $token );
		$data = get_transient( $name );
		if ( ! is_array( $data ) || ! isset( $data['status'], $data['key_hash'] ) || ! is_string( $data['key_hash'] ) ) {
			return [ 'status' => 'expired' ];
		}
		if ( ! hash_equals( $data['key_hash'], hash( 'sha256', $key ) ) ) {
			return new WP_Error( 'qr_invalid_key', '二维码校验失败，请刷新后重试。' );
		}
		$expires_at = (int) ( $data['expires_at'] ?? 0 );
		if ( 'pending' === $data['status'] ) {
			if ( $expires_at > 0 && $expires_at <= time() ) {
				delete_transient( $name );
				return [ 'status' => 'expired' ];
			}
			return [ 'status' => 'pending' ];
		}
		// Confirmed: single-use, delete before logging in so concurrent polls cannot replay it.
		delete_transient( $name );
		if ( 'confirmed' !== $data['status'] || ( $expires_at > 0 && $expires_at <= time() ) ) {
			return [ 'status' => 'expired' ];
		}
		$user_id = (int) ( $data['user_id'] ?? 0 );
		if ( $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return [ 'status' => 'expired' ];
		}
		if ( $login ) {
			PhoneAuth::login( $user_id, true );
		}
		return [
			'status'   => 'confirmed',
			'redirect' => Account::url(),
		];
	}

	public static function register_routes(): void {
		register_rest_route(
			self::NS,
			'/auth/qr',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => '__return_true',
				'callback'            => [ self::class, 'rest_create' ],
				'args'                => [
					'mode' => [
						'type'              => 'string',
						'default'           => 'generic',
						'sanitize_callback' => 'sanitize_key',
					],
				],
			]
		);
		register_rest_route(
			self::NS,
			'/auth/qr/status',
			[
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => [ self::class, 'rest_status' ],
				'args'                => [
					'token' => [
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'key'   => [
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			]
		);
		register_rest_route(
			self::NS,
			'/auth/qr/confirm',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => static fn(): bool => is_user_logged_in(),
				'callback'            => [ self::class, 'rest_confirm' ],
				'args'                => [
					'token' => [
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			]
		);
	}

	/** POST litheme/v1/auth/qr — public, IP limited to 20 requests / 10 minutes. */
	public static function rest_create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limited = self::rate_hit( 'create', 20, 600 );
		if ( $limited ) {
			return $limited;
		}
		$mode   = $request->get_param( 'mode' );
		$result = self::create( is_string( $mode ) ? $mode : 'generic' );
		if ( is_wp_error( $result ) ) {
			$status = match ( $result->get_error_code() ) {
				'qr_login_disabled', 'wechat_disabled' => 403,
				'invalid_mode'                         => 400,
				default                                => 502,
			};
			$result->add_data( [ 'status' => $status ] );
			return $result;
		}
		return self::no_store( new WP_REST_Response( $result, 200 ) );
	}

	/** GET litheme/v1/auth/qr/status — public; polling limited generously per IP. */
	public static function rest_status( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limited = self::rate_hit( 'status', 600, 600 );
		if ( $limited ) {
			return $limited;
		}
		$token = (string) $request->get_param( 'token' );
		$key   = (string) $request->get_param( 'key' );
		if ( $token === '' || $key === '' ) {
			return self::no_store( new WP_REST_Response( [ 'status' => 'expired' ], 200 ) );
		}
		$result = self::consume( $token, $key, true );
		if ( is_wp_error( $result ) ) {
			$status = 'qr_invalid_key' === $result->get_error_code() ? 403 : 400;
			return self::no_store( new WP_REST_Response( [ 'status' => 'invalid', 'message' => $result->get_error_message() ], $status ) );
		}
		return self::no_store( new WP_REST_Response( $result, 200 ) );
	}

	/** POST litheme/v1/auth/qr/confirm — logged-in users only (wp_rest nonce verified by core). */
	public static function rest_confirm( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = self::confirm( (string) $request->get_param( 'token' ), get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			$status = match ( $result->get_error_code() ) {
				'qr_used'      => 409,
				'qr_expired'   => 410,
				'invalid_user' => 403,
				default        => 400,
			};
			$result->add_data( [ 'status' => $status ] );
			return $result;
		}
		return self::no_store( new WP_REST_Response( [ 'ok' => true ], 200 ) );
	}

	/** Render the standalone `?lt_qr=TOKEN` confirmation page, login required. */
	public static function route(): void {
		if ( ! isset( $_GET['lt_qr'] ) || ! is_string( $_GET['lt_qr'] ) ) {
			return;
		}
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || wp_is_json_request() || is_feed() ) {
			return;
		}
		if ( class_exists( '\Litheme\Core\Preview' ) && \Litheme\Core\Preview::is_active() ) {
			return;
		}
		$token = self::clean_token( wp_unslash( $_GET['lt_qr'] ) );
		$url   = add_query_arg( 'lt_qr', $token, home_url( '/' ) );
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( Account::entry_url( $url ) );
			exit;
		}

		nocache_headers();
		status_header( 200 );
		remove_action( 'template_redirect', 'redirect_canonical' );
		remove_action( 'wp_head', 'rel_canonical' );
		add_filter( 'wp_robots', 'wp_robots_sensitive_page' );
		add_filter(
			'pre_get_document_title',
			static fn(): string => '扫码登录确认 · ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			30
		);

		$result = null;
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( $_SERVER['REQUEST_METHOD'] ) : 'GET';
		if ( 'POST' === $method ) {
			$nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? wp_unslash( $_POST['_wpnonce'] ) : '';
			if ( ! wp_verify_nonce( $nonce, 'lt_qr_confirm_' . $token ) ) {
				status_header( 403 );
				$result = [
					'ok'      => false,
					'message' => '页面已过期，请刷新后重试。',
				];
			} else {
				$confirmed = self::confirm( $token, get_current_user_id() );
				$result    = is_wp_error( $confirmed )
					? [
						'ok'      => false,
						'message' => $confirmed->get_error_message(),
					]
					: [
						'ok'      => true,
						'message' => '登录已确认，请回到原设备继续操作。',
					];
			}
		}

		$GLOBALS['lt_qr_token']  = $token;
		$GLOBALS['lt_qr_result'] = $result;
		add_filter( 'template_include', static fn(): string => LITHEME_DIR . '/templates/qr-confirm.php', 99 );
	}

	/** Enqueue the shared auth / social stylesheet and the QR panel script where needed. */
	public static function enqueue(): void {
		$account_qr = isset( $_GET['lt_account'] ) && is_string( $_GET['lt_account'] ) && wp_unslash( $_GET['lt_account'] ) === 'qr';
		$confirm    = isset( $_GET['lt_qr'] );
		$author     = function_exists( 'is_author' ) && is_author();
		if ( ! $account_qr && ! $confirm && ! $author ) {
			return;
		}
		$css     = 'assets/css/qr-login.css';
		$js      = 'assets/js/qr-login.js';
		$css_ver = is_readable( LITHEME_DIR . '/' . $css ) ? (string) filemtime( LITHEME_DIR . '/' . $css ) : LITHEME_VERSION;
		$js_ver  = is_readable( LITHEME_DIR . '/' . $js ) ? (string) filemtime( LITHEME_DIR . '/' . $js ) : LITHEME_VERSION;
		wp_enqueue_style( 'lt-qr-login', LITHEME_URI . $css, [ 'lt-base' ], $css_ver );
		if ( $account_qr || $confirm ) {
			wp_enqueue_script( 'lt-qr-login', LITHEME_URI . $js, [ 'lt-core' ], $js_ver, true );
		}
	}

	private static function is_token( string $token ): bool {
		return (bool) preg_match( '/^[a-f0-9]{32}$/D', $token );
	}

	private static function clean_token( string $token ): string {
		return strtolower( trim( $token ) );
	}

	private static function no_store( WP_REST_Response $response ): WP_REST_Response {
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		return $response;
	}

	/** The IP used for public endpoint throttling. */
	private static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '';
		$ip = apply_filters( 'lt_qr_client_ip', $ip );
		return is_string( $ip ) && $ip !== '' ? $ip : 'unknown';
	}

	/**
	 * Fixed-window per-IP limiter for public QR endpoints.
	 *
	 * @return WP_Error|null Error once the bucket is exhausted.
	 */
	private static function rate_hit( string $bucket, int $limit, int $window ): ?WP_Error {
		$key  = self::RATE_KEY . $bucket . '_' . hash( 'sha256', self::client_ip() );
		$now  = time();
		$data = get_transient( $key );
		if ( ! is_array( $data ) || (int) ( $data['reset'] ?? 0 ) <= $now ) {
			$data = [
				'count' => 0,
				'reset' => $now + $window,
			];
		}
		if ( (int) ( $data['count'] ?? 0 ) >= $limit ) {
			return new WP_Error(
				'qr_rate_limited',
				'请求过于频繁，请稍后再试。',
				[ 'status' => 429, 'retry_after' => max( 1, (int) $data['reset'] - $now ) ]
			);
		}
		$data['count'] = (int) ( $data['count'] ?? 0 ) + 1;
		set_transient( $key, $data, max( 1, (int) $data['reset'] - $now ) );
		return null;
	}
}
