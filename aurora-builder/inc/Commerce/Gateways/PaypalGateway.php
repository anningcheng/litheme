<?php
/**
 * PayPal Orders v2 支付网关（CAPTURE 意图）。
 *
 * - create()：获取 OAuth2 client_credentials 令牌（缓存在临时缓存中），然后
 *   POST /v2/checkout/orders，intent=CAPTURE；使用 paypal_exchange_rate
 *   将订单的人民币应付金额换算为 USD 金额，custom_id 与
 *   invoice_id = order_no，设置 application_context 的 return/cancel URL，
 *   并设置 user_action=PAY_NOW；返回 approve 链接作为重定向地址。
 * - verify_return()：捕获 PayPal 订单款项（通过确定性的
 *   PayPal-Request-Id 保证幂等；若已捕获则回退为读取订单），
 *   要求状态为 COMPLETED、custom_id === 本地 order_no、币种为 USD 且
 *   USD 金额符合预期，然后上报本地 CNY 应付金额，以便
 *   路由器进行同币种比对。金额绝不取自外币数值。
 * - 未实现 Webhook；捕获幂等性是判断结果的最终依据。
 *
 * @package Litheme\Commerce
 */

namespace Litheme\Commerce\Gateways;

use Litheme\Commerce\Money;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class PaypalGateway implements Gateway {
	private const LIVE_BASE    = 'https://api-m.paypal.com';
	private const SANDBOX_BASE = 'https://api-m.sandbox.paypal.com';

	public function id(): string {
		return 'paypal';
	}

	public function label(): string {
		return 'PayPal';
	}

	public function description(): string {
		return '使用 PayPal 支付（按汇率折算为 USD 结算）。';
	}

	private function client_id(): string {
		return GatewaySupport::setting( 'paypal_client_id' );
	}

	private function secret(): string {
		return GatewaySupport::setting( 'paypal_secret' );
	}

	private function is_live(): bool {
		return 'live' === strtolower( GatewaySupport::setting( 'paypal_mode', 'sandbox' ) );
	}

	private function api_base(): string {
		return $this->is_live() ? self::LIVE_BASE : self::SANDBOX_BASE;
	}

	private function rate(): float {
		$rate = GatewaySupport::setting( 'paypal_exchange_rate', '7.2' );
		return is_numeric( $rate ) ? (float) $rate : 0.0;
	}

	private function configured(): bool {
		return '' !== $this->client_id() && '' !== $this->secret() && $this->rate() > 0;
	}

	public function enabled(): bool {
		return GatewaySupport::flag( 'pay_paypal' ) && $this->configured();
	}

	/**
	 * 获取（或复用）OAuth2 访问令牌。
	 *
	 * @return string|WP_Error
	 */
	private function token(): string|WP_Error {
		$cache_key = 'lt_paypal_token_' . md5( ( $this->is_live() ? 'live' : 'sandbox' ) . '|' . $this->client_id() );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && ! empty( $cached['token'] ) && (int) ( $cached['expires'] ?? 0 ) > time() + 30 ) {
			return (string) $cached['token'];
		}
		$res = GatewaySupport::http(
			'POST',
			$this->api_base() . '/v1/oauth2/token',
			[
				'headers' => [
					'Authorization' => 'Basic ' . base64_encode( $this->client_id() . ':' . $this->secret() ),
					'Content-Type'  => 'application/x-www-form-urlencoded',
					'Accept'        => 'application/json',
				],
				'body'    => 'grant_type=client_credentials',
			]
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'paypal_auth', 'PayPal 认证失败：无法连接 PayPal 服务，请稍后重试。' );
		}
		$json = is_array( $res['json'] ) ? $res['json'] : null;
		if ( $res['status'] < 200 || $res['status'] >= 300 || null === $json || empty( $json['access_token'] ) || ! is_string( $json['access_token'] ) ) {
			return new WP_Error( 'paypal_auth', 'PayPal 认证失败：' . self::api_error( $res, '请检查 Client ID 与 Secret。' ) );
		}
		$token     = (string) $json['access_token'];
		$expires_in = (int) ( $json['expires_in'] ?? 0 );
		if ( $expires_in > 60 ) {
			set_transient( $cache_key, [ 'token' => $token, 'expires' => time() + $expires_in ], $expires_in - 60 );
		}
		return $token;
	}

	/**
	 * 带认证的 PayPal REST 调用。
	 *
	 * @param string     $method        GET|POST。
	 * @param string     $path          以 / 开头的路径。
	 * @param string     $token         Bearer 令牌。
	 * @param array|null $payload       POST 请求的 JSON 载荷。
	 * @param array      $extra_headers 额外请求头。
	 * @return array|WP_Error
	 */
	private function api_request( string $method, string $path, string $token, ?array $payload = null, array $extra_headers = [] ): array|WP_Error {
		$headers = array_merge(
			[
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
				'Prefer'        => 'return=representation',
			],
			$extra_headers
		);
		$args = [ 'headers' => $headers ];
		if ( 'POST' === $method ) {
			$body         = null === $payload ? '{}' : wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$args['body'] = is_string( $body ) ? $body : '{}';
		}
		return GatewaySupport::http( $method, $this->api_base() . $path, $args );
	}

	/**
	 * @param array $json   解码后的 PayPal 响应。
	 * @return string|null approve / payer-action 链接。
	 */
	private static function approve_link( array $json ): ?string {
		$links = isset( $json['links'] ) && is_array( $json['links'] ) ? $json['links'] : [];
		foreach ( $links as $link ) {
			if ( ! is_array( $link ) ) {
				continue;
			}
			$rel  = (string) ( $link['rel'] ?? '' );
			$href = isset( $link['href'] ) && is_string( $link['href'] ) ? trim( $link['href'] ) : '';
			if ( in_array( $rel, [ 'approve', 'payer-action' ], true ) && '' !== $href && GatewaySupport::is_http_url( $href ) ) {
				return $href;
			}
		}
		return null;
	}

	/** 取消 URL（收银台页面，绝不抛出异常）。 */
	private function cancel_url( array $order ): string {
		try {
			if ( class_exists( '\Litheme\Commerce\Orders' ) && ! empty( $order['order_no'] ) ) {
				return (string) \Litheme\Commerce\Orders::checkout_url( $order );
			}
		} catch ( \Throwable $e ) {
			// 忽略异常，继续回退。
		}
		return home_url( '/' );
	}

	public function create( array $order, string $return_url, string $notify_url ): array|WP_Error {
		if ( ! $this->enabled() ) {
			return new WP_Error( 'paypal_disabled', 'PayPal 支付未启用或配置不完整。' );
		}
		$order_no = isset( $order['order_no'] ) ? trim( (string) $order['order_no'] ) : '';
		$amount   = isset( $order['payable_amount'] ) ? (int) $order['payable_amount'] : 0;
		$rate     = $this->rate();
		if ( '' === $order_no || $amount <= 0 ) {
			return new WP_Error( 'invalid_order', '订单信息不完整，无法发起 PayPal 支付。' );
		}
		if ( $rate <= 0 ) {
			return new WP_Error( 'paypal_config', 'PayPal 汇率配置无效，请检查配置。' );
		}
		// 人民币分 /（每 1 美元对应的人民币数）= 美元分；四舍五入到分。
		$usd_cents = (int) round( $amount / $rate );
		if ( $usd_cents < 1 ) {
			return new WP_Error( 'paypal_amount_too_small', '订单金额过小，无法使用 PayPal 支付，请选择其他支付方式。' );
		}
		$usd   = Money::plain( $usd_cents );
		$token = $this->token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$meta       = isset( $order['meta'] ) && is_array( $order['meta'] ) ? $order['meta'] : [];
		$attempt    = (int) ( $meta['paypal_attempts'] ?? 0 ) + 1;
		// invoice_id 对每个商户必须唯一；custom_id 始终为 order_no。
		$invoice_id = 1 === $attempt ? $order_no : $order_no . '-' . $attempt;
		$brand      = GatewaySupport::truncate( GatewaySupport::setting( 'paypal_brand_name', '' ) ?: (string) get_bloginfo( 'name' ), 60 );
		if ( '' === $brand ) {
			$brand = 'Litheme';
		}
		$description = GatewaySupport::truncate( (string) ( $order['title'] ?? '订单' ), 120 );
		if ( '' === $description ) {
			$description = '订单';
		}
		$cancel = add_query_arg( 'paypal_cancel', '1', $this->cancel_url( $order ) );
		$payload = [
			'intent'              => 'CAPTURE',
			'purchase_units'      => [
				[
					'reference_id' => 'default',
					'custom_id'    => $order_no,
					'invoice_id'   => $invoice_id,
					'description'  => $description,
					'amount'       => [
						'currency_code' => 'USD',
						'value'         => $usd,
					],
				],
			],
			'application_context' => [
				'brand_name'          => $brand,
				'locale'              => 'zh-CN',
				'shipping_preference' => 'NO_SHIPPING',
				'user_action'         => 'PAY_NOW',
				'return_url'          => GatewaySupport::with_return_route( $this->id(), $return_url ),
				'cancel_url'          => $cancel,
			],
		];
		$res = $this->api_request(
			'POST',
			'/v2/checkout/orders',
			$token,
			$payload,
			[ 'PayPal-Request-Id' => substr( 'create_' . $order_no . '_' . $attempt, 0, 38 ) ]
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'paypal_error', 'PayPal 下单失败：无法连接 PayPal 服务，请稍后重试。' );
		}
		$json = is_array( $res['json'] ) ? $res['json'] : null;
		if ( $res['status'] < 200 || $res['status'] >= 300 || null === $json ) {
			return new WP_Error( 'paypal_error', 'PayPal 下单失败：' . self::api_error( $res, '请稍后重试。' ) );
		}
		$paypal_id = isset( $json['id'] ) && is_string( $json['id'] ) ? trim( $json['id'] ) : '';
		$approve   = self::approve_link( $json );
		if ( '' === $paypal_id || null === $approve ) {
			return new WP_Error( 'paypal_error', 'PayPal 下单失败：未返回有效的付款链接。' );
		}
		try {
			if ( ! empty( $order['id'] ) && class_exists( '\Litheme\Commerce\Orders' ) ) {
				\Litheme\Commerce\Orders::refresh_meta(
					(int) $order['id'],
					[
						'paypal_order_id' => $paypal_id,
						'paypal_attempts' => $attempt,
						'paypal_usd'      => $usd,
						'paypal_rate'     => (string) $rate,
					]
				);
			}
		} catch ( \Throwable $e ) {
			// 元数据持久化采用尽力而为的方式；捕获流程会重新推导金额。
		}
		return [
			'type' => 'redirect',
			'url'  => $approve,
		];
	}

	public function verify_notify(): array|WP_Error {
		// 未实现 PayPal Webhook（按契约，捕获幂等性是
		// 判断结果的最终依据）；绝不把未验签的 Webhook 当作支付成功。
		return new WP_Error( 'paypal_unsupported', 'PayPal 不支持未验签的异步通知。' );
	}

	public function verify_return( array $query ): array|WP_Error {
		$query = function_exists( 'wp_unslash' ) ? wp_unslash( $query ) : $query;
		$token = isset( $query['token'] ) && is_string( $query['token'] ) ? trim( $query['token'] ) : '';
		if ( '' === $token || ! preg_match( '/^[A-Za-z0-9\-_]{3,64}$/', $token ) ) {
			return new WP_Error( 'paypal_invalid', 'PayPal 返回缺少有效的订单令牌。' );
		}
		if ( ! $this->configured() ) {
			return new WP_Error( 'paypal_config', 'PayPal 支付配置不完整，无法确认支付结果。' );
		}
		$hint_order_no = isset( $query['lt_order'] ) && is_string( $query['lt_order'] ) ? trim( $query['lt_order'] ) : '';
		$hint_order    = null;
		if ( '' !== $hint_order_no && class_exists( '\Litheme\Commerce\Orders' ) ) {
			$hint_order = \Litheme\Commerce\Orders::get_by_no( $hint_order_no );
			if ( is_array( $hint_order ) && isset( $query['key'] ) && is_string( $query['key'] ) && '' !== $query['key'] ) {
				if ( empty( $hint_order['access_key'] ) || ! hash_equals( (string) $hint_order['access_key'], (string) $query['key'] ) ) {
					return new WP_Error( 'paypal_invalid', 'PayPal 返回的订单校验信息不匹配。' );
				}
			}
		}
		$access_token = $this->token();
		if ( is_wp_error( $access_token ) ) {
			return $access_token;
		}
		$order_path = '/v2/checkout/orders/' . rawurlencode( $token );
		// 确定性的幂等键使重复回跳保持安全。
		$capture = $this->api_request(
			'POST',
			$order_path . '/capture',
			$access_token,
			null,
			[ 'PayPal-Request-Id' => 'cap_' . substr( hash( 'sha256', $token ), 0, 32 ) ]
		);
		$json = null;
		if ( ! is_wp_error( $capture ) && is_array( $capture['json'] ) && $capture['status'] >= 200 && $capture['status'] < 300 && 'COMPLETED' === (string) ( $capture['json']['status'] ?? '' ) ) {
			$json = $capture['json'];
		}
		$order_state = '';
		if ( null === $json || ! self::has_custom_id( $json ) ) {
			// 已在之前的回跳中捕获，或捕获尚未完成：
			// 从 PayPal 读取权威的订单状态。
			$read = $this->api_request( 'GET', $order_path, $access_token );
			if ( ! is_wp_error( $read ) && is_array( $read['json'] ) && $read['status'] >= 200 && $read['status'] < 300 ) {
				$order_state = (string) ( $read['json']['status'] ?? '' );
				if ( 'COMPLETED' === $order_state ) {
					$json = $read['json'];
				}
			}
		}
		if ( null === $json || 'COMPLETED' !== (string) ( $json['status'] ?? '' ) ) {
			if ( in_array( $order_state, [ 'CREATED', 'SAVED', 'APPROVED', 'PAYER_ACTION_REQUIRED', 'VOIDED' ], true ) ) {
				return new WP_Error( 'pending', 'PayPal 付款尚未完成，请稍候刷新。' );
			}
			if ( is_wp_error( $capture ) ) {
				return new WP_Error( 'pending', '正在确认 PayPal 付款结果，请稍候刷新。' );
			}
			if ( $capture['status'] >= 400 && $capture['status'] < 500 ) {
				return new WP_Error( 'paypal_capture_failed', 'PayPal 付款确认失败：' . self::api_error( $capture, '请稍后重试。' ) );
			}
			return new WP_Error( 'pending', '正在确认 PayPal 付款结果，请稍候刷新。' );
		}

		$units = isset( $json['purchase_units'] ) && is_array( $json['purchase_units'] ) ? $json['purchase_units'] : [];
		$unit  = isset( $units[0] ) && is_array( $units[0] ) ? $units[0] : [];
		$custom_id = isset( $unit['custom_id'] ) && is_string( $unit['custom_id'] ) ? trim( $unit['custom_id'] ) : '';
		$invoice_id = isset( $unit['invoice_id'] ) && is_string( $unit['invoice_id'] ) ? trim( $unit['invoice_id'] ) : '';
		if ( '' === $custom_id ) {
			return new WP_Error( 'paypal_invalid', 'PayPal 返回未包含商户订单号。' );
		}
		if ( '' !== $hint_order_no && $custom_id !== $hint_order_no ) {
			return new WP_Error( 'paypal_mismatch', 'PayPal 订单号校验失败。' );
		}
		if ( '' !== $invoice_id && $invoice_id !== $custom_id && ! str_starts_with( $invoice_id, $custom_id . '-' ) ) {
			return new WP_Error( 'paypal_mismatch', 'PayPal 发票号校验失败。' );
		}
		try {
			$order = ( is_array( $hint_order ) && (string) ( $hint_order['order_no'] ?? '' ) === $custom_id )
				? $hint_order
				: \Litheme\Commerce\Orders::get_by_no( $custom_id );
		} catch ( \Throwable $e ) {
			$order = null;
		}
		if ( ! is_array( $order ) ) {
			return new WP_Error( 'order_not_found', '订单不存在。' );
		}
		$unit_amount = isset( $unit['amount'] ) && is_array( $unit['amount'] ) ? $unit['amount'] : [];
		$currency    = isset( $unit_amount['currency_code'] ) ? strtoupper( (string) $unit_amount['currency_code'] ) : '';
		$value       = isset( $unit_amount['value'] ) ? (string) $unit_amount['value'] : '';
		if ( 'USD' !== $currency ) {
			return new WP_Error( 'paypal_mismatch', 'PayPal 支付币种不匹配。' );
		}
		$paid_usd_cents = Money::parse( $value );
		if ( null === $paid_usd_cents ) {
			return new WP_Error( 'paypal_mismatch', 'PayPal 支付金额无效。' );
		}
		$local_meta = isset( $order['meta'] ) && is_array( $order['meta'] ) ? $order['meta'] : [];
		if ( ! empty( $local_meta['paypal_usd'] ) && is_string( $local_meta['paypal_usd'] ) ) {
			$expected_usd = $local_meta['paypal_usd'];
		} else {
			$rate = $this->rate();
			if ( $rate <= 0 ) {
				return new WP_Error( 'paypal_config', 'PayPal 汇率配置无效，无法核对支付金额。' );
			}
			$expected_usd = Money::plain( (int) round( ( (int) $order['payable_amount'] ) / $rate ) );
		}
		$expected_usd_cents = Money::parse( $expected_usd );
		if ( null === $expected_usd_cents || $expected_usd_cents !== $paid_usd_cents ) {
			return new WP_Error( 'amount_mismatch', 'PayPal 支付金额与订单不一致。' );
		}
		$captures = isset( $unit['payments']['captures'] ) && is_array( $unit['payments']['captures'] ) ? $unit['payments']['captures'] : [];
		$capture  = isset( $captures[0] ) && is_array( $captures[0] ) ? $captures[0] : [];
		$cap_stat = isset( $capture['status'] ) ? (string) $capture['status'] : '';
		if ( '' !== $cap_stat && 'COMPLETED' !== $cap_stat ) {
			return new WP_Error( 'pending', 'PayPal 付款尚未完成，请稍候刷新。' );
		}
		$capture_id = isset( $capture['id'] ) && is_string( $capture['id'] ) ? trim( $capture['id'] ) : '';
		$txn_id     = '' !== $capture_id ? $capture_id : 'paypal:' . $token;
		return [
			'order_no' => $custom_id,
			// 上报权威的本地 CNY 应付金额（绝不使用 USD 金额）。
			'amount'   => (int) $order['payable_amount'],
			'txn_id'   => $txn_id,
			'meta'     => [
				'channel'         => 'paypal',
				'source'          => 'capture',
				'status'          => 'COMPLETED',
				'paypal_order_id' => $token,
				'capture_id'      => $capture_id,
				'currency'        => 'USD',
				'usd_amount'      => Money::plain( $paid_usd_cents ),
			],
		];
	}

	/**
	 * 判断第一个购买单元是否携带 custom_id。
	 *
	 * @param array $json PayPal 订单/捕获响应。
	 */
	private static function has_custom_id( array $json ): bool {
		$units = isset( $json['purchase_units'] ) && is_array( $json['purchase_units'] ) ? $json['purchase_units'] : [];
		$unit  = isset( $units[0] ) && is_array( $units[0] ) ? $units[0] : [];
		return ! empty( $unit['custom_id'] ) && is_string( $unit['custom_id'] );
	}

	/**
	 * 从 PayPal 响应中提取安全的错误描述。
	 *
	 * @param array  $res      GatewaySupport::http() 的结果。
	 * @param string $fallback 回退文本。
	 */
	private static function api_error( array $res, string $fallback ): string {
		$json = isset( $res['json'] ) && is_array( $res['json'] ) ? $res['json'] : [];
		$text = '';
		if ( isset( $json['details'][0]['description'] ) && is_scalar( $json['details'][0]['description'] ) ) {
			$text = (string) $json['details'][0]['description'];
		} elseif ( isset( $json['error_description'] ) && is_scalar( $json['error_description'] ) ) {
			$text = (string) $json['error_description'];
		} elseif ( isset( $json['message'] ) && is_scalar( $json['message'] ) ) {
			$text = (string) $json['message'];
		} elseif ( isset( $json['name'] ) && is_scalar( $json['name'] ) ) {
			$text = (string) $json['name'];
		}
		$text = GatewaySupport::snippet( $text, 140 );
		return '' !== $text ? $text : $fallback;
	}

	public function notify_reply( bool $ok ): void {
		if ( ! headers_sent() && function_exists( 'status_header' ) ) {
			status_header( $ok ? 200 : 400 );
		}
		echo $ok ? 'OK' : 'FAIL';
	}
}
