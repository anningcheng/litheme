<?php
/**
 * 统一的支付回调路由器：notify / return / status。
 *
 * 安全规则：
 * - 绝不会仅凭未校验的参数将订单标记为已支付。每个网关在返回结果前都会校验
 *   签名、向网关查询或执行支付捕获，而本路由器还会再次检查：订单存在，
 *   amount === order.payable_amount（人民币分），然后调用 Orders::mark_paid()
 *   （对已支付订单幂等）。
 * - notify 默认只接受 POST（GET → 405）。经典 Epay 可能通过 GET 投递通知；
 *   站点可通过过滤器 `lt_payment_allow_get_notify`（默认 false）按网关选择启用。
 * - status 需要订单的 access_key，或已登录的订单所属用户。
 *
 * @package Litheme\Commerce
 */

namespace Litheme\Commerce;

use Litheme\Commerce\Gateways\Manager;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class PaymentRouter {
	private static bool $booted = false;

	/** 注册前台路由处理器（幂等）。 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'template_redirect', [ self::class, 'handle' ], 0 );
	}

	/** template_redirect 回调：分发并终止请求。 */
	public static function handle(): void {
		if ( ! isset( $_GET['lt_payment'] ) || ! is_string( $_GET['lt_payment'] ) ) {
			return;
		}
		$raw    = function_exists( 'wp_unslash' ) ? (string) wp_unslash( $_GET['lt_payment'] ) : (string) $_GET['lt_payment'];
		$action = strtolower( trim( $raw ) );
		if ( ! in_array( $action, [ 'notify', 'return', 'status' ], true ) ) {
			return;
		}
		self::dispatch( $action );
		exit;
	}

	/**
	 * 路由一个动作。不会退出，因此可由测试或 CLI 调用。
	 *
	 * @param string $action notify|return|status。
	 */
	public static function dispatch( string $action ): void {
		$action = strtolower( trim( $action ) );
		if ( 'notify' === $action ) {
			self::handle_notify();
			return;
		}
		if ( 'return' === $action ) {
			self::handle_return();
			return;
		}
		if ( 'status' === $action ) {
			self::handle_status();
		}
	}

	/**
	 * 向支付日志追加一行记录。日志记录绝不能中断支付流程。
	 *
	 * @param string       $gateway    支付网关 ID。
	 * @param string       $order_no   订单号（未校验时为空字符串 ''）。
	 * @param string       $event_type 简短事件名称。
	 * @param mixed        $payload    数组或字符串载荷（绝不包含密钥等敏感信息）。
	 */
	public static function log( string $gateway, string $order_no, string $event_type, mixed $payload ): void {
		global $wpdb;
		try {
			$table      = Db::table( 'payment_log' );
			$gateway    = substr( (string) preg_replace( '/[^a-z0-9_]/', '', strtolower( $gateway ) ), 0, 32 );
			$order_no   = substr( (string) $order_no, 0, 32 );
			$event_type = substr( (string) $event_type, 0, 32 );
			if ( is_string( $payload ) ) {
				$json = $payload;
			} else {
				$flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
				if ( defined( 'JSON_INVALID_UTF8_SUBSTITUTE' ) ) {
					$flags |= JSON_INVALID_UTF8_SUBSTITUTE;
				}
				$encoded = wp_json_encode( $payload, $flags );
				$json    = is_string( $encoded ) ? $encoded : '';
			}
			if ( strlen( $json ) > 60000 ) {
				$json = substr( $json, 0, 60000 );
			}
			$suppress = $wpdb->suppress_errors( true );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- 专用审计表，不使用缓存。
			$wpdb->insert(
				$table,
				[
					'gateway'    => $gateway,
					'order_no'   => $order_no,
					'event_type' => $event_type,
					'payload'    => $json,
					'created_at' => Db::now(),
				],
				[ '%s', '%s', '%s', '%s', '%s' ]
			);
			$wpdb->suppress_errors( $suppress );
		} catch ( \Throwable $e ) {
			// 日志记录失败绝不向外传播。
		}
	}

	/** 处理异步通知（除非经过滤器放行，否则仅接受 POST）。 */
	private static function handle_notify(): void {
		$gateway_id = self::gateway_id_from_request();
		$method     = self::request_method();
		$allow_get  = (bool) apply_filters( 'lt_payment_allow_get_notify', false, $gateway_id );
		if ( 'POST' !== $method && ! ( $allow_get && 'GET' === $method ) ) {
			self::send_text(
				405,
				'Method Not Allowed',
				[
					'Allow' => 'POST',
				]
			);
			return;
		}
		$gateway = '' === $gateway_id ? null : Manager::get( $gateway_id );
		if ( $gateway ) {
			$gateway_id = $gateway->id();
		}
		// 原始请求审计（在解析前记录，便于发现格式错误的回调）。
		$raw = [
			'method' => $method,
			'get'    => self::redact( $_GET ),
			'post'   => self::redact( $_POST ),
		];
		$body = self::raw_body();
		if ( '' !== $body ) {
			$raw['body'] = substr( $body, 0, 20000 );
		}
		$content_type = isset( $_SERVER['CONTENT_TYPE'] ) && is_string( $_SERVER['CONTENT_TYPE'] ) ? $_SERVER['CONTENT_TYPE'] : '';
		if ( '' !== $content_type ) {
			$raw['content_type'] = substr( $content_type, 0, 120 );
		}
		self::log( $gateway_id, '', 'notify_request', $raw );
		if ( ! $gateway ) {
			self::log( $gateway_id, '', 'notify_invalid_gateway', [] );
			self::send_text( 404, 'fail' );
			return;
		}
		try {
			$verified = $gateway->verify_notify();
		} catch ( \Throwable $e ) {
			$verified = new WP_Error( 'gateway_exception', '支付回调处理异常。' );
			self::log( $gateway_id, '', 'notify_exception', [ 'message' => self::snippet( $e->getMessage() ) ] );
		}
		if ( is_wp_error( $verified ) ) {
			self::log(
				$gateway_id,
				'',
				'notify_invalid',
				[
					'code'    => $verified->get_error_code(),
					'message' => $verified->get_error_message(),
				]
			);
			$gateway->notify_reply( false );
			return;
		}
		$parsed = self::parse_verified( $verified );
		if ( is_wp_error( $parsed ) ) {
			self::log(
				$gateway_id,
				'',
				'notify_invalid',
				[
					'code'    => $parsed->get_error_code(),
					'message' => $parsed->get_error_message(),
				]
			);
			$gateway->notify_reply( false );
			return;
		}
		$order = self::find_order( $parsed['order_no'] );
		if ( ! $order ) {
			self::log( $gateway_id, $parsed['order_no'], 'notify_order_not_found', [ 'txn_id' => $parsed['txn_id'] ] );
			$gateway->notify_reply( false );
			return;
		}
		if ( (int) $order['payable_amount'] !== (int) $parsed['amount'] ) {
			self::log(
				$gateway_id,
				$parsed['order_no'],
				'notify_amount_mismatch',
				[
					'expected' => (int) $order['payable_amount'],
					'actual'   => (int) $parsed['amount'],
					'currency' => (string) ( $order['currency'] ?? 'CNY' ),
					'txn_id'   => $parsed['txn_id'],
				]
			);
			$gateway->notify_reply( false );
			return;
		}
		$already_paid = 'paid' === (string) ( $order['status'] ?? '' );
		$marked       = self::settle( $gateway_id, $order, $parsed );
		if ( is_wp_error( $marked ) ) {
			self::log(
				$gateway_id,
				$parsed['order_no'],
				'notify_mark_failed',
				[
					'code'    => $marked->get_error_code(),
					'message' => $marked->get_error_message(),
					'txn_id'  => $parsed['txn_id'],
					'amount'  => (int) $parsed['amount'],
				]
			);
			$gateway->notify_reply( false );
			return;
		}
		self::log(
			$gateway_id,
			$parsed['order_no'],
			'notify_success',
			[
				'order_id'     => (int) $order['id'],
				'txn_id'       => $parsed['txn_id'],
				'amount'       => (int) $parsed['amount'],
				'already_paid' => $already_paid,
				'status'       => (string) ( $marked['status'] ?? 'paid' ),
			]
		);
		// WordPress 可能已将该未知的前台查询标记为 404。
		// 通过校验并处理完成的通知必须始终返回 HTTP 200，使
		// 支付服务商停止重试（部分服务商在 404 时会忽略响应体）。
		if ( ! headers_sent() ) {
			if ( function_exists( 'status_header' ) ) {
				status_header( 200 );
			}
			http_response_code( 200 );
		}
		$gateway->notify_reply( true );
	}

	/** 处理浏览器同步回跳。 */
	private static function handle_return(): void {
		$gateway_id = self::gateway_id_from_request();
		$query      = $_GET;
		self::log( $gateway_id, '', 'return_request', [ 'get' => self::redact( $query ) ] );
		$hint_order = self::order_from_return_query( $query );
		$hint_no    = $hint_order ? (string) $hint_order['order_no'] : '';
		$gateway    = '' === $gateway_id ? null : Manager::get( $gateway_id );
		if ( ! $gateway ) {
			self::log( $gateway_id, $hint_no, 'return_invalid_gateway', [] );
			self::redirect_return(
				$hint_order ? add_query_arg( 'pay_error', '1', Orders::success_url( $hint_order ) ) : add_query_arg( 'pay_error', '1', home_url( '/' ) ),
				'error',
				[ 'reason' => 'invalid_gateway' ]
			);
			return;
		}
		$gateway_id = $gateway->id();
		try {
			$verified = $gateway->verify_return( $query );
		} catch ( \Throwable $e ) {
			$verified = new WP_Error( 'gateway_exception', '支付返回处理异常。' );
			self::log( $gateway_id, $hint_no, 'return_exception', [ 'message' => self::snippet( $e->getMessage() ) ] );
		}
		if ( is_wp_error( $verified ) ) {
			$code = $verified->get_error_code();
			if ( 'pending' === $code ) {
				self::log(
					$gateway_id,
					$hint_no,
					'return_pending',
					[
						'code'    => $code,
						'message' => $verified->get_error_message(),
					]
				);
				// 跳转到订单结果页（该页会显示等待状态）或首页。
				$target = $hint_order ? Orders::success_url( $hint_order ) : home_url( '/' );
				self::redirect_return( $target, 'pending', [ 'order_no' => $hint_no ] );
				return;
			}
			self::log(
				$gateway_id,
				$hint_no,
				'return_failed',
				[
					'code'    => $code,
					'message' => $verified->get_error_message(),
				]
			);
			$target = $hint_order
				? add_query_arg( 'pay_error', '1', Orders::success_url( $hint_order ) )
				: add_query_arg( 'pay_error', '1', home_url( '/' ) );
			self::redirect_return( $target, 'error', [ 'order_no' => $hint_no, 'code' => $code ] );
			return;
		}
		$parsed = self::parse_verified( $verified );
		if ( is_wp_error( $parsed ) ) {
			self::log(
				$gateway_id,
				$hint_no,
				'return_failed',
				[
					'code'    => $parsed->get_error_code(),
					'message' => $parsed->get_error_message(),
				]
			);
			$target = $hint_order
				? add_query_arg( 'pay_error', '1', Orders::success_url( $hint_order ) )
				: add_query_arg( 'pay_error', '1', home_url( '/' ) );
			self::redirect_return( $target, 'error', [ 'order_no' => $hint_no, 'code' => $parsed->get_error_code() ] );
			return;
		}
		$order = self::find_order( $parsed['order_no'] );
		if ( ! $order ) {
			self::log( $gateway_id, $parsed['order_no'], 'return_order_not_found', [ 'txn_id' => $parsed['txn_id'] ] );
			self::redirect_return( add_query_arg( 'pay_error', '1', home_url( '/' ) ), 'error', [ 'order_no' => $parsed['order_no'], 'reason' => 'order_not_found' ] );
			return;
		}
		if ( (int) $order['payable_amount'] !== (int) $parsed['amount'] ) {
			self::log(
				$gateway_id,
				$parsed['order_no'],
				'return_amount_mismatch',
				[
					'expected' => (int) $order['payable_amount'],
					'actual'   => (int) $parsed['amount'],
					'txn_id'   => $parsed['txn_id'],
				]
			);
			self::redirect_return(
				add_query_arg( 'pay_error', '1', Orders::success_url( $order ) ),
				'error',
				[
					'order_no' => $parsed['order_no'],
					'reason'   => 'amount_mismatch',
				]
			);
			return;
		}
		$already_paid = 'paid' === (string) ( $order['status'] ?? '' );
		$marked       = self::settle( $gateway_id, $order, $parsed );
		if ( is_wp_error( $marked ) ) {
			self::log(
				$gateway_id,
				$parsed['order_no'],
				'return_mark_failed',
				[
					'code'    => $marked->get_error_code(),
					'message' => $marked->get_error_message(),
					'txn_id'  => $parsed['txn_id'],
					'amount'  => (int) $parsed['amount'],
				]
			);
			self::redirect_return(
				add_query_arg( 'pay_error', '1', Orders::success_url( $order ) ),
				'error',
				[
					'order_no' => $parsed['order_no'],
					'code'     => $marked->get_error_code(),
				]
			);
			return;
		}
		self::log(
			$gateway_id,
			$parsed['order_no'],
			'return_success',
			[
				'order_id'     => (int) $order['id'],
				'txn_id'       => $parsed['txn_id'],
				'amount'       => (int) $parsed['amount'],
				'already_paid' => $already_paid,
			]
		);
		$fresh = self::find_order( (string) $order['order_no'] );
		if ( ! is_array( $fresh ) ) {
			$fresh = is_array( $marked ) ? $marked : $order;
		}
		self::redirect_return(
			Orders::success_url( $fresh ),
			'success',
			[
				'order_no' => $parsed['order_no'],
				'paid'     => true,
			]
		);
	}

	/**
	 * 以 JSON 返回支付状态，供收银台轮询。
	 * 需要订单的 access_key（或已登录的订单所属用户）。
	 */
	private static function handle_status(): void {
		$raw      = isset( $_GET['order'] ) && is_string( $_GET['order'] ) ? (string) ( function_exists( 'wp_unslash' ) ? wp_unslash( $_GET['order'] ) : $_GET['order'] ) : '';
		$order_no = trim( $raw );
		if ( '' === $order_no ) {
			self::send_json(
				404,
				[
					'paid'     => false,
					'status'   => 'not_found',
					'redirect' => '',
				]
			);
			return;
		}
		$order = self::find_order( $order_no );
		if ( ! $order ) {
			self::send_json(
				404,
				[
					'paid'     => false,
					'status'   => 'not_found',
					'redirect' => '',
				]
			);
			return;
		}
		$key        = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? (string) ( function_exists( 'wp_unslash' ) ? wp_unslash( $_GET['key'] ) : $_GET['key'] ) : '';
		$authorized = false;
		if ( '' !== $key && ! empty( $order['access_key'] ) && hash_equals( (string) $order['access_key'], $key ) ) {
			$authorized = true;
		}
		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		if ( ! $authorized && $user_id > 0 && (int) ( $order['user_id'] ?? 0 ) === $user_id ) {
			$authorized = true;
		}
		if ( ! $authorized ) {
			self::send_json(
				403,
				[
					'paid'     => false,
					'status'   => 'forbidden',
					'redirect' => '',
				]
			);
			return;
		}
		$status = (string) ( $order['status'] ?? 'pending' );
		self::send_json(
			200,
			[
				'paid'        => 'paid' === $status,
				'status'      => $status,
				'redirect'    => Orders::success_url( $order ),
				'fulfillment' => (string) ( $order['fulfillment'] ?? 'none' ),
			]
		);
	}

	/**
	 * 校验统一的 verify 结果结构。
	 *
	 * @param mixed $verified 网关 verify_notify()/verify_return() 的返回值。
	 * @return array{order_no:string,amount:int,txn_id:string,meta:array}|WP_Error
	 */
	private static function parse_verified( mixed $verified ): array|WP_Error {
		if ( ! is_array( $verified ) ) {
			return new WP_Error( 'invalid_result', '支付网关返回数据格式错误。' );
		}
		$order_no = isset( $verified['order_no'] ) && is_string( $verified['order_no'] ) ? trim( $verified['order_no'] ) : '';
		$txn_id   = isset( $verified['txn_id'] ) && is_string( $verified['txn_id'] ) ? trim( $verified['txn_id'] ) : '';
		$amount   = $verified['amount'] ?? null;
		if ( is_string( $amount ) && ctype_digit( $amount ) ) {
			$amount = (int) $amount;
		}
		if ( '' === $order_no || '' === $txn_id || ! is_int( $amount ) || $amount < 0 ) {
			return new WP_Error( 'invalid_result', '支付网关返回的订单信息不完整。' );
		}
		$meta = isset( $verified['meta'] ) && is_array( $verified['meta'] ) ? $verified['meta'] : [];
		return [
			'order_no' => $order_no,
			'amount'   => $amount,
			'txn_id'   => substr( $txn_id, 0, 191 ),
			'meta'     => $meta,
		];
	}

	/**
	 * 通过 Orders::mark_paid 将订单标记为已支付（幂等）。
	 *
	 * @param string $gateway_id 支付网关 ID。
	 * @param array  $order      订单行数据。
	 * @param array  $parsed     经校验的 verify 结果。
	 * @return array|WP_Error 更新后的订单或错误。
	 */
	private static function settle( string $gateway_id, array $order, array $parsed ): array|WP_Error {
		$meta    = $parsed['meta'];
		$channel = '';
		if ( isset( $meta['channel'] ) && is_string( $meta['channel'] ) && '' !== $meta['channel'] ) {
			$channel = sanitize_key( $meta['channel'] );
		}
		if ( '' === $channel ) {
			$channel = $gateway_id;
		}
		try {
			$result = Orders::mark_paid(
				(string) $order['order_no'],
				$gateway_id,
				$parsed['txn_id'],
				(int) $parsed['amount'],
				[
					'channel' => $channel,
					'notify'  => $meta,
				]
			);
		} catch ( \Throwable $e ) {
			return new WP_Error( 'mark_paid_failed', '订单状态更新失败，请稍后重试。' );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( is_array( $result ) ) {
			return $result;
		}
		$fresh = self::find_order( (string) $order['order_no'] );
		return is_array( $fresh ) ? $fresh : new WP_Error( 'mark_paid_failed', '订单状态更新失败，请稍后重试。' );
	}

	/** 查找订单，且不让意外异常向外抛出。 */
	private static function find_order( string $order_no ): ?array {
		if ( '' === $order_no ) {
			return null;
		}
		try {
			$order = Orders::get_by_no( $order_no );
			return is_array( $order ) ? $order : null;
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/** 查找回跳查询参数所引用的订单（仅用于重定向和日志）。 */
	private static function order_from_return_query( array $query ): ?array {
		foreach ( [ 'lt_order', 'out_trade_no' ] as $key ) {
			if ( ! isset( $query[ $key ] ) || ! is_string( $query[ $key ] ) ) {
				continue;
			}
			$order_no = trim( (string) ( function_exists( 'wp_unslash' ) ? wp_unslash( $query[ $key ] ) : $query[ $key ] ) );
			if ( '' !== $order_no ) {
				$order = self::find_order( $order_no );
				if ( $order ) {
					return $order;
				}
			}
		}
		return null;
	}

	/** 浏览器回跳后执行重定向（可通过过滤器定制，用于测试或自定义落地页）。 */
	private static function redirect_return( string $url, string $context = 'success', array $extra = [] ): void {
		$url  = (string) apply_filters( 'lt_payment_redirect_url', $url, $context, $extra );
		$safe = wp_validate_redirect( $url, home_url( '/' ) );
		if ( ! headers_sent() ) {
			wp_safe_redirect( $safe, 303 );
		}
	}

	/** 从 ?gateway= 获取支付网关 ID（已清理，绝不可信其用于状态变更）。 */
	private static function gateway_id_from_request(): string {
		$raw = isset( $_GET['gateway'] ) && is_string( $_GET['gateway'] ) ? (string) ( function_exists( 'wp_unslash' ) ? wp_unslash( $_GET['gateway'] ) : $_GET['gateway'] ) : '';
		return substr( (string) preg_replace( '/[^a-z0-9_]/', '', strtolower( $raw ) ), 0, 32 );
	}

	/** 当前 HTTP 方法。 */
	private static function request_method(): string {
		return strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
	}

	/** 原始请求体（不可用时为空字符串 ''）。 */
	private static function raw_body(): string {
		$body = file_get_contents( 'php://input' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- 用于审计日志的原始 JSON 回调请求体。
		return is_string( $body ) ? $body : '';
	}

	/**
	 * 替换敏感值（订单 access_key）后再记录查询参数日志。
	 *
	 * @param array $data 参数。
	 * @return array
	 */
	private static function redact( array $data ): array {
		foreach ( [ 'key', 'access_key' ] as $name ) {
			if ( isset( $data[ $name ] ) && is_string( $data[ $name ] ) ) {
				$data[ $name ] = '[redacted]';
			}
		}
		return $data;
	}

	/** 截断消息以供日志记录。 */
	private static function snippet( string $text ): string {
		$text = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $text ) ?? $text;
		return substr( $text, 0, 200 );
	}

	/** 输出带有 HTTP 状态码和禁用缓存响应头的 JSON 响应。 */
	private static function send_json( int $status, array $data ): void {
		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		if ( ! headers_sent() ) {
			if ( function_exists( 'status_header' ) ) {
				status_header( $status );
			} else {
				http_response_code( $status );
			}
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'X-Content-Type-Options: nosniff' );
		}
		echo wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/** 输出纯文本响应。 */
	private static function send_text( int $status, string $text, array $headers = [] ): void {
		if ( ! headers_sent() ) {
			if ( function_exists( 'status_header' ) ) {
				status_header( $status );
			} else {
				http_response_code( $status );
			}
			header( 'Content-Type: text/plain; charset=utf-8' );
			foreach ( $headers as $name => $value ) {
				header( $name . ': ' . $value );
			}
		}
		echo $text;
	}
}
