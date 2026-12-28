<?php
/**
 * 商城商品数据访问入口（WordPress 自定义文章类型 lt_commerce_product）。
 *
 * @package Litheme
 */

namespace Litheme\Commerce\Products;

use Litheme\Commerce\Db;

defined( 'ABSPATH' ) || exit;

/**
 * 商城商品的唯一数据访问层：所有商品查询、保存、销量累计与旧表迁移都经这里。
 */
final class ProductRepository {

	public const TYPE = 'lt_commerce_product';

	/** 商品字段 => post meta key 的映射。 */
	public const META = array(
		'subtitle'         => '_lt_shop_subtitle',
		'price'            => '_lt_shop_price',
		'original_price'   => '_lt_shop_original_price',
		'delivery_type'    => '_lt_shop_delivery_type',
		'delivery_content' => '_lt_shop_delivery_content',
		'stock_limit'      => '_lt_shop_stock_limit',
		'max_per_order'    => '_lt_shop_max_per_order',
		'sort_order'       => '_lt_shop_sort_order',
		'sales'            => '_lt_shop_sales',
		'cover'            => '_lt_shop_cover',
		'legacy_id'        => '_lt_shop_legacy_id',
	);

	/**
	 * 全部商品（默认只返回上架商品），按 sort_order 升序、ID 倒序排列。
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function all( bool $active_only = true ): array {
		$statuses = $active_only ? array( 'publish' ) : array( 'publish', 'draft' );
		$posts    = get_posts(
			array(
				'post_type'        => self::TYPE,
				'post_status'      => $statuses,
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);
		$products = array_map( array( self::class, 'to_product' ), $posts );
		usort(
			$products,
			static function ( array $a, array $b ): int {
				return ( $a['sort_order'] <=> $b['sort_order'] ) ?: ( $b['id'] <=> $a['id'] );
			}
		);
		return $products;
	}

	/**
	 * 按文章 ID 读取单个商品；不存在、类型不符或在回收站返回 null。
	 */
	public static function find( int $id ): ?array {
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post instanceof \WP_Post || self::TYPE !== $post->post_type || 'trash' === $post->post_status ) {
			return null;
		}
		return self::to_product( $post );
	}

	/** 在当前事务中锁定并读取商品行（用于下单时的库存并发校验）。 */
	public static function lock( int $id ): ?array {
		global $wpdb;
		$locked = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE ID = %d AND post_type = %s FOR UPDATE",
				$id,
				self::TYPE
			)
		);
		if ( ! $locked ) {
			return null;
		}
		return self::find( $id );
	}

	/** 统计商品数量。 */
	public static function count( bool $active_only = false ): int {
		$counts = wp_count_posts( self::TYPE );
		if ( ! is_object( $counts ) ) {
			return 0;
		}
		$total = isset( $counts->publish ) ? (int) $counts->publish : 0;
		if ( ! $active_only ) {
			$total += isset( $counts->draft ) ? (int) $counts->draft : 0;
		}
		return $total;
	}

	/**
	 * 将 WP_Post 映射为商城的商品数组（字段与旧的 lt_products 行保持兼容）。
	 *
	 * @param \WP_Post $post 商品文章。
	 * @return array<string,mixed>
	 */
	public static function to_product( \WP_Post $post ): array {
		$id   = (int) $post->ID;
		$meta = static function ( string $key ) use ( $id ): string {
			return (string) get_post_meta( $id, self::META[ $key ], true );
		};
		$cover = $meta( 'cover' );
		if ( '' === $cover ) {
			$thumb = (int) get_post_thumbnail_id( $id );
			if ( $thumb > 0 ) {
				$url = wp_get_attachment_url( $thumb );
				$cover = is_string( $url ) ? $url : '';
			}
		}
		$stock_raw = $meta( 'stock_limit' );
		$max_raw   = $meta( 'max_per_order' );
		$sort_raw  = $meta( 'sort_order' );
		$sales_raw = $meta( 'sales' );
		$created   = (string) $post->post_date_gmt;
		$updated   = (string) $post->post_modified_gmt;
		if ( '' === $created || str_starts_with( $created, '0000' ) ) {
			$created = (string) $post->post_date;
		}
		if ( '' === $updated || str_starts_with( $updated, '0000' ) ) {
			$updated = (string) $post->post_modified;
		}

		return array(
			'id'               => $id,
			'title'            => (string) $post->post_title,
			'subtitle'         => $meta( 'subtitle' ),
			'description'      => (string) $post->post_content,
			'cover'            => $cover,
			'price'            => (int) $meta( 'price' ),
			'original_price'   => (int) $meta( 'original_price' ),
			'delivery_type'    => '' !== $meta( 'delivery_type' ) ? $meta( 'delivery_type' ) : 'cards',
			'delivery_content' => $meta( 'delivery_content' ),
			'stock_limit'      => '' !== $stock_raw ? (int) $stock_raw : -1,
			'max_per_order'    => '' !== $max_raw ? (int) $max_raw : 10,
			'status'           => 'publish' === $post->post_status ? 'active' : 'inactive',
			'sort_order'       => '' !== $sort_raw ? (int) $sort_raw : 0,
			'sales'            => '' !== $sales_raw ? (int) $sales_raw : 0,
			'created_at'       => $created,
			'updated_at'       => $updated,
		);
	}

	/**
	 * 创建或更新商品。字段语义与旧的 Shop::save_product 保持一致：未提供的字段不修改。
	 *
	 * @param array<string,mixed> $data 商品字段。
	 * @return int|\WP_Error 商品文章 ID。
	 */
	public static function save( array $data ): int|\WP_Error {
		$id      = isset( $data['id'] ) ? max( 0, (int) $data['id'] ) : 0;
		$current = $id > 0 ? self::find( $id ) : null;
		if ( $id > 0 && null === $current ) {
			return new \WP_Error( 'not_found', '商品不存在。' );
		}
		$post_fields = array();
		$meta        = array();

		if ( 0 === $id || array_key_exists( 'title', $data ) ) {
			$title = isset( $data['title'] ) && is_scalar( $data['title'] ) ? sanitize_text_field( (string) $data['title'] ) : '';
			if ( '' === trim( $title ) ) {
				return new \WP_Error( 'invalid_title', '请填写商品标题。' );
			}
			$post_fields['post_title'] = mb_substr( $title, 0, 190 );
		}
		if ( 0 === $id || array_key_exists( 'subtitle', $data ) ) {
			$subtitle            = isset( $data['subtitle'] ) && is_scalar( $data['subtitle'] ) ? sanitize_text_field( (string) $data['subtitle'] ) : '';
			$meta['subtitle']    = mb_substr( $subtitle, 0, 190 );
			$post_fields['post_excerpt'] = $meta['subtitle'];
		}
		if ( 0 === $id || array_key_exists( 'description', $data ) ) {
			$description              = isset( $data['description'] ) && is_scalar( $data['description'] ) ? wp_kses_post( (string) $data['description'] ) : '';
			$post_fields['post_content'] = $description;
		}
		if ( 0 === $id || array_key_exists( 'cover', $data ) ) {
			$cover         = isset( $data['cover'] ) && is_scalar( $data['cover'] ) ? esc_url_raw( trim( (string) $data['cover'] ) ) : '';
			$meta['cover'] = mb_substr( $cover, 0, 500 );
		}
		if ( 0 === $id || array_key_exists( 'price', $data ) ) {
			$price = self::to_cents( $data['price'] ?? 0 );
			if ( null === $price || $price < 0 ) {
				return new \WP_Error( 'invalid_price', '商品价格无效。' );
			}
			$meta['price'] = $price;
		}
		if ( 0 === $id || array_key_exists( 'original_price', $data ) ) {
			$original = self::to_cents( $data['original_price'] ?? 0 );
			if ( null === $original || $original < 0 ) {
				return new \WP_Error( 'invalid_price', '商品原价无效。' );
			}
			$meta['original_price'] = $original;
		}
		if ( 0 === $id || array_key_exists( 'delivery_type', $data ) ) {
			$delivery = isset( $data['delivery_type'] ) && is_scalar( $data['delivery_type'] ) ? strtolower( trim( (string) $data['delivery_type'] ) ) : 'cards';
			if ( ! in_array( $delivery, \Litheme\Commerce\Shop::DELIVERY_TYPES, true ) ) {
				return new \WP_Error( 'invalid_delivery_type', '商品交付方式无效。' );
			}
			$meta['delivery_type'] = $delivery;
		}
		if ( 0 === $id || array_key_exists( 'delivery_content', $data ) ) {
			$meta['delivery_content'] = isset( $data['delivery_content'] ) && is_scalar( $data['delivery_content'] ) ? (string) $data['delivery_content'] : '';
		}
		$delivery = $meta['delivery_type'] ?? ( $current['delivery_type'] ?? 'cards' );
		if ( isset( \Litheme\Commerce\Shop::PACK_TYPES[ $delivery ] ) ) {
			$units = $meta['delivery_content'] ?? ( $current['delivery_content'] ?? '' );
			if ( ! preg_match( '/^[1-9][0-9]{0,5}$/D', (string) $units ) ) {
				return new \WP_Error( 'invalid_pack_units', '每份权益数量须为 1 到 999999 的整数。' );
			}
		}
		if ( 0 === $id || array_key_exists( 'stock_limit', $data ) ) {
			$stock_limit = isset( $data['stock_limit'] ) && is_numeric( $data['stock_limit'] ) ? (int) $data['stock_limit'] : -1;
			if ( $stock_limit < -1 ) {
				return new \WP_Error( 'invalid_stock', '商品库存限制无效。' );
			}
			$meta['stock_limit'] = $stock_limit;
		}
		if ( 0 === $id || array_key_exists( 'max_per_order', $data ) ) {
			$max = isset( $data['max_per_order'] ) && is_numeric( $data['max_per_order'] ) ? (int) $data['max_per_order'] : 10;
			if ( $max < 1 ) {
				return new \WP_Error( 'invalid_max_per_order', '每单限购数量至少为 1。' );
			}
			$meta['max_per_order'] = $max;
		}
		if ( 0 === $id || array_key_exists( 'status', $data ) ) {
			$status = isset( $data['status'] ) && is_scalar( $data['status'] ) ? strtolower( trim( (string) $data['status'] ) ) : 'active';
			if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
				return new \WP_Error( 'invalid_status', '商品状态无效。' );
			}
			$post_fields['post_status'] = 'active' === $status ? 'publish' : 'draft';
		}
		if ( 0 === $id || array_key_exists( 'sort_order', $data ) ) {
			$meta['sort_order'] = isset( $data['sort_order'] ) && is_numeric( $data['sort_order'] ) ? (int) $data['sort_order'] : 0;
		}

		if ( 0 === $id ) {
			$postarr = array_merge(
				array(
					'post_type'    => self::TYPE,
					'post_status'  => 'draft',
					'post_title'   => '',
					'post_content' => '',
					'post_excerpt' => '',
				),
				$post_fields
			);
			$new_id  = wp_insert_post( wp_slash( $postarr ), true );
			if ( is_wp_error( $new_id ) ) {
				return new \WP_Error( 'db_error', '保存商品失败，请稍后重试。' );
			}
			$new_id = (int) $new_id;
			foreach ( self::META as $field => $key ) {
				if ( 'legacy_id' === $field ) {
					continue;
				}
				if ( array_key_exists( $field, $meta ) ) {
					update_post_meta( $new_id, $key, $meta[ $field ] );
				}
			}
			update_post_meta( $new_id, self::META['sales'], 0 );
			return $new_id;
		}

		if ( $post_fields ) {
			$updated = wp_update_post( wp_slash( array_merge( array( 'ID' => $id ), $post_fields ) ), true );
			if ( is_wp_error( $updated ) ) {
				return new \WP_Error( 'db_error', '保存商品失败，请稍后重试。' );
			}
		}
		foreach ( $meta as $field => $value ) {
			update_post_meta( $id, self::META[ $field ], $value );
		}
		return $id;
	}

	/**
	 * 删除商品（文章本身）。调用方负责清理未售卡密。
	 */
	public static function delete( int $id ): bool {
		if ( $id < 1 || null === self::find( $id ) ) {
			return false;
		}
		$deleted = wp_delete_post( $id, true );
		return $deleted instanceof \WP_Post;
	}

	/**
	 * 原子累计销量（支付履约时调用）。
	 */
	public static function bump_sales( int $id, int $quantity ): bool {
		global $wpdb;
		if ( $id < 1 || $quantity < 1 ) {
			return false;
		}
		$key = self::META['sales'];
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_value = CAST(meta_value AS UNSIGNED) + %d WHERE post_id = %d AND meta_key = %s",
				$quantity,
				$id,
				$key
			)
		);
		if ( false === $updated ) {
			return false;
		}
		if ( 0 === (int) $updated ) {
			$base = (int) get_post_meta( $id, $key, true );
			update_post_meta( $id, $key, $base + $quantity );
		}
		return true;
	}

	/**
	 * 把旧 lt_c_products 表的数据迁入 lt_commerce_product 文章类型。
	 * 尽量沿用原 ID（import_id）；ID 被占用时使用新 ID 并改写订单/卡密引用。
	 */
	public static function migrate_legacy(): bool {
		global $wpdb;
		$table = Db::table( 'products' );
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
		if ( ! $exists ) {
			return true;
		}
		$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id ASC", ARRAY_A );
		if ( ! is_array( $rows ) || ! $rows ) {
			return true;
		}

		$map = array();
		foreach ( $rows as $row ) {
			$legacy_id = (int) ( $row['id'] ?? 0 );
			if ( $legacy_id < 1 ) {
				continue;
			}
			$found = get_posts(
				array(
					'post_type'   => self::TYPE,
					'post_status' => 'any',
					'meta_key'    => self::META['legacy_id'],
					'meta_value'  => (string) $legacy_id,
					'numberposts' => 1,
					'fields'      => 'ids',
				)
			);
			if ( $found ) {
				$map[ $legacy_id ] = (int) $found[0];
				continue;
			}
			$postarr = array(
				'post_type'    => self::TYPE,
				'post_title'   => (string) ( $row['title'] ?? '' ),
				'post_content' => (string) ( $row['description'] ?? '' ),
				'post_excerpt' => (string) ( $row['subtitle'] ?? '' ),
				'post_status'  => 'active' === ( $row['status'] ?? 'active' ) ? 'publish' : 'draft',
			);
			$created = (string) ( $row['created_at'] ?? '' );
			if ( '' !== $created ) {
				$postarr['post_date_gmt'] = $created;
				$postarr['post_date']     = get_date_from_gmt( $created );
			}
			if ( ! get_post( $legacy_id ) ) {
				$postarr['import_id'] = $legacy_id;
			}
			$new_id = wp_insert_post( wp_slash( $postarr ), true );
			if ( is_wp_error( $new_id ) || (int) $new_id < 1 ) {
				return false;
			}
			$new_id = (int) $new_id;
			$numbers = array(
				'price'          => (int) ( $row['price'] ?? 0 ),
				'original_price' => (int) ( $row['original_price'] ?? 0 ),
				'stock_limit'    => (int) ( $row['stock_limit'] ?? -1 ),
				'max_per_order'  => (int) ( $row['max_per_order'] ?? 10 ),
				'sort_order'     => (int) ( $row['sort_order'] ?? 0 ),
				'sales'          => (int) ( $row['sales'] ?? 0 ),
			);
			$string_fields = array(
				'subtitle'         => 'subtitle',
				'cover'            => 'cover',
				'delivery_type'    => 'delivery_type',
				'delivery_content' => 'delivery_content',
			);
			foreach ( self::META as $field => $key ) {
				if ( 'legacy_id' === $field ) {
					continue;
				}
				if ( isset( $numbers[ $field ] ) ) {
					update_post_meta( $new_id, $key, $numbers[ $field ] );
				} elseif ( isset( $string_fields[ $field ] ) ) {
					update_post_meta( $new_id, $key, (string) ( $row[ $string_fields[ $field ] ] ?? '' ) );
				}
			}
			update_post_meta( $new_id, self::META['legacy_id'], $legacy_id );
			$map[ $legacy_id ] = $new_id;
		}

		$changed = array();
		foreach ( $map as $old => $new ) {
			if ( (int) $old !== (int) $new ) {
				$changed[ (int) $old ] = (int) $new;
			}
		}
		if ( $changed ) {
			$cards  = Db::table( 'cards' );
			$orders = Db::table( 'orders' );
			foreach ( $changed as $old => $new ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$cards} SET product_id = %d WHERE product_id = %d", $new, $old ) );
				$wpdb->query( $wpdb->prepare( "UPDATE {$orders} SET item_id = %d WHERE item_id = %d AND item_type IN ('card','workspace_pack')", $new, $old ) );
				$wpdb->query( $wpdb->prepare( "UPDATE {$orders} SET item_key = %s WHERE item_type = 'card' AND item_key = %s", (string) $new, (string) $old ) );
			}
			// 落地页收款卡片的 card_product_id 存在订单 meta JSON 中。
			$landing_rows = $wpdb->get_results( "SELECT id, meta FROM {$orders} WHERE item_type = 'landing' AND meta LIKE '%card_product_id%'", ARRAY_A );
			foreach ( $landing_rows ?: array() as $landing_row ) {
				$meta = json_decode( (string) $landing_row['meta'], true );
				if ( is_array( $meta ) && ! empty( $meta['card_product_id'] ) && isset( $changed[ (int) $meta['card_product_id'] ] ) ) {
					$meta['card_product_id'] = $changed[ (int) $meta['card_product_id'] ];
					$wpdb->update( $orders, array( 'meta' => wp_json_encode( $meta ) ), array( 'id' => (int) $landing_row['id'] ), array( '%s' ), array( '%d' ) );
				}
			}
		}
		update_option( 'lt_commerce_product_map', $map, false );
		return true;
	}

	private static function to_cents( mixed $value ): ?int {
		if ( is_int( $value ) ) {
			return $value;
		}
		if ( is_float( $value ) ) {
			return (int) round( $value );
		}
		if ( is_string( $value ) ) {
			$value = trim( $value );
			if ( preg_match( '/^-?\d+$/', $value ) ) {
				return (int) $value;
			}
			return \Litheme\Commerce\Money::parse_signed( $value );
		}
		return null;
	}
}
