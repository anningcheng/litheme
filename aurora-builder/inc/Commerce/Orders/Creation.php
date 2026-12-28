<?php
namespace Litheme\Commerce\Orders;

use Litheme\Commerce\Money;
use Litheme\Commerce\Shop;
use Litheme\Commerce\Memberships;
use Litheme\Commerce\Entitlements;
use Litheme\Commerce\Points;
use Litheme\Commerce\Referrals;
use Litheme\Commerce\Wallet;
use Litheme\Commerce\Groups;
use Litheme\Commerce\OrdersRollback;
use Litheme\Core\Notifications;
use Litheme\Core\Settings;
use Litheme\Saas\Config;
use Litheme\Saas\Installer;
use Litheme\Saas\Landings;
use Litheme\Saas\QuotaGuard;
use Litheme\Saas\Workspaces;
use Litheme\Commerce\Orders as OrderService;

defined( 'ABSPATH' ) || exit;

/** 订单创建、库存预留与买家校验。 */
final class Creation {
	public static function create_card_order( int $product_id, int $quantity, array $buyer = [], string $gateway = '' ): array|\WP_Error {
		global $wpdb;
		$product = Shop::product( $product_id );
		if ( ! $product || 'active' !== $product['status'] ) {
			return new \WP_Error( 'invalid_item', '商品不存在或已下架。' );
		}
		if ( ! in_array( $product['delivery_type'], Shop::DELIVERY_TYPES, true ) ) {
			return new \WP_Error( 'invalid_item', '商品交付类型无效。' );
		}
		$max = max( 1, (int) $product['max_per_order'] );
		if ( $quantity < 1 || $quantity > $max ) {
			return new \WP_Error( 'invalid_quantity', '购买数量需在 1 到 ' . $max . ' 之间。' );
		}
		$resolved = Support::resolve_buyer( $buyer );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		$uid  = (int) $resolved['user_id'];
		$anon = Support::anonymous_error( $uid );
		if ( $anon ) {
			return $anon;
		}

		$pack = [];
		if ( isset( Shop::PACK_TYPES[ $product['delivery_type'] ] ) ) {
			if ( $uid <= 0 ) {
				return new \WP_Error( 'login_required', '请先登录后再购买工作空间权益包。' );
			}
			if ( ! \Litheme\Saas\Config::enabled() || ! \Litheme\Saas\Installer::ready() ) {
				return new \WP_Error( 'invalid_item', '落地页平台尚未开启。' );
			}
			if ( 'page_bonus' === $product['delivery_type'] ) {
				$allowed = \Litheme\Saas\QuotaGuard::can_create_landings( $uid );
				if ( is_wp_error( $allowed ) ) {
					return $allowed;
				}
			}
			$personal = Workspaces::ensure_personal( $uid );
			if ( is_wp_error( $personal ) ) {
				return $personal;
			}
			// 支付前冻结接收方与权益单位数。对商品的编辑不得影响交付或退款。
			$pack = [
				'workspace_id' => $personal['id'],
				'pack_units'   => (int) $product['delivery_content'] * $quantity,
			];
		}

		$unit_amount   = max( 0, (int) $product['price'] );
		$member_rate   = '1' === Support::setting( 'membership_enabled', '1' ) ? Memberships::discount_rate( $uid ) : 100;
		$rate          = min( 100, Support::group_discount( $uid ), $member_rate );
		$rate          = max( 0, min( 100, $rate ) );
		$payable_unit  = (int) round( $unit_amount * $rate / 100 );
		$amount        = $unit_amount * $quantity;
		$payable       = $payable_unit * $quantity;
		$discount      = max( 0, $amount - $payable );
		$gateway       = mb_substr( sanitize_key( $gateway ), 0, 32 );
		$expires_at    = Support::order_expiry();
		$products_table = Db::table( 'products' );

		try {
			$order_id = Db::tx(
				function () use ( $wpdb, $product, $product_id, $quantity, $resolved, $gateway, $expires_at, $unit_amount, $amount, $discount, $payable, $pack, $products_table ) {
					if ( $pack || ( 'content' === $product['delivery_type'] && (int) $product['stock_limit'] >= 0 ) ) {
						$fresh = $wpdb->get_row(
							$wpdb->prepare(
								"SELECT id, status, delivery_type, sales, stock_limit FROM {$products_table} WHERE id = %d FOR UPDATE",
								$product_id
							)
						);
						if ( ! $fresh || 'active' !== $fresh->status || $fresh->delivery_type !== $product['delivery_type'] ) {
							throw new OrdersRollback( new \WP_Error( 'invalid_item', '商品不存在或已下架。' ) );
						}
						$reserved = $pack && (int) $fresh->stock_limit >= 0 ? Shop::reserved_packs( $product_id ) : 0;
						if ( (int) $fresh->stock_limit >= 0 && (int) $fresh->sales + $reserved + $quantity > (int) $fresh->stock_limit ) {
							throw new OrdersRollback( new \WP_Error( 'out_of_stock', '商品库存不足，请减少购买数量或稍后再试。' ) );
						}
					}
					$row = Support::order_data(
						$pack ? 'workspace_pack' : 'card',
						$product_id,
						$pack ? $product['delivery_type'] : (string) $product_id,
						(string) $product['title'],
						$quantity,
						$unit_amount,
						$amount,
						$discount,
						$payable,
						$resolved,
						$gateway,
						$expires_at
					);
					$row['meta'] = Support::encode_meta( $pack );
					$new_id      = Support::insert_order_data( $row );
					if ( 'cards' === $product['delivery_type'] ) {
						self::reserve_cards( $new_id, $product_id, $quantity, $expires_at );
					}
					return $new_id;
				}
			);
		} catch ( OrdersRollback $e ) {
			return $e->error;
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'order_failed', '订单创建失败，请稍后重试。' );
		}

		$order = OrderService::get( (int) $order_id );
		if ( ! $order ) {
			return new \WP_Error( 'order_failed', '订单创建失败，请稍后重试。' );
		}
		Entitlements::remember_order( $order );
		return $order;
	}

	public static function create_membership_order( int $plan_id, array $buyer = [], string $gateway = '' ): array|\WP_Error {
		$resolved = Support::resolve_buyer( $buyer );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		if ( (int) $resolved['user_id'] <= 0 ) {
			return new \WP_Error( 'login_required', '请先登录后再购买会员。' );
		}
		$plan = Memberships::plan( $plan_id );
		if ( ! $plan || 'active' !== $plan['status'] ) {
			return new \WP_Error( 'invalid_item', '会员方案不存在或已下架。' );
		}
		$amount = max( 0, (int) $plan['price'] );
		$gateway = mb_substr( sanitize_key( $gateway ), 0, 32 );
		try {
			$order_id = Db::tx(
				function () use ( $plan, $plan_id, $resolved, $gateway, $amount ) {
					return Support::insert_order_data(
						Support::order_data(
							'membership',
							$plan_id,
							(string) $plan_id,
							(string) $plan['title'],
							1,
							$amount,
							$amount,
							0,
							$amount,
							$resolved,
							$gateway,
							Support::order_expiry()
						)
					);
				}
			);
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'order_failed', '订单创建失败，请稍后重试。' );
		}
		$order = OrderService::get( (int) $order_id );
		if ( ! $order ) {
			return new \WP_Error( 'order_failed', '订单创建失败，请稍后重试。' );
		}
		return $order;
	}

	public static function create_entitlement_order( string $type, int $post_id, string $item_key, string $title, int $unit_amount, array $buyer = [], string $gateway = '' ): array|\WP_Error {
		$type = strtolower( trim( $type ) );
		if ( ! in_array( $type, self::ENTITLEMENT_TYPES, true ) ) {
			return new \WP_Error( 'invalid_item', '无效的购买类型。' );
		}
		if ( $post_id <= 0 ) {
			return new \WP_Error( 'invalid_item', '无效的内容。' );
		}
		$item_key = trim( $item_key );
		if ( '' === $item_key || mb_strlen( $item_key ) > 191 ) {
			return new \WP_Error( 'invalid_item', '无效的权益标识。' );
		}
		if ( $unit_amount < 0 ) {
			return new \WP_Error( 'invalid_item', '价格无效。' );
		}
		$title = trim( sanitize_text_field( $title ) );
		if ( '' === $title ) {
			$title = '内容权益';
		}
		$resolved = Support::resolve_buyer( $buyer );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		$uid  = (int) $resolved['user_id'];
		$anon = Support::anonymous_error( $uid );
		if ( $anon ) {
			return $anon;
		}
		$gateway = mb_substr( sanitize_key( $gateway ), 0, 32 );
		try {
			$order_id = Db::tx(
				function () use ( $type, $post_id, $item_key, $title, $unit_amount, $resolved, $gateway ) {
					return Support::insert_order_data(
						Support::order_data(
							$type,
							$post_id,
							$item_key,
							$title,
							1,
							$unit_amount,
							$unit_amount,
							0,
							$unit_amount,
							$resolved,
							$gateway,
							Support::order_expiry()
						)
					);
				}
			);
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'order_failed', '订单创建失败，请稍后重试。' );
		}
		$order = OrderService::get( (int) $order_id );
		if ( ! $order ) {
			return new \WP_Error( 'order_failed', '订单创建失败，请稍后重试。' );
		}
		Entitlements::remember_order( $order );
		return $order;
	}

	public static function create_landing_order(
		int $landing_id,
		string $node_id,
		string $title,
		int $unit_amount,
		int $quantity = 1,
		array $buyer = [],
		array $meta = [],
		string $currency = 'CNY'
	): array|\WP_Error {
		if ( $landing_id <= 0 || '' === trim( $node_id ) ) {
			return new \WP_Error( 'invalid_item', '无效的落地页商品。' );
		}
		if ( $unit_amount <= 0 ) {
			return new \WP_Error( 'invalid_item', '商品价格必须大于 0。' );
		}
		$quantity = max( 1, min( 99, $quantity ) );
		$title    = mb_substr( trim( sanitize_text_field( $title ) ), 0, 190 ) ?: '落地页商品';
		$resolved = Support::resolve_buyer( $buyer );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		$uid  = (int) $resolved['user_id'];
		$anon = Support::anonymous_error( $uid );
		if ( $anon ) {
			return $anon;
		}
		$amount   = $unit_amount * $quantity;
		$currency = strtoupper( substr( sanitize_text_field( $currency ), 0, 8 ) ) ?: 'CNY';
		$percent  = (int) ( $meta['coupon_percent'] ?? 0 );
		$payable  = max( 1, intdiv( $amount * ( 100 - $percent ) + 50, 100 ) );
		$sku      = (int) ( $meta['sku_index'] ?? 0 );
		$item_key = 0 === $sku ? $node_id : $node_id . ':' . $sku;

		try {
			$order_id = Db::tx(
				function () use ( $landing_id, $item_key, $title, $quantity, $unit_amount, $amount, $payable, $resolved, $meta, $currency ) {
					global $wpdb;
					self::check_landing_stock( $landing_id, $item_key, $quantity, $meta );
					$card_id = (int) ( $meta['card_product_id'] ?? 0 );
					if ( $card_id > 0 ) {
						$products = Db::table( 'products' );
						$pool = $wpdb->get_row( $wpdb->prepare(
							"SELECT status, delivery_type, max_per_order FROM {$products} WHERE id = %d FOR UPDATE",
							$card_id
						) );
						if ( ! $pool || 'active' !== $pool->status || 'cards' !== $pool->delivery_type || $quantity > (int) $pool->max_per_order ) {
							throw new OrdersRollback( new \WP_Error( 'invalid_card_pool', '该卡密商品不可用或数量超出限制。', [ 'status' => 409 ] ) );
						}
					}
					$row             = Support::order_data(
						'landing',
						$landing_id,
						$item_key,
						$title,
						$quantity,
						$unit_amount,
						$amount,
						$amount - $payable,
						$payable,
						$resolved,
						'',
						Support::order_expiry()
					);
					$row['currency'] = $currency;
					$row['meta']     = Support::encode_meta( $meta );
					$new_id = Support::insert_order_data( $row );
					if ( $card_id > 0 ) {
						self::reserve_cards( $new_id, $card_id, $quantity, $row['expires_at'] );
					}
					return $new_id;
				}
			);
		} catch ( OrdersRollback $e ) {
			return $e->error;
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'order_failed', '订单创建失败，请稍后重试。' );
		}
		$order = OrderService::get( (int) $order_id );
		if ( ! $order ) {
			return new \WP_Error( 'order_failed', '订单创建失败，请稍后重试。' );
		}
		Entitlements::remember_order( $order );
		return $order;
	}

	public static function reserve_cards( int $order_id, int $product_id, int $quantity, string $expires_at ): void {
		global $wpdb;
		$cards_table = Db::table( 'cards' );
		$now = Db::now();
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$cards_table}
				WHERE product_id = %d
				AND ( status = 'available' OR ( status = 'reserved' AND reserved_until IS NOT NULL AND reserved_until < %s ) )
				ORDER BY id ASC LIMIT %d FOR UPDATE",
				$product_id,
				$now,
				$quantity
			)
		);
		$ids = array_map( 'intval', $ids ?: [] );
		if ( count( $ids ) < $quantity ) {
			throw new OrdersRollback( new \WP_Error( 'out_of_stock', '商品库存不足，请减少购买数量或稍后再试。', [ 'status' => 409 ] ) );
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$updated      = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$cards_table}
				SET status = 'reserved', order_id = %d, reserved_until = %s
				WHERE id IN ({$placeholders})",
				array_merge( [ $order_id, $expires_at ], $ids )
			)
		);
		if ( (int) $updated !== $quantity ) {
			throw new \RuntimeException( '卡密预留失败。' );
		}
	}

	public static function check_landing_stock( int $landing_id, string $item_key, int $quantity, array $meta ): void {
		global $wpdb;
		$landings = \Litheme\Saas\Config::table( 'landings' );
		$landing = $wpdb->get_row( $wpdb->prepare(
			"SELECT status, active_release_id, publish_at AS publishAt, expire_at AS expireAt
			 FROM {$landings} WHERE id = %d FOR UPDATE",
			$landing_id
		) );
		if ( ! $landing || (int) $landing->active_release_id !== (int) ( $meta['release_id'] ?? 0 )
			|| ! \Litheme\Saas\Landings::is_live( (array) $landing ) ) {
			throw new OrdersRollback( new \WP_Error( 'lt_landing_changed', '页面已更新或活动已结束，请刷新页面。', [ 'status' => 409 ] ) );
		}
		if ( ! empty( $meta['sale_deadline'] ) && $meta['sale_deadline'] <= time() ) {
			throw new OrdersRollback( new \WP_Error( 'lt_sale_ended', '该套餐已停售。', [ 'status' => 409 ] ) );
		}
		$stock = (int) ( $meta['sku_stock'] ?? -1 );
		if ( $stock < 0 ) {
			return;
		}
		// 取消（含过期）和退款会释放预留。仍在等待自动取消的待支付
		// 订单仍可能收到延迟到账的支付。
		$orders = Support::table();
		$used = $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE(SUM(quantity), 0) FROM {$orders} WHERE item_type = 'landing' AND item_id = %d
			 AND BINARY item_key = %s AND status IN ('pending', 'paid')",
			$landing_id, $item_key
		) );
		if ( null === $used ) {
			throw new \RuntimeException( '读取套餐库存失败。' );
		}
		if ( (int) $used + $quantity > $stock ) {
			throw new OrdersRollback( new \WP_Error( 'out_of_stock', '该套餐库存不足，请选择其他套餐或稍后重试。', [ 'status' => 409 ] ) );
		}
	}
}
