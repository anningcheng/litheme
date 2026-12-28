<?php
namespace Litheme\Commerce\Admin\Data;

use Litheme\Commerce\Admin\Support;
use Litheme\Commerce\Db;
use Litheme\Commerce\Groups;
use Litheme\Commerce\Memberships;
use Litheme\Commerce\Money;
use Litheme\Commerce\Orders;
use Litheme\Commerce\Payouts\PayoutQueue;
use Litheme\Commerce\Shop;
use Litheme\Commerce\Wallet;
use Litheme\Saas\Config as SaasConfig;
use Litheme\Saas\Settlements;

defined( 'ABSPATH' ) || exit;

/** 商城订单列表与详情数据。 */
final class OrdersData {
	public static function build(): array {
		return self::build_orders_data();
	}

	private static function build_orders_data(): array {
		$order_no = Support::query_text( 'order_no' );
		if ( '' !== $order_no ) {
			return self::build_order_detail_data( $order_no );
		}

		$status = Support::query_key( 'status' );
		if ( ! in_array( $status, array( 'pending', 'paid', 'cancelled', 'refunded' ), true ) ) {
			$status = '';
		}
		$search = Support::query_text( 'q' );
		if ( mb_strlen( $search ) > 100 ) {
			$search = mb_substr( $search, 0, 100 );
		}
		$paged = max( 1, Support::query_absint( 'paged' ) );
		$per   = 20;
		$base  = Support::page_url( 'lt-commerce-orders', array_filter( array( 'status' => $status, 'q' => $search ), static fn( $value ) => '' !== $value ) );
		$data  = array(
			'mode'            => 'list',
			'status'          => $status,
			'search'          => $search,
			'paged'           => 1,
			'per_page'        => $per,
			'total'           => 0,
			'base_url'        => $base,
			'orders'          => array(),
			'counts'          => array( 'all' => 0, 'pending' => 0, 'paid' => 0, 'cancelled' => 0, 'refunded' => 0 ),
			'missing_service' => '',
			'error'           => '',
		);

		if ( ! class_exists( Orders::class ) ) {
			$data['missing_service'] = '订单服务';
			return $data;
		}

		$counts = Orders::count_recent( '', $search );
		if ( is_wp_error( $counts ) ) {
			$data['error'] = $counts->get_error_message();
			return $data;
		}
		$counts = wp_parse_args(
			is_array( $counts ) ? $counts : array(),
			array( 'all' => 0, 'pending' => 0, 'paid' => 0, 'cancelled' => 0, 'refunded' => 0 )
		);
		foreach ( $counts as $key => $value ) {
			$counts[ $key ] = (int) $value;
		}

		$total = '' !== $status ? (int) ( $counts[ $status ] ?? 0 ) : (int) $counts['all'];
		$pages = max( 1, (int) ceil( $total / $per ) );
		if ( $paged > $pages ) {
			$paged = $pages;
		}
		$orders = Orders::recent( $per, ( $paged - 1 ) * $per, $status, $search );
		if ( is_wp_error( $orders ) ) {
			$data['error'] = $orders->get_error_message();
			$orders        = array();
		}

		$data['orders']   = is_array( $orders ) ? $orders : array();
		$data['counts']   = $counts;
		$data['total']    = $total;
		$data['paged']    = $paged;
		return $data;
	}

	private static function build_order_detail_data( string $order_no ): array {
		global $wpdb;
		$data = array(
			'mode'            => 'detail',
			'order_no'        => $order_no,
			'order'           => null,
			'order_missing'   => false,
			'missing_service' => '',
			'error'           => '',
			'cards'           => array(),
			'entitlements'    => array(),
			'subs'            => array(),
			'product'         => null,
			'user'            => null,
		);
		if ( ! class_exists( Orders::class ) ) {
			$data['missing_service'] = '订单服务';
			return $data;
		}

		$order = Orders::get_by_no( $order_no );
		if ( ! $order || ! is_array( $order ) ) {
			$data['order_missing'] = true;
			return $data;
		}
		$data['order'] = $order;
		$id            = (int) $order['id'];
		if ( 'landing' === $order['item_type'] && 'refunded' === $order['status'] ) {
			$tbl = SaasConfig::table( 'settlements' );
			$data['settlement_status'] = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$tbl} WHERE order_id = %d", $id ) );
		}

		try {
			$cards = Orders::delivered_cards( $id );
			if ( is_array( $cards ) ) {
				$data['cards'] = $cards;
			}
		} catch ( \Throwable $e ) {
			error_log( 'Litheme commerce admin cards: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}

		$entitlements_t = Db::table( 'entitlements' );
		$data['entitlements'] = Support::db_rows( "SELECT * FROM {$entitlements_t} WHERE order_id = %d ORDER BY id ASC", array( $id ) );

		$subs_t  = Db::table( 'subs' );
		$plans_t = Db::table( 'plans' );
		$data['subs'] = Support::db_rows(
			"SELECT s.*, p.title AS plan_title FROM {$subs_t} s LEFT JOIN {$plans_t} p ON p.id = s.plan_id WHERE s.order_id = %d ORDER BY s.id ASC",
			array( $id )
		);

		if ( 'card' === ( $order['item_type'] ?? '' ) && (int) ( $order['item_id'] ?? 0 ) > 0 && class_exists( Shop::class ) ) {
			try {
				$data['product'] = Shop::product( (int) $order['item_id'] );
			} catch ( \Throwable $e ) {
				error_log( 'Litheme commerce admin order product: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}

		$user_id = (int) ( $order['user_id'] ?? 0 );
		if ( $user_id > 0 ) {
			$user = get_userdata( $user_id );
			if ( $user ) {
				$data['user'] = array(
					'id'       => (int) $user->ID,
					'name'     => (string) $user->display_name,
					'email'    => (string) $user->user_email,
					'edit_url' => (string) get_edit_user_link( $user->ID ),
				);
			}
		}
		return $data;
	}
}
