<?php
namespace Litheme\Commerce\Storefront;

use Litheme\Commerce\Orders;
use Litheme\Core\Settings;

defined( 'ABSPATH' ) || exit;

/** 商城前台的请求解析、配置读取、买家信息与订单访问校验等小型工具。 */
final class Support {
	public static function authorize_order( string $order_no, string $key ): ?array {
		if ( $order_no === '' || ! class_exists( Orders::class ) ) {
			return null;
		}
		try {
			$order = Orders::get_by_no( $order_no );
		} catch ( \Throwable $e ) {
			return null;
		}
		if ( ! is_array( $order ) ) {
			return null;
		}
		$owner = is_user_logged_in() && (int) ( $order['user_id'] ?? 0 ) > 0 && (int) $order['user_id'] === get_current_user_id();
		$stored_key = isset( $order['access_key'] ) ? (string) $order['access_key'] : '';
		$key_ok = $stored_key !== '' && $key !== '' && hash_equals( $stored_key, $key );
		return ( $owner || $key_ok ) ? $order : null;
	}

	public static function current_buyer(): array {
		$user = wp_get_current_user();
		return [
			'user_id' => (int) $user->ID,
			'name'    => sanitize_text_field( wp_specialchars_decode( (string) $user->display_name, ENT_QUOTES ) ),
			'email'   => sanitize_email( (string) $user->user_email ),
		];
	}

	public static function setting( string $key, string $default = '' ): string {
		if ( ! class_exists( Settings::class ) ) {
			return $default;
		}
		try {
			$value = Settings::get( $key, $default );
			return is_scalar( $value ) ? (string) $value : $default;
		} catch ( \Throwable $e ) {
			return $default;
		}
	}

	public static function try_call( callable $callback ): mixed {
		try {
			return $callback();
		} catch ( \Throwable $e ) {
			error_log( '[Litheme Storefront] ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return new \WP_Error( 'lt_internal', '操作未能完成，请稍后重试或联系站点管理员。' );
		}
	}

	public static function post_str( string $key ): string {
		$value = $_POST[ $key ] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce 已由调用方校验。
		return is_string( $value ) ? trim( wp_unslash( $value ) ) : '';
	}

	public static function post_positive_int( string $key ): int {
		$value = self::post_str( $key );
		if ( $value === '' ) {
			return 0;
		}
		$parsed = filter_var( $value, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
		return false === $parsed ? 0 : (int) $parsed;
	}
}
