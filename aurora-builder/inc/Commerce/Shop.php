<?php
namespace Litheme\Commerce;

use Litheme\Commerce\Products\ProductRepository;

defined( 'ABSPATH' ) || exit;

/** 数字商品与卡密库存。商品主体存于 WordPress 自定义文章类型 lt_commerce_product。 */
final class Shop {
	public const PACK_TYPES = [
		'ai_credits' => 'AI 点数加油包',
		'page_bonus' => '落地页扩容包',
	];
	public const DELIVERY_TYPES = [ 'cards', 'content', 'ai_credits', 'page_bonus' ];

	public static function boot(): void {
		add_action( 'lt_order_paid', [ Orders::class, 'deliver_pack' ], 10, 2 );
	}

	/**
	 * @return array<int,array>
	 */
	public static function products( bool $active_only = true ): array {
		return ProductRepository::all( $active_only );
	}

	public static function product( int $id ): ?array {
		return ProductRepository::find( $id );
	}

	public static function count_products( bool $active_only = false ): int {
		return ProductRepository::count( $active_only );
	}

	/**
	 * 可售库存：可用卡密数量，或商品剩余库存（-1 表示不限量）。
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

	/** 权益包订单在取消或成功交付之前会一直占用库存。 */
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
	 * 创建或更新商品。金额值均以整数分为单位。
	 *
	 * @param array $data 商品字段；带小数点的数字金额字符串按元解析。
	 * @return int|\WP_Error
	 */
	public static function save_product( array $data ): int|\WP_Error {
		return ProductRepository::save( $data );
	}

	/** 原子累计商品销量。 */
	public static function add_sales( int $product_id, int $quantity ): bool {
		return ProductRepository::bump_sales( $product_id, $quantity );
	}

	/**
	 * 删除商品及其未售出的卡密，同时保留已售出的卡密作为历史记录。
	 */
	public static function delete_product( int $id ): bool {
		global $wpdb;
		if ( $id <= 0 ) {
			return false;
		}
		$cards = Db::table( 'cards' );
		try {
			return (bool) Db::tx(
				function () use ( $wpdb, $cards, $id ) {
					if ( ! ProductRepository::find( $id ) ) {
						return false;
					}
					$deleted_cards = $wpdb->query(
						$wpdb->prepare( "DELETE FROM {$cards} WHERE product_id = %d AND status <> 'sold'", $id )
					);
					if ( false === $deleted_cards ) {
						throw new \RuntimeException( '删除卡密失败。' );
					}
					$deleted = wp_delete_post( $id, true );
					if ( ! $deleted ) {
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
	 * 导入卡密。每行格式为 "card_no" 或 "card_no----card_secret"。
	 *
	 * @param string|array $lines 待导入的文本行。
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
}
