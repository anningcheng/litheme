<?php
namespace Litheme\Commerce\Storefront;

use Litheme\Commerce\Orders;
use Litheme\Core\Account;

defined( 'ABSPATH' ) || exit;

/** 商城前台的 URL 构建、返回地址校验与支付重定向辅助。 */
final class Urls {
	public static function buy_url(): string {
		return add_query_arg( 'lt_buy', '1', home_url( '/' ) );
	}

	public static function shop_url(): string {
		return add_query_arg( 'lt_shop', '1', home_url( '/' ) );
	}

	public static function product_url( int $id ): string {
		return add_query_arg( [ 'lt_shop' => 'product', 'id' => $id ], home_url( '/' ) );
	}

	public static function lookup_url(): string {
		return add_query_arg( 'lt_shop', 'orders', home_url( '/' ) );
	}

	public static function checkout_url( array $order ): string {
		if ( class_exists( Orders::class ) && method_exists( Orders::class, 'checkout_url' ) ) {
			try {
				$url = Orders::checkout_url( $order );
				if ( is_string( $url ) && $url !== '' ) {
					return $url;
				}
			} catch ( \Throwable $e ) {
				// 回退到下方使用普通查询参数的 URL。
			}
		}
		return add_query_arg( [ 'lt_checkout' => (string) ( $order['order_no'] ?? '' ), 'key' => (string) ( $order['access_key'] ?? '' ) ], home_url( '/' ) );
	}

	public static function success_url( array $order ): string {
		if ( class_exists( Orders::class ) && method_exists( Orders::class, 'success_url' ) ) {
			try {
				$url = Orders::success_url( $order );
				if ( is_string( $url ) && $url !== '' ) {
					return $url;
				}
			} catch ( \Throwable $e ) {
				// 回退到下方使用普通查询参数的 URL。
			}
		}
		return add_query_arg( [ 'lt_order' => (string) ( $order['order_no'] ?? '' ), 'key' => (string) ( $order['access_key'] ?? '' ) ], home_url( '/' ) );
	}

	public static function account_url( string $section ): string {
		if ( class_exists( Account::class ) && method_exists( Account::class, 'url' ) ) {
			try {
				$url = Account::url( $section );
				if ( is_string( $url ) && $url !== '' ) {
					return $url;
				}
			} catch ( \Throwable $e ) {
				return '';
			}
		}
		return '';
	}

	public static function login_url( string $return = '' ): string {
		if ( class_exists( Account::class ) && method_exists( Account::class, 'entry_url' ) ) {
			try {
				$url = Account::entry_url( $return );
				if ( is_string( $url ) && $url !== '' ) {
					return $url;
				}
			} catch ( \Throwable $e ) {
				// 回退到 WordPress 登录表单。
			}
		}
		return $return !== '' ? wp_login_url( $return ) : wp_login_url();
	}

	/** 仅允许 http(s) 本站 URL 或以单斜杠开头的相对路径作为返回目标。 */
	public static function safe_return_to( string $raw, string $fallback ): string {
		$raw = trim( $raw );
		if ( $raw === '' || preg_match( '/[\r\n]/', $raw ) ) {
			return $fallback;
		}
		if ( str_starts_with( $raw, '//' ) || str_contains( $raw, '\\' ) ) {
			return $fallback;
		}
		if ( str_starts_with( $raw, '/' ) ) {
			return home_url( $raw );
		}
		$parts = wp_parse_url( $raw );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return $fallback;
		}
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		if ( ! in_array( $scheme, [ 'http', 'https' ], true ) ) {
			return $fallback;
		}
		$home      = wp_parse_url( home_url( '/' ) );
		$home_host = strtolower( (string) ( $home['host'] ?? '' ) );
		$home_port = (int) ( $home['port'] ?? 0 );
		$port      = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );
		$home_scheme_port = (int) ( $home['port'] ?? ( 'https' === strtolower( (string) ( $home['scheme'] ?? 'http' ) ) ? 443 : 80 ) );
		if ( strtolower( (string) $parts['host'] ) !== $home_host || $port !== $home_scheme_port ) {
			return $fallback;
		}
		$clean = wp_validate_redirect( $raw, $fallback );
		return is_string( $clean ) && $clean !== '' ? $clean : $fallback;
	}

	public static function is_redirectable( string $url ): bool {
		$url = trim( $url );
		if ( $url === '' || preg_match( '/[\r\n]/', $url ) ) {
			return false;
		}
		if ( str_starts_with( $url, '/' ) && ! str_starts_with( $url, '//' ) ) {
			return true;
		}
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		$host   = (string) wp_parse_url( $url, PHP_URL_HOST );
		return in_array( $scheme, [ 'http', 'https' ], true ) && $host !== '';
	}

	/**
	 * 将浏览器跳转到外部或本站支付页面。本次请求仅允许使用
	 * 受信任的支付管理器所提供的确切主机。
	 */
	public static function redirect_to_payment( string $url ): void {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		if ( $host !== '' && strcasecmp( $host, $home ) !== 0 ) {
			add_filter(
				'allowed_redirect_hosts',
				static function ( array $hosts ) use ( $host ): array {
					$hosts[] = strtolower( $host );
					return $hosts;
				}
			);
		}
		wp_safe_redirect( $url, 303 );
		exit;
	}
}
