<?php
/**
 * Unified payment callback router: notify / return / status.
 *
 * Security rules:
 * - Nothing is marked paid from an unverified parameter. Every gateway verifies
 *   signatures / queries the gateway / captures before returning a result, and
 *   this router re-checks: order exists, amount === order.payable_amount (CNY
 *   cents), then calls Orders::mark_paid() (idempotent for already-paid orders).
 * - notify only accepts POST by default (GET → 405). Classic Epay may deliver
 *   notifications via GET; a site may opt in per gateway with the filter
 *   `lt_payment_allow_get_notify` (default false).
 * - status requires the order access_key or the logged-in order owner.
 *
 * @package Litheme\Commerce
 */

namespace Litheme\Commerce;

use Litheme\Commerce\Gateways\Manager;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class PaymentRouter {
	private static bool $booted = false;

	/** Register the front-end route handler (idempotent). */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'template_redirect', [ self::class, 'handle' ], 0 );
	}

	/** template_redirect callback: dispatch and terminate the request. */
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
	 * Route an action. Does not exit, so it can be exercised by tests/CLI.
	 *
	 * @param string $action notify|return|status.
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
	 * Append a row to the payment log. Logging must never break payment flow.
	 *
	 * @param string       $gateway    Gateway id.
	 * @param string       $order_no   Order number ('' while unverified).
	 * @param string       $event_type Short event name.
	 * @param mixed        $payload    Array or string payload (never include secrets).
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
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Dedicated audit table, no caching wanted.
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
			// Never propagate logging failures.
		}
	}

	/** Handle asynchronous notify (POST only unless filtered). */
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
		// Raw request audit (before parsing, so malformed callbacks are visible).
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
		// WordPress may already have flagged an unknown front-end query as a 404.
		// A verified, fulfilled notification must always answer HTTP 200 so the
		// provider stops retrying (some providers ignore the body on 404).
		if ( ! headers_sent() ) {
			if ( function_exists( 'status_header' ) ) {
				status_header( 200 );
			}
			http_response_code( 200 );
		}
		$gateway->notify_reply( true );
	}

	/** Handle synchronous browser return. */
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
				// Land on the order result page (it shows the waiting state) or home.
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
	 * Return payment state as JSON for checkout polling.
	 * Requires the order access_key (or the logged-in order owner).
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
	 * Validate the unified verify result shape.
	 *
	 * @param mixed $verified Gateway verify_notify()/verify_return() return value.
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
	 * Mark the order paid through Orders::mark_paid (idempotent).
	 *
	 * @param string $gateway_id Gateway id.
	 * @param array  $order      Order row.
	 * @param array  $parsed     Validated verify result.
	 * @return array|WP_Error Updated order or error.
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

	/** Look up an order without letting unexpected failures escape. */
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

	/** Find the order referenced by a return query (for redirects / logs only). */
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

	/** Redirect after a browser return (filterable for tests / custom landing). */
	private static function redirect_return( string $url, string $context = 'success', array $extra = [] ): void {
		$url  = (string) apply_filters( 'lt_payment_redirect_url', $url, $context, $extra );
		$safe = wp_validate_redirect( $url, home_url( '/' ) );
		if ( ! headers_sent() ) {
			wp_safe_redirect( $safe, 303 );
		}
	}

	/** Gateway id from ?gateway= (sanitized, never trusted for state changes). */
	private static function gateway_id_from_request(): string {
		$raw = isset( $_GET['gateway'] ) && is_string( $_GET['gateway'] ) ? (string) ( function_exists( 'wp_unslash' ) ? wp_unslash( $_GET['gateway'] ) : $_GET['gateway'] ) : '';
		return substr( (string) preg_replace( '/[^a-z0-9_]/', '', strtolower( $raw ) ), 0, 32 );
	}

	/** Current HTTP method. */
	private static function request_method(): string {
		return strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
	}

	/** Raw request body ('' when unavailable). */
	private static function raw_body(): string {
		$body = file_get_contents( 'php://input' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Raw JSON callback body for audit logging.
		return is_string( $body ) ? $body : '';
	}

	/**
	 * Replace sensitive values (order access key) before logging query params.
	 *
	 * @param array $data Parameters.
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

	/** Trim a message for logs. */
	private static function snippet( string $text ): string {
		$text = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $text ) ?? $text;
		return substr( $text, 0, 200 );
	}

	/** Output a JSON response with HTTP status + no-cache headers. */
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

	/** Output a plain text response. */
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
