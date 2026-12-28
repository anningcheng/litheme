<?php
/**
 * 支付网关契约，以及供内置支付网关共用的底层辅助函数。
 *
 * @package Litheme\Commerce
 */

namespace Litheme\Commerce\Gateways;

use Litheme\Core\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * 支付网关适配器。除非另有明确说明，本契约中的所有金额
 * 均为以人民币分表示的整数。
 */
interface Gateway {
	/** 用于 URL、订单行和设置中的支付网关 ID：wallet|wechat|alipay|hupijiao_wechat|hupijiao_alipay|epay|paypal。 */
	public function id(): string;

	/** 在收银台展示的易读名称。 */
	public function label(): string;

	/** 在收银台展示的简短描述。 */
	public function description(): string;

	/** 支付网关是否已开启且配置完整。 */
	public function enabled(): bool;

	/**
	 * 为订单发起（或准备）支付。
	 *
	 * @param array  $order      订单行数据（金额已为以分计的整数）。
	 * @param string $return_url 浏览器回跳 URL。
	 * @param string $notify_url 服务端到服务端的异步通知 URL。
	 * @return array|WP_Error ['type'=>'redirect','url'=>absolute-url] 或 ['type'=>'qr','qr'=>string,'hint'=>string]。
	 */
	public function create( array $order, string $return_url, string $notify_url ): array|WP_Error;

	/**
	 * 校验异步 POST 回调。绝不能信任未签名的输入。
	 *
	 * @return array|WP_Error ['order_no'=>string,'amount'=>int,'txn_id'=>string,'meta'=>array]。
	 */
	public function verify_notify(): array|WP_Error;

	/**
	 * 校验浏览器同步回跳，和/或主动确认支付结果。
	 *
	 * @param array $query 查询参数（可带反斜杠转义，也可不带）。
	 * @return array|WP_Error 结构同 verify_notify()；尚未确认时返回 WP_Error('pending', ...)。
	 */
	public function verify_return( array $query ): array|WP_Error;

	/** 输出支付网关的确认应答正文（不得退出）。 */
	public function notify_reply( bool $ok ): void;
}

/**
 * 供所有内置支付网关共用的内部辅助方法。
 *
 * 特意声明在本文件中：每个支付网关都实现 Gateway，因此 PHP
 * 在编译任何网关类之前总会加载本文件（因而也会加载本类）；
 * 无需额外的自动加载文件。
 */
final class GatewaySupport {
	/** 读取字符串设置，失败时安全回退到默认值。绝不对外暴露设置值。 */
	public static function setting( string $key, string $default = '' ): string {
		try {
			$value = Settings::get( $key, $default );
		} catch ( \Throwable $e ) {
			return $default;
		}
		if ( null === $value || is_array( $value ) || is_object( $value ) ) {
			return $default;
		}
		if ( is_bool( $value ) ) {
			$value = $value ? '1' : '';
		}
		$value = trim( (string) $value );
		return '' === $value ? $default : $value;
	}

	/** 读取布尔开关设置（'1' 表示已启用）。 */
	public static function flag( string $key, string $default = '0' ): bool {
		return '1' === self::setting( $key, $default );
	}

	/** 判断 URL 是否为绝对的 http(s) URL。 */
	public static function is_http_url( string $url ): bool {
		if ( '' === $url ) {
			return false;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}
		return in_array( strtolower( (string) $parts['scheme'] ), [ 'http', 'https' ], true );
	}

	/**
	 * 为浏览器回跳 URL 添加路由参数，使 PaymentRouter 能拦截回跳
	 * （添加 lt_payment=return 和 gateway=<id>，同时保留 lt_order/key）。
	 */
	public static function with_return_route( string $gateway_id, string $return_url ): string {
		return add_query_arg(
			[
				'lt_payment' => 'return',
				'gateway'    => $gateway_id,
			],
			$return_url
		);
	}

	/** 将文本截断到最大 UTF-8 字符数。 */
	public static function truncate( string $text, int $limit ): string {
		$text = trim( (string) ( preg_replace( '/\s+/u', ' ', $text ) ?? $text ) );
		if ( $limit <= 0 || '' === $text ) {
			return '';
		}
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			return mb_strlen( $text, 'UTF-8' ) > $limit ? mb_substr( $text, 0, $limit, 'UTF-8' ) : $text;
		}
		return strlen( $text ) > $limit ? substr( $text, 0, $limit ) : $text;
	}

	/** 将不可信的第三方消息清理为安全且简短的内容，用于日志或通知。 */
	public static function snippet( string $text, int $limit = 160 ): string {
		if ( function_exists( 'wp_strip_all_tags' ) ) {
			$text = wp_strip_all_tags( $text );
		} else {
			$text = strip_tags( $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
		}
		$text = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $text ) ?? $text;
		return self::truncate( $text, $limit );
	}

	/**
	 * 根据设置中键入或粘贴的值构建候选 PEM 文档。
	 * 接受真实的多行 PEM、包含字面 "\n" 转义的 PEM、带引号的 PEM，
	 * 以及裸 base64 正文（支付宝等平台常见的单行密钥格式）。
	 *
	 * @param string   $raw    原始设置值。
	 * @param string[] $labels 候选 PEM 标签，按优先级排序。
	 * @return string[]
	 */
	public static function pem_candidates( string $raw, array $labels ): array {
		$raw = trim( $raw );
		$raw = preg_replace( '/^\xEF\xBB\xBF/', '', $raw ) ?? $raw;
		$len = strlen( $raw );
		if ( $len >= 2 && ( ( '"' === $raw[0] && '"' === $raw[ $len - 1 ] ) || ( "'" === $raw[0] && "'" === $raw[ $len - 1 ] ) ) ) {
			$raw = trim( substr( $raw, 1, -1 ) );
		}
		// 单行 .env / JSON 风格粘贴所产生的字面转义序列。
		$raw = str_replace( [ '\\r\\n', '\\n', '\\r' ], "\n", $raw );
		$raw = str_replace( [ "\r\n", "\r" ], "\n", trim( $raw ) );
		if ( '' === $raw ) {
			return [];
		}
		if ( str_contains( $raw, '-----BEGIN' ) ) {
			return [ $raw ];
		}
		$body = preg_replace( '/\s+/', '', $raw );
		if ( '' === $body || ! preg_match( '/^[A-Za-z0-9+\/=]+$/', $body ) ) {
			return [];
		}
		$candidates = [];
		foreach ( $labels as $label ) {
			$candidates[] = '-----BEGIN ' . $label . "-----\n" . chunk_split( $body, 64, "\n" ) . '-----END ' . $label . '-----';
		}
		return $candidates;
	}

	/** 加载 RSA 私钥（PKCS#8 或 PKCS#1），输入无效时返回 false。 */
	public static function load_private_key( string $raw ): \OpenSSLAsymmetricKey|false {
		foreach ( self::pem_candidates( $raw, [ 'PRIVATE KEY', 'RSA PRIVATE KEY' ] ) as $pem ) {
			try {
				$key = @openssl_pkey_get_private( $pem ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- 粘贴的密钥无效时不得产生警告。
			} catch ( \Throwable $e ) {
				$key = false;
			}
			if ( false !== $key && $key instanceof \OpenSSLAsymmetricKey ) {
				return $key;
			}
		}
		return false;
	}

	/** 加载 RSA 公钥（SPKI 或 PKCS#1），输入无效时返回 false。 */
	public static function load_public_key( string $raw ): \OpenSSLAsymmetricKey|false {
		foreach ( self::pem_candidates( $raw, [ 'PUBLIC KEY', 'RSA PUBLIC KEY' ] ) as $pem ) {
			try {
				$key = @openssl_pkey_get_public( $pem ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			} catch ( \Throwable $e ) {
				$key = false;
			}
			if ( false !== $key && $key instanceof \OpenSSLAsymmetricKey ) {
				return $key;
			}
		}
		return false;
	}

	/**
	 * 从 X.509 证书加载公钥（也兼容在需要证书的位置
	 * 粘贴裸公钥的情况）。
	 */
	public static function load_certificate_public_key( string $raw ): \OpenSSLAsymmetricKey|false {
		foreach ( self::pem_candidates( $raw, [ 'CERTIFICATE' ] ) as $pem ) {
			try {
				$cert = @openssl_x509_read( $pem ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( false !== $cert ) {
					$key = @openssl_pkey_get_public( $cert ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					if ( false !== $key && $key instanceof \OpenSSLAsymmetricKey ) {
						return $key;
					}
					continue;
				}
				$key = @openssl_pkey_get_public( $pem ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( false !== $key && $key instanceof \OpenSSLAsymmetricKey ) {
					return $key;
				}
			} catch ( \Throwable $e ) {
				continue;
			}
		}
		return false;
	}

	/** 校验 RSA-SHA256（PKCS#1 v1.5）的 base64 签名。 */
	public static function verify_rsa( string $message, string $signature_b64, \OpenSSLAsymmetricKey $public_key ): bool {
		$signature = base64_decode( $signature_b64, true );
		if ( false === $signature || '' === $signature ) {
			return false;
		}
		try {
			return 1 === @openssl_verify( $message, $signature, $public_key, OPENSSL_ALGO_SHA256 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * 使用合理的默认参数向支付网关发起 HTTP 请求。
	 * 绝不在错误消息中泄露 URL 或凭据。
	 *
	 * @param string $method GET 或 POST。
	 * @param string $url    绝对 URL。
	 * @param array  $args   wp_remote_* 参数（headers/body/...）。
	 * @return array{status:int,body:string,json:mixed}|WP_Error
	 */
	public static function http( string $method, string $url, array $args = [] ): array|WP_Error {
		$method = strtoupper( $method );
		if ( ! in_array( $method, [ 'GET', 'POST' ], true ) ) {
			return new WP_Error( 'gateway_http_method', '不支持的支付网关请求方式。' );
		}
		$args = array_merge(
			[
				'timeout'     => 15,
				'redirection' => 0,
				'sslverify'   => true,
				'user-agent'  => 'Litheme-Commerce/1.0',
			],
			$args
		);
		if ( 'GET' === $method ) {
			unset( $args['body'] );
			$response = wp_remote_get( $url, $args );
		} else {
			$response = wp_remote_post( $url, $args );
		}
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'gateway_unreachable', '支付网关暂时无法连接，请稍后重试。' );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = (string) wp_remote_retrieve_body( $response );
		$json   = null;
		if ( '' !== $body ) {
			$decoded = json_decode( $body, true );
			if ( JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ) {
				$json = $decoded;
			}
		}
		return [
			'status' => $status,
			'body'   => $body,
			'json'   => $json,
		];
	}
}
