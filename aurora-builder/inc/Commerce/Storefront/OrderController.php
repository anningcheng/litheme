<?php
namespace Litheme\Commerce\Storefront;

use Litheme\Commerce\Orders;
use Litheme\Commerce\Shop;

defined( 'ABSPATH' ) || exit;

/** 订单结果与详情页控制器。 */
final class OrderController {
	public static function handle_order(): void {
		$order_no = sanitize_text_field( wp_unslash( (string) $_GET['lt_order'] ) );
		$key      = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? wp_unslash( $_GET['key'] ) : '';
		if ( ! class_exists( Orders::class ) ) {
			View::service_unavailable();
			return;
		}
		$order = Support::authorize_order( $order_no, $key );
		if ( ! $order ) {
			View::order_missing();
			return;
		}
		$o = Presenter::present_order( $order );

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
		$rebuy_url        = Urls::shop_url();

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
				$rebuy_url = Urls::product_url( $o['item_id'] );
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
			$membership_url = Urls::account_url( 'membership' );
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
				'success_url' => Urls::success_url( $o ),
				'order_no'    => $o['order_no'],
			];
		}

		$shop_action    = [ 'label' => '返回商城', 'url' => Urls::shop_url(), 'primary' => false ];
		$orders_url     = Urls::account_url( 'orders' );
		$orders_link    = $o['is_guest'] ? Urls::lookup_url() : ( $orders_url !== '' ? $orders_url : Urls::lookup_url() );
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
				$actions[] = [ 'label' => '返回商城', 'url' => Urls::shop_url(), 'primary' => true ];
				if ( 'card' === $o['item_type'] && $product_exists ) {
					$actions[] = [ 'label' => '再次购买', 'url' => $rebuy_url, 'primary' => false ];
				}
			}
			$actions[] = [ 'label' => $orders_label, 'url' => $orders_link, 'primary' => false ];
		} elseif ( 'pending' === $state ) {
			$actions[] = [ 'label' => '继续支付', 'url' => Urls::checkout_url( $o ), 'primary' => true ];
			$actions[] = $shop_action;
			$actions[] = [ 'label' => $orders_label, 'url' => $orders_link, 'primary' => false ];
		} elseif ( $rebuy_url !== '' && $rebuy_url !== Urls::shop_url() ) {
			$actions[] = [ 'label' => '重新下单', 'url' => $rebuy_url, 'primary' => true ];
			$actions[] = $shop_action;
			$actions[] = [ 'label' => $orders_label, 'url' => $orders_link, 'primary' => false ];
		} else {
			$actions[] = [ 'label' => '返回商城', 'url' => Urls::shop_url(), 'primary' => true ];
			$actions[] = [ 'label' => $orders_label, 'url' => $orders_link, 'primary' => false ];
		}

		$pay_error_raw = $_GET['pay_error'] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 仅用于显示的状态标记。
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

		View::render(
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
				'checkout_url'       => Urls::checkout_url( $o ),
				'order_url'          => Urls::success_url( $o ),
				'shop_url'           => Urls::shop_url(),
				'lookup_url'         => Urls::lookup_url(),
			],
			'订单详情',
			200,
			[ 'lt-commerce--order' ],
			true
		);
	}
}
