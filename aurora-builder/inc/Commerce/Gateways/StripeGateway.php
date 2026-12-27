<?php
/**
 * Stripe Checkout & Subscriptions Gateway (Slice 6 — Global Market Billing).
 *
 * Implements Litheme\Commerce\Gateways\Gateway with HMAC-SHA256 webhook
 * signature verification (`Stripe-Signature`) and multi-currency USD/CNY support.
 *
 * @package Litheme\Commerce\Gateways
 */

namespace Litheme\Commerce\Gateways;

use Litheme\Core\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class StripeGateway implements Gateway {

	public function id(): string {
		return 'stripe';
	}

	public function label(): string {
		return 'Stripe (全球信用卡 / Apple Pay)';
	}

	public function description(): string {
		return '支持全球 Visa / Mastercard / Apple Pay 一次性或周期订阅收款';
	}

	public function enabled(): bool {
		$flag = (string) Settings::get( 'pay_stripe', '' );
		if ( '0' === $flag ) {
			return false;
		}
		if ( '1' === $flag ) {
			return '' !== $this->secret_key();
		}
		// Legacy env-only fallback when theme setting has never been toggled explicitly.
		return '' !== (string) ( getenv( 'LITHEME_STRIPE_SECRET_KEY' ) ?: '' );
	}

	private function secret_key(): string {
		$from_settings = trim( (string) Settings::get( 'stripe_secret_key', '' ) );
		if ( '' !== $from_settings ) {
			return $from_settings;
		}
		$env = getenv( 'LITHEME_STRIPE_SECRET_KEY' );
		if ( is_string( $env ) && '' !== trim( $env ) ) {
			return trim( $env );
		}
		return trim( (string) get_option( 'lt_stripe_secret_key', '' ) );
	}

	private function webhook_secret(): string {
		$from_settings = trim( (string) Settings::get( 'stripe_webhook_secret', '' ) );
		if ( '' !== $from_settings ) {
			return $from_settings;
		}
		$env = getenv( 'LITHEME_STRIPE_WEBHOOK_SECRET' );
		if ( is_string( $env ) && '' !== trim( $env ) ) {
			return trim( $env );
		}
		return trim( (string) get_option( 'lt_stripe_webhook_secret', '' ) );
	}

	public function create( array $order, string $return_url, string $notify_url ): array|WP_Error {
		$key = $this->secret_key();
		if ( '' === $key ) {
			return new WP_Error( 'stripe_not_configured', 'Stripe 密钥尚未配置。' );
		}

		$currency = strtolower( (string) ( $order['currency'] ?? 'cny' ) );
		$amount   = (int) ( $order['payable_amount'] ?? 0 );
		if ( $amount <= 0 ) {
			return new WP_Error( 'invalid_amount', '订单金额必须大于 0。' );
		}

		$success_url = add_query_arg(
			array(
				'lt_payment' => 'return',
				'gateway'    => 'stripe',
				'session_id' => '{CHECKOUT_SESSION_ID}',
			),
			home_url( '/' )
		);

		$body = array(
			'mode'                                           => 'payment',
			'success_url'                                    => $success_url,
			'cancel_url'                                     => $return_url,
			'client_reference_id'                            => (string) $order['order_no'],
			'metadata[order_no]'                             => (string) $order['order_no'],
			'line_items[0][quantity]'                        => 1,
			'line_items[0][price_data][currency]'            => $currency,
			'line_items[0][price_data][unit_amount]'         => $amount,
			'line_items[0][price_data][product_data][name]'  => mb_substr( (string) ( $order['title'] ?? 'Litheme SaaS' ), 0, 120 ),
		);

		$resp = wp_remote_post(
			'https://api.stripe.com/v1/checkout/sessions',
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $key,
					'Content-Type'  => 'application/x-www-form-urlencoded',
				),
				'body'    => $body,
			)
		);
		if ( is_wp_error( $resp ) ) {
			return new WP_Error( 'stripe_network_error', '连接 Stripe 失败：' . $resp->get_error_message() );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		if ( 200 !== wp_remote_retrieve_response_code( $resp ) || empty( $data['url'] ) ) {
			return new WP_Error( 'stripe_create_failed', (string) ( $data['error']['message'] ?? '创建 Stripe 结账会话失败。' ) );
		}
		return array(
			'type'       => 'redirect',
			'url'        => (string) $data['url'],
			'session_id' => (string) ( $data['id'] ?? '' ),
		);
	}

	public function verify_notify(): array|WP_Error {
		$wh_secret = $this->webhook_secret();
		if ( '' === $wh_secret ) {
			return new WP_Error( 'stripe_webhook_unconfigured', 'Stripe Webhook 签名密钥未配置。' );
		}
		$raw_body = (string) file_get_contents( 'php://input' );
		$sig_hdr  = (string) ( $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '' );
		if ( ! self::verify_signature( $raw_body, $sig_hdr, $wh_secret ) ) {
			return new WP_Error( 'stripe_invalid_signature', 'Stripe Webhook 签名校验失败。' );
		}
		$event = json_decode( $raw_body, true );
		if ( ! is_array( $event ) || 'checkout.session.completed' !== ( $event['type'] ?? '' ) ) {
			return new WP_Error( 'pending', '忽略非支付完成事件。' );
		}
		$session  = is_array( $event['data']['object'] ?? null ) ? $event['data']['object'] : array();
		$order_no = (string) ( $session['metadata']['order_no'] ?? $session['client_reference_id'] ?? '' );
		$paid     = 'paid' === ( $session['payment_status'] ?? '' );
		if ( '' === $order_no || ! $paid ) {
			return new WP_Error( 'pending', '订单尚未支付完成。' );
		}
		return array(
			'order_no' => $order_no,
			'amount'   => (int) ( $session['amount_total'] ?? 0 ),
			'txn_id'   => (string) ( $session['payment_intent'] ?? $session['id'] ?? '' ),
			'meta'     => array( 'session_id' => (string) ( $session['id'] ?? '' ) ),
		);
	}

	public function verify_return( array $query ): array|WP_Error {
		$session_id = isset( $query['session_id'] ) && is_string( $query['session_id'] ) ? sanitize_text_field( $query['session_id'] ) : '';
		$key        = $this->secret_key();
		if ( '' === $session_id || '' === $key || ! str_starts_with( $session_id, 'cs_' ) ) {
			return new WP_Error( 'pending', '缺少有效 Stripe 会话。' );
		}
		$resp = wp_remote_get(
			'https://api.stripe.com/v1/checkout/sessions/' . rawurlencode( $session_id ),
			array(
				'timeout' => 12,
				'headers' => array( 'Authorization' => 'Bearer ' . $key ),
			)
		);
		if ( is_wp_error( $resp ) || 200 !== wp_remote_retrieve_response_code( $resp ) ) {
			return new WP_Error( 'pending', '查询 Stripe 支付状态失败。' );
		}
		$session = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		if ( ! is_array( $session ) || 'paid' !== ( $session['payment_status'] ?? '' ) ) {
			return new WP_Error( 'pending', '等待 Stripe 支付确认。' );
		}
		return array(
			'order_no' => (string) ( $session['metadata']['order_no'] ?? $session['client_reference_id'] ?? '' ),
			'amount'   => (int) ( $session['amount_total'] ?? 0 ),
			'txn_id'   => (string) ( $session['payment_intent'] ?? $session_id ),
			'meta'     => array( 'session_id' => $session_id ),
		);
	}

	public function notify_reply( bool $ok ): void {
		status_header( $ok ? 200 : 400 );
		header( 'Content-Type: application/json; charset=utf-8' );
		echo wp_json_encode( array( 'received' => $ok ) );
	}

	/**
	 * Verify Stripe's `t=timestamp,v1=hmac` signature header with 5-min replay window.
	 */
	public static function verify_signature( string $payload, string $header, string $secret, int $tolerance = 300 ): bool {
		if ( '' === $header || '' === $secret ) {
			return false;
		}
		$timestamp  = 0;
		$signatures = array();
		foreach ( explode( ',', $header ) as $part ) {
			$kv = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $kv ) ) {
				continue;
			}
			if ( 't' === $kv[0] && ctype_digit( $kv[1] ) ) {
				$timestamp = (int) $kv[1];
			} elseif ( 'v1' === $kv[0] ) {
				$signatures[] = $kv[1];
			}
		}
		if ( $timestamp <= 0 || empty( $signatures ) || abs( time() - $timestamp ) > $tolerance ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );
		foreach ( $signatures as $sig ) {
			if ( hash_equals( $expected, $sig ) ) {
				return true;
			}
		}
		return false;
	}
}
