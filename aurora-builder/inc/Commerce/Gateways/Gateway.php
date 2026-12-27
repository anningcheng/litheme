<?php
/**
 * Payment gateway contract + shared low-level helpers for the bundled gateways.
 *
 * @package Litheme\Commerce
 */

namespace Litheme\Commerce\Gateways;

use Litheme\Core\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * A payment gateway adapter. Every monetary value in this contract is an
 * integer amount in CNY cents unless explicitly documented otherwise.
 */
interface Gateway {
	/** Gateway id used in URLs, order rows and settings: wallet|wechat|alipay|hupijiao_wechat|hupijiao_alipay|epay|paypal. */
	public function id(): string;

	/** Human readable name shown at checkout. */
	public function label(): string;

	/** Short description shown at checkout. */
	public function description(): string;

	/** Whether the gateway is switched on and its configuration is complete. */
	public function enabled(): bool;

	/**
	 * Start (or prepare) a payment for an order.
	 *
	 * @param array  $order      Order row (amounts already integers in cents).
	 * @param string $return_url Browser return URL.
	 * @param string $notify_url Server-to-server callback URL.
	 * @return array|WP_Error ['type'=>'redirect','url'=>absolute-url] or ['type'=>'qr','qr'=>string,'hint'=>string].
	 */
	public function create( array $order, string $return_url, string $notify_url ): array|WP_Error;

	/**
	 * Verify an asynchronous POST callback. Must never trust unsigned input.
	 *
	 * @return array|WP_Error ['order_no'=>string,'amount'=>int,'txn_id'=>string,'meta'=>array].
	 */
	public function verify_notify(): array|WP_Error;

	/**
	 * Verify a synchronous browser return and/or actively confirm the payment.
	 *
	 * @param array $query Query parameters (slashed or unslashed).
	 * @return array|WP_Error Same shape as verify_notify(); WP_Error('pending', ...) when not yet confirmed.
	 */
	public function verify_return( array $query ): array|WP_Error;

	/** Print the gateway's acknowledgement body (must not exit). */
	public function notify_reply( bool $ok ): void;
}

/**
 * Internal helpers shared by every bundled gateway.
 *
 * Deliberately declared in this file: each gateway implements Gateway, so PHP
 * always loads this file (and therefore this class) before any gateway class
 * is compiled; no additional autoload file is needed.
 */
final class GatewaySupport {
	/** Read a string setting with a safe fallback. Never exposes values. */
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

	/** Read a boolean toggle setting ('1' means enabled). */
	public static function flag( string $key, string $default = '0' ): bool {
		return '1' === self::setting( $key, $default );
	}

	/** Whether a URL is an absolute http(s) URL. */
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
	 * Decorate a browser return URL so PaymentRouter intercepts the return
	 * (adds lt_payment=return & gateway=<id> while keeping lt_order/key).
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

	/** Trim text to a maximum number of UTF-8 characters. */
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

	/** Make an untrusted third-party message safe and short for logs / notices. */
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
	 * Build candidate PEM documents from a value typed/pasted in settings.
	 * Accepts real multi-line PEM, PEM with literal "\n" escapes, quoted PEM,
	 * and bare base64 bodies (the usual single-line key formats of Alipay et al).
	 *
	 * @param string   $raw    Raw setting value.
	 * @param string[] $labels Candidate PEM labels in order of preference.
	 * @return string[]
	 */
	public static function pem_candidates( string $raw, array $labels ): array {
		$raw = trim( $raw );
		$raw = preg_replace( '/^\xEF\xBB\xBF/', '', $raw ) ?? $raw;
		$len = strlen( $raw );
		if ( $len >= 2 && ( ( '"' === $raw[0] && '"' === $raw[ $len - 1 ] ) || ( "'" === $raw[0] && "'" === $raw[ $len - 1 ] ) ) ) {
			$raw = trim( substr( $raw, 1, -1 ) );
		}
		// Literal escape sequences produced by single-line .env / JSON style pasting.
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

	/** Load an RSA private key (PKCS#8 or PKCS#1), or false on invalid input. */
	public static function load_private_key( string $raw ): \OpenSSLAsymmetricKey|false {
		foreach ( self::pem_candidates( $raw, [ 'PRIVATE KEY', 'RSA PRIVATE KEY' ] ) as $pem ) {
			try {
				$key = @openssl_pkey_get_private( $pem ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid pasted keys must not emit warnings.
			} catch ( \Throwable $e ) {
				$key = false;
			}
			if ( false !== $key && $key instanceof \OpenSSLAsymmetricKey ) {
				return $key;
			}
		}
		return false;
	}

	/** Load an RSA public key (SPKI or PKCS#1), or false on invalid input. */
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
	 * Load the public key from an X.509 certificate (also tolerates a bare
	 * public key being pasted where a certificate is expected).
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

	/** Verify an RSA-SHA256 (PKCS#1 v1.5) base64 signature. */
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
	 * Perform an HTTP request against a payment gateway with sane defaults.
	 * Never leaks URLs/credentials through error messages.
	 *
	 * @param string $method GET or POST.
	 * @param string $url    Absolute URL.
	 * @param array  $args   wp_remote_* arguments (headers/body/...).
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
