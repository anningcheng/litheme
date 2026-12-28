<?php
namespace Litheme\Commerce\Account;

use Litheme\Commerce\Groups;
use Litheme\Commerce\Memberships;
use Litheme\Commerce\Orders;
use Litheme\Commerce\Shop;
use Litheme\Core\Settings;

defined( 'ABSPATH' ) || exit;

/** 用户中心的订单、会员与卡密分区。 */
final class OrdersProvider extends AbstractProvider {
	public function member_sections(): array {
		return [ 'orders', 'membership', 'cards' ];
	}

	public function menu_items( int $user_id ): array {
		return [
			'orders'     => [ 'icon' => 'receipt', 'label' => '我的订单', 'group' => '资产', 'url' => self::url( 'orders' ), 'full' => true, 'order' => 70 ],
			'membership' => [ 'icon' => 'crown', 'label' => '会员中心', 'group' => '资产', 'url' => self::url( 'membership' ), 'full' => true, 'order' => 80 ],
			'cards'      => [ 'icon' => 'ticket', 'label' => '我的卡密', 'group' => '资产', 'url' => self::url( 'cards' ), 'full' => true, 'order' => 100 ],
		];
	}

	public function member_view( string $section, int $user_id, int $page, array $context ): ?array {
		return match ( $section ) {
			'orders' => self::orders_view( $user_id, $page ),
			'membership' => self::membership_view( $user_id ),
			'cards' => self::cards_view( $user_id, $page ),
			default => null,
		};
	}

	public function handle_post( string $section, int $user_id, string $action, array $context ): ?array {
		if ( 'orders' !== $section ) return null;
		if ( $action !== '' && $action !== 'cancel_order' ) return [ 'error' => '无效的操作。' ];
		$order_id = (int) filter_var( self::field( 'order_id' ), FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
		if ( $order_id < 1 ) return [ 'error' => '订单不存在。' ];
		$result = self::call( 'Orders', 'cancel', [ $order_id, $user_id ] );
		if ( is_wp_error( $result ) ) return [ 'error' => $result->get_error_message() ];
		if ( ! is_array( $result ) ) return [ 'error' => '订单取消失败，请稍后重试。' ];
		$extra = [];
		$status_filter = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		if ( in_array( $status_filter, [ 'pending', 'paid', 'cancelled', 'refunded' ], true ) ) $extra['status'] = $status_filter;
		return [
			'notice' => '订单已取消。',
			'saved' => 'cancel',
			'redirect' => add_query_arg( 'saved', 'cancel', self::url( 'orders', self::page_number( 'orders' ), $extra ) ),
		];
	}

	private static function orders_view( int $uid, int $page ): array {
		$status = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		$allowed = [ 'all', 'pending', 'paid', 'cancelled', 'refunded' ];
		if ( ! in_array( $status, $allowed, true ) ) $status = 'all';
		$labels = [ 'all' => '全部', 'pending' => '待支付', 'paid' => '已支付', 'cancelled' => '已取消', 'refunded' => '已退款' ];
		$data = [
			'ordersAvailable' => self::service( 'Orders' ),
			'ordersNotice' => '',
			'orders' => [],
			'orderTotal' => 0,
			'statusFilter' => $status,
			'statusTabs' => [],
			'prev' => '',
			'next' => '',
			'page' => 1,
			'pages' => 1,
		];
		foreach ( $labels as $key => $label ) {
			$data['statusTabs'][] = [
				'key' => $key, 'label' => $label,
				'url' => self::url( 'orders', 1, $key === 'all' ? [] : [ 'status' => $key ] ),
			];
		}
		if ( ! self::service( 'Orders' ) ) {
			$data['ordersNotice'] = '订单服务尚未启用。';
			return $data;
		}
		try {
			if ( $status === 'all' ) {
				$total = max( 0, (int) Orders::count_for_user( $uid ) );
				$pages = max( 1, (int) ceil( $total / 10 ) );
				$page = min( $pages, max( 1, $page ) );
				$rows = (array) Orders::for_user( $uid, 10, ( $page - 1 ) * 10 );
			} else {
				$all = self::orders_for_user_all( $uid );
				$filtered = array_values( array_filter( $all, static fn( $order ) => is_array( $order ) && ( $order['status'] ?? '' ) === $status ) );
				$total = count( $filtered );
				$pages = max( 1, (int) ceil( $total / 10 ) );
				$page = min( $pages, max( 1, $page ) );
				$rows = array_slice( $filtered, ( $page - 1 ) * 10, 10 );
			}
			foreach ( $rows as $order ) {
				if ( is_array( $order ) ) $data['orders'][] = self::order_item( $order );
			}
			$data['orderTotal'] = $total;
			$data = array_merge( $data, self::paginate( 'orders', $page, $pages, $status === 'all' ? [] : [ 'status' => $status ] ) );
		} catch ( \Throwable $e ) {
			$data['ordersNotice'] = '订单数据暂时无法加载，请稍后重试。';
			$data['orders'] = [];
		}
		return $data;
	}

	private static function order_item( array $order ): array {
		$status = (string) ( $order['status'] ?? '' );
		$item_type = (string) ( $order['item_type'] ?? '' );
		$type_labels = [
			'card' => '卡密商品', 'workspace_pack' => '工作空间权益包', 'membership' => '会员方案', 'landing' => '落地页商品', 'read' => '付费阅读',
			'copy' => '付费复制', 'download' => '付费下载', 'block' => '付费内容',
		];
		$status_labels = [ 'pending' => '待支付', 'paid' => '已支付', 'cancelled' => '已取消', 'refunded' => '已退款' ];
		$fulfillment_labels = [ 'none' => '无需履约', 'pending' => '待发放', 'done' => '已发放', 'failed' => '发放失败' ];
		$status_label = (string) ( $order['status_label'] ?? '' );
		if ( $status_label === '' && self::service( 'Orders' ) && method_exists( Orders::class, 'status_label' ) ) {
			try {
				$status_label = (string) Orders::status_label( $status );
			} catch ( \Throwable $e ) {
				$status_label = '';
			}
		}
		$fulfillment = (string) ( $order['fulfillment'] ?? 'none' );
		$fulfillment_label = (string) ( $order['fulfillment_label'] ?? '' );
		if ( $fulfillment_label === '' && self::service( 'Orders' ) && method_exists( Orders::class, 'fulfillment_label' ) ) {
			try {
				$fulfillment_label = (string) Orders::fulfillment_label( $fulfillment );
			} catch ( \Throwable $e ) {
				$fulfillment_label = '';
			}
		}
		$checkout = '';
		$success = '';
		if ( self::service( 'Orders' ) ) {
			try {
				if ( $status === 'pending' && method_exists( Orders::class, 'checkout_url' ) ) $checkout = (string) Orders::checkout_url( $order );
				if ( method_exists( Orders::class, 'success_url' ) ) $success = (string) Orders::success_url( $order );
			} catch ( \Throwable $e ) {
				$checkout = $checkout ?: '';
				$success = $success ?: '';
			}
		}
		return [
			'id' => (int) ( $order['id'] ?? 0 ),
			'order_no' => (string) ( $order['order_no'] ?? '' ),
			'title' => (string) ( $order['title'] ?? '' ),
			'item_type' => $item_type,
			'item_type_label' => $type_labels[ $item_type ] ?? '订单',
			'quantity' => (int) ( $order['quantity'] ?? 1 ),
			'amount_label' => self::money( (int) ( $order['amount'] ?? 0 ) ),
			'discount_label' => self::money( (int) ( $order['discount_amount'] ?? 0 ) ),
			'payable_label' => self::money( (int) ( $order['payable_amount'] ?? 0 ) ),
			'paid_label' => self::money( (int) ( $order['paid_amount'] ?? 0 ) ),
			'status' => $status,
			'status_label' => $status_label !== '' ? $status_label : ( $status_labels[ $status ] ?? $status ),
			'fulfillment' => $fulfillment,
			'fulfillment_label' => $fulfillment_label !== '' ? $fulfillment_label : ( $fulfillment_labels[ $fulfillment ] ?? '' ),
			'created' => self::date_label( $order['created_at'] ?? '' ),
			'paid_at' => self::date_label( $order['paid_at'] ?? '' ),
			'checkout_url' => $checkout,
			'success_url' => $success,
			'can_cancel' => $status === 'pending',
		];
	}

	private static function orders_for_user_all( int $uid, int $max = 2000 ): array {
		$all = [];
		for ( $offset = 0; $offset < $max; $offset += 200 ) {
			$batch = (array) Orders::for_user( $uid, 200, $offset );
			foreach ( $batch as $row ) {
				if ( is_array( $row ) ) $all[] = $row;
			}
			if ( count( $batch ) < 200 ) break;
		}
		return $all;
	}

	private static function membership_view( int $uid ): array {
		$enabled = (string) Settings::get( 'membership_enabled', '1' ) === '1';
		$data = [
			'membershipEnabled' => $enabled,
			'membershipAvailable' => self::service( 'Memberships' ),
			'membershipNotice' => '',
			'activeMembership' => null,
			'showCreatorBenefits' => false,
			'plans' => [],
			'buyUrl' => add_query_arg( 'lt_buy', '1', home_url( '/' ) ),
			'purchaseNonce' => wp_create_nonce( 'lt_purchase' ),
			'returnUrl' => self::url( 'membership' ),
			'shopUrl' => add_query_arg( 'lt_shop', '1', home_url( '/' ) ),
		];
		if ( ! self::service( 'Memberships' ) ) {
			$data['membershipNotice'] = '会员服务尚未启用。';
			return $data;
		}
		if ( ! $enabled ) {
			$data['membershipNotice'] = '会员功能暂未开启。';
			return $data;
		}
		try {
			$active = Memberships::active_for_user( $uid );
			if ( is_array( $active ) ) {
				$plan = is_array( $active['plan'] ?? null ) ? $active['plan'] : [];
				$subscription = is_array( $active['subscription'] ?? null ) ? $active['subscription'] : [];
				$data['activeMembership'] = [
					'plan_id' => (int) ( $subscription['plan_id'] ?? $plan['id'] ?? 0 ),
					'title' => (string) ( $plan['title'] ?? '' ),
					'badge' => (string) ( $plan['badge'] ?? '' ),
					'expires_at' => self::date_label( $active['expires_at'] ?? ( $subscription['expires_at'] ?? '' ), 'Y-m-d' ),
					'started_at' => self::date_label( $subscription['starts_at'] ?? '', 'Y-m-d' ),
					'days_left' => max( 0, (int) ( $active['days_left'] ?? 0 ) ),
				];
			}
			$group_names = self::service( 'Groups' ) ? array_column( Groups::all(), 'name', 'id' ) : [];
			foreach ( (array) Memberships::plans( true ) as $plan ) {
				if ( ! is_array( $plan ) ) continue;
				$features = $plan['feature_list'] ?? null;
				if ( ! is_array( $features ) ) {
					$raw = $plan['features'] ?? '';
					$features = is_array( $raw ) ? $raw : preg_split( '/\r\n|\r|\n/', (string) $raw );
				}
				$features = array_values( array_filter( array_map( static function ( $feature ) {
					return trim( wp_strip_all_tags( (string) $feature ) );
				}, (array) $features ), static fn( $feature ) => $feature !== '' ) );
				$price = (int) ( $plan['price'] ?? 0 );
				$original = (int) ( $plan['original_price'] ?? 0 );
				$data['plans'][] = [
					'id' => (int) ( $plan['id'] ?? 0 ),
					'title' => (string) ( $plan['title'] ?? '' ),
					'subtitle' => (string) ( $plan['subtitle'] ?? '' ),
					'description' => trim( wp_strip_all_tags( (string) ( $plan['description'] ?? '' ) ) ),
					'price' => $price,
					'price_label' => self::money( $price ),
					'original_price_label' => $original > $price ? self::money( $original ) : '',
					'duration_days' => max( 1, (int) ( $plan['duration_days'] ?? 30 ) ),
					'badge' => (string) ( $plan['badge'] ?? '' ),
					'features' => $features,
					'discount_rate' => (int) ( $plan['discount_rate'] ?? 100 ),
					'resourceGroup' => $group_names[ $plan['group_id'] ] ?? '',
					'saas_meta' => is_array( $plan['saas_meta'] ?? null ) ? $plan['saas_meta'] : [],
					'creatorBenefits' => [],
					'is_current' => ! empty( $data['activeMembership'] ) && (int) $data['activeMembership']['plan_id'] === (int) ( $plan['id'] ?? 0 ),
				];
			}
		} catch ( \Throwable $e ) {
			$data['membershipNotice'] = '会员数据暂时无法加载，请稍后重试。';
			$data['plans'] = [];
			$data['activeMembership'] = null;
		}
		return $data;
	}

	private static function cards_view( int $uid, int $page ): array {
		$data = [
			'cardsAvailable' => self::service( 'Orders' ),
			'cardsNotice' => '',
			'cardOrders' => [],
			'cardTotal' => 0,
			'shopUrl' => add_query_arg( 'lt_shop', '1', home_url( '/' ) ),
			'prev' => '',
			'next' => '',
			'page' => 1,
			'pages' => 1,
		];
		if ( ! self::service( 'Orders' ) ) {
			$data['cardsNotice'] = '订单服务尚未启用。';
			return $data;
		}
		try {
			$all = self::orders_for_user_all( $uid, 4000 );
			$paid = array_values( array_filter( $all, static fn( $order ) => is_array( $order ) && ( $order['status'] ?? '' ) === 'paid' && ( $order['item_type'] ?? '' ) === 'card' ) );
			$total = count( $paid );
			$pages = max( 1, (int) ceil( $total / 10 ) );
			$page = min( $pages, max( 1, $page ) );
			foreach ( array_slice( $paid, ( $page - 1 ) * 10, 10 ) as $order ) {
				$order_id = (int) ( $order['id'] ?? 0 );
				$delivery_type = 'cards';
				$content = '';
				if ( self::service( 'Shop' ) && method_exists( Shop::class, 'product' ) ) {
					try {
						$product = Shop::product( (int) ( $order['item_id'] ?? 0 ) );
						if ( is_array( $product ) ) {
							$delivery_type = (string) ( $product['delivery_type'] ?? 'cards' );
							$content = (string) ( $product['delivery_content'] ?? '' );
						}
					} catch ( \Throwable $e ) {
						$delivery_type = 'cards';
					}
				}
				$cards = [];
				if ( method_exists( Orders::class, 'delivered_cards' ) ) {
					foreach ( (array) Orders::delivered_cards( $order_id ) as $card ) {
						$no = (string) self::val( $card, 'card_no', '' );
						$secret = (string) self::val( $card, 'card_secret', '' );
						if ( $no !== '' || $secret !== '' ) $cards[] = [ 'card_no' => $no, 'card_secret' => $secret ];
					}
				}
				$success = '';
				if ( method_exists( Orders::class, 'success_url' ) ) {
					try {
						$success = (string) Orders::success_url( $order );
					} catch ( \Throwable $e ) {
						$success = '';
					}
				}
				$data['cardOrders'][] = [
					'id' => $order_id,
					'order_no' => (string) ( $order['order_no'] ?? '' ),
					'title' => (string) ( $order['title'] ?? '' ),
					'quantity' => (int) ( $order['quantity'] ?? 1 ),
					'paid_at' => self::date_label( $order['paid_at'] ?? ( $order['created_at'] ?? '' ) ),
					'delivery_type' => $delivery_type === 'content' ? 'content' : 'cards',
					'content' => $content,
					'cards' => $cards,
					'view_url' => $success,
				];
			}
			$data['cardTotal'] = $total;
			$data = array_merge( $data, self::paginate( 'cards', $page, $pages ) );
		} catch ( \Throwable $e ) {
			$data['cardsNotice'] = '卡密数据暂时无法加载，请稍后重试。';
			$data['cardOrders'] = [];
		}
		return $data;
	}
}
