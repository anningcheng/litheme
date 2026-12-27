<?php
namespace Litheme\Commerce;

use Litheme\Commerce\Gateways\Manager;
use Litheme\Core\Account;
use Litheme\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Front-of-house storefront: unified purchase entry, shop, checkout, payment
 * result and guest order lookup. All routes are plain query parameters so they
 * work on any permalink structure.
 */
final class Storefront {
	private const TYPES = [ 'card', 'membership', 'read', 'copy', 'download', 'block' ];

	private static bool $booted = false;

	/** @var array<string,mixed> Data handed to the current commerce template. */
	private static array $context = [];

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'template_redirect', [ self::class, 'route' ], 0 );
	}

	/** Template-facing view data prepared by the controller. */
	public static function context(): array {
		return self::$context;
	}

	/* --------------------------------------------------------------------- */
	/* Public URL helpers (templates and other components may reuse them).    */
	/* --------------------------------------------------------------------- */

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

	/* --------------------------------------------------------------------- */
	/* Router                                                                  */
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
			self::handle_buy();
			return;
		}
		if ( $shop ) {
			self::handle_shop();
			return;
		}
		if ( $checkout ) {
			self::handle_checkout();
			return;
		}
		self::handle_order();
	}

	/* --------------------------------------------------------------------- */
	/* Unified purchase entry                                                 */
	/* --------------------------------------------------------------------- */

	private static function handle_buy(): void {
		if ( 'POST' !== (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			self::notice(
				'购买入口',
				'请从商品详情或文章内的购买按钮进入结算流程。',
				405,
				self::default_actions(),
				[ 'eyebrow' => '商城', 'tone' => 'info' ]
			);
			return;
		}

		$nonce = isset( $_POST['_lt_nonce'] ) && is_string( $_POST['_lt_nonce'] ) ? wp_unslash( $_POST['_lt_nonce'] ) : '';
		if ( ! wp_verify_nonce( $nonce, 'lt_purchase' ) ) {
			self::notice(
				'请求已失效',
				'购买请求已失效或无效，请返回上一页刷新后重试。',
				403,
				self::default_actions(),
				[ 'eyebrow' => '安全校验', 'tone' => 'error' ]
			);
			return;
		}

		$type = self::post_str( 'type' );
		if ( ! in_array( $type, self::TYPES, true ) ) {
			self::buy_error( '无法识别购买内容', '购买类型无效，请返回商品或文章页面重新发起购买。', self::shop_url() );
			return;
		}
		if ( ! class_exists( Orders::class ) ) {
			self::service_unavailable();
			return;
		}

		$return_to = self::safe_return_to( self::post_str( 'return_to' ), '' );
		$item_ref  = mb_substr( self::post_str( 'item_ref' ), 0, 191 );
		$quantity  = 1;
		$raw_qty   = self::post_str( 'quantity' );
		if ( $raw_qty !== '' ) {
			$parsed_qty = filter_var( $raw_qty, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1, 'max_range' => 999 ] ] );
			if ( false === $parsed_qty ) {
				self::buy_error( '购买数量无效', '请填写有效的购买数量后再试。', $return_to ?: self::shop_url() );
				return;
			}
			$quantity = (int) $parsed_qty;
		}

		/* Membership ------------------------------------------------------- */
		if ( 'membership' === $type ) {
			$plan_id = self::post_positive_int( 'plan_id' );
			$back    = $return_to ?: self::shop_url();
			if ( $plan_id <= 0 ) {
				self::buy_error( '会员方案无效', '请返回会员页面重新选择方案。', $back );
				return;
			}
			if ( ! is_user_logged_in() ) {
				wp_safe_redirect( self::login_url( $back ), 303 );
				exit;
			}
			$result = self::try_call( static fn() => Orders::create_membership_order( $plan_id, self::current_buyer() ) );
			self::finish_order( $result, $back );
			return;
		}

		/* Card product ----------------------------------------------------- */
		$product_id = 0;
		$post_id    = 0;
		$item       = null;
		$summary    = [ 'title' => '', 'kind' => '', 'quantity' => $quantity ];
		$back       = $return_to;

		if ( 'card' === $type ) {
			$product_id = self::post_positive_int( 'product_id' );
			if ( $product_id <= 0 ) {
				self::buy_error( '商品不存在', '购买链接缺少有效的商品信息，请返回商城重新选择。', self::shop_url() );
				return;
			}
			$product = null;
			if ( class_exists( Shop::class ) && method_exists( Shop::class, 'product' ) ) {
				try {
					$product = Shop::product( $product_id );
				} catch ( \Throwable $e ) {
					$product = null;
				}
				if ( ! is_array( $product ) || (string) ( $product['status'] ?? '' ) !== 'active' ) {
					self::buy_error( '商品不存在或已下架', '该商品暂时无法购买，请返回商城选择其他商品。', self::shop_url() );
					return;
				}
			}
			$summary['title'] = is_array( $product ) ? (string) ( $product['title'] ?? '商品' ) : '商城商品';
			$summary['kind']  = is_array( $product ) && (string) ( $product['delivery_type'] ?? 'cards' ) === 'content' ? '内容交付商品' : '自动发卡商品';
			if ( $back === '' ) {
				$back = self::product_url( $product_id );
			}
		} else {
			$post_id = self::post_positive_int( 'post_id' );
			$permalink = $post_id > 0 ? get_permalink( $post_id ) : '';
			$article   = is_string( $permalink ) && $permalink !== '' ? $permalink : '';
			if ( $back === '' ) {
				$back = $article !== '' ? $article : self::shop_url();
			}
			if ( in_array( $type, [ 'download', 'block' ], true ) && $item_ref === '' ) {
				self::buy_error( '购买链接不完整', '请返回文章页面重新点击购买按钮。', $back );
				return;
			}
			$kinds = [ 'read' => '付费阅读', 'copy' => '复制权限', 'download' => '付费下载', 'block' => '付费内容' ];
			if ( $post_id <= 0 ) {
				self::buy_error( '内容不存在', '购买链接缺少有效的文章信息，请返回文章页面重试。', $back );
				return;
			}
			if ( ! class_exists( Content::class ) || ! method_exists( Content::class, 'purchase_item' ) ) {
				self::service_unavailable( '内容付费服务暂不可用，请稍后再试。' );
				return;
			}
			$item = self::try_call( static fn() => Content::purchase_item( $type, $post_id, $item_ref ) );
			if ( is_wp_error( $item ) ) {
				self::buy_error( '暂时无法购买', $item->get_error_message(), $back );
				return;
			}
			if ( ! is_array( $item ) || ! isset( $item['item_key'], $item['title'], $item['unit_amount'] ) ) {
				self::buy_error( '暂时无法购买', '该内容暂时无法购买，请稍后再试或联系站点管理员。', $back );
				return;
			}
			$summary['title'] = (string) $item['title'];
			$summary['kind']  = $kinds[ $type ] ?? '付费内容';
			$summary['quantity'] = 1;
		}

		/* Anonymous purchases need an email and the site switch. ------------ */
		if ( ! is_user_logged_in() ) {
			if ( self::setting( 'commerce_anonymous', '1' ) !== '1' ) {
				wp_safe_redirect( self::login_url( $back ), 303 );
				exit;
			}
			$email = isset( $_POST['buyer_email'] ) && is_string( $_POST['buyer_email'] ) ? trim( wp_unslash( $_POST['buyer_email'] ) ) : '';
			$name  = self::post_str( 'buyer_name' );
			$valid_email = $email !== '' && strlen( $email ) <= 190 && is_email( $email );
			if ( ! $valid_email ) {
				$hidden = [ '_lt_nonce' => $nonce, 'type' => $type ];
				if ( 'card' === $type ) {
					$hidden['product_id'] = (string) $product_id;
					$hidden['quantity']   = (string) $quantity;
				} else {
					$hidden['post_id']  = (string) $post_id;
					$hidden['item_ref'] = $item_ref;
					$hidden['quantity'] = '1';
				}
				if ( $back !== '' ) {
					$hidden['return_to'] = $back;
				}
				self::render(
					'buy-guest.php',
					[
						'intro'       => '填写邮箱后即可继续前往收银台。订单信息、卡密与交付内容会与这个邮箱关联，可用于之后查询订单。',
						'summary'     => $summary,
						'action'      => self::buy_url(),
						'hidden'      => $hidden,
						'email'       => mb_substr( $email, 0, 190 ),
						'name'        => mb_substr( sanitize_text_field( $name ), 0, 60 ),
						'email_error' => ( $email !== '' && ! $valid_email ) ? '请输入有效的邮箱地址。' : '',
						'back_url'    => $back,
						'need_login'  => self::login_url( $back ),
					],
					'填写接收邮箱',
					200,
					[ 'lt-commerce--guest' ],
					true
				);
				return;
			}
			$buyer = [
				'email' => sanitize_email( $email ),
				'name'  => mb_substr( sanitize_text_field( $name ), 0, 60 ),
			];
		} else {
			$buyer = self::current_buyer();
		}

		if ( 'card' === $type ) {
			$result = self::try_call( static fn() => Orders::create_card_order( $product_id, $quantity, $buyer ) );
		} else {
			$result = self::try_call(
				static fn() => Orders::create_entitlement_order(
					$type,
					$post_id,
					(string) $item['item_key'],
					(string) $item['title'],
					(int) $item['unit_amount'],
					$buyer
				)
			);
		}
		self::finish_order( $result, $back );
	}

	/** Redirect to the checkout for a freshly created order or explain the failure. */
	private static function finish_order( mixed $result, string $back ): void {
		if ( is_wp_error( $result ) ) {
			self::buy_error( '下单未完成', $result->get_error_message(), $back );
			return;
		}
		if ( ! is_array( $result ) || empty( $result['order_no'] ) ) {
			self::buy_error( '下单未完成', '订单创建异常，请稍后重试或联系站点管理员。', $back, 500 );
			return;
		}
		wp_safe_redirect( self::checkout_url( $result ), 303 );
		exit;
	}

	private static function buy_error( string $title, string $message, string $back, int $status = 400 ): void {
		$shop    = self::shop_url();
		$actions = [];
		if ( $back !== '' && $back !== $shop ) {
			$actions[] = [ 'label' => '返回上一页', 'url' => $back, 'primary' => true ];
			$actions[] = [ 'label' => '返回商城', 'url' => $shop, 'primary' => false ];
		} else {
			$actions[] = [ 'label' => '返回商城', 'url' => $shop, 'primary' => true ];
			$actions[] = [ 'label' => '查询订单', 'url' => self::lookup_url(), 'primary' => false ];
		}
		self::render(
			'notice.php',
			[
				'eyebrow' => '购买未完成',
				'title'   => $title,
				'message' => $message,
				'tone'    => 'error',
				'actions' => $actions,
				'hint'    => '',
			],
			$title,
			$status,
			[ 'lt-commerce--notice' ],
			true
		);
	}

	/* --------------------------------------------------------------------- */
	/* Shop, product detail and guest order lookup                             */
	/* --------------------------------------------------------------------- */

	private static function handle_shop(): void {
		$raw = $_GET['lt_shop'] ?? '';
		if ( ! is_string( $raw ) ) {
			self::page_missing();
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
		self::page_missing();
	}

	private static function shop_index(): void {
		if ( ! class_exists( Shop::class ) || ! method_exists( Shop::class, 'products' ) ) {
			self::service_unavailable();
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
			$products[] = self::present_product( $product, $stock, false );
		}

		$plans = [];
		if ( self::setting( 'membership_enabled', '1' ) === '1' && class_exists( Memberships::class ) && method_exists( Memberships::class, 'plans' ) ) {
			try {
				$raw_plans = Memberships::plans( true );
			} catch ( \Throwable $e ) {
				$raw_plans = [];
			}
			foreach ( (array) $raw_plans as $plan ) {
				if ( is_array( $plan ) && ! empty( $plan['id'] ) ) {
					$plans[] = self::present_plan( $plan );
				}
			}
		}

		$shop_url = self::shop_url();
		self::render(
			'shop.php',
			[
				'nav'            => self::shop_nav( 'shop', $shop_url ),
				'products'       => $products,
				'plans'          => $plans,
				'has_items'      => ! empty( $products ) || ! empty( $plans ),
				'shop_url'       => $shop_url,
				'lookup_url'     => self::lookup_url(),
				'buy_url'        => self::buy_url(),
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
			self::page_missing( '商品不存在或已下架，请返回商城查看其他商品。' );
			return;
		}
		if ( ! class_exists( Shop::class ) || ! method_exists( Shop::class, 'product' ) ) {
			self::service_unavailable();
			return;
		}
		try {
			$product = Shop::product( $id );
		} catch ( \Throwable $e ) {
			$product = null;
		}
		if ( ! is_array( $product ) || (string) ( $product['status'] ?? '' ) !== 'active' ) {
			self::page_missing( '商品不存在或已下架，请返回商城查看其他商品。' );
			return;
		}
		try {
			$stock = (int) Shop::stock( $id );
		} catch ( \Throwable $e ) {
			$stock = 0;
		}
		$present  = self::present_product( $product, $stock, true );
		$return   = self::product_url( $id );
		$anon     = self::setting( 'commerce_anonymous', '1' ) === '1';
		$logged   = is_user_logged_in();
		$guest_note = '';
		if ( ! $logged ) {
			$guest_note = $anon
				? '无需注册即可购买，下一步填写接收邮箱；已有账号可登录，享受会员与分组优惠。'
				: '购买此商品前需要先登录账号。';
		}
		self::render(
			'product.php',
			[
				'nav'            => self::shop_nav( 'shop', $return ),
				'product'        => $present,
				'buy_url'        => self::buy_url(),
				'nonce'          => wp_create_nonce( 'lt_purchase' ),
				'return_to'      => $return,
				'sold_out'       => $present['sold_out'],
				'max_qty'        => $present['max_qty'],
				'guest_note'     => $guest_note,
				'is_guest'       => ! $logged,
				'shop_url'       => self::shop_url(),
				'lookup_url'     => self::lookup_url(),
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
			$order_no = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', self::post_str( 'order_no' ) ) );
			$order_no = mb_substr( (string) $order_no, 0, 32 );
			$email    = mb_substr( trim( self::post_str( 'buyer_email' ) ), 0, 190 );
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
						wp_safe_redirect( self::success_url( $order ), 303 );
						exit;
					}
					set_transient( $key, $fail + 1, 15 * MINUTE_IN_SECONDS );
					$error = '未找到匹配的订单，请核对订单号与下单邮箱后重试。';
				}
			}
		}
		$logged     = is_user_logged_in();
		$orders_url = $logged ? self::account_url( 'orders' ) : '';
		self::render(
			'guest-orders.php',
			[
				'action'     => self::lookup_url(),
				'nonce'      => wp_create_nonce( 'lt_order_lookup' ),
				'order_no'   => $order_no,
				'email'      => $email,
				'error'      => $error,
				'orders_url' => $orders_url,
				'logged_in'  => $logged,
				'shop_url'   => self::shop_url(),
			],
			'订单查询',
			200,
			[ 'lt-commerce--lookup' ],
			true
		);
	}

	/* --------------------------------------------------------------------- */
	/* Checkout                                                                */
	/* --------------------------------------------------------------------- */

	private static function handle_checkout(): void {
		$order_no = sanitize_text_field( wp_unslash( (string) $_GET['lt_checkout'] ) );
		$key      = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? wp_unslash( $_GET['key'] ) : '';
		if ( ! class_exists( Orders::class ) ) {
			self::service_unavailable();
			return;
		}
		$order = self::authorize_order( $order_no, $key );
		if ( ! $order ) {
			self::order_missing();
			return;
		}
		$o = self::present_order( $order );
		if ( 'paid' === $o['status'] ) {
			wp_safe_redirect( self::success_url( $o ), 303 );
			exit;
		}

		$error       = '';
		$qr          = null;
		$status_code = 200;
		$selected    = '';
		$checkout    = self::checkout_url( $o );
		$success     = self::success_url( $o );

		if ( 'POST' === (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			$nonce    = isset( $_POST['_lt_nonce'] ) && is_string( $_POST['_lt_nonce'] ) ? wp_unslash( $_POST['_lt_nonce'] ) : '';
			$selected = sanitize_key( self::post_str( 'gateway' ) );
			if ( ! wp_verify_nonce( $nonce, 'lt_pay_' . $o['order_no'] ) ) {
				$error       = '页面已过期或请求无效，请刷新本页后重试。';
				$status_code = 403;
			} elseif ( $selected === '' ) {
				$error = '请选择一种支付方式。';
			} elseif ( ! class_exists( Manager::class ) || ! method_exists( Manager::class, 'start' ) ) {
				$error = '支付服务暂不可用，请稍后重试或联系站点管理员。';
			} else {
				$result = self::try_call( static fn() => Manager::start( $order, $selected ) );
				if ( is_wp_error( $result ) ) {
					$error = $result->get_error_message();
				} elseif ( ! is_array( $result ) ) {
					$error = '支付服务返回异常，请稍后重试或更换支付方式。';
				} else {
					$type = isset( $result['type'] ) && is_string( $result['type'] ) ? $result['type'] : '';
					if ( 'completed' === $type || 'redirect' === $type ) {
						$url = '';
						if ( 'completed' === $type ) {
							$url = isset( $result['redirect'] ) && is_string( $result['redirect'] ) ? $result['redirect'] : '';
							if ( $url === '' ) {
								$url = $success;
							}
						} elseif ( isset( $result['url'] ) && is_string( $result['url'] ) ) {
							$url = $result['url'];
						}
						if ( self::is_redirectable( $url ) ) {
							self::redirect_to_payment( $url );
							return;
						}
						$error = '支付页面暂时无法打开，请稍后重试或更换支付方式。';
					} elseif ( 'qr' === $type ) {
						$content = isset( $result['qr'] ) && is_string( $result['qr'] ) ? trim( $result['qr'] ) : '';
						$hint    = isset( $result['hint'] ) && is_string( $result['hint'] ) ? sanitize_text_field( $result['hint'] ) : '';
						if ( $content === '' ) {
							$error = '支付服务未返回二维码内容，请更换支付方式重试。';
						} else {
							$qr = [
								'content'       => $content,
								'hint'          => $hint !== '' ? $hint : '请使用对应的手机应用扫描二维码完成支付。',
								'gateway_label' => self::gateway_label( $selected ),
							];
						}
					} else {
						$error = '支付服务返回了无法识别的结果，请更换支付方式重试。';
					}
				}
			}

			// The gateway may have completed the order (or the order changed meanwhile).
			if ( null === $qr ) {
				try {
					$fresh = Orders::get_by_no( $o['order_no'] );
				} catch ( \Throwable $e ) {
					$fresh = null;
				}
				if ( is_array( $fresh ) ) {
					$o = self::present_order( $fresh );
					if ( 'paid' === $o['status'] && $error === '' ) {
						wp_safe_redirect( self::success_url( $o ), 303 );
						exit;
					}
				}
			}
		}

		$methods     = self::checkout_methods( $o, $selected );
		$has_enabled = false;
		foreach ( $methods as $method ) {
			if ( ! $method['disabled'] ) {
				$has_enabled = true;
				break;
			}
		}

		$state = 'pending';
		if ( 'cancelled' === $o['status'] ) {
			$state = 'cancelled';
		} elseif ( 'refunded' === $o['status'] ) {
			$state = 'refunded';
		} elseif ( $o['expired'] ) {
			$state = 'expired';
		}

		self::render(
			'checkout.php',
			[
				'o'            => $o,
				'state'        => $state,
				'checkout_url' => $checkout,
				'success_url'  => $success,
				'form_action'  => $checkout,
				'nonce'        => wp_create_nonce( 'lt_pay_' . $o['order_no'] ),
				'methods'      => $methods,
				'has_enabled'  => $has_enabled,
				'error'        => $error,
				'qr'           => $qr,
				'poll'         => [
					'status_url'  => add_query_arg( [ 'lt_payment' => 'status', 'order' => $o['order_no'], 'key' => $o['access_key'] ], home_url( '/' ) ),
					'success_url' => $success,
					'order_no'    => $o['order_no'],
				],
				'shop_url'     => self::shop_url(),
				'lookup_url'   => self::lookup_url(),
			],
			'收银台',
			$status_code,
			[ 'lt-commerce--checkout' ],
			true
		);
	}

	/**
	 * Build payment method cards. Disabled methods stay visible with the reason
	 * (wallet not logged in / insufficient balance).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function checkout_methods( array $o, string $selected ): array {
		if ( ! class_exists( Manager::class ) || ! method_exists( Manager::class, 'available' ) ) {
			return [];
		}
		try {
			$raw = Manager::available( true );
		} catch ( \Throwable $e ) {
			error_log( '[Litheme Storefront] ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return [];
		}
		if ( ! is_array( $raw ) ) {
			return [];
		}
		$uid     = get_current_user_id();
		$balance = null;
		if ( $uid > 0 && class_exists( Wallet::class ) && method_exists( Wallet::class, 'balance' ) ) {
			try {
				$balance = (int) Wallet::balance( $uid );
			} catch ( \Throwable $e ) {
				$balance = null;
			}
		}
		$methods = [];
		$seen    = [];
		foreach ( $raw as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$id = isset( $item['id'] ) && is_string( $item['id'] ) ? sanitize_key( $item['id'] ) : '';
			if ( $id === '' || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$type        = ( isset( $item['type'] ) && 'wallet' === $item['type'] ) ? 'wallet' : 'external';
			$label       = isset( $item['label'] ) && is_string( $item['label'] ) && trim( $item['label'] ) !== '' ? sanitize_text_field( $item['label'] ) : self::gateway_label( $id );
			$desc        = isset( $item['description'] ) && is_string( $item['description'] ) ? sanitize_text_field( $item['description'] ) : '';
			$reason      = '';
			$balance_txt = '';
			if ( 'wallet' === $type ) {
				if ( ! is_user_logged_in() ) {
					$reason = '登录后可使用钱包余额支付。';
				} elseif ( $uid > 0 && (int) $o['user_id'] === $uid && $balance !== null ) {
					$balance_txt = '当前余额 ' . Money::format( $balance );
				}
				if ( $reason === '' ) {
					if ( (int) $o['user_id'] <= 0 ) {
						$reason = '访客订单不支持钱包余额支付。';
					} elseif ( (int) $o['user_id'] !== $uid ) {
						$reason = '请登录下单账号后使用钱包余额。';
					} elseif ( $balance === null ) {
						$reason = '暂时无法读取钱包余额，请稍后重试。';
					} elseif ( $balance < (int) $o['payable_amount'] ) {
						$reason = '钱包余额不足，当前 ' . Money::format( $balance ) . '，应付 ' . $o['payable_text'] . '。';
					}
				}
			}
			$methods[] = [
				'id'           => $id,
				'label'        => $label,
				'description'  => $desc,
				'type'         => $type,
				'icon'         => self::gateway_icon( $id, $type ),
				'disabled'     => $reason !== '',
				'reason'       => $reason,
				'balance_text' => $balance_txt,
				'checked'      => false,
			];
		}

		$first_enabled = '';
		foreach ( $methods as $method ) {
			if ( ! $method['disabled'] ) {
				$first_enabled = $method['id'];
				break;
			}
		}
		$chosen = '';
		if ( $selected !== '' ) {
			foreach ( $methods as $method ) {
				if ( $method['id'] === $selected && ! $method['disabled'] ) {
					$chosen = $selected;
					break;
				}
			}
		}
		if ( $chosen === '' ) {
			$chosen = $first_enabled;
		}
		foreach ( $methods as $i => $method ) {
			$methods[ $i ]['checked'] = ( $method['id'] === $chosen );
		}
		return $methods;
	}

	/* --------------------------------------------------------------------- */
	/* Order result / detail                                                   */
	/* --------------------------------------------------------------------- */

	private static function handle_order(): void {
		$order_no = sanitize_text_field( wp_unslash( (string) $_GET['lt_order'] ) );
		$key      = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? wp_unslash( $_GET['key'] ) : '';
		if ( ! class_exists( Orders::class ) ) {
			self::service_unavailable();
			return;
		}
		$order = self::authorize_order( $order_no, $key );
		if ( ! $order ) {
			self::order_missing();
			return;
		}
		$o = self::present_order( $order );

		$state   = 'pending';
		$icon    = 'clock';
		$tone    = 'pending';
		$heading = '等待支付';
		if ( 'paid' === $o['status'] ) {
			$state   = 'paid';
			$icon    = 'badge-check';
			$tone    = 'success';
			$heading = '支付成功';
		} elseif ( 'cancelled' === $o['status'] ) {
			$state   = 'cancelled';
			$icon    = 'circle-x';
			$tone    = 'muted';
			$heading = '订单已取消';
		} elseif ( 'refunded' === $o['status'] ) {
			$state   = 'refunded';
			$icon    = 'rotate-ccw';
			$tone    = 'muted';
			$heading = '订单已退款';
		} elseif ( $o['expired'] ) {
			$state   = 'expired';
			$icon    = 'hourglass';
			$tone    = 'muted';
			$heading = '订单已超时';
		}

		$cards             = [];
		$delivery_content  = '';
		$delivery_url      = '';
		$landing_url       = '';
		$product_exists    = false;
		$delivery_type    = '';
		$article_url      = '';
		$entitlement_label = '';
		$membership_url   = '';
		$rebuy_url        = self::shop_url();

		if ( 'card' === $o['item_type'] ) {
			$product = null;
			if ( class_exists( Shop::class ) && method_exists( Shop::class, 'product' ) ) {
				try {
					$product = Shop::product( $o['item_id'] );
				} catch ( \Throwable $e ) {
					$product = null;
				}
			}
			$product_exists = is_array( $product );
			$delivery_type  = $product_exists ? (string) ( $product['delivery_type'] ?? 'cards' ) : '';
			if ( 'paid' === $o['status'] ) {
				if ( method_exists( Orders::class, 'delivered_cards' ) ) {
					try {
						$raw_cards = Orders::delivered_cards( $o['id'] );
					} catch ( \Throwable $e ) {
						$raw_cards = [];
					}
					foreach ( (array) $raw_cards as $row ) {
						$row    = is_array( $row ) ? $row : (array) $row;
						$no     = isset( $row['card_no'] ) ? (string) $row['card_no'] : '';
						$secret = isset( $row['card_secret'] ) ? (string) $row['card_secret'] : '';
						if ( $no === '' && $secret === '' ) {
							continue;
						}
						$cards[] = [ 'card_no' => $no, 'card_secret' => $secret ];
					}
				}
				if ( 'content' === $delivery_type ) {
					$delivery_content = trim( (string) ( $product['delivery_content'] ?? '' ) );
				}
			}
			if ( $product_exists ) {
				$rebuy_url = self::product_url( $o['item_id'] );
			}
		} elseif ( in_array( $o['item_type'], [ 'read', 'copy', 'download', 'block' ], true ) ) {
			$permalink = $o['item_id'] > 0 ? get_permalink( $o['item_id'] ) : '';
			$article_url = is_string( $permalink ) ? $permalink : '';
			$entitlement_label = [
				'read'     => '返回文章继续阅读',
				'copy'     => '返回文章复制内容',
				'download' => '返回文章下载文件',
				'block'    => '返回文章查看已购内容',
			][ $o['item_type'] ] ?? '返回文章';
			if ( $article_url !== '' ) {
				$rebuy_url = $article_url;
			}
		} elseif ( 'membership' === $o['item_type'] ) {
			$membership_url = self::account_url( 'membership' );
			if ( $membership_url !== '' ) {
				$rebuy_url = $membership_url;
			}
		} elseif ( 'landing' === $o['item_type'] ) {
			$meta        = is_array( $order['meta'] ?? null ) ? $order['meta'] : [];
			$landing_url = isset( $meta['landing_url'] ) && is_string( $meta['landing_url'] ) ? esc_url_raw( $meta['landing_url'] ) : '';
			if ( 'paid' === $o['status'] && 'done' === $o['fulfillment'] ) {
				$delivery_content = trim( (string) ( $meta['delivery_content'] ?? '' ) );
				$delivery_url     = isset( $meta['delivery_url'] ) && is_string( $meta['delivery_url'] ) ? esc_url_raw( $meta['delivery_url'] ) : '';
				if ( ! empty( $meta['card_product_id'] ) ) {
					$cards = Orders::delivered_cards( $o['id'] );
				}
			}
			if ( $landing_url !== '' ) {
				$rebuy_url = $landing_url;
			}
		}

		$card_waiting    = 'paid' === $state && 'card' === $o['item_type'] && ! $cards && $delivery_content === '' && $product_exists && 'cards' === $delivery_type && 'done' !== $o['fulfillment'] && 'failed' !== $o['fulfillment'];
		$card_failed     = 'paid' === $state && 'card' === $o['item_type'] && ! $cards && $delivery_content === '' && 'failed' === $o['fulfillment'];
		$delivery_missing = 'paid' === $state && 'card' === $o['item_type'] && ! $cards && $delivery_content === '' && ! $card_waiting && ! $card_failed;

		if ( 'paid' === $state ) {
			if ( 'card' === $o['item_type'] ) {
				if ( $cards ) {
					$message = '卡密已发放，请及时复制并妥善保存。';
				} elseif ( $delivery_content !== '' ) {
					$message = '支付已成功，交付内容已解锁，请妥善保存。';
				} elseif ( $card_failed ) {
					$message = '支付已成功，但自动发卡未能完成。请联系站点管理员并提供订单号，我们会尽快为你处理。';
				} elseif ( $card_waiting ) {
					$message = '支付已成功，卡密正在发放中，请稍后刷新本页查看。';
				} else {
					$message = '支付已成功，但交付信息暂时无法读取。请联系站点管理员并提供订单号，我们会尽快为你处理。';
				}
			} elseif ( 'membership' === $o['item_type'] ) {
				$message = '会员权益已开通，可在会员中心查看当前有效期。';
			} elseif ( 'landing' === $o['item_type'] ) {
				$message = match ( true ) {
					'failed' === $o['fulfillment'] => '支付已成功，自动交付未完成，请凭订单号联系站长处理。',
					! empty( $cards ) || $delivery_content !== '' || $delivery_url !== '' => '支付成功，已为您解锁下方交付内容，请妥善保存。',
					default => '支付成功，订单已完成，创作者将按页面说明为您提供服务。',
				};
			} elseif ( $article_url !== '' ) {
				$message = '购买成功，相应权限已解锁，现在可以返回文章继续使用。';
			} else {
				$message = '支付成功，订单已完成。';
			}
		} elseif ( 'pending' === $state ) {
			$message = $o['expires_local'] !== ''
				? '订单已创建，请在 ' . $o['expires_local'] . ' 前完成支付。'
				: '订单已创建，请尽快完成支付。';
		} elseif ( 'expired' === $state ) {
			$message = '订单已超过支付时限，无法继续支付。请返回商城重新下单。';
		} elseif ( 'cancelled' === $state ) {
			$message = '该订单已取消，未完成支付。如仍需购买，可以重新下单。';
		} else {
			$message = '该订单已退款，如有疑问请联系站点管理员。';
		}

		$poll = null;
		if ( 'pending' === $state ) {
			$poll = [
				'status_url'  => add_query_arg( [ 'lt_payment' => 'status', 'order' => $o['order_no'], 'key' => $o['access_key'] ], home_url( '/' ) ),
				'success_url' => self::success_url( $o ),
				'order_no'    => $o['order_no'],
			];
		}

		$shop_action    = [ 'label' => '返回商城', 'url' => self::shop_url(), 'primary' => false ];
		$orders_url     = self::account_url( 'orders' );
		$orders_link    = $o['is_guest'] ? self::lookup_url() : ( $orders_url !== '' ? $orders_url : self::lookup_url() );
		$orders_label   = $o['is_guest'] ? '查询订单' : '我的订单';
		$actions        = [];
		if ( 'paid' === $state ) {
			if ( 'membership' === $o['item_type'] && $membership_url !== '' ) {
				$actions[] = [ 'label' => '前往会员中心', 'url' => $membership_url, 'primary' => true ];
				$actions[] = $shop_action;
			} elseif ( 'landing' === $o['item_type'] && $landing_url !== '' ) {
				$actions[] = [ 'label' => '返回活动页面', 'url' => $landing_url, 'primary' => true ];
				$actions[] = $shop_action;
			} elseif ( $article_url !== '' ) {
				$actions[] = [ 'label' => $entitlement_label, 'url' => $article_url, 'primary' => true ];
				$actions[] = $shop_action;
			} else {
				$actions[] = [ 'label' => '返回商城', 'url' => self::shop_url(), 'primary' => true ];
				if ( 'card' === $o['item_type'] && $product_exists ) {
					$actions[] = [ 'label' => '再次购买', 'url' => $rebuy_url, 'primary' => false ];
				}
			}
			$actions[] = [ 'label' => $orders_label, 'url' => $orders_link, 'primary' => false ];
		} elseif ( 'pending' === $state ) {
			$actions[] = [ 'label' => '继续支付', 'url' => self::checkout_url( $o ), 'primary' => true ];
			$actions[] = $shop_action;
			$actions[] = [ 'label' => $orders_label, 'url' => $orders_link, 'primary' => false ];
		} elseif ( $rebuy_url !== '' && $rebuy_url !== self::shop_url() ) {
			$actions[] = [ 'label' => '重新下单', 'url' => $rebuy_url, 'primary' => true ];
			$actions[] = $shop_action;
			$actions[] = [ 'label' => $orders_label, 'url' => $orders_link, 'primary' => false ];
		} else {
			$actions[] = [ 'label' => '返回商城', 'url' => self::shop_url(), 'primary' => true ];
			$actions[] = [ 'label' => $orders_label, 'url' => $orders_link, 'primary' => false ];
		}

		$pay_error_raw = $_GET['pay_error'] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag.
		$pay_error     = is_string( $pay_error_raw ) && '1' === wp_unslash( $pay_error_raw );
		$pay_error_text = '';
		if ( $pay_error ) {
			if ( 'paid' === $state ) {
				$pay_error_text = '已确认你的支付结果，订单已支付成功，无需重复付款。';
			} elseif ( 'pending' === $state ) {
				$pay_error_text = '支付尚未完成，或支付结果仍在确认中。请稍后刷新本页，或重新选择支付方式完成支付。';
			} else {
				$pay_error_text = '支付结果未能确认，请核对订单状态；如已扣款，请联系站点管理员并提供订单号。';
			}
		}

		self::render(
			'order.php',
			[
				'o'                  => $o,
				'state'              => $state,
				'icon'               => $icon,
				'tone'               => $tone,
				'heading'            => $heading,
				'message'            => $message,
				'cards'              => $cards,
				'delivery_url'       => $delivery_url,
				'landing_url'        => $landing_url,
				'delivery_content'   => $delivery_content,
				'delivery_type'      => $delivery_type,
				'card_waiting'       => $card_waiting,
				'card_failed'        => $card_failed,
				'delivery_missing'   => $delivery_missing,
				'article_url'        => $article_url,
				'entitlement_label'  => $entitlement_label,
				'membership_url'     => $membership_url,
				'actions'            => $actions,
				'poll'               => $poll,
				'pay_error'          => $pay_error,
				'pay_error_text'     => $pay_error_text,
				'checkout_url'       => self::checkout_url( $o ),
				'order_url'          => self::success_url( $o ),
				'shop_url'           => self::shop_url(),
				'lookup_url'         => self::lookup_url(),
			],
			'订单详情',
			200,
			[ 'lt-commerce--order' ],
			true
		);
	}

	/* --------------------------------------------------------------------- */
	/* Data presentation                                                       */
	/* --------------------------------------------------------------------- */

	private static function present_order( array $order ): array {
		$num = static fn( string $key ): int => (int) ( $order[ $key ] ?? 0 );
		$o   = [
			'id'              => $num( 'id' ),
			'order_no'        => (string) ( $order['order_no'] ?? '' ),
			'access_key'      => (string) ( $order['access_key'] ?? '' ),
			'user_id'         => $num( 'user_id' ),
			'buyer_name'      => (string) ( $order['buyer_name'] ?? '' ),
			'buyer_email'     => (string) ( $order['buyer_email'] ?? '' ),
			'item_type'       => (string) ( $order['item_type'] ?? '' ),
			'item_id'         => $num( 'item_id' ),
			'item_key'        => (string) ( $order['item_key'] ?? '' ),
			'title'           => (string) ( $order['title'] ?? '' ),
			'quantity'        => max( 1, $num( 'quantity' ) ),
			'unit_amount'     => $num( 'unit_amount' ),
			'amount'          => $num( 'amount' ),
			'discount_amount' => $num( 'discount_amount' ),
			'payable_amount'  => $num( 'payable_amount' ),
			'paid_amount'     => $num( 'paid_amount' ),
			'status'          => (string) ( $order['status'] ?? 'pending' ),
			'fulfillment'     => (string) ( $order['fulfillment'] ?? 'none' ),
			'gateway'         => (string) ( $order['gateway'] ?? '' ),
			'created_at'      => (string) ( $order['created_at'] ?? '' ),
			'paid_at'         => (string) ( $order['paid_at'] ?? '' ),
			'expires_at'      => (string) ( $order['expires_at'] ?? '' ),
		];
		$o['unit_text']        = Money::format( $o['unit_amount'] );
		$o['amount_text']      = Money::format( $o['amount'] );
		$o['discount_text']    = Money::format( $o['discount_amount'] );
		$o['payable_text']     = Money::format( $o['payable_amount'] );
		$o['paid_text']        = Money::format( $o['paid_amount'] );
		$o['status_label']     = self::status_label( $o['status'] );
		$o['fulfillment_label'] = self::fulfillment_label( $o['fulfillment'] );
		$o['gateway_label']    = self::gateway_label( $o['gateway'] );
		$o['created_local']    = self::local_time( $o['created_at'] );
		$o['paid_local']       = self::local_time( $o['paid_at'] );
		$o['expires_local']    = self::local_time( $o['expires_at'] );
		$expires_ts            = $o['expires_at'] !== '' ? strtotime( $o['expires_at'] . ' UTC' ) : false;
		$o['expired']          = 'pending' === $o['status'] && $expires_ts && $expires_ts <= time();
		$o['is_guest']         = 0 === $o['user_id'];
		return $o;
	}

	private static function present_product( array $product, int $stock, bool $with_html ): array {
		$id          = (int) ( $product['id'] ?? 0 );
		$price       = (int) ( $product['price'] ?? 0 );
		$original    = (int) ( $product['original_price'] ?? 0 );
		$delivery    = (string) ( $product['delivery_type'] ?? 'cards' ) === 'content' ? 'content' : 'cards';
		$max         = max( 1, (int) ( $product['max_per_order'] ?? 10 ) );
		$description = (string) ( $product['description'] ?? '' );
		$excerpt     = wp_trim_words( wp_strip_all_tags( $description ), 30, '…' );
		if ( $excerpt === '' ) {
			$excerpt = (string) ( $product['subtitle'] ?? '' );
		}
		$sold_out  = 0 === $stock;
		$max_qty   = $stock > 0 ? min( $max, $stock ) : $max;
		return [
			'id'              => $id,
			'title'           => (string) ( $product['title'] ?? '未命名商品' ),
			'subtitle'        => (string) ( $product['subtitle'] ?? '' ),
			'excerpt'         => $excerpt,
			'cover'           => (string) ( $product['cover'] ?? '' ),
			'price'           => $price,
			'price_text'      => Money::format( $price ),
			'original_price'  => $original,
			'original_text'   => $original > $price ? Money::format( $original ) : '',
			'delivery_type'   => $delivery,
			'delivery_label'  => 'content' === $delivery ? '内容交付' : '自动发卡',
			'delivery_note'   => 'content' === $delivery
				? '付款成功后即可在订单页查看交付内容。'
				: '付款成功后系统自动发放卡密，可在订单页随时查看。',
			'stock'           => $stock,
			'stock_text'      => -1 === $stock ? '库存充足' : ( $stock > 0 ? '剩余 ' . $stock . ' 件' : '已售罄' ),
			'sales'           => (int) ( $product['sales'] ?? 0 ),
			'max_per_order'   => $max,
			'max_qty'         => max( 1, $max_qty ),
			'sold_out'        => $sold_out,
			'buyable'         => ! $sold_out,
			'url'             => self::product_url( $id ),
			'description_html' => $with_html ? wp_kses_post( wpautop( $description ) ) : '',
		];
	}

	private static function present_plan( array $plan ): array {
		$id       = (int) ( $plan['id'] ?? 0 );
		$price    = (int) ( $plan['price'] ?? 0 );
		$original = (int) ( $plan['original_price'] ?? 0 );
		$features = [];
		if ( isset( $plan['feature_list'] ) && is_array( $plan['feature_list'] ) ) {
			foreach ( $plan['feature_list'] as $line ) {
				if ( is_scalar( $line ) ) {
					$line = trim( sanitize_text_field( (string) $line ) );
					if ( $line !== '' ) {
						$features[] = $line;
					}
				}
			}
		}
		if ( ! $features && isset( $plan['features'] ) ) {
			$lines = is_array( $plan['features'] ) ? $plan['features'] : preg_split( '/\r\n|\r|\n/', (string) $plan['features'] );
			foreach ( (array) $lines as $line ) {
				if ( is_scalar( $line ) ) {
					$line = trim( sanitize_text_field( (string) $line ) );
					if ( $line !== '' ) {
						$features[] = $line;
					}
				}
			}
		}
		$rate     = max( 1, min( 100, (int) ( $plan['discount_rate'] ?? 100 ) ) );
		$discount = '';
		if ( $rate < 100 ) {
			$discount = rtrim( rtrim( number_format( $rate / 10, 1, '.', '' ), '0' ), '.' ) . ' 折';
		}
		$days = max( 1, (int) ( $plan['duration_days'] ?? 30 ) );
		return [
			'id'             => $id,
			'title'          => (string) ( $plan['title'] ?? '会员方案' ),
			'subtitle'       => (string) ( $plan['subtitle'] ?? '' ),
			'description'    => trim( wp_strip_all_tags( (string) ( $plan['description'] ?? '' ) ) ),
			'badge'          => trim( sanitize_text_field( (string) ( $plan['badge'] ?? '' ) ) ),
			'price'          => $price,
			'price_text'     => Money::format( $price ),
			'original_text'  => $original > $price ? Money::format( $original ) : '',
			'duration_days'  => $days,
			'duration_label' => $days . ' 天',
			'features'       => array_slice( $features, 0, 12 ),
			'discount_rate'  => $rate,
			'discount_label' => $discount,
		];
	}

	private static function shop_nav( string $active, string $return_url ): array {
		$logged      = is_user_logged_in();
		$orders_url  = $logged ? ( self::account_url( 'orders' ) ?: admin_url( 'profile.php' ) ) : self::lookup_url();
		$account_url = $logged ? ( self::account_url( 'profile' ) ?: admin_url( 'profile.php' ) ) : self::login_url( $return_url );
		return [
			'active'        => $active,
			'logged_in'     => $logged,
			'items'         => [
				[ 'key' => 'shop', 'label' => '全部商品', 'url' => self::shop_url(), 'current' => 'shop' === $active ],
				[ 'key' => 'orders', 'label' => '我的订单', 'url' => $orders_url, 'current' => 'orders' === $active ],
			],
			'account_url'   => $account_url,
			'account_label' => $logged ? '用户中心' : '登录 / 注册',
		];
	}

	/* --------------------------------------------------------------------- */
	/* Small utilities                                                         */
	/* --------------------------------------------------------------------- */

	private static function authorize_order( string $order_no, string $key ): ?array {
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

	private static function checkout_url( array $order ): string {
		if ( class_exists( Orders::class ) && method_exists( Orders::class, 'checkout_url' ) ) {
			try {
				$url = Orders::checkout_url( $order );
				if ( is_string( $url ) && $url !== '' ) {
					return $url;
				}
			} catch ( \Throwable $e ) {
				// Fall back to the plain query URL below.
			}
		}
		return add_query_arg( [ 'lt_checkout' => (string) ( $order['order_no'] ?? '' ), 'key' => (string) ( $order['access_key'] ?? '' ) ], home_url( '/' ) );
	}

	private static function success_url( array $order ): string {
		if ( class_exists( Orders::class ) && method_exists( Orders::class, 'success_url' ) ) {
			try {
				$url = Orders::success_url( $order );
				if ( is_string( $url ) && $url !== '' ) {
					return $url;
				}
			} catch ( \Throwable $e ) {
				// Fall back to the plain query URL below.
			}
		}
		return add_query_arg( [ 'lt_order' => (string) ( $order['order_no'] ?? '' ), 'key' => (string) ( $order['access_key'] ?? '' ) ], home_url( '/' ) );
	}

	private static function account_url( string $section ): string {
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

	private static function login_url( string $return = '' ): string {
		if ( class_exists( Account::class ) && method_exists( Account::class, 'entry_url' ) ) {
			try {
				$url = Account::entry_url( $return );
				if ( is_string( $url ) && $url !== '' ) {
					return $url;
				}
			} catch ( \Throwable $e ) {
				// Fall through to the WordPress login form.
			}
		}
		return $return !== '' ? wp_login_url( $return ) : wp_login_url();
	}

	private static function current_buyer(): array {
		$user = wp_get_current_user();
		return [
			'user_id' => (int) $user->ID,
			'name'    => sanitize_text_field( wp_specialchars_decode( (string) $user->display_name, ENT_QUOTES ) ),
			'email'   => sanitize_email( (string) $user->user_email ),
		];
	}

	private static function setting( string $key, string $default = '' ): string {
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

	private static function status_label( string $status ): string {
		if ( class_exists( Orders::class ) && method_exists( Orders::class, 'status_label' ) ) {
			try {
				$label = Orders::status_label( $status );
				if ( is_string( $label ) && $label !== '' ) {
					return $label;
				}
			} catch ( \Throwable $e ) {
				// Use the built-in fallback below.
			}
		}
		$map = [ 'pending' => '待支付', 'paid' => '已支付', 'cancelled' => '已取消', 'refunded' => '已退款' ];
		return $map[ $status ] ?? $status;
	}

	private static function fulfillment_label( string $fulfillment ): string {
		if ( class_exists( Orders::class ) && method_exists( Orders::class, 'fulfillment_label' ) ) {
			try {
				$label = Orders::fulfillment_label( $fulfillment );
				if ( is_string( $label ) && $label !== '' ) {
					return $label;
				}
			} catch ( \Throwable $e ) {
				// Use the built-in fallback below.
			}
		}
		$map = [ 'none' => '未开始', 'pending' => '待发放', 'done' => '已发放', 'failed' => '发放失败' ];
		return $map[ $fulfillment ] ?? $fulfillment;
	}

	private static function gateway_label( string $gateway ): string {
		if ( $gateway === '' ) {
			return '—';
		}
		// Prefer the gateway's own label so checkout and order pages stay in sync.
		if ( class_exists( Manager::class ) && method_exists( Manager::class, 'get' ) ) {
			try {
				$gw = Manager::get( $gateway );
				if ( is_object( $gw ) && method_exists( $gw, 'label' ) ) {
					$label = $gw->label();
					if ( is_string( $label ) && $label !== '' ) {
						return $label;
					}
				}
			} catch ( \Throwable $e ) {
				// Fall back to the built-in label map below.
			}
		}
		$map = [
			'wallet'          => '余额支付',
			'wechat'          => '微信支付',
			'alipay'          => '支付宝',
			'hupijiao_wechat' => '微信支付（虎皮椒）',
			'hupijiao_alipay' => '支付宝（虎皮椒）',
			'epay'            => '易支付',
			'paypal'          => 'PayPal',
		];
		return $map[ $gateway ] ?? $gateway;
	}

	private static function gateway_icon( string $id, string $type ): string {
		$map = [
			'wallet'          => 'wallet',
			'wechat'          => 'qr-code',
			'alipay'          => 'smartphone',
			'hupijiao_wechat' => 'qr-code',
			'hupijiao_alipay' => 'smartphone',
			'epay'            => 'credit-card',
			'paypal'          => 'globe',
		];
		return $map[ $id ] ?? ( 'wallet' === $type ? 'wallet' : 'credit-card' );
	}

	private static function local_time( string $utc ): string {
		if ( $utc === '' || str_starts_with( $utc, '0000-00-00' ) ) {
			return '';
		}
		$ts = strtotime( $utc . ' UTC' );
		if ( ! $ts ) {
			return '';
		}
		return wp_date( 'Y-m-d H:i', $ts );
	}

	/** Only allow http(s) local URLs or single-slash relative paths as return targets. */
	private static function safe_return_to( string $raw, string $fallback ): string {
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

	private static function is_redirectable( string $url ): bool {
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
	 * Send the browser to an external or local payment page. Only the exact host
	 * supplied by the trusted payment manager is allowed for this request.
	 */
	private static function redirect_to_payment( string $url ): void {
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

	private static function try_call( callable $callback ): mixed {
		try {
			return $callback();
		} catch ( \Throwable $e ) {
			error_log( '[Litheme Storefront] ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return new \WP_Error( 'lt_internal', '操作未能完成，请稍后重试或联系站点管理员。' );
		}
	}

	private static function post_str( string $key ): string {
		$value = $_POST[ $key ] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by callers.
		return is_string( $value ) ? trim( wp_unslash( $value ) ) : '';
	}

	private static function post_positive_int( string $key ): int {
		$value = self::post_str( $key );
		if ( $value === '' ) {
			return 0;
		}
		$parsed = filter_var( $value, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
		return false === $parsed ? 0 : (int) $parsed;
	}

	private static function default_actions(): array {
		$actions = [ [ 'label' => '返回商城', 'url' => self::shop_url(), 'primary' => true ] ];
		$orders  = self::account_url( 'orders' );
		if ( is_user_logged_in() && $orders !== '' ) {
			$actions[] = [ 'label' => '我的订单', 'url' => $orders, 'primary' => false ];
		} else {
			$actions[] = [ 'label' => '查询订单', 'url' => self::lookup_url(), 'primary' => false ];
		}
		return $actions;
	}

	/* --------------------------------------------------------------------- */
	/* Rendering helpers                                                       */
	/* --------------------------------------------------------------------- */

	/**
	 * @param array<int,array{label:string,url:string,primary?:bool}> $actions
	 * @param array<string,mixed>                                     $extra
	 */
	private static function notice( string $title, string $message, int $status = 400, array $actions = [], array $extra = [] ): void {
		self::render(
			'notice.php',
			array_merge(
				[
					'eyebrow' => '提示',
					'title'   => $title,
					'message' => $message,
					'tone'    => 'error',
					'actions' => $actions ?: self::default_actions(),
					'hint'    => '',
				],
				$extra
			),
			$title,
			$status,
			[ 'lt-commerce--notice' ],
			true
		);
	}

	private static function page_missing( string $message = '' ): void {
		self::notice(
			'页面不存在',
			$message !== '' ? $message : '你访问的页面不存在，可能已下架或链接有误。',
			404,
			[
				[ 'label' => '返回商城', 'url' => self::shop_url(), 'primary' => true ],
				[ 'label' => '查询订单', 'url' => self::lookup_url(), 'primary' => false ],
			],
			[ 'eyebrow' => '404', 'tone' => 'warn' ]
		);
	}

	private static function order_missing(): void {
		self::notice(
			'订单不存在',
			'订单不存在，或你无权查看该订单。请核对订单号与访问链接后重试。',
			404,
			self::default_actions(),
			[ 'eyebrow' => '订单', 'tone' => 'warn' ]
		);
	}

	private static function service_unavailable( string $message = '商城服务暂不可用，请稍后再试。' ): void {
		self::notice(
			'服务暂不可用',
			$message,
			503,
			[
				[ 'label' => '返回商城', 'url' => self::shop_url(), 'primary' => true ],
				[ 'label' => '返回首页', 'url' => home_url( '/' ), 'primary' => false ],
			],
			[ 'eyebrow' => '商城', 'tone' => 'warn' ]
		);
	}

	private static function render( string $template, array $context, string $title, int $status = 200, array $body_classes = [], bool $private = true ): void {
		self::$context = $context;
		status_header( $status );
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$full = $site !== '' ? $title . ' · ' . $site : $title;
		add_filter( 'pre_get_document_title', static fn() => $full, 30 );
		add_filter(
			'body_class',
			static function ( array $classes ) use ( $body_classes ): array {
				return array_merge( $classes, [ 'lt-commerce-active' ], $body_classes );
			}
		);
		if ( $private ) {
			add_filter( 'wp_robots', 'wp_robots_no_robots' );
		}
		$file = LITHEME_DIR . '/templates/commerce/' . $template;
		add_filter( 'template_include', static fn() => $file, 99 );
	}
}
