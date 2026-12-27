<?php
namespace Litheme\Commerce;

use Litheme\Saas\Workspaces;

defined( 'ABSPATH' ) || exit;

/** Internal error wrapper used to roll back a transaction while preserving WP_Error. */
final class OrdersRollback extends \RuntimeException {
	public \WP_Error $error;

	public function __construct( \WP_Error $error ) {
		parent::__construct( $error->get_error_message() );
		$this->error = $error;
	}
}

/** Orders: creation, payment fulfilment, cancellation and expiry. */
final class Orders {
	private const ENTITLEMENT_TYPES = [ 'read', 'copy', 'download', 'block' ];

	private const ORDER_FORMATS = [
		'order_no'        => '%s',
		'user_id'         => '%d',
		'access_key'      => '%s',
		'buyer_name'      => '%s',
		'buyer_email'     => '%s',
		'buyer_phone'     => '%s',
		'item_type'       => '%s',
		'item_id'         => '%d',
		'item_key'        => '%s',
		'title'           => '%s',
		'quantity'        => '%d',
		'unit_amount'     => '%d',
		'amount'          => '%d',
		'discount_amount' => '%d',
		'payable_amount'  => '%d',
		'paid_amount'     => '%d',
		'currency'        => '%s',
		'status'          => '%s',
		'fulfillment'     => '%s',
		'gateway'         => '%s',
		'gateway_txn'     => '%s',
		'meta'            => '%s',
		'ip'              => '%s',
		'created_at'      => '%s',
		'expires_at'      => '%s',
		'updated_at'      => '%s',
	];

	private static bool $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'init', [ self::class, 'maybe_expire_pending' ], 20 );
	}

	/**
	 * Automatic init cleanup, throttled to at most once per 60 seconds.
	 */
	public static function maybe_expire_pending(): void {
		if ( get_transient( 'lt_orders_expire_lock' ) ) {
			return;
		}
		set_transient( 'lt_orders_expire_lock', 1, 60 );
		self::expire_pending();
	}

	/**
	 * Cancel expired pending orders and release their reserved cards.
	 *
	 * Direct calls (storefront routing, admin tools, tests) run immediately; the
	 * throttled path is the automatic init hook registered in boot().
	 *
	 * @return int Number of orders cancelled.
	 */
	public static function expire_pending(): int {
		global $wpdb;
		$orders = self::table();
		$now    = Db::now();
		$ids    = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$orders}
				WHERE status = 'pending' AND expires_at IS NOT NULL AND expires_at < %s
				ORDER BY id ASC LIMIT 200",
				$now
			)
		);
		$count = 0;
		foreach ( $ids ?: [] as $id ) {
			$result = self::cancel( (int) $id, 0 );
			if ( ! is_wp_error( $result ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Backwards-compatible alias for running cleanup immediately.
	 */
	public static function expire_pending_now(): int {
		return self::expire_pending();
	}

	/**
	 * Create a pending order for a digital product.
	 *
	 * @param int    $product_id Product id.
	 * @param int    $quantity   Quantity within product max_per_order.
	 * @param array  $buyer      Optional name,email,phone,user_id.
	 * @param string $gateway    Selected gateway id.
	 * @return array|\WP_Error
	 */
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
		$resolved = self::resolve_buyer( $buyer );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		$uid  = (int) $resolved['user_id'];
		$anon = self::anonymous_error( $uid );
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
			// Freeze the recipient and units before payment. Product edits must not affect delivery or refunds.
			$pack = [
				'workspace_id' => $personal['id'],
				'pack_units'   => (int) $product['delivery_content'] * $quantity,
			];
		}

		$unit_amount   = max( 0, (int) $product['price'] );
		$member_rate   = '1' === self::setting( 'membership_enabled', '1' ) ? Memberships::discount_rate( $uid ) : 100;
		$rate          = min( 100, self::group_discount( $uid ), $member_rate );
		$rate          = max( 0, min( 100, $rate ) );
		$payable_unit  = (int) round( $unit_amount * $rate / 100 );
		$amount        = $unit_amount * $quantity;
		$payable       = $payable_unit * $quantity;
		$discount      = max( 0, $amount - $payable );
		$gateway       = mb_substr( sanitize_key( $gateway ), 0, 32 );
		$expires_at    = self::order_expiry();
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
					$row = self::order_data(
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
					$row['meta'] = self::encode_meta( $pack );
					$new_id      = self::insert_order_data( $row );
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

		$order = self::get( (int) $order_id );
		if ( ! $order ) {
			return new \WP_Error( 'order_failed', '订单创建失败，请稍后重试。' );
		}
		Entitlements::remember_order( $order );
		return $order;
	}

	/** Called inside the order transaction so any shortage rolls back both order and reservation. */
	private static function reserve_cards( int $order_id, int $product_id, int $quantity, string $expires_at ): void {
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

	/**
	 * Create a membership order. Requires a logged-in user.
	 *
	 * @return array|\WP_Error
	 */
	public static function create_membership_order( int $plan_id, array $buyer = [], string $gateway = '' ): array|\WP_Error {
		$resolved = self::resolve_buyer( $buyer );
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
					return self::insert_order_data(
						self::order_data(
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
							self::order_expiry()
						)
					);
				}
			);
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'order_failed', '订单创建失败，请稍后重试。' );
		}
		$order = self::get( (int) $order_id );
		if ( ! $order ) {
			return new \WP_Error( 'order_failed', '订单创建失败，请稍后重试。' );
		}
		return $order;
	}

	/**
	 * Create a content entitlement order (read/copy/download/block).
	 *
	 * @return array|\WP_Error
	 */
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
		$resolved = self::resolve_buyer( $buyer );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		$uid  = (int) $resolved['user_id'];
		$anon = self::anonymous_error( $uid );
		if ( $anon ) {
			return $anon;
		}
		$gateway = mb_substr( sanitize_key( $gateway ), 0, 32 );
		try {
			$order_id = Db::tx(
				function () use ( $type, $post_id, $item_key, $title, $unit_amount, $resolved, $gateway ) {
					return self::insert_order_data(
						self::order_data(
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
							self::order_expiry()
						)
					);
				}
			);
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'order_failed', '订单创建失败，请稍后重试。' );
		}
		$order = self::get( (int) $order_id );
		if ( ! $order ) {
			return new \WP_Error( 'order_failed', '订单创建失败，请稍后重试。' );
		}
		Entitlements::remember_order( $order );
		return $order;
	}

	/**
	 * Create a standard Commerce order for a SaaS landing page checkout card.
	 *
	 * @return array|\WP_Error
	 */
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
		$resolved = self::resolve_buyer( $buyer );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		$uid  = (int) $resolved['user_id'];
		$anon = self::anonymous_error( $uid );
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
					$row             = self::order_data(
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
						self::order_expiry()
					);
					$row['currency'] = $currency;
					$row['meta']     = self::encode_meta( $meta );
					$new_id = self::insert_order_data( $row );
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
		$order = self::get( (int) $order_id );
		if ( ! $order ) {
			return new \WP_Error( 'order_failed', '订单创建失败，请稍后重试。' );
		}
		Entitlements::remember_order( $order );
		return $order;
	}

	/** Lock the parent even on the first sale, when there is no order row to lock yet. */
	private static function check_landing_stock( int $landing_id, string $item_key, int $quantity, array $meta ): void {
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
		// Cancellation (including expiry) and refunds release the reservation. Pending
		// orders still awaiting automatic cancellation can receive a late payment.
		$orders = self::table();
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

	/**
	 * Mark an order as paid and fulfil it exactly once.
	 *
	 * Repeated calls for an already-paid order return the current order without
	 * issuing cards, points, commissions, memberships or entitlements again.
	 *
	 * @return array|\WP_Error
	 */
	public static function mark_paid( string $order_no, string $gateway, string $txn_id, int $paid_amount, array $meta = [] ): array|\WP_Error {
		global $wpdb;
		$order_no = trim( $order_no );
		if ( '' === $order_no ) {
			return new \WP_Error( 'order_not_found', '订单不存在。' );
		}
		$orders       = self::table();
		$gateway      = mb_substr( sanitize_key( $gateway ), 0, 32 );
		$txn_id       = mb_substr( sanitize_text_field( $txn_id ), 0, 191 );
		$transitioned = false;

		try {
			$order_id = Db::tx(
				function () use ( $wpdb, $orders, $order_no, $gateway, $txn_id, $paid_amount, $meta, &$transitioned ) {
					$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$orders} WHERE order_no = %s FOR UPDATE", $order_no ) );
					if ( ! $row ) {
						throw new OrdersRollback( new \WP_Error( 'order_not_found', '订单不存在。' ) );
					}
					$order = self::format( $row );
					if ( 'paid' === $order['status'] ) {
						return (int) $order['id'];
					}
					if ( 'pending' !== $order['status'] ) {
						throw new OrdersRollback( new \WP_Error( 'invalid_status', '订单状态不允许支付。' ) );
					}
					if ( $paid_amount !== (int) $order['payable_amount'] ) {
						throw new OrdersRollback( new \WP_Error( 'amount_mismatch', '支付金额与订单金额不一致。' ) );
					}
					$now        = Db::now();
					$order_meta = is_array( $order['meta'] ) ? $order['meta'] : [];
					if ( 'workspace_pack' === $order['item_type'] ) {
						unset( $meta['workspace_id'], $meta['pack_units'] );
					}
					$order_meta = array_merge( $order_meta, $meta );

					$paid_updated = $wpdb->update(
						$orders,
						[
							'status'      => 'paid',
							'paid_amount' => $paid_amount,
							'gateway'     => $gateway,
							'gateway_txn' => $txn_id,
							'paid_at'     => $now,
							'fulfillment' => 'pending',
							'meta'        => self::encode_meta( $order_meta ),
							'updated_at'  => $now,
						],
						[ 'id' => (int) $order['id'] ],
						[ '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' ],
						[ '%d' ]
					);
					if ( false === $paid_updated ) {
						throw new \RuntimeException( '订单支付状态更新失败。' );
					}
					$transitioned = true;
					// Keep the in-memory order in sync for fulfilment side effects.
					$order['status']      = 'paid';
					$order['paid_amount'] = $paid_amount;

					if ( 'workspace_pack' !== $order['item_type'] ) {
						self::fulfill_locked( $order, $order_meta );
					}

					self::award_points( $order );
					self::award_commission( $order );
					return (int) $order['id'];
				}
			);
		} catch ( OrdersRollback $e ) {
			return $e->error;
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'payment_failed', '订单支付入账失败，请稍后重试。' );
		}

		$fresh = self::get( (int) $order_id );
		if ( ! $fresh ) {
			return new \WP_Error( 'order_not_found', '订单不存在。' );
		}
		if ( ! $transitioned && 'workspace_pack' === $fresh['item_type'] && 'done' !== $fresh['fulfillment'] ) {
			// A previous callback may have stopped after payment committed but before the paid hook ran.
			self::deliver_pack( (int) $order_id, $fresh );
		}
		if ( $transitioned ) {
			do_action( 'lt_order_paid', (int) $order_id, $fresh );
			if ( 'workspace_pack' === $fresh['item_type'] ) {
				$fresh = self::get( (int) $order_id ) ?? $fresh;
			}
			if ( (int) $fresh['user_id'] > 0 && class_exists( '\Litheme\Core\Notifications' ) ) {
				$delivery = 'card' === $fresh['item_type'] ? ( Shop::product( (int) $fresh['item_id'] )['delivery_type'] ?? 'cards' ) : '';
				$tail = match ( (string) $fresh['item_type'] ) {
					'card'       => 'content' === $delivery ? '请前往用户中心「我的卡密」查看交付内容。' : '卡密已发放，请前往用户中心「我的卡密」查看。',
					'membership' => '会员权益已开通或续期，请前往用户中心「会员中心」查看有效期。',
					'workspace_pack' => 'done' === $fresh['fulfillment'] ? '本单权益已发放至个人工作空间。' : '本单权益尚未发放，请前往订单详情页查看。',
					'landing'    => '请前往订单详情页查看交付内容或联系创作者。',
					default      => '付费权益已生效，返回文章即可查看或下载。',
				};
				$lead = 'failed' === (string) ( $fresh['fulfillment'] ?? '' ) ? '款项已到账，但自动交付未完成，请联系管理员处理。' : $tail;
				\Litheme\Core\Notifications::send(
					(int) $fresh['user_id'],
					'订单支付成功',
					'订单 ' . $fresh['order_no'] . '（' . $fresh['title'] . '）已支付，实付 ' . Money::format( (int) $fresh['paid_amount'] ) . '。' . $lead
				);
			}
		}
		return self::get( (int) $order_id ) ?? $fresh;
	}

	/**
	 * Cancel a pending order and release its reserved cards. Repeating cancel is idempotent.
	 *
	 * @param int $id_or_no Order id.
	 * @param int $user_id  When > 0, the order must belong to this user.
	 * @return array|\WP_Error
	 */
	public static function cancel( int $id_or_no, int $user_id = 0 ): array|\WP_Error {
		global $wpdb;
		if ( $id_or_no <= 0 ) {
			return new \WP_Error( 'order_not_found', '订单不存在。' );
		}
		$orders = self::table();
		$cards  = Db::table( 'cards' );
		try {
			return Db::tx(
				function () use ( $wpdb, $orders, $cards, $id_or_no, $user_id ) {
					$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$orders} WHERE id = %d FOR UPDATE", $id_or_no ) );
					if ( ! $row ) {
						return new \WP_Error( 'order_not_found', '订单不存在。' );
					}
					$order = self::format( $row );
					if ( $user_id > 0 && (int) $order['user_id'] !== $user_id ) {
						return new \WP_Error( 'forbidden', '无权取消该订单。' );
					}
					if ( 'cancelled' === $order['status'] ) {
						return $order;
					}
					if ( 'pending' !== $order['status'] ) {
						return new \WP_Error( 'invalid_status', '仅待支付订单可以取消。' );
					}
					$now      = Db::now();
					$released = $wpdb->query(
						$wpdb->prepare(
							"UPDATE {$cards} SET status = 'available', order_id = 0, reserved_until = NULL
							WHERE order_id = %d AND status = 'reserved'",
							(int) $order['id']
						)
					);
					if ( false === $released ) {
						throw new \RuntimeException( '预留卡密释放失败。' );
					}
					$updated = $wpdb->update(
						$orders,
						[
							'status'     => 'cancelled',
							'updated_at' => $now,
						],
						[ 'id' => (int) $order['id'] ],
						[ '%s', '%s' ],
						[ '%d' ]
					);
					if ( false === $updated ) {
						throw new \RuntimeException( '订单状态更新失败。' );
					}
					$order['status']     = 'cancelled';
					$order['updated_at'] = $now;
					return $order;
				}
			);
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'cancel_failed', '取消订单失败，请稍后重试。' );
		}
	}

	/**
	 * Mark a paid order as refunded and emit `lt_order_refunded` exactly once.
	 *
	 * @return array|\WP_Error
	 */
	public static function mark_refunded( int $order_id, string $reason = '' ): array|\WP_Error {
		global $wpdb;
		if ( $order_id <= 0 ) {
			return new \WP_Error( 'order_not_found', '订单不存在。' );
		}
		$orders       = self::table();
		$transitioned = false;
		$clean_reason = mb_substr( trim( sanitize_text_field( $reason ) ), 0, 300 );
		try {
			$result = Db::tx(
				function () use ( $wpdb, $orders, $order_id, $clean_reason, &$transitioned ) {
					$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$orders} WHERE id = %d FOR UPDATE", $order_id ) );
					if ( ! $row ) {
						return new \WP_Error( 'order_not_found', '订单不存在。' );
					}
					$order = self::format( $row );
					if ( 'refunded' === $order['status'] ) {
						return $order;
					}
					if ( 'paid' !== $order['status'] ) {
						return new \WP_Error( 'invalid_status', '仅已支付订单可以标记退款。' );
					}
					$now  = Db::now();
					$meta = is_array( $order['meta'] ?? null ) ? $order['meta'] : [];
					if ( '' !== $clean_reason ) {
						$meta['refund_reason'] = $clean_reason;
					}
					$meta['refunded_at'] = $now;
					if ( 'workspace_pack' === $order['item_type'] && 'done' === $order['fulfillment'] ) {
						Workspaces::apply_pack( $order, true );
					}
					$updated = $wpdb->update(
						$orders,
						[
							'status'     => 'refunded',
							'meta'       => self::encode_meta( $meta ),
							'updated_at' => $now,
						],
						[ 'id' => (int) $order['id'] ],
						[ '%s', '%s', '%s' ],
						[ '%d' ]
					);
					if ( false === $updated ) {
						throw new \RuntimeException( '订单退款状态更新失败。' );
					}
					$transitioned        = true;
					$order['status']     = 'refunded';
					$order['meta']       = $meta;
					$order['updated_at'] = $now;
					return $order;
				}
			);
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'refund_failed', '订单退款更新失败，请稍后重试。' );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $transitioned ) {
			do_action( 'lt_order_refunded', (int) $result['id'], $result, $clean_reason );
		}
		return $result;
	}

	public static function get( int $id ): ?array {
		global $wpdb;
		if ( $id <= 0 ) {
			return null;
		}
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
		return $row ? self::format( $row ) : null;
	}

	public static function get_by_no( string $order_no ): ?array {
		global $wpdb;
		$order_no = trim( $order_no );
		if ( '' === $order_no ) {
			return null;
		}
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE order_no = %s", $order_no ) );
		return $row ? self::format( $row ) : null;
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
		return $row ? self::format( $row ) : null;
	}

	/**
	 * @return array<int,array>
	 */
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
		return array_map( [ self::class, 'format' ], $rows ?: [] );
	}

	public static function count_for_user( int $user_id ): int {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return 0;
		}
		$table = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d", $user_id ) );
	}

	/**
	 * Admin list with optional status and search (order_no / buyer_email / title).
	 *
	 * @return array<int,array>
	 */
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
		return array_map( [ self::class, 'format' ], $rows ?: [] );
	}

	/**
	 * @return array{all:int,pending:int,paid:int,cancelled:int,refunded:int}
	 */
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

	/**
	 * Sold cards allocated to an order.
	 *
	 * @return array<int,array{id:int,card_no:string,card_secret:string}>
	 */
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

	public static function checkout_url( array $order ): string {
		return add_query_arg(
			[
				'lt_checkout' => isset( $order['order_no'] ) ? (string) $order['order_no'] : '',
				'key'         => isset( $order['access_key'] ) ? (string) $order['access_key'] : '',
			],
			home_url( '/' )
		);
	}

	public static function success_url( array $order ): string {
		return add_query_arg(
			[
				'lt_order' => isset( $order['order_no'] ) ? (string) $order['order_no'] : '',
				'key'      => isset( $order['access_key'] ) ? (string) $order['access_key'] : '',
			],
			home_url( '/' )
		);
	}

	public static function status_label( string $status ): string {
		$labels = [
			'pending'   => '待支付',
			'paid'      => '已支付',
			'cancelled' => '已取消',
			'refunded'  => '已退款',
		];
		return $labels[ $status ] ?? '未知状态';
	}

	public static function fulfillment_label( string $fulfillment ): string {
		$labels = [
			'none'    => '未履约',
			'pending' => '待履约',
			'done'    => '已履约',
			'failed'  => '履约失败',
		];
		return $labels[ $fulfillment ] ?? '未知状态';
	}

	/**
	 * Merge new keys into an order's meta JSON (top-level merge).
	 */
	public static function refresh_meta( int $order_id, array $meta ): void {
		global $wpdb;
		if ( $order_id <= 0 ) {
			return;
		}
		$table = self::table();
		try {
			Db::tx(
				function () use ( $wpdb, $table, $order_id, $meta ) {
					$row = $wpdb->get_row( $wpdb->prepare( "SELECT meta FROM {$table} WHERE id = %d FOR UPDATE", $order_id ) );
					if ( ! $row ) {
						return;
					}
					$current = [];
					if ( is_string( $row->meta ) && '' !== $row->meta ) {
						$decoded = json_decode( $row->meta, true );
						if ( is_array( $decoded ) ) {
							$current = $decoded;
						}
					}
					$merged  = array_merge( $current, $meta );
					$updated = $wpdb->update(
						$table,
						[
							'meta'       => self::encode_meta( $merged ),
							'updated_at' => Db::now(),
						],
						[ 'id' => $order_id ],
						[ '%s', '%s' ],
						[ '%d' ]
					);
					if ( false === $updated ) {
						throw new \RuntimeException( '订单备注更新失败。' );
					}
				}
			);
		} catch ( \Throwable $e ) {
			// Meta refresh is best-effort and must not fail the caller.
		}
	}

	/** Handle lt_order_paid. Serialize repeated callbacks with each other and with refunds. */
	public static function deliver_pack( int $id, array $paid ): void {
		if ( 'workspace_pack' !== $paid['item_type'] ) {
			return;
		}
		global $wpdb;
		$orders = self::table();
		Db::tx(
			static function () use ( $wpdb, $orders, $id ) {
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$orders} WHERE id = %d FOR UPDATE", $id ) );
				if ( ! $row || 'workspace_pack' !== $row->item_type || 'paid' !== $row->status || 'done' === $row->fulfillment ) {
					return;
				}
				$order = self::format( $row );
				self::fulfill_locked( $order, $order['meta'] );
			}
		);
	}

	/** Caller holds the paid order row lock. Savepoint rollback retains the payment and records delivery errors. */
	private static function fulfill_locked( array $order, array $order_meta ): void {
		global $wpdb;
		$orders = self::table();
		$fulfillment   = 'failed';
		$fulfill_error = '';
		try {
			Db::tx(
				function () use ( $order ) {
					$result = self::fulfill( $order );
					if ( is_wp_error( $result ) ) {
						throw new OrdersRollback( $result );
					}
					return true;
				}
			);
			$fulfillment = 'done';
		} catch ( OrdersRollback $e ) {
			$fulfill_error = $e->error->get_error_message();
		} catch ( \Throwable $e ) {
			$fulfill_error = '' !== $e->getMessage() ? $e->getMessage() : '订单履约失败。';
		}
		if ( 'done' === $fulfillment ) {
			unset( $order_meta['fulfill_error'] );
		} else {
			$order_meta['fulfill_error'] = '' !== $fulfill_error ? $fulfill_error : '订单履约失败。';
		}
		$fulfill_updated = $wpdb->update(
			$orders,
			[
				'fulfillment' => $fulfillment,
				'meta'        => self::encode_meta( $order_meta ),
				'updated_at'  => Db::now(),
			],
			[ 'id' => (int) $order['id'] ],
			[ '%s', '%s', '%s' ],
			[ '%d' ]
		);
		if ( false === $fulfill_updated ) {
			throw new \RuntimeException( '订单履约状态更新失败。' );
		}
	}

	/**
	 * Fulfil a newly-paid order. Runs inside a savepoint; WP_Error rolls the savepoint back.
	 *
	 * @return true|\WP_Error
	 */
	private static function fulfill( array $order ): bool|\WP_Error {
		global $wpdb;
		$products = Db::table( 'products' );
		$cards    = Db::table( 'cards' );
		$type     = (string) $order['item_type'];

		if ( 'workspace_pack' === $type ) {
			Workspaces::apply_pack( $order );
			$sales = $wpdb->query( $wpdb->prepare(
				"UPDATE {$products} SET sales = sales + %d, updated_at = %s WHERE id = %d",
				$order['quantity'], Db::now(), $order['item_id']
			) );
			if ( false === $sales ) {
				throw new \RuntimeException( '权益包销量更新失败。' );
			}
			return true;
		}

		$landing_card_id = 'landing' === $type ? (int) ( $order['meta']['card_product_id'] ?? 0 ) : 0;
		if ( 'card' === $type || $landing_card_id > 0 ) {
			$product_id = $landing_card_id ?: (int) $order['item_id'];
			$product    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$products} WHERE id = %d", $product_id ) );
			$mode       = $product && ! $landing_card_id ? (string) $product->delivery_type : 'cards';
			if ( 'content' === $mode ) {
				if ( ! $product ) {
					return new \WP_Error( 'fulfill_failed', '商品不存在，无法交付内容。' );
				}
				$updated = $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$products} SET sales = sales + %d, updated_at = %s WHERE id = %d",
						(int) $order['quantity'],
						Db::now(),
						$product_id
					)
				);
				if ( false === $updated ) {
					throw new \RuntimeException( '商品销量更新失败。' );
				}
				return true;
			}

			$qty   = max( 1, (int) $order['quantity'] );
			$now   = Db::now();
			$order_id = (int) $order['id'];
			$reserved = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT id FROM {$cards} WHERE order_id = %d AND status = 'reserved' ORDER BY id ASC FOR UPDATE",
					$order_id
				)
			);
			$reserved = array_map( 'intval', $reserved ?: [] );
			$ids      = $reserved;
			if ( count( $ids ) < $qty ) {
				$need  = $qty - count( $ids );
				$extra = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT id FROM {$cards} WHERE product_id = %d AND status = 'available' ORDER BY id ASC LIMIT %d FOR UPDATE",
						$product_id,
						$need
					)
				);
				$ids   = array_merge( $ids, array_map( 'intval', $extra ?: [] ) );
			}
			if ( count( $ids ) < $qty ) {
				return new \WP_Error( 'fulfill_failed', '卡密库存不足，无法完成自动发卡，请联系管理员处理。' );
			}
			$ids          = array_slice( $ids, 0, $qty );
			$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$updated      = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$cards}
					SET status = 'sold', order_id = %d, sold_at = %s, reserved_until = NULL
					WHERE id IN ({$placeholders}) AND status IN ('reserved', 'available')",
					array_merge( [ $order_id, $now ], $ids )
				)
			);
			if ( (int) $updated !== $qty ) {
				throw new \RuntimeException( '卡密发放失败。' );
			}
			if ( count( $reserved ) > $qty ) {
				$surplus = array_slice( $reserved, $qty );
				$sp      = implode( ',', array_fill( 0, count( $surplus ), '%d' ) );
				$released = $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$cards} SET status = 'available', order_id = 0, reserved_until = NULL
						WHERE id IN ({$sp}) AND status = 'reserved'",
						$surplus
					)
				);
				if ( false === $released ) {
					throw new \RuntimeException( '预留卡密释放失败。' );
				}
			}
			if ( $product ) {
				$sales = $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$products} SET sales = sales + %d, updated_at = %s WHERE id = %d",
						$qty,
						Db::now(),
						$product_id
					)
				);
				if ( false === $sales ) {
					throw new \RuntimeException( '商品销量更新失败。' );
				}
			}
			return true;
		}

		if ( 'membership' === $type ) {
			if ( (int) $order['user_id'] <= 0 ) {
				return new \WP_Error( 'fulfill_failed', '会员订单缺少有效用户。' );
			}
			$activated = Memberships::activate( (int) $order['user_id'], (int) $order['item_id'], (int) $order['id'] );
			if ( is_wp_error( $activated ) ) {
				return $activated;
			}
			return true;
		}

		if ( 'landing' === $type ) {
			return true;
		}

		if ( in_array( $type, self::ENTITLEMENT_TYPES, true ) ) {
			$uid       = (int) $order['user_id'];
			$guest_key = $uid > 0 ? '' : (string) $order['access_key'];
			$granted   = Entitlements::grant( $uid, $guest_key, $type, (string) $order['item_key'], (int) $order['id'] );
			if ( ! $granted ) {
				return new \WP_Error( 'fulfill_failed', '权益发放失败。' );
			}
			return true;
		}

		return new \WP_Error( 'fulfill_failed', '未知的订单类型，无法履约。' );
	}

	/**
	 * Award order reward points once (idempotency key order_points_{order_id}).
	 */
	private static function award_points( array $order ): void {
		$uid = (int) $order['user_id'];
		if ( $uid <= 0 || ! Points::enabled() ) {
			return;
		}
		$rate = (float) self::setting( 'points_earn_rate', '1' );
		if ( $rate <= 0 ) {
			return;
		}
		$points = (int) floor( (int) $order['paid_amount'] * $rate / 100 );
		if ( $points <= 0 ) {
			return;
		}
		try {
			Points::credit(
				$uid,
				$points,
				'order_reward',
				'order',
				(int) $order['id'],
				'订单 ' . $order['order_no'] . ' 消费奖励',
				'order_points_' . (int) $order['id']
			);
		} catch ( \Throwable $e ) {
			// Reward points must not fail payment fulfilment.
		}
	}

	/**
	 * Record the affiliate commission and credit the inviter's wallet once per order.
	 */
	private static function award_commission( array $order ): void {
		global $wpdb;
		$uid = (int) $order['user_id'];
		if ( $uid <= 0 || ! Referrals::enabled() ) {
			return;
		}
		$inviter = (int) Referrals::referred_by( $uid );
		if ( $inviter <= 0 || $inviter === $uid || ! get_userdata( $inviter ) ) {
			return;
		}
		$rate = Referrals::commission_rate( $order['item_type'] );
		if ( $rate <= 0 ) {
			return;
		}
		$payable    = (int) $order['paid_amount'];
		$commission = intdiv( $payable * $rate, 100 );
		if ( $commission <= 0 ) {
			return;
		}
		$order_id  = (int) $order['id'];
		$now       = Db::now();
		$referrals = Db::table( 'referrals' );
		try {
			Db::tx(
				function () use ( $wpdb, $referrals, $inviter, $uid, $order, $order_id, $payable, $rate, $commission, $now ) {
					$credited = Wallet::credit(
						$inviter,
						$commission,
						'commission',
						'order',
						$order_id,
						'订单 ' . $order['order_no'] . ' 推广佣金',
						'ref_commission_' . $order_id
					);
					if ( is_wp_error( $credited ) ) {
						throw new OrdersRollback( $credited );
					}
					$exists = $wpdb->get_var(
						$wpdb->prepare(
							"SELECT id FROM {$referrals} WHERE order_id = %d AND inviter_id = %d AND invitee_id = %d LIMIT 1",
							$order_id,
							$inviter,
							$uid
						)
					);
					if ( $exists ) {
						return;
					}
					$inserted = $wpdb->insert(
						$referrals,
						[
							'inviter_id'   => $inviter,
							'invitee_id'   => $uid,
							'order_id'     => $order_id,
							'order_amount' => $payable,
							'rate'         => $rate,
							'commission'   => $commission,
							'status'       => 'available',
							'note'         => '',
							'created_at'   => $now,
						],
						[ '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s' ]
					);
					if ( false === $inserted ) {
						throw new \RuntimeException( '推广佣金记录写入失败。' );
					}
				}
			);
		} catch ( \Throwable $e ) {
			// Commission failure must not fail payment fulfilment.
		}
	}

	/**
	 * Resolve buyer identity. A supplied non-zero user_id must be the current logged-in user.
	 *
	 * @return array{user_id:int,name:string,email:string,phone:string}|\WP_Error
	 */
	private static function resolve_buyer( array $buyer ): array|\WP_Error {
		$current   = get_current_user_id();
		$requested = isset( $buyer['user_id'] ) ? (int) $buyer['user_id'] : 0;
		if ( $requested > 0 ) {
			if ( $current <= 0 || $requested !== $current ) {
				return new \WP_Error( 'invalid_user', '用户信息无效。' );
			}
			$uid = $current;
		} else {
			$uid = $current > 0 ? $current : 0;
		}
		$name  = isset( $buyer['name'] ) && is_scalar( $buyer['name'] ) ? sanitize_text_field( (string) $buyer['name'] ) : '';
		$email = isset( $buyer['email'] ) && is_scalar( $buyer['email'] ) ? sanitize_email( trim( (string) $buyer['email'] ) ) : '';
		$phone = isset( $buyer['phone'] ) && is_scalar( $buyer['phone'] ) ? sanitize_text_field( (string) $buyer['phone'] ) : '';
		if ( $uid > 0 ) {
			$user = get_userdata( $uid );
			if ( $user ) {
				if ( '' === $name ) {
					$name = (string) $user->display_name;
				}
				if ( '' === $email ) {
					$email = (string) $user->user_email;
				}
				if ( '' === $phone ) {
					$phone = (string) get_user_meta( $uid, 'lt_phone', true );
				}
			}
		}
		return [
			'user_id' => $uid,
			'name'    => mb_substr( $name, 0, 100 ),
			'email'   => mb_substr( $email, 0, 190 ),
			'phone'   => mb_substr( $phone, 0, 32 ),
		];
	}

	private static function anonymous_error( int $uid ): ?\WP_Error {
		if ( $uid <= 0 && '1' !== self::setting( 'commerce_anonymous', '1' ) ) {
			return new \WP_Error( 'login_required', '当前仅支持登录用户购买，请先登录。' );
		}
		return null;
	}

	private static function group_discount( int $user_id ): int {
		if ( class_exists( '\Litheme\Commerce\Groups' ) && is_callable( [ '\Litheme\Commerce\Groups', 'discount_rate' ] ) ) {
			return max( 1, min( 100, (int) \Litheme\Commerce\Groups::discount_rate( $user_id ) ) );
		}
		return 100;
	}

	private static function order_expiry(): string {
		$minutes = max( 1, (int) self::setting( 'commerce_order_expire', '30' ) );
		return gmdate( 'Y-m-d H:i:s', time() + $minutes * 60 );
	}

	/**
	 * Build the pending-order insert row.
	 */
	private static function order_data( string $item_type, int $item_id, string $item_key, string $title, int $quantity, int $unit_amount, int $amount, int $discount_amount, int $payable_amount, array $buyer, string $gateway, string $expires_at ): array {
		$now = Db::now();
		return [
			'order_no'        => self::generate_order_no(),
			'user_id'         => (int) $buyer['user_id'],
			'access_key'      => Db::random( 24 ),
			'buyer_name'      => (string) $buyer['name'],
			'buyer_email'     => (string) $buyer['email'],
			'buyer_phone'     => (string) $buyer['phone'],
			'item_type'       => $item_type,
			'item_id'         => $item_id,
			'item_key'        => $item_key,
			'title'           => mb_substr( $title, 0, 190 ),
			'quantity'        => $quantity,
			'unit_amount'     => $unit_amount,
			'amount'          => $amount,
			'discount_amount' => $discount_amount,
			'payable_amount'  => $payable_amount,
			'paid_amount'     => 0,
			'currency'        => 'CNY',
			'status'          => 'pending',
			'fulfillment'     => 'pending',
			'gateway'         => $gateway,
			'gateway_txn'     => '',
			'meta'            => self::encode_meta( [] ),
			'ip'              => self::client_ip(),
			'created_at'      => $now,
			'expires_at'      => $expires_at,
			'updated_at'      => $now,
		];
	}

	private static function insert_order_data( array $data ): int {
		global $wpdb;
		$formats = [];
		foreach ( array_keys( $data ) as $key ) {
			$formats[] = self::ORDER_FORMATS[ $key ] ?? '%s';
		}
		$inserted = $wpdb->insert( self::table(), $data, $formats );
		if ( false === $inserted ) {
			throw new \RuntimeException( '订单写入失败。' );
		}
		return (int) $wpdb->insert_id;
	}

	private static function generate_order_no(): string {
		global $wpdb;
		$table    = self::table();
		$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		$max      = strlen( $alphabet ) - 1;
		for ( $attempt = 0; $attempt < 10; $attempt++ ) {
			$suffix = '';
			for ( $i = 0; $i < 6; $i++ ) {
				$suffix .= $alphabet[ random_int( 0, $max ) ];
			}
			$order_no = 'LT' . gmdate( 'ymdHis' ) . $suffix;
			$exists   = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE order_no = %s", $order_no ) );
			if ( ! $exists ) {
				return $order_no;
			}
		}
		return 'LT' . gmdate( 'ymdHis' ) . strtoupper( substr( bin2hex( random_bytes( 4 ) ), 0, 6 ) );
	}

	private static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? trim( $_SERVER['REMOTE_ADDR'] ) : '';
		if ( '' === $ip || false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		return mb_substr( $ip, 0, 64 );
	}

	private static function encode_meta( array $meta ): string {
		$json = wp_json_encode( $meta, JSON_INVALID_UTF8_SUBSTITUTE );
		return is_string( $json ) ? $json : '{}';
	}

	/**
	 * Convert a database row into the public order array.
	 */
	private static function format( $row ): array {
		$order = is_object( $row ) ? get_object_vars( $row ) : (array) $row;
		foreach ( [ 'id', 'user_id', 'item_id', 'quantity', 'unit_amount', 'amount', 'discount_amount', 'payable_amount', 'paid_amount' ] as $key ) {
			$order[ $key ] = (int) ( $order[ $key ] ?? 0 );
		}
		$meta = [];
		if ( isset( $order['meta'] ) && is_string( $order['meta'] ) && '' !== $order['meta'] ) {
			$decoded = json_decode( $order['meta'], true );
			if ( is_array( $decoded ) ) {
				$meta = $decoded;
			}
		} elseif ( isset( $order['meta'] ) && is_array( $order['meta'] ) ) {
			$meta = $order['meta'];
		}
		$order['meta'] = $meta;
		foreach ( [ 'order_no', 'access_key', 'buyer_name', 'buyer_email', 'buyer_phone', 'item_type', 'item_key', 'title', 'currency', 'status', 'fulfillment', 'gateway', 'gateway_txn', 'ip', 'created_at', 'updated_at' ] as $key ) {
			$order[ $key ] = (string) ( $order[ $key ] ?? '' );
		}
		if ( ! array_key_exists( 'paid_at', $order ) ) {
			$order['paid_at'] = null;
		}
		if ( ! array_key_exists( 'expires_at', $order ) ) {
			$order['expires_at'] = null;
		}
		return $order;
	}

	private static function table(): string {
		return Db::table( 'orders' );
	}

	private static function setting( string $key, string $default = '' ): string {
		$value = \Litheme\Core\Settings::get( $key, $default );
		return is_scalar( $value ) ? (string) $value : $default;
	}
}
