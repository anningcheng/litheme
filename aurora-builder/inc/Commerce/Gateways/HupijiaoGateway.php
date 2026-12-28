<?php
/**
 * Hupijiao / XunhuPay（虎皮椒）个人微信与支付宝支付网关。
 *
 * API 版本：v1.1（已对照官方文档
 * https://www.xunhupay.com/doc/api/pay.html 和 /doc/api/search.html，以及
 * 官方 PHP SDK / xunhuweb/xunhupay_skill 参考，核对时间 2026 年 12 月）：
 *
 * - 创建：向 `hupijiao_gateway`（默认
 *   https://api.xunhupay.com/payment/do.html）POST JSON，包含 version、appid、
 *   trade_order_id、total_fee（元）、title、time、notify_url、return_url、
 *   callback_url、nonce_str、hash。响应包含 errcode/errmsg/hash，以及
 *   url（移动端支付页）和 url_qrcode（PC 端二维码图片）；部分部署会将
 *   它们嵌套在 `data` 下。MD5 签名 = md5(对非空参数按 ksort 排序后的 "k=v&..."，
 *   排除 hash，再直接拼接 secret)。
 * - 重要：当前 v1.1 没有 `type` / `payment` 请求参数。
 *   支付渠道绑定在 APPID 上（微信与支付宝渠道使用
 *   不同的 APPID）。因此每个网关 ID 会优先读取各自的凭据：
 *   微信渠道使用 hupijiao_wechat_appid / hupijiao_wechat_secret，
 *   支付宝渠道使用 hupijiao_alipay_appid / hupijiao_alipay_secret；
 *   按渠道的值为空时回退到共享的旧配置键
 *   hupijiao_appid / hupijiao_secret，确保现有配置继续可用。
 * - 通知：POST application/x-www-form-urlencoded；校验 hash、appid、
 *   status=OD、trade_order_id、total_fee；回复 `success`。
 * - 查询：以表单编码 POST 到 /payment/query.html，携带 appid、
 *   out_trade_order、time、nonce_str、hash；响应 errcode=0 且包含
 *   data.status（OD=已支付，WP=待处理，CD=已取消）。
 * - verify_return()：校验带签名的回跳参数（如有），并始终通过带认证的
 *   查询接口确认；绝不信任原始 GET 参数。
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
		// 按渠道配置的 APPID/Secret（在 XunhuPay 中，微信与支付宝渠道使用
		// 独立的 APPID）。值为空时会回退到共享的旧配置键。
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

	/** 根据配置的 do.html URL 推导查询接口地址。 */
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
	 * XunhuPay 哈希：对非空 "k=v" 键值对按 ASCII 排序后用 "&" 拼接，
	 * （排除 `hash`）计算 MD5，并在末尾不带分隔符地追加密钥。
	 *
	 * @param array  $params 参数。
	 * @param string $secret 应用密钥。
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

	/** 判断是否所有值都是标量（因而整个载荷本身可计算哈希）。 */
	private static function is_flat( array $params ): bool {
		foreach ( $params as $value ) {
			if ( is_array( $value ) || is_object( $value ) ) {
				return false;
			}
		}
		return true;
	}

	/** 收银台/取消 URL 辅助方法（绝不抛出异常）。 */
	private function cancel_url( array $order ): string {
		try {
			if ( class_exists( '\Litheme\Commerce\Orders' ) && ! empty( $order['order_no'] ) ) {
				return (string) \Litheme\Commerce\Orders::checkout_url( $order );
			}
		} catch ( \Throwable $e ) {
			// 回退到首页 URL。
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
		// 当响应载荷为扁平结构（经典格式）时校验响应签名。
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
		// PC 端：url_qrcode 是用于展示/扫码的二维码图片 URL；移动端：url 是收银台页面。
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
			// 兼容以 GET 方式投递回调的网关或面板；路由器
			// 默认会拦截 GET（参见过滤器 lt_payment_allow_get_notify）。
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
	 * 校验通知 / 带签名的同步回跳参数集（无需发起 HTTP 请求即可测试）。
	 *
	 * @param array $params 未去除反斜杠转义的参数。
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
	 * 通过带认证的查询接口查询订单状态。
	 *
	 * @param string $order_no 商户订单号。
	 * @return array|WP_Error 解码后的响应，包含 `data` 数组。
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
		// 官方 SDK 的 query.php 以 form-urlencoded（而非 JSON）向 query.html 发送 POST 请求。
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
		// 扁平响应可以进行哈希校验；嵌套的 `data` 载荷则依赖
		// 带认证的 TLS 通道（XunhuPay 并未文档化嵌套数据的哈希规范化方式，
		// 因此据此拒绝响应可能误伤合法回复）。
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
				// 签名有效但状态尚未变为 OD：继续走查询 API。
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
			// 未签名的参数仅作为下方带认证的查询 API 的
			// 查询提示；它们绝不会将任何订单标记为已支付。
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
				// 回跳参数已通过签名校验且状态为 OD；查询
				// 接口不可达时，绝不能丢弃这一有效确认。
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
			// 在部分部署环境中，查询 API 只保证返回 status/open_order_id；
			// 此时回退到本地应付金额（路由器
			// 仍会将其与订单行进行比对）。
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
	 * 移除 Hupijiao 合并到 return_url 中的、我们自己的路由 / 订单页
	 * 查询参数，从而仅保留网关签名过的字段。
	 *
	 * @param array $query 查询参数。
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
