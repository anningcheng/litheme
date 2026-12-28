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

/** 商品、会员方案与代金券数据。 */
final class CatalogData {
	public static function build( string $view ): array {
		return match ( $view ) {
			'products' => self::build_products_data(),
			'plans' => self::build_plans_data(),
			'vouchers' => self::build_vouchers_data(),
			default => array(),
		};
	}

	private static function build_products_data(): array {
		$sub = Support::query_key( 'view' );
		$id  = Support::query_absint( 'product_id' );

		if ( 'new' === $sub || 'edit' === $sub ) {
			return self::build_product_form_data( 'edit' === $sub ? $id : 0 );
		}
		if ( $id > 0 || in_array( $sub, array( 'inventory', 'stock' ), true ) ) {
			return self::build_product_inventory_data( $id );
		}

		$status = Support::query_key( 'status' );
		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			$status = '';
		}
		$type = Support::query_key( 'type' );
		if ( ! in_array( $type, Shop::DELIVERY_TYPES, true ) ) {
			$type = '';
		}
		$search = Support::query_text( 'q' );
		if ( mb_strlen( $search ) > 100 ) {
			$search = mb_substr( $search, 0, 100 );
		}
		$paged = max( 1, Support::query_absint( 'paged' ) );
		$per   = 20;
		global $wpdb;
		$table  = Db::table( 'products' );
		$where  = array( '1=1' );
		$params = array();
		if ( '' !== $status ) {
			$where[]  = 'status = %s';
			$params[] = $status;
		}
		if ( '' !== $type ) {
			$where[]  = 'delivery_type = %s';
			$params[] = $type;
		}
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(title LIKE %s OR subtitle LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}
		$where_sql = implode( ' AND ', $where );
		$total     = Support::db_var( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $params );
		$pages     = max( 1, (int) ceil( $total / $per ) );
		if ( $paged > $pages ) {
			$paged = $pages;
		}
		$rows = Support::db_rows(
			"SELECT * FROM {$table} WHERE {$where_sql} ORDER BY sort_order ASC, id DESC LIMIT %d OFFSET %d",
			array_merge( $params, array( $per, ( $paged - 1 ) * $per ) )
		);

		$shop_ready = class_exists( Shop::class );
		foreach ( $rows as &$row ) {
			foreach ( array( 'id', 'price', 'original_price', 'stock_limit', 'max_per_order', 'sort_order', 'sales' ) as $key ) {
				$row[ $key ] = (int) ( $row[ $key ] ?? 0 );
			}
			$row['stock'] = null;
			if ( $shop_ready ) {
				try {
					$row['stock'] = (int) Shop::stock( $row['id'] );
				} catch ( \Throwable $e ) {
					error_log( 'Litheme commerce admin stock: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}
			}
		}
		unset( $row );

		return array(
			'mode'            => 'list',
			'status'          => $status,
			'type'            => $type,
			'search'          => $search,
			'paged'           => $paged,
			'per_page'        => $per,
			'total'           => $total,
			'base_url'        => Support::page_url( 'lt-commerce-products', array_filter( array( 'status' => $status, 'type' => $type, 'q' => $search ), static fn( $value ) => '' !== $value ) ),
			'products'        => $rows,
			'shop_ready'      => $shop_ready,
		);
	}

	private static function build_product_form_data( int $id ): array {
		$defaults = array(
			'id'               => 0,
			'title'            => '',
			'subtitle'         => '',
			'description'      => '',
			'cover'            => '',
			'price'            => 0,
			'original_price'   => 0,
			'delivery_type'    => 'cards',
			'delivery_content' => '',
			'stock_limit'      => -1,
			'max_per_order'    => 10,
			'status'           => 'active',
			'sort_order'       => 0,
			'sales'            => 0,
		);
		$data = array(
			'mode'            => 'form',
			'is_new'          => $id < 1,
			'product'         => $defaults,
			'missing'         => false,
			'missing_service' => '',
		);
		if ( ! class_exists( Shop::class ) ) {
			$data['missing_service'] = '商品服务';
			return $data;
		}
		if ( $id > 0 ) {
			$product = Shop::product( $id );
			if ( ! $product || ! is_array( $product ) ) {
				$data['missing'] = true;
				return $data;
			}
			$data['product'] = array_merge( $defaults, $product );
			foreach ( array( 'id', 'price', 'original_price', 'stock_limit', 'max_per_order', 'sort_order', 'sales' ) as $key ) {
				$data['product'][ $key ] = (int) $data['product'][ $key ];
			}
		}
		return $data;
	}

	private static function build_product_inventory_data( int $id ): array {
		global $wpdb;
		$status = Support::query_key( 'status' );
		if ( ! in_array( $status, array( 'available', 'reserved', 'sold', 'disabled' ), true ) ) {
			$status = '';
		}
		$search = Support::query_text( 'q' );
		if ( mb_strlen( $search ) > 100 ) {
			$search = mb_substr( $search, 0, 100 );
		}
		$paged = max( 1, Support::query_absint( 'paged' ) );
		$per   = 30;
		$data  = array(
			'mode'            => 'inventory',
			'product'         => null,
			'missing'         => false,
			'missing_service' => '',
			'card_status'     => $status,
			'card_search'     => $search,
			'paged'           => 1,
			'per_page'        => $per,
			'total'           => 0,
			'cards'           => array(),
			'card_stats'      => array( 'all' => 0, 'available' => 0, 'reserved' => 0, 'sold' => 0, 'disabled' => 0 ),
			'stock'           => null,
			'base_url'        => Support::page_url(
				'lt-commerce-products',
				array_filter(
					array(
						'view'       => 'inventory',
						'product_id' => $id,
						'status'     => $status,
						'q'          => $search,
					),
					static fn( $value ) => '' !== $value && 0 !== $value
				)
			),
		);
		if ( $id < 1 ) {
			$data['missing'] = true;
			return $data;
		}
		if ( ! class_exists( Shop::class ) ) {
			$data['missing_service'] = '商品服务';
			return $data;
		}
		$product = Shop::product( $id );
		if ( ! $product || ! is_array( $product ) ) {
			$data['missing'] = true;
			return $data;
		}
		$data['product'] = $product;
		foreach ( array( 'id', 'price', 'original_price', 'stock_limit', 'max_per_order', 'sort_order', 'sales' ) as $key ) {
			$data['product'][ $key ] = (int) ( $data['product'][ $key ] ?? 0 );
		}

		try {
			$data['stock'] = (int) Shop::stock( $id );
			foreach ( array_keys( $data['card_stats'] ) as $key ) {
				$data['card_stats'][ $key ] = $key === 'all' ? (int) Shop::count_cards( $id, '' ) : (int) Shop::count_cards( $id, $key );
			}
		} catch ( \Throwable $e ) {
			error_log( 'Litheme commerce admin inventory stats: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}

		if ( 'cards' !== ( $product['delivery_type'] ?? '' ) ) {
			return $data;
		}

		if ( '' !== $search ) {
			$cards_t = Db::table( 'cards' );
			$where   = array( 'product_id = %d' );
			$params  = array( $id );
			if ( '' !== $status ) {
				$where[]  = 'status = %s';
				$params[] = $status;
			}
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(card_no LIKE %s OR batch_no LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$where_sql = implode( ' AND ', $where );
			$total     = Support::db_var( "SELECT COUNT(*) FROM {$cards_t} WHERE {$where_sql}", $params );
			$pages     = max( 1, (int) ceil( $total / $per ) );
			if ( $paged > $pages ) {
				$paged = $pages;
			}
			$rows = Support::db_rows(
				"SELECT * FROM {$cards_t} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d",
				array_merge( $params, array( $per, ( $paged - 1 ) * $per ) )
			);
		} else {
			$total = (int) Shop::count_cards( $id, $status );
			$pages = max( 1, (int) ceil( $total / $per ) );
			if ( $paged > $pages ) {
				$paged = $pages;
			}
			$rows = Shop::cards( $id, $status, $per, ( $paged - 1 ) * $per );
			$rows = is_array( $rows ) ? $rows : array();
		}

		foreach ( $rows as &$row ) {
			foreach ( array( 'id', 'product_id', 'order_id' ) as $key ) {
				$row[ $key ] = (int) ( $row[ $key ] ?? 0 );
			}
		}
		unset( $row );

		$data['cards'] = $rows;
		$data['total'] = $total;
		$data['paged'] = $paged;
		return $data;
	}

	private static function build_plans_data(): array {
		$sub = Support::query_key( 'view' );
		$id  = Support::query_absint( 'plan_id' );
		if ( 'new' === $sub || 'edit' === $sub ) {
			return self::build_plan_form_data( 'edit' === $sub ? $id : 0 );
		}

		$status = Support::query_key( 'status' );
		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			$status = '';
		}
		$search = Support::query_text( 'q' );
		if ( mb_strlen( $search ) > 100 ) {
			$search = mb_substr( $search, 0, 100 );
		}
		$paged = max( 1, Support::query_absint( 'paged' ) );
		$per   = 20;
		$data  = array(
			'mode'            => 'list',
			'status'          => $status,
			'search'          => $search,
			'paged'           => 1,
			'per_page'        => $per,
			'total'           => 0,
			'base_url'        => Support::page_url( 'lt-commerce-plans', array_filter( array( 'status' => $status, 'q' => $search ), static fn( $value ) => '' !== $value ) ),
			'plans'           => array(),
			'groups'          => Support::all_groups(),
			'sub_counts'      => array(),
			'missing_service' => '',
			'error'           => '',
		);
		if ( ! class_exists( Memberships::class ) ) {
			$data['missing_service'] = '会员服务';
			return $data;
		}
		$all = Memberships::plans( false );
		if ( is_wp_error( $all ) ) {
			$data['error'] = $all->get_error_message();
			return $data;
		}
		$all = is_array( $all ) ? $all : array();

		$filtered = array_values(
			array_filter(
				$all,
				static function ( $plan ) use ( $status, $search ) {
					if ( '' !== $status && (string) ( $plan['status'] ?? '' ) !== $status ) {
						return false;
					}
					if ( '' !== $search ) {
						$haystack = (string) ( $plan['title'] ?? '' ) . ' ' . (string) ( $plan['subtitle'] ?? '' );
						if ( false === mb_stripos( $haystack, $search ) ) {
							return false;
						}
					}
					return true;
				}
			)
		);
		$total = count( $filtered );
		$pages = max( 1, (int) ceil( $total / $per ) );
		if ( $paged > $pages ) {
			$paged = $pages;
		}
		$data['plans'] = array_slice( $filtered, ( $paged - 1 ) * $per, $per );
		$data['total'] = $total;
		$data['paged'] = $paged;

		$subs_t = Db::table( 'subs' );
		$rows   = Support::db_rows(
			"SELECT plan_id, COUNT(*) AS total, SUM(CASE WHEN status = 'active' AND expires_at > %s THEN 1 ELSE 0 END) AS active FROM {$subs_t} GROUP BY plan_id",
			array( Db::now() )
		);
		foreach ( $rows as $row ) {
			$data['sub_counts'][ (int) $row['plan_id'] ] = array(
				'total'  => (int) $row['total'],
				'active' => (int) $row['active'],
			);
		}
		return $data;
	}

	private static function build_plan_form_data( int $id ): array {
		$defaults = array(
			'id'             => 0,
			'title'          => '',
			'subtitle'       => '',
			'description'    => '',
			'price'          => 0,
			'original_price' => 0,
			'duration_days'  => 30,
			'group_id'       => 0,
			'badge'          => '',
			'features'       => '',
			'features_text'  => '',
			'saas_meta'      => array(),
			'discount_rate'  => 100,
			'status'         => 'active',
			'sort_order'     => 0,
		);
		$data = array(
			'mode'            => 'form',
			'is_new'          => $id < 1,
			'plan'            => $defaults,
			'groups'          => Support::all_groups(),
			'missing'         => false,
			'missing_service' => '',
		);
		if ( ! class_exists( Memberships::class ) ) {
			$data['missing_service'] = '会员服务';
			return $data;
		}
		if ( $id > 0 ) {
			$plan = Memberships::plan( $id );
			if ( ! $plan || ! is_array( $plan ) ) {
				$data['missing'] = true;
				return $data;
			}
			$plan = array_merge( $defaults, $plan );
			foreach ( array( 'id', 'price', 'original_price', 'duration_days', 'group_id', 'discount_rate', 'sort_order' ) as $key ) {
				$plan[ $key ] = (int) ( $plan[ $key ] ?? 0 );
			}
			if ( ! empty( $plan['feature_list'] ) && is_array( $plan['feature_list'] ) ) {
				$plan['features_text'] = implode( "\n", array_map( 'strval', $plan['feature_list'] ) );
			} elseif ( is_string( $plan['features'] ?? null ) ) {
				$plan['features_text'] = $plan['features'];
			}
			$data['plan'] = $plan;
		}
		return $data;
	}

	private static function build_vouchers_data(): array {
		global $wpdb;
		$status = Support::query_key( 'status' );
		if ( ! in_array( $status, array( 'available', 'used', 'disabled' ), true ) ) {
			$status = '';
		}
		$search = Support::query_text( 'q' );
		if ( mb_strlen( $search ) > 100 ) {
			$search = mb_substr( $search, 0, 100 );
		}
		$paged = max( 1, Support::query_absint( 'paged' ) );
		$per   = 30;
		$table = Db::table( 'vouchers' );
		[ $where_sql, $params ] = Support::voucher_where( $status, $search );
		$total = Support::db_var( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $params );
		$pages = max( 1, (int) ceil( $total / $per ) );
		if ( $paged > $pages ) {
			$paged = $pages;
		}
		$rows = Support::db_rows(
			"SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d",
			array_merge( $params, array( $per, ( $paged - 1 ) * $per ) )
		);

		$users = array();
		foreach ( $rows as &$row ) {
			$row['id']        = (int) $row['id'];
			$row['amount']    = (int) $row['amount'];
			$row['used_by']   = (int) $row['used_by'];
			$row['user_name'] = '';
			if ( $row['used_by'] > 0 ) {
				if ( ! isset( $users[ $row['used_by'] ] ) ) {
					$user                         = get_userdata( $row['used_by'] );
					$users[ $row['used_by'] ]     = $user ? (string) $user->display_name : '';
				}
				$row['user_name'] = $users[ $row['used_by'] ];
			}
		}
		unset( $row );

		$status_counts = array(
			'available' => array( 'count' => 0, 'amount' => 0 ),
			'used'      => array( 'count' => 0, 'amount' => 0 ),
			'disabled'  => array( 'count' => 0, 'amount' => 0 ),
		);
		foreach ( Support::db_rows( "SELECT status, COUNT(*) AS total, COALESCE(SUM(amount), 0) AS amount FROM {$table} GROUP BY status" ) as $row ) {
			$key = (string) $row['status'];
			if ( isset( $status_counts[ $key ] ) ) {
				$status_counts[ $key ] = array(
					'count'  => (int) $row['total'],
					'amount' => (int) $row['amount'],
				);
			}
		}

		return array(
			'status'        => $status,
			'search'        => $search,
			'paged'         => $paged,
			'per_page'      => $per,
			'total'         => $total,
			'base_url'      => Support::page_url( 'lt-commerce-vouchers', array_filter( array( 'status' => $status, 'q' => $search ), static fn( $value ) => '' !== $value ) ),
			'vouchers'      => $rows,
			'status_counts' => $status_counts,
		);
	}
}
