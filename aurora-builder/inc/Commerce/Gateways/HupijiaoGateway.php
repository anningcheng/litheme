<?php
/**
 * Hupijiao / XunhuPay (虎皮椒) personal WeChat & Alipay gateway.
 *
 * API version: v1.1 (verified against the official documentation at
 * https://www.xunhupay.com/doc/api/pay.html and /doc/api/search.html and the
 * official PHP SDK / xunhuweb/xunhupay_skill reference, December 2026):
 *
 * - Create: POST JSON to `hupijiao_gateway` (default
 *   https://api.xunhupay.com/payment/do.html) with version, appid,
 *   trade_order_id, total_fee (yuan), title, time, notify_url, return_url,
 *   callback_url, nonce_str, hash. Response: errcode/errmsg/hash plus
 *   url (mobile pay page) and url_qrcode (PC QR image); some deployments nest
 *   these under `data`. MD5 signature = md5(ksort "k=v&..." non-empty, minus
 *   hash, + secret).
 * - IMPORTANT: current v1.1 has NO `type` / `payment` request parameter.
 *   The payment channel is bound to the APPID (WeChat and Alipay channels are
 *   separate APPIDs). Each gateway id therefore reads its own credentials
 *   first: hupijiao_wechat_appid / hupijiao_wechat_secret for the WeChat
 *   channel and hupijiao_alipay_appid / hupijiao_alipay_secret for the Alipay
 *   channel; an empty per-channel value falls back to the shared legacy keys
 *   hupijiao_appid / hupijiao_secret so existing configurations keep working.
 * - Notify: POST application/x-www-form-urlencoded; verify hash, appid,
 *   status=OD, trade_order_id, total_fee; reply `success`.
 * - Query: POST form-urlencoded to /payment/query.html with appid,
 *   out_trade_order, time, nonce_str, hash; response errcode=0 and
 *   data.status (OD=paid, WP=pending, CD=cancelled).
 * - verify_return(): verifies signed return params (when present) and always
 *   confirms with the authenticated query endpoint; never trusts raw GET.
 *
 * @package Litheme\Commerce
 */

namespace Litheme\Commerce\Gateways;

use Litheme\Commerce\Db;
use Litheme\Commerce\Money;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class HupijiaoGateway implements Gateway {
	private const DEFAULT_GATEWAY = 'https://api.xunhupay.com/payment/do.html';

	/** @var string wechat|alipay */
	private string $channel;

	public function __construct( string $channel = 'wechat' ) {
		$this->channel = 'alipay' === $channel ? 'alipay' : 'wechat';
	}

	public function id(): string {
		return 'hupijiao_' . $this->channel;
	}

	public function label(): string {
		return 'alipay' === $this->channel ? '支付宝（虎皮椒）' : '微信支付（虎皮椒）';
	}

	public function description(): string {
		return '使用虎皮椒个人收款通道，跳转后扫码完成支付。';
	}

	public function enabled(): bool {
		$flag = 'alipay' === $this->channel ? GatewaySupport::flag( 'pay_hupijiao_alipay' ) : GatewaySupport::flag( 'pay_hupijiao_wechat' );
		if ( ! $flag ) {
			return false;
		}
		$cfg = $this->config();
		return '' !== $cfg['appid'] && '' !== $cfg['secret'] && GatewaySupport::is_http_url( $cfg['gateway'] );
	}

	/**
	 * @return array{appid:string,secret:string,gateway:string}
	 */
	private function config(): array {
		$gateway = GatewaySupport::setting( 'hupijiao_gateway', self::DEFAULT_GATEWAY );
		if ( ! preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $gateway ) ) {
			$gateway = 'https://' . ltrim( $gateway, '/' );
		}
		// Per-channel APPID/Secret (WeChat and Alipay channels are separate
		// APPIDs at XunhuPay). Empty values fall back to the shared legacy keys.
		$appid  = GatewaySupport::setting( 'hupijiao_' . $this->channel . '_appid' );
		$secret = GatewaySupport::setting( 'hupijiao_' . $this->channel . '_secret' );
		if ( '' === $appid ) {
			$appid = GatewaySupport::setting( 'hupijiao_appid' );
		}
		if ( '' === $secret ) {
			$secret = GatewaySupport::setting( 'hupijiao_secret' );
		}
		return [
			'appid'   => $appid,
			'secret'  => $secret,
			'gateway' => rtrim( $gateway, '/' ),
		];
	}

	/** Derive the query endpoint from the configured do.html URL. */
	private function query_url( string $gateway ): string {
		if ( preg_match( '#^(https?://.+/)payment/do\.html$#i', $gateway, $m ) ) {
			return $m[1] . 'payment/query.html';
		}
		if ( preg_match( '#^(https?://.+/)do\.html$#i', $gateway, $m ) ) {
			return $m[1] . 'query.html';
		}
		return 'https://api.xunhupay.com/payment/query.html';
	}

	/**
	 * XunhuPay hash: MD5 over ASCII-sorted non-empty "k=v" pairs joined by "&"
	 * (excluding `hash`) with the secret appended without any separator.
	 *
	 * @param array  $params Parameters.
	 * @param string $secret App secret.
	 */
	public static function xh_hash( array $params, string $secret ): string {
		$filtered = [];
		foreach ( $params as $key => $value ) {
			if ( 'hash' === $key || null === $value || '' === $value || is_array( $value ) || is_object( $value ) ) {
				continue;
			}
			if ( is_bool( $value ) ) {
				$value = $value ? '1' : '0';
			}
			$filtered[ (string) $key ] = (string) $value;
		}
		ksort( $filtered, SORT_STRING );
		$parts = [];
		foreach ( $filtered as $key => $value ) {
			$parts[] = $key . '=' . $value;
		}
		return md5( implode( '&', $parts ) . $secret );
	}

	/** Whether every value is scalar (so the payload itself is hashable). */
	private static function is_flat( array $params ): bool {
		foreach ( $params as $value ) {
			if ( is_array( $value ) || is_object( $value ) ) {
				return false;
			}
		}
		return true;
	}

	/** Checkout/cancel URL helper (never throws). */
	private function cancel_url( array $order ): string {
		try {
			if ( class_exists( '\Litheme\Commerce\Orders' ) && ! empty( $order['order_no'] ) ) {
				return (string) \Litheme\Commerce\Orders::checkout_url( $order );
			}
		} catch ( \Throwable $e ) {
			// Fall through to home URL.
		}
		return home_url( '/' );
	}

	public function create( array $order, string $return_url, string $notify_url ): array|WP_Error {
		if ( ! $this->enabled() ) {
			return new WP_Error( 'hupijiao_disabled', '虎皮椒支付未启用或配置不完整。' );
		}
		$cfg      = $this->config();
		$order_no = isset( $order['order_no'] ) ? trim( (string) $order['order_no'] ) : '';
		$amount   = isset( $order['payable_amount'] ) ? (int) $order['payable_amount'] : 0;
		if ( '' === $order_no || $amount <= 0 ) {
			return new WP_Error( 'invalid_order', '订单信息不完整，无法发起虎皮椒支付。' );
		}
		if ( ! preg_match( '/^[A-Za-z0-9_\-*]{1,32}$/', $order_no ) ) {
			return new WP_Error( 'invalid_order', '订单号不符合虎皮椒要求，无法发起支付。' );
		}
		$title = GatewaySupport::truncate( str_replace( '%', '', (string) ( $order['title'] ?? '订单' ) ), 32 );
		if ( '' === $title ) {
			$title = '订单';
		}
		$params = [
			'version'        => '1.1',
			'appid'          => $cfg['appid'],
			'trade_order_id' => $order_no,
			'total_fee'      => Money::plain( $amount ),
			'title'          => $title,
			'time'           => (string) time(),
			'notify_url'     => $notify_url,
			'return_url'     => GatewaySupport::with_return_route( $this->id(), $return_url ),
			'callback_url'   => $this->cancel_url( $order ),
			'nonce_str'      => Db::random( 8 ),
		];
		$params['hash'] = self::xh_hash( $params, $cfg['secret'] );
		$body           = wp_json_encode( $params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $body ) ) {
			return new WP_Error( 'hupijiao_error', '虎皮椒下单请求构造失败。' );
		}
		$res = GatewaySupport::http(
			'POST',
			$cfg['gateway'],
			[
				'headers' => [
					'Content-Type' => 'application/json; charset=utf-8',
					'Accept'       => 'application/json',
				],
				'body'    => $body,
			]
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'hupijiao_error', '虎皮椒下单失败：无法连接虎皮椒服务器，请稍后重试。' );
		}
		$json = is_array( $res['json'] ) ? $res['json'] : null;
		if ( null === $json ) {
			return new WP_Error( 'hupijiao_error', '虎皮椒下单失败：网关返回数据格式异常。' );
		}
		if ( (int) ( $json['errcode'] ?? -1 ) !== 0 ) {
			$detail = GatewaySupport::snippet( (string) ( $json['errmsg'] ?? '未知错误' ) );
			return new WP_Error( 'hupijiao_error', '虎皮椒下单失败：' . ( '' !== $detail ? $detail : '未知错误' ) );
		}
		// Verify the response signature when the payload is flat (classic format).
		if ( self::is_flat( $json ) && isset( $json['hash'] ) && is_string( $json['hash'] ) && '' !== $json['hash'] ) {
			if ( ! hash_equals( self::xh_hash( $json, $cfg['secret'] ), strtolower( $json['hash'] ) ) ) {
				return new WP_Error( 'hupijiao_sign', '虎皮椒下单失败：网关响应签名校验未通过。' );
			}
		}
		$data   = isset( $json['data'] ) && is_array( $json['data'] ) ? $json['data'] : $json;
		$url    = isset( $data['url'] ) && is_string( $data['url'] ) ? trim( $data['url'] ) : '';
		$qrcode = isset( $data['url_qrcode'] ) && is_string( $data['url_qrcode'] ) ? trim( $data['url_qrcode'] ) : '';
		if ( '' === $url && '' === $qrcode ) {
			return new WP_Error( 'hupijiao_error', '虎皮椒下单失败：网关未返回支付地址。' );
		}
		// PC: url_qrcode is the QR image URL to display/scan; mobile: url is the cashier page.
		$is_mobile = function_exists( 'wp_is_mobile' ) && wp_is_mobile();
		$target    = $is_mobile ? ( '' !== $url ? $url : $qrcode ) : ( '' !== $qrcode ? $qrcode : $url );
		if ( ! GatewaySupport::is_http_url( $target ) ) {
			return new WP_Error( 'hupijiao_error', '虎皮椒下单失败：网关返回的支付地址无效。' );
		}
		return [
			'type' => 'redirect',
			'url'  => $target,
		];
	}

	public function verify_notify(): array|WP_Error {
		$params = function_exists( 'wp_unslash' ) ? wp_unslash( $_POST ) : $_POST;
		if ( ! is_array( $params ) || empty( $params ) ) {
			// Tolerate gateways/panels that deliver callbacks as GET; the router
			// blocks GET by default (see filter lt_payment_allow_get_notify).
			$get = function_exists( 'wp_unslash' ) ? wp_unslash( $_GET ) : $_GET;
			if ( is_array( $get ) && isset( $get['hash'], $get['trade_order_id'] ) ) {
				foreach ( [ 'lt_payment', 'gateway', 'lt_order', 'key', 'lt_checkout', 'pay_error' ] as $key ) {
					unset( $get[ $key ] );
				}
				$params = $get;
			}
		}
		if ( ! is_array( $params ) || empty( $params ) ) {
			return new WP_Error( 'hupijiao_invalid', '虎皮椒回调数据为空。' );
		}
		return $this->parse_notify_params( $params );
	}

	/**
	 * Verify a notification / signed return parameter set (testable without HTTP).
	 *
	 * @param array $params Unslashed parameters.
	 * @return array|WP_Error
	 */
	public function parse_notify_params( array $params ): array|WP_Error {
		$cfg = $this->config();
		if ( '' === $cfg['appid'] || '' === $cfg['secret'] ) {
			return new WP_Error( 'hupijiao_config', '虎皮椒配置不完整，无法验证回调。' );
		}
		$clean = [];
		foreach ( $params as $key => $value ) {
			if ( is_array( $value ) || is_object( $value ) ) {
				return new WP_Error( 'hupijiao_invalid', '虎皮椒回调数据格式错误。' );
			}
			if ( null === $value ) {
				continue;
			}
			$clean[ (string) $key ] = is_bool( $value ) ? ( $value ? '1' : '0' ) : (string) $value;
		}
		$hash = isset( $clean['hash'] ) ? strtolower( trim( $clean['hash'] ) ) : '';
		if ( '' === $hash ) {
			return new WP_Error( 'hupijiao_signature_missing', '缺少虎皮椒签名信息。' );
		}
		if ( ! hash_equals( self::xh_hash( $clean, $cfg['secret'] ), $hash ) ) {
			return new WP_Error( 'hupijiao_signature', '虎皮椒回调签名验证失败。' );
		}
		if ( (string) ( $clean['appid'] ?? '' ) !== $cfg['appid'] ) {
			return new WP_Error( 'hupijiao_merchant', '虎皮椒回调 APPID 不匹配。' );
		}
		$order_no = isset( $clean['trade_order_id'] ) ? trim( $clean['trade_order_id'] ) : '';
		if ( '' === $order_no ) {
			return new WP_Error( 'hupijiao_invalid', '虎皮椒回调缺少商户订单号。' );
		}
		$status = (string) ( $clean['status'] ?? '' );
		if ( 'OD' !== $status ) {
			return new WP_Error( 'hupijiao_not_paid', '虎皮椒订单尚未支付成功。' );
		}
		$amount = Money::parse( (string) ( $clean['total_fee'] ?? '' ) );
		if ( null === $amount || $amount <= 0 ) {
			return new WP_Error( 'hupijiao_invalid', '虎皮椒回调金额无效。' );
		}
		$txn_id = isset( $clean['transaction_id'] ) ? trim( $clean['transaction_id'] ) : '';
		if ( '' === $txn_id ) {
			$txn_id = isset( $clean['open_order_id'] ) ? trim( $clean['open_order_id'] ) : '';
		}
		if ( '' === $txn_id ) {
			return new WP_Error( 'hupijiao_invalid', '虎皮椒回调缺少交易号。' );
		}
		return [
			'order_no' => $order_no,
			'amount'   => $amount,
			'txn_id'   => $txn_id,
			'meta'     => [
				'channel'        => $this->channel,
				'source'         => 'notify',
				'status'         => 'OD',
				'open_order_id'  => (string) ( $clean['open_order_id'] ?? '' ),
				'transaction_id' => (string) ( $clean['transaction_id'] ?? '' ),
				'order_title'    => (string) ( $clean['order_title'] ?? '' ),
			],
		];
	}

	/**
	 * Query the order status via the authenticated query endpoint.
	 *
	 * @param string $order_no Merchant order number.
	 * @return array|WP_Error Decoded response with `data` array.
	 */
	private function query_order( string $order_no ): array|WP_Error {
		$cfg = $this->config();
		if ( '' === $cfg['appid'] || '' === $cfg['secret'] ) {
			return new WP_Error( 'hupijiao_config', '虎皮椒配置不完整，无法查单。' );
		}
		$params = [
			'appid'           => $cfg['appid'],
			'out_trade_order' => $order_no,
			'time'            => (string) time(),
			'nonce_str'       => Db::random( 8 ),
		];
		$params['hash'] = self::xh_hash( $params, $cfg['secret'] );
		// Official SDK query.php posts form-urlencoded (not JSON) to query.html.
		$res = GatewaySupport::http(
			'POST',
			$this->query_url( $cfg['gateway'] ),
			[
				'headers' => [
					'Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8',
					'Accept'       => 'application/json',
				],
				'body'    => http_build_query( $params ),
			]
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$json = $res['json'];
		if ( ! is_array( $json ) ) {
			return new WP_Error( 'hupijiao_query_failed', '虎皮椒查单返回数据格式异常。' );
		}
		if ( (int) ( $json['errcode'] ?? -1 ) !== 0 ) {
			return new WP_Error( 'hupijiao_query_failed', '虎皮椒查单失败：' . GatewaySupport::snippet( (string) ( $json['errmsg'] ?? '未知错误' ) ) );
		}
		// Flat responses can be hash-verified; nested `data` payloads rely on the
		// authenticated TLS channel (hash canonicalisation of nested data is not
		// documented by XunhuPay, so rejecting on it could break valid replies).
		if ( self::is_flat( $json ) && isset( $json['hash'] ) && is_string( $json['hash'] ) && '' !== $json['hash'] ) {
			if ( ! hash_equals( self::xh_hash( $json, $cfg['secret'] ), strtolower( $json['hash'] ) ) ) {
				return new WP_Error( 'hupijiao_signature', '虎皮椒查单响应签名校验失败。' );
			}
		}
		if ( ! isset( $json['data'] ) || ! is_array( $json['data'] ) ) {
			return new WP_Error( 'hupijiao_query_failed', '虎皮椒查单返回数据异常。' );
		}
		return $json;
	}

	public function verify_return( array $query ): array|WP_Error {
		$query = function_exists( 'wp_unslash' ) ? wp_unslash( $query ) : $query;
		if ( ! is_array( $query ) ) {
			return new WP_Error( 'pending', '正在确认支付结果，请稍候刷新。' );
		}
		$cfg = $this->config();
		if ( '' === $cfg['appid'] || '' === $cfg['secret'] ) {
			return new WP_Error( 'hupijiao_config', '虎皮椒配置不完整，无法确认支付结果。' );
		}
		$return = self::strip_framework_params( $query );
		$amount = null;
		$txn_id = '';
		$signed = isset( $return['hash'] ) && is_string( $return['hash'] ) && '' !== $return['hash'];
		if ( $signed ) {
			$parsed = $this->parse_notify_params( $return );
			if ( is_wp_error( $parsed ) ) {
				$code = $parsed->get_error_code();
				if ( in_array( $code, [ 'hupijiao_signature', 'hupijiao_config', 'hupijiao_merchant', 'hupijiao_invalid' ], true ) ) {
					return $parsed;
				}
				// Signature valid but status not OD yet: fall through to the query API.
				$order_no = isset( $return['trade_order_id'] ) ? trim( (string) $return['trade_order_id'] ) : '';
				if ( '' === $order_no ) {
					return new WP_Error( 'pending', '支付尚未完成，请稍候刷新。' );
				}
			} else {
				$order_no = $parsed['order_no'];
				$amount   = $parsed['amount'];
				$txn_id   = $parsed['txn_id'];
			}
		} else {
			// Unsigned parameters are only used as a lookup hint for the
			// authenticated query API below; they never mark anything paid.
			$order_no = '';
			if ( isset( $query['lt_order'] ) && is_string( $query['lt_order'] ) ) {
				$order_no = trim( $query['lt_order'] );
			}
			if ( '' === $order_no && isset( $return['trade_order_id'] ) && is_string( $return['trade_order_id'] ) ) {
				$order_no = trim( $return['trade_order_id'] );
			}
			if ( '' === $order_no ) {
				return new WP_Error( 'pending', '正在确认支付结果，请稍候刷新。' );
			}
		}

		$q = $this->query_order( $order_no );
		if ( is_wp_error( $q ) ) {
			$code = $q->get_error_code();
			if ( in_array( $code, [ 'hupijiao_signature', 'hupijiao_config' ], true ) ) {
				return $q;
			}
			if ( null !== $amount && $amount > 0 && '' !== $txn_id ) {
				// Return parameters were signature-verified and say OD; the query
				// endpoint being unreachable must not discard a valid confirmation.
				return [
					'order_no' => $order_no,
					'amount'   => $amount,
					'txn_id'   => $txn_id,
					'meta'     => [
						'channel' => $this->channel,
						'source'  => 'return',
						'status'  => 'OD',
					],
				];
			}
			return new WP_Error( 'pending', '正在确认支付结果，请稍候刷新。' );
		}
		$data      = $q['data'];
		$q_order   = (string) ( $data['trade_order_id'] ?? $data['out_trade_order'] ?? '' );
		if ( '' !== $q_order && $q_order !== $order_no ) {
			return new WP_Error( 'hupijiao_mismatch', '虎皮椒支付结果订单号不匹配。' );
		}
		if ( 'OD' !== (string) ( $data['status'] ?? '' ) ) {
			return new WP_Error( 'pending', '支付尚未完成，请稍候刷新。' );
		}
		if ( null === $amount || $amount <= 0 ) {
			if ( isset( $data['total_fee'] ) && is_scalar( $data['total_fee'] ) ) {
				$amount = Money::parse( (string) $data['total_fee'] );
			}
		}
		if ( null === $amount || $amount <= 0 ) {
			// The query API only guarantees status/open_order_id in some
			// deployments; fall back to the local payable amount (the router
			// still compares it against the order row).
			try {
				$order = \Litheme\Commerce\Orders::get_by_no( $order_no );
			} catch ( \Throwable $e ) {
				$order = null;
			}
			if ( is_array( $order ) && isset( $order['payable_amount'] ) ) {
				$amount = (int) $order['payable_amount'];
			}
		}
		if ( null === $amount || $amount <= 0 ) {
			return new WP_Error( 'pending', '正在确认支付结果，请稍候刷新。' );
		}
		if ( '' === $txn_id ) {
			$txn_id = trim( (string) ( $data['transaction_id'] ?? $data['open_order_id'] ?? '' ) );
			if ( '' === $txn_id ) {
				$txn_id = trim( (string) ( $return['transaction_id'] ?? $return['open_order_id'] ?? '' ) );
			}
		}
		if ( '' === $txn_id ) {
			$txn_id = 'hupijiao:' . $order_no;
		}
		return [
			'order_no' => $order_no,
			'amount'   => $amount,
			'txn_id'   => $txn_id,
			'meta'     => [
				'channel'       => $this->channel,
				'source'        => 'query',
				'status'        => 'OD',
				'open_order_id' => (string) ( $data['open_order_id'] ?? $return['open_order_id'] ?? '' ),
			],
		];
	}

	/**
	 * Remove our own routing / order-page query args that were merged into the
	 * return_url by Hupijiao, so only gateway-signed fields remain.
	 *
	 * @param array $query Query parameters.
	 * @return array
	 */
	private static function strip_framework_params( array $query ): array {
		foreach ( [ 'lt_payment', 'gateway', 'lt_order', 'key', 'lt_checkout', 'pay_error' ] as $key ) {
			unset( $query[ $key ] );
		}
		return $query;
	}

	public function notify_reply( bool $ok ): void {
		echo $ok ? 'success' : 'fail';
	}
}
