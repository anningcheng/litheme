<?php
namespace Litheme\Commerce\Storefront;

use Litheme\Commerce\Memberships;
use Litheme\Commerce\Orders;
use Litheme\Commerce\Shop;

defined( 'ABSPATH' ) || exit;

/** 商城首页、商品详情与访客订单查询控制器。 */
final class ShopController {
	public static function handle_shop(): void {
		$raw = $_GET['lt_shop'] ?? '';
		if ( ! is_string( $raw ) ) {
			View::page_missing();
			return;
		}
		$view = sanitize_key( wp_unslash( $raw ) );
		if ( '' === $view || '1' === $view ) {
			self::shop_index();
			return;
		}
		if ( 'product' === $view ) {
			self::shop_product();
			return;
		}
		if ( 'orders' === $view ) {
			self::handle_lookup();
			return;
		}
		View::page_missing();
	}

	private static function shop_index(): void {
		if ( ! class_exists( Shop::class ) || ! method_exists( Shop::class, 'products' ) ) {
			View::service_unavailable();
			return;
		}
		try {
			$raw_products = Shop::products( true );
		} catch ( \Throwable $e ) {
			error_log( '[Litheme Storefront] ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			$raw_products = [];
		}
		$products = [];
		foreach ( (array) $raw_products as $product ) {
			if ( ! is_array( $product ) || empty( $product['id'] ) ) {
				continue;
			}
			$stock = 0;
			try {
				$stock = (int) Shop::stock( (int) $product['id'] );
			} catch ( \Throwable $e ) {
				$stock = 0;
			}
			$products[] = Presenter::present_product( $product, $stock, false );
		}

		$plans = [];
		if ( Support::setting( 'membership_enabled', '1' ) === '1' && class_exists( Memberships::class ) && method_exists( Memberships::class, 'plans' ) ) {
			try {
				$raw_plans = Memberships::plans( true );
			} catch ( \Throwable $e ) {
				$raw_plans = [];
			}
			foreach ( (array) $raw_plans as $plan ) {
				if ( is_array( $plan ) && ! empty( $plan['id'] ) ) {
					$plans[] = Presenter::present_plan( $plan );
				}
			}
		}

		$shop_url = Urls::shop_url();
		View::render(
			'shop.php',
			[
				'nav'            => Presenter::shop_nav( 'shop', $shop_url ),
				'products'       => $products,
				'plans'          => $plans,
				'has_items'      => ! empty( $products ) || ! empty( $plans ),
				'shop_url'       => $shop_url,
				'lookup_url'     => Urls::lookup_url(),
				'buy_url'        => Urls::buy_url(),
				'purchase_nonce' => wp_create_nonce( 'lt_purchase' ),
				'return_to'      => $shop_url,
				'is_guest'       => ! is_user_logged_in(),
			],
			'商城',
			200,
			[ 'lt-commerce--shop' ],
			false
		);
	}

	private static function shop_product(): void {
		$id = isset( $_GET['id'] ) && is_scalar( $_GET['id'] ) ? absint( wp_unslash( (string) $_GET['id'] ) ) : 0;
		if ( $id <= 0 ) {
			View::page_missing( '商品不存在或已下架，请返回商城查看其他商品。' );
			return;
		}
		if ( ! class_exists( Shop::class ) || ! method_exists( Shop::class, 'product' ) ) {
			View::service_unavailable();
			return;
		}
		try {
			$product = Shop::product( $id );
		} catch ( \Throwable $e ) {
			$product = null;
		}
		if ( ! is_array( $product ) || (string) ( $product['status'] ?? '' ) !== 'active' ) {
			View::page_missing( '商品不存在或已下架，请返回商城查看其他商品。' );
			return;
		}
		try {
			$stock = (int) Shop::stock( $id );
		} catch ( \Throwable $e ) {
			$stock = 0;
		}
		$present  = Presenter::present_product( $product, $stock, true );
		$return   = Urls::product_url( $id );
		$anon     = Support::setting( 'commerce_anonymous', '1' ) === '1';
		$logged   = is_user_logged_in();
		$guest_note = '';
		if ( ! $logged ) {
			$guest_note = $anon
				? '无需注册即可购买，下一步填写接收邮箱；已有账号可登录，享受会员与分组优惠。'
				: '购买此商品前需要先登录账号。';
		}
		View::render(
			'product.php',
			[
				'nav'            => Presenter::shop_nav( 'shop', $return ),
				'product'        => $present,
				'buy_url'        => Urls::buy_url(),
				'nonce'          => wp_create_nonce( 'lt_purchase' ),
				'return_to'      => $return,
				'sold_out'       => $present['sold_out'],
				'max_qty'        => $present['max_qty'],
				'guest_note'     => $guest_note,
				'is_guest'       => ! $logged,
				'shop_url'       => Urls::shop_url(),
				'lookup_url'     => Urls::lookup_url(),
			],
			$present['title'],
			200,
			[ 'lt-commerce--product' ],
			false
		);
	}

	private static function handle_lookup(): void {
		$error    = '';
		$order_no = '';
		$email    = '';
		if ( 'POST' === (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			$order_no = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', Support::post_str( 'order_no' ) ) );
			$order_no = mb_substr( (string) $order_no, 0, 32 );
			$email    = mb_substr( trim( Support::post_str( 'buyer_email' ) ), 0, 190 );
			$nonce    = isset( $_POST['_lt_nonce'] ) && is_string( $_POST['_lt_nonce'] ) ? wp_unslash( $_POST['_lt_nonce'] ) : '';
			if ( ! wp_verify_nonce( $nonce, 'lt_order_lookup' ) ) {
				$error = '页面已过期，请刷新后重新查询。';
			} elseif ( $order_no === '' || $email === '' || ! is_email( $email ) ) {
				$error = '请输入正确的订单号与下单邮箱。';
			} elseif ( ! class_exists( Orders::class ) ) {
				$error = '订单服务暂不可用，请稍后再试。';
			} else {
				$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : 'unknown';
				$key  = 'lt_lookup_' . md5( $ip . '|' . get_current_blog_id() );
				$fail = (int) get_transient( $key );
				if ( $fail >= 20 ) {
					$error = '查询尝试次数过多，请稍后再试。';
				} else {
					$order = null;
					try {
						$order = Orders::get_by_no( $order_no );
					} catch ( \Throwable $e ) {
						$order = null;
					}
					$order_email = is_array( $order ) ? strtolower( trim( (string) ( $order['buyer_email'] ?? '' ) ) ) : '';
					if ( is_array( $order ) && $order_email !== '' && hash_equals( $order_email, strtolower( $email ) ) ) {
						delete_transient( $key );
						wp_safe_redirect( Urls::success_url( $order ), 303 );
						exit;
					}
					set_transient( $key, $fail + 1, 15 * MINUTE_IN_SECONDS );
					$error = '未找到匹配的订单，请核对订单号与下单邮箱后重试。';
				}
			}
		}
		$logged     = is_user_logged_in();
		$orders_url = $logged ? Urls::account_url( 'orders' ) : '';
		View::render(
			'guest-orders.php',
			[
				'action'     => Urls::lookup_url(),
				'nonce'      => wp_create_nonce( 'lt_order_lookup' ),
				'order_no'   => $order_no,
				'email'      => $email,
				'error'      => $error,
				'orders_url' => $orders_url,
				'logged_in'  => $logged,
				'shop_url'   => Urls::shop_url(),
			],
			'订单查询',
			200,
			[ 'lt-commerce--lookup' ],
			true
		);
	}
}
