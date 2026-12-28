<?php
namespace Litheme\Commerce\Storefront;

use Litheme\Commerce\Content;
use Litheme\Commerce\Orders;
use Litheme\Commerce\Shop;

defined( 'ABSPATH' ) || exit;

/** 统一购买入口控制器：处理购买请求、匿名买家邮箱收集与下单跳转。 */
final class BuyController {
	private const TYPES = [ 'card', 'membership', 'read', 'copy', 'download', 'block' ];

	public static function handle_buy(): void {
		if ( 'POST' !== (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			View::notice(
				'购买入口',
				'请从商品详情或文章内的购买按钮进入结算流程。',
				405,
				View::default_actions(),
				[ 'eyebrow' => '商城', 'tone' => 'info' ]
			);
			return;
		}

		$nonce = isset( $_POST['_lt_nonce'] ) && is_string( $_POST['_lt_nonce'] ) ? wp_unslash( $_POST['_lt_nonce'] ) : '';
		if ( ! wp_verify_nonce( $nonce, 'lt_purchase' ) ) {
			View::notice(
				'请求已失效',
				'购买请求已失效或无效，请返回上一页刷新后重试。',
				403,
				View::default_actions(),
				[ 'eyebrow' => '安全校验', 'tone' => 'error' ]
			);
			return;
		}

		$type = Support::post_str( 'type' );
		if ( ! in_array( $type, self::TYPES, true ) ) {
			self::buy_error( '无法识别购买内容', '购买类型无效，请返回商品或文章页面重新发起购买。', Urls::shop_url() );
			return;
		}
		if ( ! class_exists( Orders::class ) ) {
			View::service_unavailable();
			return;
		}

		$return_to = Urls::safe_return_to( Support::post_str( 'return_to' ), '' );
		$item_ref  = mb_substr( Support::post_str( 'item_ref' ), 0, 191 );
		$quantity  = 1;
		$raw_qty   = Support::post_str( 'quantity' );
		if ( $raw_qty !== '' ) {
			$parsed_qty = filter_var( $raw_qty, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1, 'max_range' => 999 ] ] );
			if ( false === $parsed_qty ) {
				self::buy_error( '购买数量无效', '请填写有效的购买数量后再试。', $return_to ?: Urls::shop_url() );
				return;
			}
			$quantity = (int) $parsed_qty;
		}

		/* 会员 ------------------------------------------------------------- */
		if ( 'membership' === $type ) {
			$plan_id = Support::post_positive_int( 'plan_id' );
			$back    = $return_to ?: Urls::shop_url();
			if ( $plan_id <= 0 ) {
				self::buy_error( '会员方案无效', '请返回会员页面重新选择方案。', $back );
				return;
			}
			if ( ! is_user_logged_in() ) {
				wp_safe_redirect( Urls::login_url( $back ), 303 );
				exit;
			}
			$result = Support::try_call( static fn() => Orders::create_membership_order( $plan_id, Support::current_buyer() ) );
			self::finish_order( $result, $back );
			return;
		}

		/* 卡密商品 --------------------------------------------------------- */
		$product_id = 0;
		$post_id    = 0;
		$item       = null;
		$summary    = [ 'title' => '', 'kind' => '', 'quantity' => $quantity ];
		$back       = $return_to;

		if ( 'card' === $type ) {
			$product_id = Support::post_positive_int( 'product_id' );
			if ( $product_id <= 0 ) {
				self::buy_error( '商品不存在', '购买链接缺少有效的商品信息，请返回商城重新选择。', Urls::shop_url() );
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
					self::buy_error( '商品不存在或已下架', '该商品暂时无法购买，请返回商城选择其他商品。', Urls::shop_url() );
					return;
				}
			}
			$summary['title'] = is_array( $product ) ? (string) ( $product['title'] ?? '商品' ) : '商城商品';
			$summary['kind']  = is_array( $product ) && (string) ( $product['delivery_type'] ?? 'cards' ) === 'content' ? '内容交付商品' : '自动发卡商品';
			if ( $back === '' ) {
				$back = Urls::product_url( $product_id );
			}
		} else {
			$post_id = Support::post_positive_int( 'post_id' );
			$permalink = $post_id > 0 ? get_permalink( $post_id ) : '';
			$article   = is_string( $permalink ) && $permalink !== '' ? $permalink : '';
			if ( $back === '' ) {
				$back = $article !== '' ? $article : Urls::shop_url();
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
				View::service_unavailable( '内容付费服务暂不可用，请稍后再试。' );
				return;
			}
			$item = Support::try_call( static fn() => Content::purchase_item( $type, $post_id, $item_ref ) );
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

		/* 匿名购买需要填写邮箱并开启站点开关。 -------------------------- */
		if ( ! is_user_logged_in() ) {
			if ( Support::setting( 'commerce_anonymous', '1' ) !== '1' ) {
				wp_safe_redirect( Urls::login_url( $back ), 303 );
				exit;
			}
			$email = isset( $_POST['buyer_email'] ) && is_string( $_POST['buyer_email'] ) ? trim( wp_unslash( $_POST['buyer_email'] ) ) : '';
			$name  = Support::post_str( 'buyer_name' );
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
				View::render(
					'buy-guest.php',
					[
						'intro'       => '填写邮箱后即可继续前往收银台。订单信息、卡密与交付内容会与这个邮箱关联，可用于之后查询订单。',
						'summary'     => $summary,
						'action'      => Urls::buy_url(),
						'hidden'      => $hidden,
						'email'       => mb_substr( $email, 0, 190 ),
						'name'        => mb_substr( sanitize_text_field( $name ), 0, 60 ),
						'email_error' => ( $email !== '' && ! $valid_email ) ? '请输入有效的邮箱地址。' : '',
						'back_url'    => $back,
						'need_login'  => Urls::login_url( $back ),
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
			$buyer = Support::current_buyer();
		}

		if ( 'card' === $type ) {
			$result = Support::try_call( static fn() => Orders::create_card_order( $product_id, $quantity, $buyer ) );
		} else {
			$result = Support::try_call(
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

	/** 将新建订单重定向到收银台，或说明失败原因。 */
	private static function finish_order( mixed $result, string $back ): void {
		if ( is_wp_error( $result ) ) {
			self::buy_error( '下单未完成', $result->get_error_message(), $back );
			return;
		}
		if ( ! is_array( $result ) || empty( $result['order_no'] ) ) {
			self::buy_error( '下单未完成', '订单创建异常，请稍后重试或联系站点管理员。', $back, 500 );
			return;
		}
		wp_safe_redirect( Urls::checkout_url( $result ), 303 );
		exit;
	}

	private static function buy_error( string $title, string $message, string $back, int $status = 400 ): void {
		$shop    = Urls::shop_url();
		$actions = [];
		if ( $back !== '' && $back !== $shop ) {
			$actions[] = [ 'label' => '返回上一页', 'url' => $back, 'primary' => true ];
			$actions[] = [ 'label' => '返回商城', 'url' => $shop, 'primary' => false ];
		} else {
			$actions[] = [ 'label' => '返回商城', 'url' => $shop, 'primary' => true ];
			$actions[] = [ 'label' => '查询订单', 'url' => Urls::lookup_url(), 'primary' => false ];
		}
		View::render(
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
}
