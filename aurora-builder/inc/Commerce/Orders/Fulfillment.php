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

/** 订单支付后履约、取消、退款与奖励发放。 */
final class Fulfillment {
	public static function mark_paid( string $order_no, string $gateway, string $txn_id, int $paid_amount, array $meta = [] ): array|\WP_Error {
		global $wpdb;
		$order_no = trim( $order_no );
		if ( '' === $order_no ) {
			return new \WP_Error( 'order_not_found', '订单不存在。' );
		}
		$orders       = Support::table();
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
					$order = Support::format( $row );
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
							'meta'        => Support::encode_meta( $order_meta ),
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
					// 同步更新内存中的订单，供履约相关的副作用使用。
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

		$fresh = OrderService::get( (int) $order_id );
		if ( ! $fresh ) {
			return new \WP_Error( 'order_not_found', '订单不存在。' );
		}
		if ( ! $transitioned && 'workspace_pack' === $fresh['item_type'] && 'done' !== $fresh['fulfillment'] ) {
			// 先前的回调可能在支付已提交、但已支付钩子尚未运行时就中断了。
			self::deliver_pack( (int) $order_id, $fresh );
		}
		if ( $transitioned ) {
			do_action( 'lt_order_paid', (int) $order_id, $fresh );
			if ( 'workspace_pack' === $fresh['item_type'] ) {
				$fresh = OrderService::get( (int) $order_id ) ?? $fresh;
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
		return OrderService::get( (int) $order_id ) ?? $fresh;
	}

	public static function cancel( int $id_or_no, int $user_id = 0 ): array|\WP_Error {
		global $wpdb;
		if ( $id_or_no <= 0 ) {
			return new \WP_Error( 'order_not_found', '订单不存在。' );
		}
		$orders = Support::table();
		$cards  = Db::table( 'cards' );
		try {
			return Db::tx(
				function () use ( $wpdb, $orders, $cards, $id_or_no, $user_id ) {
					$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$orders} WHERE id = %d FOR UPDATE", $id_or_no ) );
					if ( ! $row ) {
						return new \WP_Error( 'order_not_found', '订单不存在。' );
					}
					$order = Support::format( $row );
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

	public static function mark_refunded( int $order_id, string $reason = '' ): array|\WP_Error {
		global $wpdb;
		if ( $order_id <= 0 ) {
			return new \WP_Error( 'order_not_found', '订单不存在。' );
		}
		$orders       = Support::table();
		$transitioned = false;
		$clean_reason = mb_substr( trim( sanitize_text_field( $reason ) ), 0, 300 );
		try {
			$result = Db::tx(
				function () use ( $wpdb, $orders, $order_id, $clean_reason, &$transitioned ) {
					$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$orders} WHERE id = %d FOR UPDATE", $order_id ) );
					if ( ! $row ) {
						return new \WP_Error( 'order_not_found', '订单不存在。' );
					}
					$order = Support::format( $row );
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
							'meta'       => Support::encode_meta( $meta ),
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

	public static function refresh_meta( int $order_id, array $meta ): void {
		global $wpdb;
		if ( $order_id <= 0 ) {
			return;
		}
		$table = Support::table();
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
							'meta'       => Support::encode_meta( $merged ),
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
			// meta 刷新是尽力而为的操作，不得让调用方失败。
		}
	}

	public static function deliver_pack( int $id, array $paid ): void {
		if ( 'workspace_pack' !== $paid['item_type'] ) {
			return;
		}
		global $wpdb;
		$orders = Support::table();
		Db::tx(
			static function () use ( $wpdb, $orders, $id ) {
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$orders} WHERE id = %d FOR UPDATE", $id ) );
				if ( ! $row || 'workspace_pack' !== $row->item_type || 'paid' !== $row->status || 'done' === $row->fulfillment ) {
					return;
				}
				$order = Support::format( $row );
				self::fulfill_locked( $order, $order['meta'] );
			}
		);
	}

	public static function fulfill_locked( array $order, array $order_meta ): void {
		global $wpdb;
		$orders = Support::table();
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
				'meta'        => Support::encode_meta( $order_meta ),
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

	public static function fulfill( array $order ): bool|\WP_Error {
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

	public static function award_points( array $order ): void {
		$uid = (int) $order['user_id'];
		if ( $uid <= 0 || ! Points::enabled() ) {
			return;
		}
		$rate = (float) Support::setting( 'points_earn_rate', '1' );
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
			// 奖励积分处理失败不得导致支付履约失败。
		}
	}

	public static function award_commission( array $order ): void {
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
			// 佣金处理失败不得导致支付履约失败。
		}
	}
}
