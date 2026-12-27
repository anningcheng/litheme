<?php
namespace Litheme\Commerce;

defined( 'ABSPATH' ) || exit;

/** Digital products and card-key inventory. */
final class Shop {
	public const PACK_TYPES = [
		'ai_credits' => 'AI 点数加油包',
		'page_bonus' => '落地页扩容包',
	];
	public const DELIVERY_TYPES = [ 'cards', 'content', 'ai_credits', 'page_bonus' ];

	private const PRODUCT_FORMATS = [
		'title'            => '%s',
		'subtitle'         => '%s',
		'description'      => '%s',
		'cover'            => '%s',
		'price'            => '%d',
		'original_price'   => '%d',
		'delivery_type'    => '%s',
		'delivery_content' => '%s',
		'stock_limit'      => '%d',
		'max_per_order'    => '%d',
		'status'           => '%s',
		'sort_order'       => '%d',
		'created_at'       => '%s',
		'updated_at'       => '%s',
	];

	public static function boot(): void {
		add_action( 'lt_order_paid', [ Orders::class, 'deliver_pack' ], 10, 2 );
	}

	/**
	 * @return array<int,array>
	 */
	public static function products( bool $active_only = true ): array {
		global $wpdb;
		$table = Db::table( 'products' );
		$sql   = "SELECT * FROM {$table}";
		if ( $active_only ) {
			$sql .= " WHERE status = 'active'";
		}
		$sql .= ' ORDER BY sort_order ASC, id ASC';
		$rows = $wpdb->get_results( $sql );
		return array_map( [ self::class, 'format_product' ], $rows ?: [] );
	}

	public static function product( int $id ): ?array {
		global $wpdb;
		if ( $id <= 0 ) {
			return null;
		}
		$table = Db::table( 'products' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
		return $row ? self::format_product( $row ) : null;
	}

	/**
	 * Sellable stock: available card keys, or remaining product stock (-1 unlimited).
	 */
	public static function stock( int $product_id ): int {
		global $wpdb;
		$product = self::product( $product_id );
		if ( ! $product ) {
			return 0;
		}
		if ( 'cards' !== $product['delivery_type'] ) {
			if ( (int) $product['stock_limit'] < 0 ) {
				return -1;
			}
			$reserved = isset( self::PACK_TYPES[ $product['delivery_type'] ] ) ? self::reserved_packs( $product_id ) : 0;
			return max( 0, (int) $product['stock_limit'] - (int) $product['sales'] - $reserved );
		}
		$cards = Db::table( 'cards' );
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$cards} WHERE product_id = %d AND status = 'available'", $product_id )
		);
	}

	/** Pack orders hold stock until cancellation or successful delivery. */
	public static function reserved_packs( int $product_id ): int {
		global $wpdb;
		$orders = Db::table( 'orders' );
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(quantity), 0) FROM {$orders} WHERE item_type = 'workspace_pack' AND item_id = %d
				 AND (status = 'pending' OR (status = 'paid' AND fulfillment <> 'done'))",
				$product_id
			)
		);
	}

	/**
	 * Create or update a product. Money values are integer cents.
	 *
	 * @param array $data Product fields; numeric amount strings with decimals are parsed as yuan.
	 * @return int|\WP_Error
	 */
	public static function save_product( array $data ): int|\WP_Error {
		global $wpdb;
		$table = Db::table( 'products' );
		$id    = isset( $data['id'] ) ? max( 0, (int) $data['id'] ) : 0;
		$current = $id > 0 ? self::product( $id ) : null;
		if ( $id > 0 && ! $current ) {
			return new \WP_Error( 'not_found', '商品不存在。' );
		}
		$now    = Db::now();
		$fields = [];

		if ( 0 === $id || array_key_exists( 'title', $data ) ) {
			$title = isset( $data['title'] ) && is_scalar( $data['title'] ) ? sanitize_text_field( (string) $data['title'] ) : '';
			if ( trim( $title ) === '' ) {
				return new \WP_Error( 'invalid_title', '请填写商品标题。' );
			}
			$fields['title'] = mb_substr( $title, 0, 190 );
		}
		if ( 0 === $id || array_key_exists( 'subtitle', $data ) ) {
			$subtitle           = isset( $data['subtitle'] ) && is_scalar( $data['subtitle'] ) ? sanitize_text_field( (string) $data['subtitle'] ) : '';
			$fields['subtitle'] = mb_substr( $subtitle, 0, 190 );
		}
		if ( 0 === $id || array_key_exists( 'description', $data ) ) {
			$fields['description'] = isset( $data['description'] ) && is_scalar( $data['description'] ) ? wp_kses_post( (string) $data['description'] ) : '';
		}
		if ( 0 === $id || array_key_exists( 'cover', $data ) ) {
			$cover           = isset( $data['cover'] ) && is_scalar( $data['cover'] ) ? esc_url_raw( trim( (string) $data['cover'] ) ) : '';
			$fields['cover'] = mb_substr( $cover, 0, 500 );
		}
		if ( 0 === $id || array_key_exists( 'price', $data ) ) {
			$price = self::to_cents( $data['price'] ?? 0 );
			if ( null === $price || $price < 0 ) {
				return new \WP_Error( 'invalid_price', '商品价格无效。' );
			}
			$fields['price'] = $price;
		}
		if ( 0 === $id || array_key_exists( 'original_price', $data ) ) {
			$original = self::to_cents( $data['original_price'] ?? 0 );
			if ( null === $original || $original < 0 ) {
				return new \WP_Error( 'invalid_price', '商品原价无效。' );
			}
			$fields['original_price'] = $original;
		}
		if ( 0 === $id || array_key_exists( 'delivery_type', $data ) ) {
			$delivery = isset( $data['delivery_type'] ) && is_scalar( $data['delivery_type'] ) ? strtolower( trim( (string) $data['delivery_type'] ) ) : 'cards';
			if ( ! in_array( $delivery, self::DELIVERY_TYPES, true ) ) {
				return new \WP_Error( 'invalid_delivery_type', '商品交付方式无效。' );
			}
			$fields['delivery_type'] = $delivery;
		}
		if ( 0 === $id || array_key_exists( 'delivery_content', $data ) ) {
			$fields['delivery_content'] = isset( $data['delivery_content'] ) && is_scalar( $data['delivery_content'] ) ? (string) $data['delivery_content'] : '';
		}
		$delivery = $fields['delivery_type'] ?? $current['delivery_type'];
		if ( isset( self::PACK_TYPES[ $delivery ] ) ) {
			$units = $fields['delivery_content'] ?? $current['delivery_content'] ?? '';
			if ( ! preg_match( '/^[1-9][0-9]{0,5}$/D', $units ) ) {
				return new \WP_Error( 'invalid_pack_units', '每份权益数量须为 1 到 999999 的整数。' );
			}
		}
		if ( 0 === $id || array_key_exists( 'stock_limit', $data ) ) {
			$stock_limit = isset( $data['stock_limit'] ) && is_numeric( $data['stock_limit'] ) ? (int) $data['stock_limit'] : -1;
			if ( $stock_limit < -1 ) {
				return new \WP_Error( 'invalid_stock', '商品库存限制无效。' );
			}
			$fields['stock_limit'] = $stock_limit;
		}
		if ( 0 === $id || array_key_exists( 'max_per_order', $data ) ) {
			$max = isset( $data['max_per_order'] ) && is_numeric( $data['max_per_order'] ) ? (int) $data['max_per_order'] : 10;
			if ( $max < 1 ) {
				return new \WP_Error( 'invalid_max_per_order', '每单限购数量至少为 1。' );
			}
			$fields['max_per_order'] = $max;
		}
		if ( 0 === $id || array_key_exists( 'status', $data ) ) {
			$status = isset( $data['status'] ) && is_scalar( $data['status'] ) ? strtolower( trim( (string) $data['status'] ) ) : 'active';
			if ( ! in_array( $status, [ 'active', 'inactive' ], true ) ) {
				return new \WP_Error( 'invalid_status', '商品状态无效。' );
			}
			$fields['status'] = $status;
		}
		if ( 0 === $id || array_key_exists( 'sort_order', $data ) ) {
			$fields['sort_order'] = isset( $data['sort_order'] ) && is_numeric( $data['sort_order'] ) ? (int) $data['sort_order'] : 0;
		}

		if ( 0 === $id ) {
			$fields['created_at'] = $now;
			$fields['updated_at'] = $now;
			$formats              = self::formats( $fields );
			$inserted             = $wpdb->insert( $table, $fields, $formats );
			if ( false === $inserted ) {
				return new \WP_Error( 'db_error', '保存商品失败，请稍后重试。' );
			}
			return (int) $wpdb->insert_id;
		}

		if ( empty( $fields ) ) {
			return $id;
		}
		$fields['updated_at'] = $now;
		$formats              = self::formats( $fields );
		$updated              = $wpdb->update( $table, $fields, [ 'id' => $id ], $formats, [ '%d' ] );
		if ( false === $updated ) {
			return new \WP_Error( 'db_error', '保存商品失败，请稍后重试。' );
		}
		return $id;
	}

	/**
	 * Delete a product, its unsold card keys, while keeping sold keys for history.
	 */
	public static function delete_product( int $id ): bool {
		global $wpdb;
		if ( $id <= 0 ) {
			return false;
		}
		$products = Db::table( 'products' );
		$cards    = Db::table( 'cards' );
		try {
			return (bool) Db::tx(
				function () use ( $wpdb, $products, $cards, $id ) {
					$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$products} WHERE id = %d FOR UPDATE", $id ) );
					if ( ! $exists ) {
						return false;
					}
					$deleted_cards = $wpdb->query(
						$wpdb->prepare( "DELETE FROM {$cards} WHERE product_id = %d AND status <> 'sold'", $id )
					);
					if ( false === $deleted_cards ) {
						throw new \RuntimeException( '删除卡密失败。' );
					}
					$deleted = $wpdb->delete( $products, [ 'id' => $id ], [ '%d' ] );
					if ( false === $deleted ) {
						throw new \RuntimeException( '删除商品失败。' );
					}
					return true;
				}
			);
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Import card keys. Each line is "card_no" or "card_no----card_secret".
	 *
	 * @param string|array $lines Lines.
	 * @return array{added:int,duplicates:int,errors:array<int,string>}|\WP_Error
	 */
	public static function import_cards( int $product_id, string|array $lines, string $batch_no = '' ): array|\WP_Error {
		global $wpdb;
		if ( ! self::product( $product_id ) ) {
			return new \WP_Error( 'invalid_product', '商品不存在。' );
		}
		$batch_no = trim( $batch_no );
		if ( '' === $batch_no ) {
			$batch_no = 'B' . gmdate( 'Ymd' ) . strtoupper( substr( Db::random( 4 ), 0, 6 ) );
		}
		if ( mb_strlen( $batch_no ) > 64 ) {
			return new \WP_Error( 'invalid_batch', '批次号不能超过 64 个字符。' );
		}

		if ( is_array( $lines ) ) {
			$parts = [];
			foreach ( $lines as $line ) {
				if ( is_scalar( $line ) ) {
					$parts[] = (string) $line;
				}
			}
			$text = implode( "\n", $parts );
		} else {
			$text = $lines;
		}
		$raw_lines = preg_split( '/\r\n|\r|\n/', $text );
		$cards     = Db::table( 'cards' );
		$now       = Db::now();
		$errors    = [];
		$items     = [];
		$seen      = [];
		$duplicates = 0;

		foreach ( $raw_lines ?: [] as $index => $line ) {
			$line_no = $index + 1;
			$line    = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$parts    = explode( '----', $line, 2 );
			$card_no  = trim( $parts[0] );
			$secret   = isset( $parts[1] ) ? trim( $parts[1] ) : '';
			if ( '' === $card_no ) {
				$errors[] = sprintf( '第 %d 行：卡号为空。', $line_no );
				continue;
			}
			if ( mb_strlen( $card_no ) > 191 ) {
				$errors[] = sprintf( '第 %d 行：卡号不能超过 191 个字符。', $line_no );
				continue;
			}
			if ( mb_strlen( $secret ) > 255 ) {
				$errors[] = sprintf( '第 %d 行：卡密不能超过 255 个字符。', $line_no );
				continue;
			}
			if ( isset( $seen[ $card_no ] ) ) {
				++$duplicates;
				continue;
			}
			$seen[ $card_no ] = true;
			$items[]          = [ $card_no, $secret ];
		}

		$added = 0;
		try {
			Db::tx(
				function () use ( $wpdb, $cards, $product_id, $batch_no, $now, $items, &$added, &$duplicates ) {
					foreach ( $items as $item ) {
						list( $card_no, $secret ) = $item;
						$result = $wpdb->query(
							$wpdb->prepare(
								"INSERT IGNORE INTO {$cards}
								(product_id, batch_no, card_no, card_secret, status, order_id, created_at)
								VALUES (%d, %s, %s, %s, 'available', 0, %s)",
								$product_id,
								$batch_no,
								$card_no,
								$secret,
								$now
							)
						);
						if ( false === $result ) {
							throw new \RuntimeException( '卡密写入失败。' );
						}
						if ( 1 === (int) $result ) {
							++$added;
						} else {
							++$duplicates;
						}
					}
				}
			);
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'import_failed', '卡密导入失败，请稍后重试。' );
		}

		return [
			'added'      => $added,
			'duplicates' => $duplicates,
			'errors'     => $errors,
		];
	}

	/**
	 * @return array<int,array>
	 */
	public static function cards( int $product_id, string $status = '', int $limit = 50, int $offset = 0 ): array {
		global $wpdb;
		$cards  = Db::table( 'cards' );
		$limit  = max( 1, min( 500, $limit ) );
		$offset = max( 0, $offset );
		$status = trim( $status );
		if ( '' !== $status ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$cards} WHERE product_id = %d AND status = %s ORDER BY id DESC LIMIT %d OFFSET %d",
					$product_id,
					$status,
					$limit,
					$offset
				)
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$cards} WHERE product_id = %d ORDER BY id DESC LIMIT %d OFFSET %d",
					$product_id,
					$limit,
					$offset
				)
			);
		}
		$out = [];
		foreach ( $rows ?: [] as $row ) {
			$card               = get_object_vars( $row );
			$card['id']         = (int) $card['id'];
			$card['product_id'] = (int) $card['product_id'];
			$card['order_id']   = (int) $card['order_id'];
			$out[]              = $card;
		}
		return $out;
	}

	public static function count_cards( int $product_id, string $status = '' ): int {
		global $wpdb;
		$cards  = Db::table( 'cards' );
		$status = trim( $status );
		if ( '' !== $status ) {
			return (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$cards} WHERE product_id = %d AND status = %s", $product_id, $status )
			);
		}
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$cards} WHERE product_id = %d", $product_id )
		);
	}

	private static function format_product( $row ): array {
		$product = is_object( $row ) ? get_object_vars( $row ) : (array) $row;
		foreach ( [ 'id', 'price', 'original_price', 'stock_limit', 'max_per_order', 'sort_order', 'sales' ] as $key ) {
			$product[ $key ] = (int) ( $product[ $key ] ?? 0 );
		}
		$product['title']            = (string) ( $product['title'] ?? '' );
		$product['subtitle']         = (string) ( $product['subtitle'] ?? '' );
		$product['description']      = (string) ( $product['description'] ?? '' );
		$product['cover']            = (string) ( $product['cover'] ?? '' );
		$product['delivery_type']    = (string) ( $product['delivery_type'] ?? 'cards' );
		$product['delivery_content'] = (string) ( $product['delivery_content'] ?? '' );
		$product['status']           = (string) ( $product['status'] ?? 'active' );
		return $product;
	}

	private static function formats( array $fields ): array {
		$formats = [];
		foreach ( array_keys( $fields ) as $key ) {
			$formats[] = self::PRODUCT_FORMATS[ $key ] ?? '%s';
		}
		return $formats;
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
			return Money::parse_signed( $value );
		}
		return null;
	}
}
