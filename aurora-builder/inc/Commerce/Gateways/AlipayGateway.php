<?php
/**
 * Alipay computer website payment (alipay.trade.page.pay) via RSA2.
 *
 * - create(): builds a signed GET redirect URL to gateway.do.
 *   Request signing includes every non-empty parameter except `sign`
 *   (sign_type participates), signed with the application private key.
 * - verify_notify(): verifies RSA2 over all POST parameters except `sign`
 *   and `sign_type` (empty values dropped, keys ASCII-sorted), then checks
 *   app_id, out_trade_no, total_amount and trade_status.
 * - verify_return(): verifies the GET signature, then calls
 *   alipay.trade.query and verifies the response node signature before
 *   reporting success. Anything unconfirmed returns WP_Error('pending').
 *
 * @package Litheme\Commerce
 */

namespace Litheme\Commerce\Gateways;

use Litheme\Commerce\Money;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class AlipayGateway implements Gateway {
	private const LIVE_ENDPOINT    = 'https://openapi.alipay.com/gateway.do';
	private const SANDBOX_ENDPOINT = 'https://openapi-sandbox.dl.alipaydev.com/gateway.do';

	public function id(): string {
		return 'alipay';
	}

	public function label(): string {
		return '支付宝';
	}

	public function description(): string {
		return '使用支付宝完成支付。';
	}

	public function enabled(): bool {
		return GatewaySupport::flag( 'pay_alipay' )
			&& '' !== GatewaySupport::setting( 'alipay_app_id' )
			&& '' !== GatewaySupport::setting( 'alipay_private_key' )
			&& '' !== GatewaySupport::setting( 'alipay_public_key' );
	}

	private function endpoint(): string {
		return 'sandbox' === strtolower( GatewaySupport::setting( 'alipay_mode', 'live' ) )
			? self::SANDBOX_ENDPOINT
			: self::LIVE_ENDPOINT;
	}

	/**
	 * Build the canonical signing string.
	 *
	 * Alipay request signing includes sign_type (only `sign` is excluded);
	 * callback / return verification excludes both `sign` and `sign_type`.
	 *
	 * @param array $params              Parameter map.
	 * @param bool  $exclude_sign_type   True for notify/return verification.
	 * @return string
	 */
	public static function sign_content( array $params, bool $exclude_sign_type = false ): string {
		$filtered = [];
		foreach ( $params as $key => $value ) {
			$key = (string) $key;
			if ( 'sign' === $key || ( $exclude_sign_type && 'sign_type' === $key ) ) {
				continue;
			}
			if ( null === $value || is_array( $value ) || is_object( $value ) ) {
				continue;
			}
			if ( is_bool( $value ) ) {
				$value = $value ? '1' : '0';
			}
			$value = (string) $value;
			if ( '' === trim( $value ) ) {
				continue;
			}
			$filtered[ $key ] = $value;
		}
		ksort( $filtered, SORT_STRING );
		$parts = [];
		foreach ( $filtered as $key => $value ) {
			$parts[] = $key . '=' . $value;
		}
		return implode( '&', $parts );
	}

	/**
	 * @param array $params Request parameters without sign.
	 * @return string|WP_Error Base64 RSA2 signature.
	 */
	private function sign_params( array $params ): string|WP_Error {
		$key = GatewaySupport::load_private_key( GatewaySupport::setting( 'alipay_private_key' ) );
		if ( false === $key ) {
			return new WP_Error( 'alipay_config', '支付宝应用私钥格式无效，请检查配置。' );
		}
		try {
			$ok = @openssl_sign( self::sign_content( $params, false ), $signature, $key, OPENSSL_ALGO_SHA256 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		} catch ( \Throwable $e ) {
			$ok = false;
		}
		if ( ! $ok || '' === $signature ) {
			return new WP_Error( 'alipay_sign', '支付宝请求签名失败，请检查应用私钥。' );
		}
		return base64_encode( $signature );
	}

	/**
	 * Verify a signature over a raw signing string with the Alipay public key.
	 */
	private function verify_raw( string $content, string $signature_b64 ): bool {
		$public_key = GatewaySupport::load_public_key( GatewaySupport::setting( 'alipay_public_key' ) );
		if ( false === $public_key ) {
			return false;
		}
		return GatewaySupport::verify_rsa( $content, $signature_b64, $public_key );
	}

	/**
	 * Verify notify / return / response parameter signature.
	 *
	 * @param array $params            Parameters.
	 * @param bool  $exclude_sign_type True for notify & return verification.
	 */
	private function verify_sign( array $params, bool $exclude_sign_type ): bool {
		$sign = isset( $params['sign'] ) && is_string( $params['sign'] ) ? $params['sign'] : '';
		if ( '' === $sign ) {
			return false;
		}
		return $this->verify_raw( self::sign_content( $params, $exclude_sign_type ), $sign );
	}

	/**
	 * Build the common request parameters for gateway.do.
	 *
	 * @param string $method     API method.
	 * @param array  $biz        Business parameters.
	 * @param string $notify_url Notify URL (optional).
	 * @param string $return_url Return URL (optional).
	 * @return array<string,string>
	 */
	private function common_params( string $method, array $biz, string $notify_url = '', string $return_url = '' ): array {
		$biz_json = wp_json_encode( $biz, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$params   = [
			'app_id'      => GatewaySupport::setting( 'alipay_app_id' ),
			'method'      => $method,
			'format'      => 'JSON',
			'charset'     => 'utf-8',
			'sign_type'   => 'RSA2',
			'timestamp'   => ( new \DateTimeImmutable( 'now', new \DateTimeZone( 'Asia/Shanghai' ) ) )->format( 'Y-m-d H:i:s' ),
			'version'     => '1.0',
			'biz_content' => is_string( $biz_json ) ? $biz_json : '{}',
		];
		if ( '' !== $notify_url ) {
			$params['notify_url'] = $notify_url;
		}
		if ( '' !== $return_url ) {
			$params['return_url'] = $return_url;
		}
		return $params;
	}

	public function create( array $order, string $return_url, string $notify_url ): array|WP_Error {
		if ( ! $this->enabled() ) {
			return new WP_Error( 'alipay_disabled', '支付宝支付未启用或配置不完整。' );
		}
		$order_no = isset( $order['order_no'] ) ? trim( (string) $order['order_no'] ) : '';
		$amount   = isset( $order['payable_amount'] ) ? (int) $order['payable_amount'] : 0;
		if ( '' === $order_no || $amount <= 0 ) {
			return new WP_Error( 'invalid_order', '订单信息不完整，无法发起支付宝支付。' );
		}
		$subject = GatewaySupport::truncate( (string) ( $order['title'] ?? '订单' ), 60 );
		if ( '' === $subject ) {
			$subject = '订单';
		}
		$biz = [
			'out_trade_no' => $order_no,
			'total_amount' => Money::plain( $amount ),
			'subject'      => $subject,
			'product_code' => 'FAST_INSTANT_TRADE_PAY',
		];
		$params = $this->common_params(
			'alipay.trade.page.pay',
			$biz,
			$notify_url,
			GatewaySupport::with_return_route( $this->id(), $return_url )
		);
		$sign = $this->sign_params( $params );
		if ( is_wp_error( $sign ) ) {
			return $sign;
		}
		$params['sign'] = $sign;
		$url            = $this->endpoint() . '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
		return [
			'type' => 'redirect',
			'url'  => $url,
		];
	}

	public function verify_notify(): array|WP_Error {
		$params = function_exists( 'wp_unslash' ) ? wp_unslash( $_POST ) : $_POST;
		if ( ! is_array( $params ) || empty( $params ) ) {
			return new WP_Error( 'alipay_invalid', '支付宝回调数据为空。' );
		}
		return $this->parse_notify_params( $params );
	}

	/**
	 * Validate an asynchronous notification parameter set (testable without HTTP).
	 *
	 * @param array $params Raw (unslashed) POST parameters.
	 * @return array|WP_Error
	 */
	public function parse_notify_params( array $params ): array|WP_Error {
		$params = self::scalar_params( $params );
		if ( is_wp_error( $params ) ) {
			return new WP_Error( 'alipay_invalid', '支付宝回调数据格式错误。' );
		}
		if ( isset( $params['sign_type'] ) && 'RSA2' !== strtoupper( (string) $params['sign_type'] ) ) {
			return new WP_Error( 'alipay_signature', '支付宝回调签名类型不受支持。' );
		}
		if ( empty( $params['sign'] ) || ! is_string( $params['sign'] ) ) {
			return new WP_Error( 'alipay_signature_missing', '缺少支付宝签名信息。' );
		}
		if ( ! $this->verify_sign( $params, true ) ) {
			return new WP_Error( 'alipay_signature', '支付宝回调签名验证失败。' );
		}
		$app_id = GatewaySupport::setting( 'alipay_app_id' );
		if ( '' === $app_id || (string) ( $params['app_id'] ?? '' ) !== $app_id ) {
			return new WP_Error( 'alipay_merchant', '支付宝回调应用 ID 不匹配。' );
		}
		$order_no = isset( $params['out_trade_no'] ) ? trim( (string) $params['out_trade_no'] ) : '';
		if ( '' === $order_no ) {
			return new WP_Error( 'alipay_invalid', '支付宝回调缺少商户订单号。' );
		}
		$status = isset( $params['trade_status'] ) ? (string) $params['trade_status'] : '';
		if ( ! in_array( $status, [ 'TRADE_SUCCESS', 'TRADE_FINISHED' ], true ) ) {
			return new WP_Error( 'alipay_not_paid', '支付宝交易尚未成功。' );
		}
		$amount = Money::parse( (string) ( $params['total_amount'] ?? '' ) );
		if ( null === $amount || $amount <= 0 ) {
			return new WP_Error( 'alipay_invalid', '支付宝回调金额无效。' );
		}
		$txn_id = isset( $params['trade_no'] ) ? trim( (string) $params['trade_no'] ) : '';
		if ( '' === $txn_id ) {
			return new WP_Error( 'alipay_invalid', '支付宝回调缺少交易号。' );
		}
		return [
			'order_no' => $order_no,
			'amount'   => $amount,
			'txn_id'   => $txn_id,
			'meta'     => [
				'channel'      => 'alipay',
				'source'       => 'notify',
				'trade_status' => $status,
				'trade_no'     => $txn_id,
				'gmt_payment'  => isset( $params['gmt_payment'] ) ? (string) $params['gmt_payment'] : '',
				'buyer_id'     => isset( $params['buyer_id'] ) ? (string) $params['buyer_id'] : '',
			],
		];
	}

	public function verify_return( array $query ): array|WP_Error {
		$query = function_exists( 'wp_unslash' ) ? wp_unslash( $query ) : $query;
		if ( ! is_array( $query ) || empty( $query ) ) {
			return new WP_Error( 'pending', '正在确认支付结果，请稍候刷新。' );
		}
		if ( empty( $query['sign'] ) || ! is_string( $query['sign'] ) ) {
			return new WP_Error( 'pending', '正在确认支付结果，请稍候刷新。' );
		}
		if ( isset( $query['sign_type'] ) && 'RSA2' !== strtoupper( (string) $query['sign_type'] ) ) {
			return new WP_Error( 'alipay_signature', '支付宝返回信息签名类型不受支持。' );
		}
		// Alipay appends its signed params to our return_url, which already
		// carries routing / order params (lt_order, key, lt_payment, gateway).
		// Those were not part of Alipay's signed payload and must be removed.
		foreach ( [ 'lt_payment', 'gateway', 'lt_order', 'key', 'lt_checkout', 'pay_error' ] as $framework_key ) {
			unset( $query[ $framework_key ] );
		}
		if ( ! $this->verify_sign( $query, true ) ) {
			return new WP_Error( 'alipay_signature', '支付宝返回信息验签失败。' );
		}
		$app_id = GatewaySupport::setting( 'alipay_app_id' );
		if ( '' === $app_id || '' === GatewaySupport::setting( 'alipay_public_key' ) || '' === GatewaySupport::setting( 'alipay_private_key' ) ) {
			return new WP_Error( 'alipay_config', '支付宝配置不完整，无法确认支付结果。' );
		}
		if ( isset( $query['app_id'] ) && (string) $query['app_id'] !== $app_id ) {
			return new WP_Error( 'alipay_merchant', '支付宝返回应用 ID 不匹配。' );
		}
		$order_no        = isset( $query['out_trade_no'] ) && is_string( $query['out_trade_no'] ) ? trim( $query['out_trade_no'] ) : '';
		$return_trade_no = isset( $query['trade_no'] ) && is_string( $query['trade_no'] ) ? trim( $query['trade_no'] ) : '';
		if ( '' === $order_no ) {
			return new WP_Error( 'pending', '正在确认支付结果，请稍候刷新。' );
		}
		$node = $this->query_trade( $order_no );
		if ( is_wp_error( $node ) ) {
			$code = $node->get_error_code();
			if ( in_array( $code, [ 'alipay_config', 'alipay_signature', 'alipay_merchant' ], true ) ) {
				return $node;
			}
			return new WP_Error( 'pending', '正在确认支付结果，请稍候刷新。' );
		}
		if ( '10000' !== (string) ( $node['code'] ?? '' ) ) {
			return new WP_Error( 'pending', '支付结果确认中，请稍候刷新。' );
		}
		$status = isset( $node['trade_status'] ) ? (string) $node['trade_status'] : '';
		if ( ! in_array( $status, [ 'TRADE_SUCCESS', 'TRADE_FINISHED' ], true ) ) {
			return new WP_Error( 'pending', '支付尚未完成，请稍候刷新。' );
		}
		if ( (string) ( $node['out_trade_no'] ?? '' ) !== $order_no ) {
			return new WP_Error( 'alipay_mismatch', '支付宝订单号校验失败。' );
		}
		$txn_id = isset( $node['trade_no'] ) ? trim( (string) $node['trade_no'] ) : '';
		if ( '' === $txn_id || ( '' !== $return_trade_no && $return_trade_no !== $txn_id ) ) {
			return new WP_Error( 'alipay_mismatch', '支付宝交易号校验失败。' );
		}
		$amount = Money::parse( (string) ( $node['total_amount'] ?? '' ) );
		if ( null === $amount || $amount <= 0 ) {
			return new WP_Error( 'pending', '正在确认支付结果，请稍候刷新。' );
		}
		return [
			'order_no' => $order_no,
			'amount'   => $amount,
			'txn_id'   => $txn_id,
			'meta'     => [
				'channel'      => 'alipay',
				'source'       => 'query',
				'trade_status' => $status,
				'trade_no'     => $txn_id,
				'gmt_payment'  => isset( $node['send_pay_date'] ) ? (string) $node['send_pay_date'] : '',
			],
		];
	}

	/**
	 * Call alipay.trade.query and verify the signed response node.
	 *
	 * @param string $out_trade_no Merchant order number.
	 * @return array|WP_Error Response node.
	 */
	private function query_trade( string $out_trade_no ): array|WP_Error {
		// Deliberately checks configuration, not the pay_alipay switch: an order
		// paid just before the switch was turned off must still be confirmable.
		if ( '' === GatewaySupport::setting( 'alipay_app_id' )
			|| '' === GatewaySupport::setting( 'alipay_private_key' )
			|| '' === GatewaySupport::setting( 'alipay_public_key' ) ) {
			return new WP_Error( 'alipay_config', '支付宝配置不完整，无法查单。' );
		}
		return $this->signed_request( 'alipay.trade.query', [ 'out_trade_no' => $out_trade_no ] );
	}

	/** Post a gateway.do request and decode only the signed bytes of its response node. */
	public function signed_request( string $method, array $biz, bool $cert_mode = false ): array|WP_Error {
		$params = $this->common_params( $method, $biz );
		if ( $cert_mode ) {
			$params['app_cert_sn']        = GatewaySupport::setting( 'alipay_app_cert_sn' );
			$params['alipay_root_cert_sn'] = GatewaySupport::setting( 'alipay_root_cert_sn' );
		}
		$sign   = $this->sign_params( $params );
		if ( is_wp_error( $sign ) ) {
			return $sign;
		}
		$params['sign'] = $sign;
		$res            = GatewaySupport::http(
			'POST',
			$this->endpoint(),
			[
				'headers' => [
					'Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8',
					'Accept'       => 'application/json',
				],
				'body'    => http_build_query( $params, '', '&', PHP_QUERY_RFC3986 ),
			]
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$json = $res['json'];
		$node = str_replace( '.', '_', $method ) . '_response';
		if ( 200 !== $res['status'] || ! is_array( $json[ $node ] ?? null ) ) {
			return new WP_Error( 'alipay_query_failed', '支付宝返回数据格式异常。' );
		}
		$sign = isset( $json['sign'] ) && is_string( $json['sign'] ) ? $json['sign'] : '';
		if ( '' === $sign ) {
			return new WP_Error( 'alipay_signature', '支付宝查单响应缺少签名。' );
		}
		$raw_node = self::extract_node( (string) $res['body'], $node );
		if ( null === $raw_node || ! $this->verify_raw( $raw_node, $sign ) ) {
			return new WP_Error( 'alipay_signature', '支付宝查单响应验签失败。' );
		}
		$data = json_decode( $raw_node, true );
		return is_array( $data ) ? $data : new WP_Error( 'alipay_query_failed', '支付宝返回数据格式异常。' );
	}

	/**
	 * Extract the raw JSON object text of a top-level response node so the
	 * original bytes (not a re-encoding) can be signature-verified.
	 *
	 * @param string $raw  Raw response body.
	 * @param string $node Node name.
	 * @return string|null
	 */
	public static function extract_node( string $raw, string $node ): ?string {
		$needle = '"' . $node . '"';
		$pos    = strpos( $raw, $needle );
		if ( false === $pos ) {
			return null;
		}
		$len = strlen( $raw );
		$i   = $pos + strlen( $needle );
		while ( $i < $len && ctype_space( $raw[ $i ] ) ) {
			++$i;
		}
		if ( $i >= $len || ':' !== $raw[ $i ] ) {
			return null;
		}
		++$i;
		while ( $i < $len && ctype_space( $raw[ $i ] ) ) {
			++$i;
		}
		if ( $i >= $len || '{' !== $raw[ $i ] ) {
			return null;
		}
		$start = $i;
		$depth = 0;
		$in    = false;
		$esc   = false;
		for ( ; $i < $len; $i++ ) {
			$ch = $raw[ $i ];
			if ( $in ) {
				if ( $esc ) {
					$esc = false;
				} elseif ( '\\' === $ch ) {
					$esc = true;
				} elseif ( '"' === $ch ) {
					$in = false;
				}
				continue;
			}
			if ( '"' === $ch ) {
				$in = true;
				continue;
			}
			if ( '{' === $ch ) {
				++$depth;
			} elseif ( '}' === $ch ) {
				--$depth;
				if ( 0 === $depth ) {
					return substr( $raw, $start, $i - $start + 1 );
				}
			}
		}
		return null;
	}

	/**
	 * Reject nested values (callbacks are always flat form data).
	 *
	 * @param array $params Parameters.
	 * @return array|WP_Error
	 */
	private static function scalar_params( array $params ): array|WP_Error {
		$clean = [];
		foreach ( $params as $key => $value ) {
			if ( ! is_string( $key ) && ! is_int( $key ) ) {
				return new WP_Error( 'invalid', 'invalid' );
			}
			if ( is_array( $value ) || is_object( $value ) ) {
				return new WP_Error( 'invalid', 'invalid' );
			}
			if ( null === $value ) {
				continue;
			}
			$clean[ (string) $key ] = is_bool( $value ) ? ( $value ? '1' : '0' ) : (string) $value;
		}
		return $clean;
	}

	public function notify_reply( bool $ok ): void {
		echo $ok ? 'success' : 'fail';
	}
}
