<?php
namespace Litheme\Commerce;

use Litheme\Commerce\Storefront\BuyController;
use Litheme\Commerce\Storefront\CheckoutController;
use Litheme\Commerce\Storefront\OrderController;
use Litheme\Commerce\Storefront\ShopController;
use Litheme\Commerce\Storefront\Urls;
use Litheme\Commerce\Storefront\View;

defined( 'ABSPATH' ) || exit;

/**
 * 面向访客的商城前台：统一购买入口、商城、收银台、支付结果
 * 与访客订单查询。所有路由都使用普通查询参数，因此可在任意
 * 固定链接结构下工作。
 *
 * 本类保留公共入口、公共 URL 辅助与路由分发；呈现、共享视图上下文
 * 以及购买/商城/收银/订单流程分别由 Storefront 子命名空间的类承载。
 */
final class Storefront {
	private static bool $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'template_redirect', [ self::class, 'route' ], 0 );
	}

	/** 由控制器准备的、面向模板的视图数据。 */
	public static function context(): array {
		return View::context();
	}

	/* --------------------------------------------------------------------- */
	/* 公共 URL 辅助函数（模板和其他组件可复用）。    */
	/* --------------------------------------------------------------------- */

	public static function buy_url(): string {
		return Urls::buy_url();
	}

	public static function shop_url(): string {
		return Urls::shop_url();
	}

	public static function product_url( int $id ): string {
		return Urls::product_url( $id );
	}

	public static function lookup_url(): string {
		return Urls::lookup_url();
	}

	/* --------------------------------------------------------------------- */
	/* 路由                                                                  */
	/* --------------------------------------------------------------------- */

	public static function route(): void {
		if ( is_feed() || is_robots() || is_trackback() ) {
			return;
		}
		$buy      = isset( $_GET['lt_buy'] ) && is_string( $_GET['lt_buy'] ) && '1' === wp_unslash( $_GET['lt_buy'] );
		$shop     = array_key_exists( 'lt_shop', $_GET );
		$checkout = isset( $_GET['lt_checkout'] ) && is_string( $_GET['lt_checkout'] ) && '' !== trim( wp_unslash( $_GET['lt_checkout'] ) );
		$order    = isset( $_GET['lt_order'] ) && is_string( $_GET['lt_order'] ) && '' !== trim( wp_unslash( $_GET['lt_order'] ) );
		if ( ! $buy && ! $shop && ! $checkout && ! $order ) {
			return;
		}

		remove_action( 'template_redirect', 'redirect_canonical' );
		nocache_headers();

		if ( class_exists( Orders::class ) && method_exists( Orders::class, 'expire_pending' ) ) {
			try {
				Orders::expire_pending();
			} catch ( \Throwable $e ) {
				error_log( '[Litheme Storefront] ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}

		if ( $buy ) {
			BuyController::handle_buy();
			return;
		}
		if ( $shop ) {
			ShopController::handle_shop();
			return;
		}
		if ( $checkout ) {
			CheckoutController::handle_checkout();
			return;
		}
		OrderController::handle_order();
	}
}
