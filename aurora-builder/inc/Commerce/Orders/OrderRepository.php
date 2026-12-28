<?php
namespace Litheme\Commerce\Orders;

use Litheme\Commerce\Db;

defined( 'ABSPATH' ) || exit;

/** 订单表的数据访问入口：统一表名、查询与写入。 */
final class OrderRepository {
	public static function table(): string {
		return Db::table( 'orders' );
	}

	/** @return int[] 到期待支付的订单 ID。 */
	public static function expired_pending_ids( string $now, int $limit = 200 ): array {
		global $wpdb;
		$orders = self::table();
		$ids    = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$orders}
				WHERE status = 'pending' AND expires_at IS NOT NULL AND expires_at < %s
				ORDER BY id ASC LIMIT %d",
				$now,
				$limit
			)
		);
		return array_map( 'intval', $ids ?: [] );
	}

	public static function find( int $id ): ?array {
		global $wpdb;
		if ( $id <= 0 ) {
			return null;
		}
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
		return $row ? Support::format( $row ) : null;
	}

	public static function find_by_no( string $order_no ): ?array {
		global $wpdb;
		$order_no = trim( $order_no );
		if ( '' === $order_no ) {
			return null;
		}
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE order_no = %s", $order_no ) );
		return $row ? Support::format( $row ) : null;
	}

	public static function find_for_user( string $order_no, int $user_id ): ?array {
		global $wpdb;
		if ( $user_id <= 0 || '' === trim( $order_no ) ) {
			return null;
		}
		$table = self::table();
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE order_no = %s AND user_id = %d",
				trim( $order_no ),
				$user_id
			)
		);
		return $row ? Support::format( $row ) : null;
	}

	public static function for_user( int $user_id, int $limit = 10, int $offset = 0 ): array {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return [];
		}
		$limit  = max( 1, min( 200, $limit ) );
		$offset = max( 0, $offset );
		$table  = self::table();
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE user_id = %d ORDER BY id DESC LIMIT %d OFFSET %d",
				$user_id,
				$limit,
				$offset
			)
		);
		return array_map( [ Support::class, 'format' ], $rows ?: [] );
	}

	public static function count_for_user( int $user_id ): int {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return 0;
		}
		$table = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d", $user_id ) );
	}

	public static function recent( int $limit = 20, int $offset = 0, string $status = '', string $search = '' ): array {
		global $wpdb;
		$limit  = max( 1, min( 200, $limit ) );
		$offset = max( 0, $offset );
		$table  = self::table();
		$where  = '1 = 1';
		$params = [];
		$status = trim( $status );
		$search = trim( $search );
		if ( '' !== $status ) {
			$where   .= ' AND status = %s';
			$params[] = $status;
		}
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where   .= ' AND ( order_no LIKE %s OR buyer_email LIKE %s OR title LIKE %s )';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		$params[] = $limit;
		$params[] = $offset;
		$rows     = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $params )
		);
		return array_map( [ Support::class, 'format' ], $rows ?: [] );
	}

	public static function count_recent( string $status = '', string $search = '' ): array {
		global $wpdb;
		$table  = self::table();
		$search = trim( $search );
		$status = trim( $status );
		$where  = '1 = 1';
		$params = [];
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where   .= ' AND ( order_no LIKE %s OR buyer_email LIKE %s OR title LIKE %s )';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		$sql  = "SELECT status, COUNT(*) AS total FROM {$table} WHERE {$where} GROUP BY status";
		$rows = $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_results( $sql );
		$out  = [
			'all'       => 0,
			'pending'   => 0,
			'paid'      => 0,
			'cancelled' => 0,
			'refunded'  => 0,
		];
		foreach ( $rows ?: [] as $row ) {
			$key = (string) $row->status;
			$num = (int) $row->total;
			if ( array_key_exists( $key, $out ) ) {
				$out[ $key ] = $num;
			}
			$out['all'] += $num;
		}
		if ( '' !== $status ) {
			$out['all'] = 'all' === $status ? $out['all'] : ( $out[ $status ] ?? 0 );
		}
		return $out;
	}

	public static function delivered_cards( int $order_id ): array {
		global $wpdb;
		if ( $order_id <= 0 ) {
			return [];
		}
		$cards = Db::table( 'cards' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, card_no, card_secret FROM {$cards} WHERE order_id = %d AND status = 'sold' ORDER BY id ASC",
				$order_id
			)
		);
		$out = [];
		foreach ( $rows ?: [] as $row ) {
			$out[] = [
				'id'          => (int) $row->id,
				'card_no'     => (string) $row->card_no,
				'card_secret' => (string) $row->card_secret,
			];
		}
		return $out;
	}
}
