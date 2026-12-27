<?php
/**
 * WeChat Pay v3 Native gateway.
 *
 * - Create: POST /v3/pay/transactions/native, RSA-SHA256 (SHA256withRSA)
 *   request signature using the merchant private key (serial_no = merchant
 *   certificate serial), returns code_url for QR rendering.
 * - Notify: verify `Wechatpay-Signature` over "timestamp\nnonce\nbody\n" with
 *   the configured WeChat Pay platform certificate, then AES-256-GCM decrypt
 *   `resource` with the 32-byte APIv3 key.
 * - verify_return(): Native has no browser return; when called with an
 *   `out_trade_no` it queries GET /v3/pay/transactions/out-trade-no/{no}.
 *
 * @package Litheme\Commerce
 */

namespace Litheme\Commerce\Gateways;

use Litheme\Commerce\Money;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class WechatPayGateway implements Gateway {
	public const API_BASE    = 'https://api.mch.weixin.qq.com';
	private const NATIVE_PATH = '/v3/pay/transactions/native';
	private const TIMESTAMP_TOLERANCE = 300;

	public function id(): string {
		return 'wechat';
	}

	public function label(): string {
		return '微信支付';
	}

	public function description(): string {
		return '使用微信扫一扫完成支付，实时到账。';
	}

	public function enabled(): bool {
		return GatewaySupport::flag( 'pay_wechat' ) && [] === $this->missing_config( $this->config() );
	}

	/**
	 * @return array<string,string>
	 */
	private function config(): array {
		return [
			'appid'           => GatewaySupport::setting( 'wechatpay_appid' ),
			'mchid'           => GatewaySupport::setting( 'wechatpay_mchid' ),
			'serial'          => GatewaySupport::setting( 'wechatpay_serial' ),
			'private_key'     => GatewaySupport::setting( 'wechatpay_private_key' ),
			'v3_key'          => GatewaySupport::setting( 'wechatpay_v3_key' ),
			'platform_serial' => GatewaySupport::setting( 'wechatpay_platform_serial' ),
			'platform_cert'   => GatewaySupport::setting( 'wechatpay_platform_cert' ),
		];
	}

	/**
	 * @param array<string,string> $cfg Configuration.
	 * @return string[] Labels of missing settings.
	 */
	private function missing_config( array $cfg ): array {
		$labels  = [
			'appid'           => 'AppID',
			'mchid'           => '商户号',
			'serial'          => '商户证书序列号',
			'private_key'     => '商户私钥',
			'v3_key'          => 'APIv3 密钥',
			'platform_serial' => '平台证书序列号',
			'platform_cert'   => '平台证书',
		];
		$missing = [];
		foreach ( $labels as $key => $label ) {
			if ( '' === $cfg[ $key ] ) {
				$missing[] = $label;
			}
		}
		return $missing;
	}

	/**
	 * Build the Authorization header for a WeChat Pay v3 API request.
	 *
	 * @param string               $method   HTTP method.
	 * @param string               $url_path Path including query string, e.g. /v3/pay/transactions/native.
	 * @param string               $body     Raw request body ('' for GET).
	 * @return string|WP_Error
	 */
	public function authorization( string $method, string $url_path, string $body ): string|WP_Error {
		$cfg = $this->config();
		$key = GatewaySupport::load_private_key( $cfg['private_key'] );
		if ( false === $key ) {
			return new WP_Error( 'wechatpay_config', '微信支付商户私钥格式无效，请检查是否粘贴了完整的 RSA 私钥。' );
		}
		$timestamp = (string) time();
		$nonce     = bin2hex( random_bytes( 16 ) );
		$message   = strtoupper( $method ) . "\n" . $url_path . "\n" . $timestamp . "\n" . $nonce . "\n" . $body . "\n";
		$signature = '';
		try {
			$ok = @openssl_sign( $message, $signature, $key, OPENSSL_ALGO_SHA256 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		} catch ( \Throwable $e ) {
			$ok = false;
		}
		if ( ! $ok || '' === $signature ) {
			return new WP_Error( 'wechatpay_sign', '微信支付请求签名失败，请检查商户私钥。' );
		}
		return sprintf(
			'WECHATPAY2-SHA256-RSA2048 mchid="%s",nonce_str="%s",signature="%s",timestamp="%s",serial_no="%s"',
			$cfg['mchid'],
			$nonce,
			base64_encode( $signature ),
			$timestamp,
			$cfg['serial']
		);
	}

	public function create( array $order, string $return_url, string $notify_url ): array|WP_Error {
		$cfg = $this->config();
		if ( ! $this->enabled() ) {
			$missing = $this->missing_config( $cfg );
			return new WP_Error(
				'wechatpay_config',
				$missing ? '微信支付配置不完整：缺少' . implode( '、', $missing ) . '。' : '微信支付未启用。'
			);
		}
		$order_no = isset( $order['order_no'] ) ? (string) $order['order_no'] : '';
		$total    = isset( $order['payable_amount'] ) ? (int) $order['payable_amount'] : 0;
		if ( '' === $order_no || ! preg_match( '/^[A-Za-z0-9_\-*]{6,32}$/', $order_no ) ) {
			return new WP_Error( 'invalid_order', '订单号不符合微信支付要求，无法发起支付。' );
		}
		if ( $total <= 0 ) {
			return new WP_Error( 'invalid_amount', '订单金额无效，无法发起微信支付。' );
		}
		if ( 32 !== strlen( $cfg['v3_key'] ) ) {
			return new WP_Error( 'wechatpay_config', '微信支付 APIv3 密钥长度必须为 32 字节，请检查配置。' );
		}
		$description = GatewaySupport::truncate( (string) ( $order['title'] ?? '订单' ), 40 );
		if ( '' === $description ) {
			$description = '订单';
		}
		$payload = [
			'appid'        => $cfg['appid'],
			'mchid'        => $cfg['mchid'],
			'description'  => $description,
			'out_trade_no' => $order_no,
			'notify_url'   => $notify_url,
			'amount'       => [
				'total'    => $total,
				'currency' => 'CNY',
			],
		];
		$body = wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $body ) ) {
			return new WP_Error( 'wechatpay_error', '微信支付下单请求构造失败。' );
		}
		$auth = $this->authorization( 'POST', self::NATIVE_PATH, $body );
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}
		$res = GatewaySupport::http(
			'POST',
			self::API_BASE . self::NATIVE_PATH,
			[
				'headers' => [
					'Authorization' => $auth,
					'Accept'        => 'application/json',
					'Content-Type'  => 'application/json',
					'User-Agent'    => 'Litheme-Commerce/1.0',
				],
				'body'    => $body,
			]
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'wechatpay_error', '微信支付下单失败：无法连接微信支付服务器，请稍后重试。' );
		}
		$json = is_array( $res['json'] ) ? $res['json'] : [];
		if ( $res['status'] < 200 || $res['status'] >= 300 || empty( $json['code_url'] ) || ! is_string( $json['code_url'] ) ) {
			$detail = self::remote_message( $json, '请稍后重试。' );
			return new WP_Error( 'wechatpay_error', '微信支付下单失败：' . $detail );
		}
		return [
			'type' => 'qr',
			'qr'   => (string) $json['code_url'],
			'hint' => '请使用微信扫一扫完成支付',
		];
	}

	public function verify_notify(): array|WP_Error {
		$body = file_get_contents( 'php://input' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Raw JSON callback body.
		return $this->verify_payload( is_string( $body ) ? $body : '', $this->request_headers() );
	}

	/**
	 * Verify a raw callback payload + headers. Public so it can be unit-tested
	 * without a real HTTP request.
	 *
	 * @param string                $body    Raw JSON body.
	 * @param array<string,string>  $headers Header map (case-insensitive keys accepted).
	 * @return bool|WP_Error
	 */
	public function verify_signature( string $body, array $headers ): bool|WP_Error {
		$cfg = $this->config();
		if ( [] !== $this->missing_config( $cfg ) ) {
			return new WP_Error( 'wechatpay_config', '微信支付配置不完整，无法验证回调。' );
		}
		if ( '' === $body ) {
			return new WP_Error( 'wechatpay_invalid', '微信支付回调内容为空。' );
		}
		$h = [];
		foreach ( $headers as $key => $value ) {
			if ( is_string( $key ) && is_scalar( $value ) ) {
				$h[ strtolower( $key ) ] = trim( (string) $value );
			}
		}
		$timestamp = $h['wechatpay-timestamp'] ?? '';
		$nonce     = $h['wechatpay-nonce'] ?? '';
		$signature = $h['wechatpay-signature'] ?? '';
		$serial    = $h['wechatpay-serial'] ?? '';
		if ( '' === $timestamp || '' === $nonce || '' === $signature || '' === $serial ) {
			return new WP_Error( 'wechatpay_signature_missing', '缺少微信支付签名信息。' );
		}
		if ( ! ctype_digit( $timestamp ) ) {
			return new WP_Error( 'wechatpay_signature_invalid', '微信支付回调时间戳无效。' );
		}
		if ( abs( time() - (int) $timestamp ) > self::TIMESTAMP_TOLERANCE ) {
			return new WP_Error( 'wechatpay_timestamp_expired', '微信支付回调已过期，请检查服务器时间。' );
		}
		if ( ! hash_equals( strtolower( $cfg['platform_serial'] ), strtolower( $serial ) ) ) {
			return new WP_Error( 'wechatpay_platform_serial', '微信支付平台证书序列号不匹配。' );
		}
		$public_key = GatewaySupport::load_certificate_public_key( $cfg['platform_cert'] );
		if ( false === $public_key ) {
			return new WP_Error( 'wechatpay_config', '微信支付平台证书格式无效，请检查配置。' );
		}
		$message = $timestamp . "\n" . $nonce . "\n" . $body . "\n";
		if ( ! GatewaySupport::verify_rsa( $message, $signature, $public_key ) ) {
			return new WP_Error( 'wechatpay_signature_invalid', '微信支付回调签名验证失败。' );
		}
		return true;
	}

	public function verify_payload( string $body, array $headers ): array|WP_Error {
		$verified = $this->verify_signature( $body, $headers );
		if ( is_wp_error( $verified ) ) {
			return $verified;
		}
		$cfg  = $this->config();
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'wechatpay_invalid', '微信支付回调数据格式错误。' );
		}
		$event_type = isset( $data['event_type'] ) && is_string( $data['event_type'] ) ? $data['event_type'] : '';
		if ( '' !== $event_type && 'TRANSACTION.SUCCESS' !== $event_type ) {
			return new WP_Error( 'wechatpay_event', '微信支付回调不是支付成功事件。' );
		}
		$txn = $this->decrypt_resource( $data );
		if ( is_wp_error( $txn ) ) {
			return $txn;
		}
		$out_trade_no   = isset( $txn['out_trade_no'] ) ? trim( (string) $txn['out_trade_no'] ) : '';
		$transaction_id = isset( $txn['transaction_id'] ) ? trim( (string) $txn['transaction_id'] ) : '';
		$trade_state    = isset( $txn['trade_state'] ) ? (string) $txn['trade_state'] : '';
		if ( '' === $out_trade_no || '' === $transaction_id ) {
			return new WP_Error( 'wechatpay_invalid', '微信支付回调缺少订单信息。' );
		}
		if ( (string) ( $txn['appid'] ?? '' ) !== $cfg['appid'] || (string) ( $txn['mchid'] ?? '' ) !== $cfg['mchid'] ) {
			return new WP_Error( 'wechatpay_mismatch', '微信支付回调商户信息不匹配。' );
		}
		if ( 'SUCCESS' !== $trade_state ) {
			return new WP_Error( 'wechatpay_not_paid', '微信支付交易尚未成功。' );
		}
		$amount   = $this->extract_amount( $txn );
		if ( is_wp_error( $amount ) ) {
			return $amount;
		}
		return $this->format_result( $txn, 'notify', (string) ( $data['event_type'] ?? '' ), (string) ( $data['id'] ?? '' ) );
	}

	/** Decrypt the resource only after verifying the raw notification signature. */
	public function decrypt_resource( array $data ): array|WP_Error {
		$cfg = $this->config();
		$resource = isset( $data['resource'] ) && is_array( $data['resource'] ) ? $data['resource'] : null;
		if ( ! is_array( $resource ) ) {
			return new WP_Error( 'wechatpay_invalid', '微信支付回调缺少加密数据。' );
		}
		if ( 'AEAD_AES_256_GCM' !== (string) ( $resource['algorithm'] ?? '' ) ) {
			return new WP_Error( 'wechatpay_invalid', '不支持的微信支付回调加密算法。' );
		}
		$ciphertext = base64_decode( (string) ( $resource['ciphertext'] ?? '' ), true );
		$rnonce     = (string) ( $resource['nonce'] ?? '' );
		$aad        = isset( $resource['associated_data'] ) ? (string) $resource['associated_data'] : '';
		if ( false === $ciphertext || strlen( $ciphertext ) <= 16 || '' === $rnonce ) {
			return new WP_Error( 'wechatpay_invalid', '微信支付回调加密数据无效。' );
		}
		if ( 32 !== strlen( $cfg['v3_key'] ) ) {
			return new WP_Error( 'wechatpay_config', '微信支付 APIv3 密钥长度必须为 32 字节，请检查配置。' );
		}
		$tag   = substr( $ciphertext, -16 );
		$enc   = substr( $ciphertext, 0, -16 );
		$plain = @openssl_decrypt( $enc, 'aes-256-gcm', $cfg['v3_key'], OPENSSL_RAW_DATA, $rnonce, $tag, $aad ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $plain ) {
			return new WP_Error( 'wechatpay_decrypt', '微信支付回调数据解密失败。' );
		}
		$txn = json_decode( $plain, true );
		if ( ! is_array( $txn ) ) {
			return new WP_Error( 'wechatpay_invalid', '微信支付回调解密数据格式错误。' );
		}
		return $txn;
	}

	/**
	 * Confirm a payment by querying WeChat (used when a browser return carries
	 * out_trade_no; Native payments normally rely on notify + status polling).
	 *
	 * @param array $query Query parameters.
	 * @return array|WP_Error
	 */
	public function verify_return( array $query ): array|WP_Error {
		$query = function_exists( 'wp_unslash' ) ? wp_unslash( $query ) : $query;
		$order_no = isset( $query['out_trade_no'] ) && is_string( $query['out_trade_no'] ) ? trim( $query['out_trade_no'] ) : '';
		if ( '' === $order_no || ! preg_match( '/^[A-Za-z0-9_\-*]{1,32}$/', $order_no ) ) {
			return new WP_Error( 'pending', '正在确认支付结果，请稍候刷新。' );
		}
		$cfg = $this->config();
		if ( [] !== $this->missing_config( $cfg ) ) {
			return new WP_Error( 'wechatpay_config', '微信支付配置不完整，无法查询订单。' );
		}
		$path = '/v3/pay/transactions/out-trade-no/' . rawurlencode( $order_no ) . '?mchid=' . rawurlencode( $cfg['mchid'] );
		$auth = $this->authorization( 'GET', $path, '' );
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}
		$res = GatewaySupport::http(
			'GET',
			self::API_BASE . $path,
			[
				'headers' => [
					'Authorization' => $auth,
					'Accept'        => 'application/json',
					'User-Agent'    => 'Litheme-Commerce/1.0',
				],
			]
		);
		if ( is_wp_error( $res ) || 200 !== (int) $res['status'] || ! is_array( $res['json'] ) ) {
			return new WP_Error( 'pending', '正在确认支付结果，请稍候刷新。' );
		}
		$txn = $res['json'];
		if ( (string) ( $txn['appid'] ?? '' ) !== $cfg['appid'] || (string) ( $txn['mchid'] ?? '' ) !== $cfg['mchid'] ) {
			return new WP_Error( 'wechatpay_mismatch', '微信支付订单商户信息不匹配。' );
		}
		if ( (string) ( $txn['out_trade_no'] ?? '' ) !== $order_no ) {
			return new WP_Error( 'wechatpay_mismatch', '微信支付订单号校验失败。' );
		}
		if ( 'SUCCESS' !== (string) ( $txn['trade_state'] ?? '' ) ) {
			return new WP_Error( 'pending', '支付尚未完成，请稍候刷新。' );
		}
		$amount = $this->extract_amount( $txn );
		if ( is_wp_error( $amount ) ) {
			return $amount;
		}
		return $this->format_result( $txn, 'query', '', '' );
	}

	/**
	 * Validate amount/currency and build the unified result array.
	 *
	 * @param array  $txn        Decrypted transaction or order-query response.
	 * @param string $source     notify|query.
	 * @param string $event_type Callback event type.
	 * @param string $event_id   Callback event id.
	 * @return array|WP_Error
	 */
	private function extract_amount( array $txn ): bool|WP_Error {
		$total    = $txn['amount']['total'] ?? null;
		$currency = isset( $txn['amount']['currency'] ) ? (string) $txn['amount']['currency'] : 'CNY';
		if ( ! ( is_int( $total ) || ( is_string( $total ) && ctype_digit( $total ) ) ) ) {
			return new WP_Error( 'wechatpay_invalid', '微信支付回调金额无效。' );
		}
		if ( (int) $total < 0 ) {
			return new WP_Error( 'wechatpay_invalid', '微信支付回调金额无效。' );
		}
		if ( '' !== $currency && 'CNY' !== $currency ) {
			return new WP_Error( 'wechatpay_mismatch', '微信支付回调币种不匹配。' );
		}
		return true;
	}

	/**
	 * @param array  $txn        Transaction data.
	 * @param string $source     notify|query.
	 * @param string $event_type Event type.
	 * @param string $event_id   Event id.
	 * @return array
	 */
	private function format_result( array $txn, string $source, string $event_type, string $event_id ): array {
		return [
			'order_no' => trim( (string) $txn['out_trade_no'] ),
			'amount'   => (int) $txn['amount']['total'],
			'txn_id'   => trim( (string) $txn['transaction_id'] ),
			'meta'     => [
				'channel'       => 'wechat',
				'source'        => $source,
				'event_type'    => $event_type,
				'event_id'      => $event_id,
				'trade_state'   => 'SUCCESS',
				'success_time'  => isset( $txn['success_time'] ) ? (string) $txn['success_time'] : '',
				'payer_openid'  => isset( $txn['payer']['openid'] ) ? (string) $txn['payer']['openid'] : '',
				'currency'      => 'CNY',
				'wx_trade_type' => isset( $txn['trade_type'] ) ? (string) $txn['trade_type'] : '',
			],
		];
	}

	/**
	 * Collect callback headers from getallheaders() and/or $_SERVER.
	 *
	 * @return array<string,string>
	 */
	private function request_headers(): array {
		$headers = [];
		if ( function_exists( 'getallheaders' ) ) {
			$raw = getallheaders();
			if ( is_array( $raw ) ) {
				foreach ( $raw as $key => $value ) {
					if ( is_string( $key ) && is_scalar( $value ) ) {
						$headers[ strtolower( $key ) ] = (string) $value;
					}
				}
			}
		}
		foreach ( $_SERVER as $key => $value ) {
			if ( ! is_string( $key ) || ! str_starts_with( $key, 'HTTP_' ) || ! is_scalar( $value ) ) {
				continue;
			}
			$name = strtolower( str_replace( '_', '-', substr( $key, 5 ) ) );
			if ( ! isset( $headers[ $name ] ) ) {
				$headers[ $name ] = (string) $value;
			}
		}
		return $headers;
	}

	/**
	 * Extract a safe, short message from a WeChat error payload.
	 *
	 * @param array  $json    Decoded response.
	 * @param string $default Fallback text.
	 * @return string
	 */
	private static function remote_message( array $json, string $default ): string {
		$code    = isset( $json['code'] ) && is_scalar( $json['code'] ) ? (string) $json['code'] : '';
		$message = isset( $json['message'] ) && is_scalar( $json['message'] ) ? GatewaySupport::snippet( (string) $json['message'], 120 ) : '';
		if ( '' === $message ) {
			return $default;
		}
		return '' !== $code ? $code . ' ' . $message : $message;
	}

	public function notify_reply( bool $ok ): void {
		if ( ! headers_sent() ) {
			if ( function_exists( 'status_header' ) ) {
				status_header( $ok ? 200 : 500 );
			} else {
				http_response_code( $ok ? 200 : 500 );
			}
			header( 'Content-Type: application/json; charset=utf-8' );
		}
		echo wp_json_encode(
			$ok
				? [
					'code'    => 'SUCCESS',
					'message' => '成功',
				]
				: [
					'code'    => 'FAIL',
					'message' => '失败',
				],
			JSON_UNESCAPED_UNICODE
		);
	}
}
