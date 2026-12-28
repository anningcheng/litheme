<?php
namespace Litheme\Commerce\Admin\Actions;

use Litheme\Commerce\Admin\Actions\CatalogActions;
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

/** 用户分组与示例数据写操作。 */
final class GrowthActions {
	public static function action_save_group( array $input ): array|\WP_Error {
		if ( ! class_exists( Groups::class ) ) {
			return Support::missing_service( '用户分组服务' );
		}
		$id = absint( $input['group_id'] ?? 0 );
		$existing = $id > 0 ? Support::get_group( $id ) : null;
		if ( $id > 0 && ! $existing ) {
			return new \WP_Error( 'group_not_found', '用户分组不存在或已被删除。' );
		}
		$name = Support::in_text( $input, 'name' );
		if ( '' === $name || Support::too_long( $name, 80 ) ) {
			return new \WP_Error( 'invalid_name', '请填写分组名称（最多 80 个字符）。' );
		}
		$slug_raw = Support::in_text( $input, 'slug' );
		if ( '' === $slug_raw && $existing ) {
			$slug = (string) $existing['slug'];
		} else {
			$slug = $slug_raw;
		}
		if ( '' !== $slug && Support::too_long( $slug, 80 ) ) {
			return new \WP_Error( 'invalid_slug', '分组别名最多 80 个字符。' );
		}
		$description = sanitize_textarea_field( Support::in_str( $input, 'description' ) );
		if ( Support::too_long( $description, 2000 ) ) {
			return new \WP_Error( 'invalid_description', '分组说明最多 2000 个字符。' );
		}
		$color_raw = Support::in_str( $input, 'badge_color' );
		$color     = '' === $color_raw ? '#2563eb' : sanitize_hex_color( $color_raw );
		if ( ! $color ) {
			return new \WP_Error( 'invalid_color', '徽标颜色需为有效的十六进制颜色（如 #2563eb）。' );
		}
		$discount_raw = Support::in_str( $input, 'discount_rate' );
		$discount     = Support::parse_int( '' === $discount_raw ? '100' : $discount_raw, 1, 100 );
		if ( null === $discount ) {
			return new \WP_Error( 'invalid_discount', '分组折扣需为 1–100 的整数（100 表示无折扣）。' );
		}
		$default_raw = $input['is_default'] ?? '0';
		$is_default  = in_array( strtolower( is_scalar( $default_raw ) ? (string) $default_raw : '0' ), array( '1', 'on', 'true' ), true ) ? 1 : 0;
		$sort_order  = Support::parse_int( Support::in_str( $input, 'sort_order' ), -100000, 100000, 0 );
		if ( null === $sort_order ) {
			return new \WP_Error( 'invalid_sort_order', '排序值需为 -100000 到 100000 的整数。' );
		}

		$data = array(
			'name'          => $name,
			'title'         => $name,
			'slug'          => $slug,
			'description'   => $description,
			'badge_color'   => $color,
			'discount_rate' => $discount,
			'is_default'    => $is_default,
			'sort_order'    => $sort_order,
		);
		if ( $id > 0 ) {
			$data['id'] = $id;
		}
		$saved = Groups::save( $data );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$saved_id = (int) $saved;
		if ( $saved_id < 1 ) {
			return new \WP_Error( 'group_save_failed', '保存用户分组失败，请稍后重试。' );
		}
		return array(
			'page'   => 'lt-commerce-groups',
			'args'   => array( 'view' => 'edit', 'group_id' => $saved_id ),
			'notice' => 'group_saved',
		);
	}

	public static function action_delete_group( array $input ): array|\WP_Error {
		if ( ! class_exists( Groups::class ) ) {
			return Support::missing_service( '用户分组服务' );
		}
		$id = absint( $input['group_id'] ?? 0 );
		if ( $id < 1 || ! Support::get_group( $id ) ) {
			return new \WP_Error( 'group_not_found', '用户分组不存在或已被删除。' );
		}
		$deleted = Groups::delete( $id );
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
		if ( ! $deleted ) {
			return new \WP_Error( 'group_delete_failed', '该用户组为默认组或删除失败，请先将其他分组设为默认组后再试。' );
		}
		return array(
			'page'   => 'lt-commerce-groups',
			'args'   => Support::copy_filters( $input, array( 'q', 'default_group', 'paged' ) ),
			'notice' => 'group_deleted',
		);
	}

	public static function action_seed_demo(): array|\WP_Error {
		global $wpdb;
		foreach ( array( Groups::class, Memberships::class, Shop::class, Wallet::class ) as $service ) {
			if ( ! class_exists( $service ) ) {
				return Support::missing_service( '商城核心服务' );
			}
		}
		$groups_t   = Db::table( 'groups' );
		$plans_t    = Db::table( 'plans' );
		$products_t = Db::table( 'products' );
		$cards_t    = Db::table( 'cards' );
		$vouchers_t = Db::table( 'vouchers' );

		try {
			$added = Db::tx(
				static function () use ( $wpdb, $groups_t, $plans_t, $products_t, $cards_t, $vouchers_t ) {
					$added = array(
						'groups'   => 0,
						'plans'    => 0,
						'products' => 0,
						'cards'    => 0,
						'vouchers' => 0,
					);
					$groups_empty   = 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$groups_t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部表名。
					$plans_empty    = 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$plans_t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部表名。
					$products_empty = 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$products_t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部表名。
					$cards_empty    = 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$cards_t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部表名。
					$vouchers_empty = 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$vouchers_t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部表名。

					if ( $groups_empty ) {
						$normal = Groups::save(
							array(
								'name'          => '普通会员',
								'title'         => '普通会员',
								'slug'          => 'member',
								'description'   => '新用户默认加入的用户组，可参与基础会员权益。',
								'badge_color'   => '#64748b',
								'discount_rate' => 100,
								'is_default'    => 1,
								'sort_order'    => 0,
							)
						);
						if ( is_wp_error( $normal ) ) {
							throw new \RuntimeException( $normal->get_error_message() );
						}
						$vip = Groups::save(
							array(
								'name'          => 'VIP会员',
								'title'         => 'VIP会员',
								'slug'          => 'vip',
								'description'   => '付费会员与高价值用户组，享受更优折扣与权益。',
								'badge_color'   => '#7c3aed',
								'discount_rate' => 90,
								'is_default'    => 0,
								'sort_order'    => 1,
							)
						);
						if ( is_wp_error( $vip ) ) {
							throw new \RuntimeException( $vip->get_error_message() );
						}
						$added['groups'] = 2;
					}

					if ( $plans_empty ) {
						$vip_id = 0;
						foreach ( Support::all_groups() as $group ) {
							if ( 'vip' === $group['slug'] || 'VIP会员' === $group['name'] ) {
								$vip_id = (int) $group['id'];
								break;
							}
						}
						$demo_plans = array(
							array(
								'title'          => '月度会员',
								'subtitle'       => '灵活体验，按月畅享会员权益',
								'description'    => '适合短期体验，开通后立即生效。',
								'price'          => 2900,
								'original_price' => 3900,
								'duration_days'  => 30,
								'group_id'       => $vip_id,
								'badge'          => '月卡',
								'features'       => array( '享受 VIP 会员组专属折扣', '会员专属身份标识', '优先客服支持' ),
								'discount_rate'  => 95,
								'status'         => 'active',
								'sort_order'     => 1,
							),
							array(
								'title'          => '年度会员',
								'subtitle'       => '全年畅享，性价比之选',
								'description'    => '一次开通全年有效，续费自动顺延有效期。',
								'price'          => 29900,
								'original_price' => 39900,
								'duration_days'  => 365,
								'group_id'       => $vip_id,
								'badge'          => '超值推荐',
								'features'       => array( '全年 VIP 会员组专属折扣', '会员专属身份标识', '优先客服支持', '续费自动延长有效期' ),
								'discount_rate'  => 90,
								'status'         => 'active',
								'sort_order'     => 2,
							),
						);
						foreach ( $demo_plans as $plan ) {
							$saved = Memberships::save_plan( $plan );
							if ( is_wp_error( $saved ) ) {
								throw new \RuntimeException( $saved->get_error_message() );
							}
							++$added['plans'];
						}
					}

					$demo_product_id = 0;
					if ( $products_empty ) {
						$saved = Shop::save_product(
							array(
								'title'            => 'Litheme 专业版授权',
								'subtitle'         => '正版授权 · 即买即发',
								'description'      => "适用于个人站点的 Litheme 专业版授权。\n示例商品：购买后系统自动发放卡密，可在订单详情中查看。",
								'cover'            => '',
								'price'            => 9900,
								'original_price'   => 12900,
								'delivery_type'    => 'cards',
								'delivery_content' => '',
								'stock_limit'      => -1,
								'max_per_order'    => 5,
								'status'           => 'active',
								'sort_order'       => 1,
							)
						);
						if ( is_wp_error( $saved ) ) {
							throw new \RuntimeException( $saved->get_error_message() );
						}
						$demo_product_id = (int) $saved;
						if ( $demo_product_id < 1 ) {
							throw new \RuntimeException( '示例商品保存失败。' );
						}
						++$added['products'];
					}

					if ( $cards_empty && $demo_product_id > 0 ) {
						$lines = array();
						for ( $i = 1; $i <= 10; $i++ ) {
							$lines[] = sprintf( 'LT-DEMO-%04d----DEMO-KEY-%04d-8F3A', $i, $i );
						}
						$imported = Shop::import_cards( $demo_product_id, implode( "\n", $lines ), 'DEMO-' . gmdate( 'Ymd' ) );
						if ( is_wp_error( $imported ) ) {
							throw new \RuntimeException( $imported->get_error_message() );
						}
						if ( ! is_array( $imported ) || ! empty( $imported['errors'] ) ) {
							$detail = is_array( $imported ) && ! empty( $imported['errors'] ) && is_array( $imported['errors'] ) ? (string) reset( $imported['errors'] ) : '返回数据异常';
							throw new \RuntimeException( '示例卡密导入失败：' . $detail );
						}
						$added['cards'] = (int) ( $imported['added'] ?? 0 );
					}

					if ( $vouchers_empty ) {
						$batch = CatalogActions::insert_voucher_batch(
							2000,
							5,
							'DEMO',
							'新用户体验券',
							gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS )
						);
						if ( is_wp_error( $batch ) ) {
							throw new \RuntimeException( $batch->get_error_message() );
						}
						$added['vouchers'] = count( $batch['codes'] ?? array() );
					}
					return $added;
				}
			);
		} catch ( \RuntimeException $e ) {
			return new \WP_Error( 'seed_demo_failed', '示例数据补齐失败，未写入任何更改：' . $e->getMessage() );
		} catch ( \Throwable $e ) {
			error_log( 'Litheme commerce admin seed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return new \WP_Error( 'seed_demo_failed', '示例数据补齐失败，未写入任何更改，请稍后重试。' );
		}

		$added = is_array( $added ) ? $added : array();
		$total = array_sum( array_map( 'intval', $added ) );
		if ( 0 === $total ) {
			return array(
				'page'  => self::MENU,
				'args'  => array(),
				'flash' => array( 'type' => 'info', 'message' => '所有示例数据表均已有内容，没有需要补齐的数据，未做任何更改。' ),
			);
		}
		$parts = array();
		if ( ! empty( $added['groups'] ) ) {
			$parts[] = '用户组 ' . (int) $added['groups'] . ' 个';
		}
		if ( ! empty( $added['plans'] ) ) {
			$parts[] = '会员方案 ' . (int) $added['plans'] . ' 个';
		}
		if ( ! empty( $added['products'] ) ) {
			$parts[] = '商品 ' . (int) $added['products'] . ' 个';
		}
		if ( ! empty( $added['cards'] ) ) {
			$parts[] = '示例卡密 ' . (int) $added['cards'] . ' 张';
		}
		if ( ! empty( $added['vouchers'] ) ) {
			$parts[] = '代金券 ' . (int) $added['vouchers'] . ' 张';
		}
		return array(
			'page'  => self::MENU,
			'args'  => array(),
			'flash' => array(
				'type'    => 'success',
				'message' => '示例数据已补齐：' . implode( '、', $parts ) . '。已有数据的表未被修改。',
			),
		);
	}
}
