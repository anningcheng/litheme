<?php
/**
 * 微信支付 v3 Native 支付网关。
 *
 * - create()：向 POST /v3/pay/transactions/native 发起请求，使用商户私钥
 *   进行 RSA-SHA256（SHA256withRSA）请求签名（serial_no = 商户证书序列号），
 *   返回用于生成二维码的 code_url。
 * - notify：使用配置的微信支付平台证书校验 `Wechatpay-Signature`
 *   （签名串为 "timestamp\nnonce\nbody\n"），再用 32 字节的 APIv3 密钥
 *   对 `resource` 进行 AES-256-GCM 解密。
 * - verify_return()：Native 支付没有浏览器同步回跳；传入 `out_trade_no` 时，
 *   会查询 GET /v3/pay/transactions/out-trade-no/{no}。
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
	 * @param array<string,string> $cfg 配置。
	 * @return string[] 缺失配置项的名称列表。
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
	 * 构建微信支付 v3 API 请求的 Authorization 请求头。
	 *
	 * @param string               $method   HTTP 方法。
	 * @param string               $url_path 含查询字符串的路径，例如 /v3/pay/transactions/native。
	 * @param string               $body     原始请求体（GET 请求为空字符串 ''）。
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
		$body = file_get_contents( 'php://input' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- 原始 JSON 回调正文。
		return $this->verify_payload( is_string( $body ) ? $body : '', $this->request_headers() );
	}

	/**
	 * 校验原始回调载荷与请求头。设为 public 以便在没有真实 HTTP 请求的情况下
	 * 进行单元测试。
	 *
	 * @param string                $body    原始 JSON 请求体。
	 * @param array<string,string>  $headers 请求头映射（键不区分大小写）。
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

	/** 仅在验证原始通知签名后才解密 `resource` 资源数据。 */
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
	 * 通过查询微信支付确认订单支付结果（用于浏览器回跳携带
	 * out_trade_no 的场景；Native 支付通常依赖异步通知 + 状态轮询）。
	 *
	 * @param array $query 查询参数。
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
	 * 校验金额与币种，并构建统一的结果数组。
	 *
	 * @param array  $txn        解密后的事务数据或订单查询响应。
	 * @param string $source     notify|query。
	 * @param string $event_type 回调事件类型。
	 * @param string $event_id   回调事件 ID。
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
	 * @param array  $txn        事务数据。
	 * @param string $source     notify|query。
	 * @param string $event_type 事件类型。
	 * @param string $event_id   事件 ID。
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
	 * 收集来自 getallheaders() 和/或 $_SERVER 的回调请求头。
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
	 * 从微信错误响应载荷中提取安全且简短的消息。
	 *
	 * @param array  $json    解码后的响应。
	 * @param string $default 回退文本。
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
