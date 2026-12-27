<?php
/**
 * Epay (易支付 / 彩虹易支付 v1 protocol) gateway.
 *
 * - Create: signed GET redirect to {epay_url}/submit.php with pid, type
 *   (epay_channel: alipay|wxpay|qqpay), out_trade_no, notify_url, return_url,
 *   name, money (yuan, two decimals), sign_type=MD5, sign.
 * - Sign: drop sign / sign_type / empty values, ASCII-sort keys, join
 *   "k=v&..." then append the secret directly and MD5 (lower-case hex).
 * - Notify: verify sign, pid, trade_status=TRADE_SUCCESS, out_trade_no,
 *   money; reply `success`.
 * - verify_return(): verify the signed sync params when present and confirm
 *   with the authenticated order query API (api.php?act=order&pid=&key=&
 *   out_trade_no=). Unconfirmed results return WP_Error('pending').
 *
 * Note: classic Rainbow Epay servers often send notify_url via GET. The
 * PaymentRouter rejects GET notify by default per contract; the
 * `lt_payment_allow_get_notify` filter can opt a gateway id in, and
 * verify_notify() here accepts either POST fields or (via filter) GET fields.
 *
 * @package Litheme\Commerce
 */

namespace Litheme\Commerce\Gateways;

use Litheme\Commerce\Money;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class EpayGateway implements Gateway {
	private const FRAMEWORK_KEYS = [ 'lt_payment', 'gateway', 'lt_order', 'key', 'lt_checkout', 'pay_error' ];

	public function id(): string {
		return 'epay';
	}

	public function label(): string {
		return '易支付';
	}

	public function description(): string {
		return '使用易支付聚合通道完成支付。';
	}

	public function enabled(): bool {
		return GatewaySupport::flag( 'pay_epay' )
			&& '' !== GatewaySupport::setting( 'epay_url' )
			&& '' !== GatewaySupport::setting( 'epay_pid' )
			&& '' !== GatewaySupport::setting( 'epay_key' );
	}

	private function base_url(): string {
		$url = trim( GatewaySupport::setting( 'epay_url' ) );
		if ( '' === $url ) {
			return '';
		}
		if ( ! preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $url ) ) {
			$url = 'https://' . ltrim( $url, '/' );
		}
		return rtrim( $url, '/' );
	}

	/**
	 * Epay MD5 signature: md5(canonical + key).
	 *
	 * @param array  $params Parameters (unslashed raw values).
	 * @param string $key    Merchant key.
	 */
	public static function sign_params( array $params, string $key ): string {
		$filtered = [];
		foreach ( $params as $name => $value ) {
			$name = (string) $name;
			if ( 'sign' === $name || 'sign_type' === $name || null === $value || '' === $value || is_array( $value ) || is_object( $value ) ) {
				continue;
			}
			if ( is_bool( $value ) ) {
				$value = $value ? '1' : '0';
			}
			$filtered[ $name ] = (string) $value;
		}
		ksort( $filtered, SORT_STRING );
		$parts = [];
		foreach ( $filtered as $name => $value ) {
			$parts[] = $name . '=' . $value;
		}
		return md5( implode( '&', $parts ) . $key );
	}

	public function create( array $order, string $return_url, string $notify_url ): array|WP_Error {
		if ( ! $this->enabled() ) {
			return new WP_Error( 'epay_disabled', '易支付未启用或配置不完整。' );
		}
		$base = $this->base_url();
		if ( '' === $base || ! GatewaySupport::is_http_url( $base ) ) {
			return new WP_Error( 'epay_config', '易支付网关地址配置无效。' );
		}
		$order_no = isset( $order['order_no'] ) ? trim( (string) $order['order_no'] ) : '';
		$amount   = isset( $order['payable_amount'] ) ? (int) $order['payable_amount'] : 0;
		if ( '' === $order_no || $amount <= 0 ) {
			return new WP_Error( 'invalid_order', '订单信息不完整，无法发起易支付。' );
		}
		$channel = strtolower( GatewaySupport::setting( 'epay_channel', 'alipay' ) );
		if ( ! in_array( $channel, [ 'alipay', 'wxpay', 'qqpay' ], true ) ) {
			return new WP_Error( 'epay_config', '易支付通道配置无效（仅支持 alipay / wxpay / qqpay）。' );
		}
		$name = GatewaySupport::truncate( (string) ( $order['title'] ?? '订单' ), 60 );
		if ( '' === $name ) {
			$name = '订单';
		}
		$params = [
			'pid'          => GatewaySupport::setting( 'epay_pid' ),
			'type'         => $channel,
			'out_trade_no' => $order_no,
			'notify_url'   => $notify_url,
			'return_url'   => GatewaySupport::with_return_route( $this->id(), $return_url ),
			'name'         => $name,
			'money'        => Money::plain( $amount ),
			'sign_type'    => 'MD5',
		];
		$params['sign'] = self::sign_params( $params, GatewaySupport::setting( 'epay_key' ) );
		$url            = $base . '/submit.php?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
		return [
			'type' => 'redirect',
			'url'  => $url,
		];
	}

	public function verify_notify(): array|WP_Error {
		$params = function_exists( 'wp_unslash' ) ? wp_unslash( $_POST ) : $_POST;
		if ( ! is_array( $params ) || ! isset( $params['sign'] ) ) {
			// Classic Rainbow Epay delivers notifications as GET; only reached
			// when the router filter lt_payment_allow_get_notify opts in.
			$get = function_exists( 'wp_unslash' ) ? wp_unslash( $_GET ) : $_GET;
			if ( is_array( $get ) && isset( $get['sign'] ) ) {
				foreach ( self::FRAMEWORK_KEYS as $key ) {
					unset( $get[ $key ] );
				}
				$params = $get;
			}
		}
		if ( ! is_array( $params ) || empty( $params ) ) {
			return new WP_Error( 'epay_invalid', '易支付回调数据为空。' );
		}
		return $this->parse_notify_params( $params );
	}

	/**
	 * Validate a notification parameter set (testable without HTTP).
	 *
	 * @param array $params Unslashed parameters (without framework keys).
	 * @return array|WP_Error
	 */
	public function parse_notify_params( array $params ): array|WP_Error {
		$pid = GatewaySupport::setting( 'epay_pid' );
		$key = GatewaySupport::setting( 'epay_key' );
		if ( '' === $pid || '' === $key || '' === $this->base_url() ) {
			return new WP_Error( 'epay_config', '易支付配置不完整，无法验证回调。' );
		}
		$clean = [];
		foreach ( $params as $name => $value ) {
			if ( is_array( $value ) || is_object( $value ) ) {
				return new WP_Error( 'epay_invalid', '易支付回调数据格式错误。' );
			}
			if ( null === $value ) {
				continue;
			}
			$clean[ (string) $name ] = is_bool( $value ) ? ( $value ? '1' : '0' ) : (string) $value;
		}
		if ( isset( $clean['sign_type'] ) && 'MD5' !== strtoupper( $clean['sign_type'] ) ) {
			return new WP_Error( 'epay_signature', '易支付签名类型不受支持。' );
		}
		$sign = isset( $clean['sign'] ) ? strtolower( trim( $clean['sign'] ) ) : '';
		if ( '' === $sign ) {
			return new WP_Error( 'epay_signature_missing', '缺少易支付签名信息。' );
		}
		if ( ! hash_equals( self::sign_params( $clean, $key ), $sign ) ) {
			return new WP_Error( 'epay_signature', '易支付回调签名验证失败。' );
		}
		if ( (string) ( $clean['pid'] ?? '' ) !== $pid ) {
			return new WP_Error( 'epay_merchant', '易支付商户号不匹配。' );
		}
		if ( 'TRADE_SUCCESS' !== (string) ( $clean['trade_status'] ?? '' ) ) {
			return new WP_Error( 'epay_not_paid', '易支付交易尚未成功。' );
		}
		$order_no = isset( $clean['out_trade_no'] ) ? trim( $clean['out_trade_no'] ) : '';
		if ( '' === $order_no ) {
			return new WP_Error( 'epay_invalid', '易支付回调缺少商户订单号。' );
		}
		$amount = Money::parse( (string) ( $clean['money'] ?? '' ) );
		if ( null === $amount || $amount <= 0 ) {
			return new WP_Error( 'epay_invalid', '易支付回调金额无效。' );
		}
		$txn_id = isset( $clean['trade_no'] ) ? trim( $clean['trade_no'] ) : '';
		if ( '' === $txn_id ) {
			return new WP_Error( 'epay_invalid', '易支付回调缺少交易号。' );
		}
		return [
			'order_no' => $order_no,
			'amount'   => $amount,
			'txn_id'   => $txn_id,
			'meta'     => [
				'channel'      => 'epay',
				'source'       => 'notify',
				'epay_type'    => (string) ( $clean['type'] ?? '' ),
				'trade_status' => 'TRADE_SUCCESS',
				'trade_no'     => $txn_id,
			],
		];
	}

	public function verify_return( array $query ): array|WP_Error {
		$query = function_exists( 'wp_unslash' ) ? wp_unslash( $query ) : $query;
		if ( ! is_array( $query ) || empty( $query ) ) {
			return new WP_Error( 'pending', '正在确认支付结果，请稍候刷新。' );
		}
		$pid  = GatewaySupport::setting( 'epay_pid' );
		$key  = GatewaySupport::setting( 'epay_key' );
		$base = $this->base_url();
		if ( '' === $pid || '' === $key || '' === $base ) {
			return new WP_Error( 'epay_config', '易支付配置不完整，无法确认支付结果。' );
		}
		$params = [];
		foreach ( $query as $name => $value ) {
			if ( in_array( (string) $name, self::FRAMEWORK_KEYS, true ) ) {
				continue;
			}
			if ( is_array( $value ) || is_object( $value ) ) {
				return new WP_Error( 'epay_invalid', '易支付返回数据格式错误。' );
			}
			$params[ (string) $name ] = is_bool( $value ) ? ( $value ? '1' : '0' ) : (string) $value;
		}
		$hint       = isset( $query['lt_order'] ) && is_string( $query['lt_order'] ) ? trim( $query['lt_order'] ) : '';
		$signed     = isset( $params['sign'] ) && '' !== $params['sign'];
		$order_no   = isset( $params['out_trade_no'] ) ? trim( $params['out_trade_no'] ) : '';
		$return_pay = null;
		if ( $signed ) {
			if ( isset( $params['sign_type'] ) && 'MD5' !== strtoupper( $params['sign_type'] ) ) {
				return new WP_Error( 'epay_signature', '易支付返回信息签名类型不受支持。' );
			}
			if ( ! hash_equals( self::sign_params( $params, $key ), strtolower( trim( $params['sign'] ) ) ) ) {
				return new WP_Error( 'epay_signature', '易支付返回信息签名验证失败。' );
			}
			if ( isset( $params['pid'] ) && (string) $params['pid'] !== $pid ) {
				return new WP_Error( 'epay_merchant', '易支付商户号不匹配。' );
			}
			if ( isset( $params['money'] ) ) {
				$return_pay = Money::parse( (string) $params['money'] );
			}
			if ( '' === $order_no ) {
				$order_no = $hint;
			}
		} else {
			// No gateway signature present: only use the order number as a
			// lookup hint for the authenticated query API.
			$order_no = '' !== $order_no ? $order_no : $hint;
		}
		if ( '' === $order_no ) {
			return new WP_Error( 'pending', '正在确认支付结果，请稍候刷新。' );
		}
		$result = $this->query_order( $order_no, $pid, $key, $base );
		if ( is_wp_error( $result ) ) {
			$code = $result->get_error_code();
			if ( in_array( $code, [ 'epay_merchant', 'epay_mismatch', 'epay_config' ], true ) ) {
				return $result;
			}
			return new WP_Error( 'pending', '正在确认支付结果，请稍候刷新。' );
		}
		$d    = $result['data'];
		$paid = '1' === (string) ( $d['status'] ?? '' ) || in_array( (string) ( $d['trade_status'] ?? '' ), [ 'TRADE_SUCCESS', 'TRADE_FINISHED' ], true );
		if ( ! $paid ) {
			return new WP_Error( 'pending', '支付尚未完成，请稍候刷新。' );
		}
		$amount = Money::parse( (string) ( $d['money'] ?? '' ) );
		if ( null === $amount || $amount <= 0 ) {
			return new WP_Error( 'pending', '正在确认支付结果，请稍候刷新。' );
		}
		if ( $signed && null !== $return_pay && $return_pay > 0 && $return_pay !== $amount ) {
			return new WP_Error( 'epay_mismatch', '易支付金额校验失败。' );
		}
		$txn_id = isset( $d['trade_no'] ) ? trim( (string) $d['trade_no'] ) : '';
		if ( '' === $txn_id ) {
			$txn_id = isset( $params['trade_no'] ) ? trim( (string) $params['trade_no'] ) : '';
		}
		if ( '' === $txn_id ) {
			$txn_id = 'epay:' . $order_no;
		}
		return [
			'order_no' => $order_no,
			'amount'   => $amount,
			'txn_id'   => $txn_id,
			'meta'     => [
				'channel'      => 'epay',
				'source'       => 'query',
				'epay_type'    => (string) ( $d['type'] ?? $params['type'] ?? '' ),
				'trade_status' => 'TRADE_SUCCESS',
				'trade_no'     => $txn_id,
			],
		];
	}

	/**
	 * Query one order via api.php?act=order (pid + key + out_trade_no).
	 *
	 * @param string $order_no Order number.
	 * @param string $pid      Merchant id.
	 * @param string $key      Merchant key (never logged / never echoed).
	 * @param string $base     Gateway base URL.
	 * @return array{data:array}|WP_Error
	 */
	private function query_order( string $order_no, string $pid, string $key, string $base ): array|WP_Error {
		$url = add_query_arg(
			[
				'act'          => 'order',
				'pid'          => $pid,
				'key'          => $key,
				'out_trade_no' => $order_no,
			],
			$base . '/api.php'
		);
		$res = GatewaySupport::http(
			'GET',
			$url,
			[
				'headers' => [ 'Accept' => 'application/json' ],
			]
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$json = $res['json'];
		if ( ! is_array( $json ) ) {
			return new WP_Error( 'epay_query_failed', '易支付查单返回数据格式异常。' );
		}
		if ( '1' !== (string) ( $json['code'] ?? '' ) ) {
			return new WP_Error( 'epay_query_failed', '易支付查单失败。' );
		}
		$d = isset( $json['data'] ) && is_array( $json['data'] ) ? $json['data'] : $json;
		if ( isset( $d['out_trade_no'] ) && '' !== (string) $d['out_trade_no'] && (string) $d['out_trade_no'] !== $order_no ) {
			return new WP_Error( 'epay_mismatch', '易支付查单订单号不匹配。' );
		}
		if ( isset( $d['pid'] ) && (string) $d['pid'] !== $pid ) {
			return new WP_Error( 'epay_merchant', '易支付查单商户号不匹配。' );
		}
		return [ 'data' => $d ];
	}

	public function notify_reply( bool $ok ): void {
		echo $ok ? 'success' : 'fail';
	}
}
