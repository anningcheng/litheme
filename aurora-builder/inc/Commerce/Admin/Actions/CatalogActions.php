<?php
namespace Litheme\Commerce\Admin\Actions;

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

/** 商品、卡密、会员方案与代金券写操作。 */
final class CatalogActions {
	public static function action_save_product( array $input ): array|\WP_Error {
		if ( ! class_exists( Shop::class ) ) {
			return Support::missing_service( '商品服务' );
		}
		$id = absint( $input['product_id'] ?? 0 );
		if ( $id > 0 && ! Shop::product( $id ) ) {
			return new \WP_Error( 'product_not_found', '商品不存在或已被删除。' );
		}

		$title = Support::in_text( $input, 'title' );
		if ( '' === $title || Support::too_long( $title, 190 ) ) {
			return new \WP_Error( 'invalid_title', '请填写商品名称（最多 190 个字符）。' );
		}
		$subtitle = Support::in_text( $input, 'subtitle' );
		if ( Support::too_long( $subtitle, 190 ) ) {
			return new \WP_Error( 'invalid_subtitle', '商品副标题最多 190 个字符。' );
		}
		$description = wp_kses_post( Support::in_str( $input, 'description' ) );
		if ( Support::too_long( $description, 50000 ) ) {
			return new \WP_Error( 'invalid_description', '商品描述内容过长，请精简后重试。' );
		}

		$cover_raw = Support::in_str( $input, 'cover' );
		$cover     = '';
		if ( '' !== $cover_raw ) {
			$cover = esc_url_raw( $cover_raw, array( 'http', 'https' ) );
			if ( '' === $cover || strlen( $cover ) > 500 ) {
				return new \WP_Error( 'invalid_cover', '封面地址需为有效的 http(s) URL，且不超过 500 个字符。' );
			}
		}

		$price = Money::parse( Support::in_str( $input, 'price' ) );
		if ( null === $price ) {
			return new \WP_Error( 'invalid_price', '商品售价格式不正确，请输入非负金额（最多两位小数）。' );
		}
		$original_raw = Support::in_str( $input, 'original_price' );
		$original     = '' === $original_raw ? 0 : Money::parse( $original_raw );
		if ( null === $original ) {
			return new \WP_Error( 'invalid_original_price', '商品原价格式不正确，请输入非负金额（最多两位小数）。' );
		}

		$delivery_type = Support::in_str( $input, 'delivery_type' );
		if ( ! in_array( $delivery_type, Shop::DELIVERY_TYPES, true ) ) {
			return new \WP_Error( 'invalid_delivery_type', '请选择有效的交付方式。' );
		}
		$delivery_content = isset( Shop::PACK_TYPES[ $delivery_type ] )
			? Support::in_str( $input, $delivery_type )
			: sanitize_textarea_field( Support::in_str( $input, 'delivery_content' ) );
		if ( Support::too_long( $delivery_content, 50000 ) ) {
			return new \WP_Error( 'invalid_delivery_content', '交付内容过长，请精简后重试。' );
		}
		if ( 'content' === $delivery_type && '' === trim( $delivery_content ) ) {
			return new \WP_Error( 'missing_delivery_content', '内容交付模式需要填写交付内容。' );
		}

		$stock_limit = Support::parse_int( Support::in_str( $input, 'stock_limit' ), -1, 1000000000, -1 );
		if ( null === $stock_limit ) {
			return new \WP_Error( 'invalid_stock_limit', '库存上限需为不小于 -1 的整数（-1 表示不限）。' );
		}
		$max_per_order = Support::parse_int( Support::in_str( $input, 'max_per_order' ), 1, 1000, 10 );
		if ( null === $max_per_order ) {
			return new \WP_Error( 'invalid_max_per_order', '每单限购数量需为 1–1000 的整数。' );
		}
		$status = Support::in_str( $input, 'status' );
		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			return new \WP_Error( 'invalid_status', '请选择有效的商品状态。' );
		}
		$sort_order = Support::parse_int( Support::in_str( $input, 'sort_order' ), -100000, 100000, 0 );
		if ( null === $sort_order ) {
			return new \WP_Error( 'invalid_sort_order', '排序值需为 -100000 到 100000 的整数。' );
		}

		$data = array(
			'title'            => $title,
			'subtitle'         => $subtitle,
			'description'      => $description,
			'cover'            => $cover,
			'price'            => $price,
			'original_price'   => $original,
			'delivery_type'    => $delivery_type,
			'delivery_content' => $delivery_content,
			'stock_limit'      => $stock_limit,
			'max_per_order'    => $max_per_order,
			'status'           => $status,
			'sort_order'       => $sort_order,
		);
		if ( $id > 0 ) {
			$data['id'] = $id;
		}
		$saved = Shop::save_product( $data );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$saved_id = (int) $saved;
		if ( $saved_id < 1 ) {
			return new \WP_Error( 'product_save_failed', '保存商品失败，请稍后重试。' );
		}
		return array(
			'page'   => 'lt-commerce-products',
			'args'   => array( 'view' => 'edit', 'product_id' => $saved_id ),
			'notice' => 'product_saved',
		);
	}

	public static function action_delete_product( array $input ): array|\WP_Error {
		if ( ! class_exists( Shop::class ) ) {
			return Support::missing_service( '商品服务' );
		}
		$id = absint( $input['product_id'] ?? 0 );
		if ( $id < 1 || ! Shop::product( $id ) ) {
			return new \WP_Error( 'product_not_found', '商品不存在或已被删除。' );
		}
		$deleted = Shop::delete_product( $id );
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
		if ( ! $deleted ) {
			return new \WP_Error( 'product_delete_failed', '删除商品失败，请稍后重试。' );
		}
		return array(
			'page'   => 'lt-commerce-products',
			'args'   => Support::copy_filters( $input, array( 'status', 'type', 'q', 'paged' ) ),
			'notice' => 'product_deleted',
		);
	}

	public static function action_import_cards( array $input ): array|\WP_Error {
		if ( ! class_exists( Shop::class ) ) {
			return Support::missing_service( '商品服务' );
		}
		$id = absint( $input['product_id'] ?? 0 );
		$product = $id > 0 ? Shop::product( $id ) : null;
		if ( ! $product ) {
			return new \WP_Error( 'product_not_found', '商品不存在或已被删除。' );
		}
		if ( 'cards' !== ( $product['delivery_type'] ?? '' ) ) {
			return new \WP_Error( 'not_cards_product', '仅卡密交付商品可以导入卡密。' );
		}
		$raw = isset( $input['cards'] ) && is_string( $input['cards'] ) ? $input['cards'] : '';
		if ( strlen( $raw ) > 2000000 ) {
			return new \WP_Error( 'cards_too_large', '本次导入内容过大，请分批导入。' );
		}
		$lines = sanitize_textarea_field( $raw );
		if ( '' === trim( $lines ) ) {
			return new \WP_Error( 'cards_empty', '请至少输入一条卡密。' );
		}
		$batch_no = Support::in_text( $input, 'batch_no' );
		if ( Support::too_long( $batch_no, 64 ) ) {
			return new \WP_Error( 'invalid_batch_no', '批次号最多 64 个字符。' );
		}
		$result = Shop::import_cards( $id, $lines, $batch_no );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! is_array( $result ) ) {
			return new \WP_Error( 'cards_import_failed', '导入卡密失败，请稍后重试。' );
		}
		$added   = (int) ( $result['added'] ?? 0 );
		$dupes   = (int) ( $result['duplicates'] ?? 0 );
		$errors  = isset( $result['errors'] ) && is_array( $result['errors'] ) ? $result['errors'] : array();
		$args    = array_merge(
			array( 'view' => 'inventory', 'product_id' => $id ),
			Support::copy_filters( $input, array( 'status', 'q', 'paged' ) )
		);
		if ( $errors ) {
			$details = array();
			foreach ( array_slice( $errors, 0, 3 ) as $error ) {
				if ( is_scalar( $error ) && '' !== trim( (string) $error ) ) {
					$details[] = (string) $error;
				}
			}
			$message = sprintf( '卡密导入完成：新增 %d 张，跳过重复 %d 张，失败 %d 条。', $added, $dupes, count( $errors ) );
			if ( $details ) {
				$message .= ' ' . implode( '；', $details );
			}
			if ( mb_strlen( $message ) > 360 ) {
				$message = mb_substr( $message, 0, 357 ) . '…';
			}
			return array(
				'page'  => 'lt-commerce-products',
				'args'  => $args,
				'flash' => array( 'type' => 'warning', 'message' => $message ),
			);
		}
		return array(
			'page'        => 'lt-commerce-products',
			'args'        => $args,
			'notice'      => 'cards_imported',
			'notice_args' => array( 'a' => $added, 'b' => $dupes ),
		);
	}

	public static function action_disable_card( array $input ): array|\WP_Error {
		global $wpdb;
		$product_id = absint( $input['product_id'] ?? 0 );
		$card_id    = absint( $input['card_id'] ?? 0 );
		if ( $product_id < 1 || $card_id < 1 ) {
			return new \WP_Error( 'invalid_card', '卡密不存在或参数不完整。' );
		}
		if ( ! class_exists( Shop::class ) || ! Shop::product( $product_id ) ) {
			return new \WP_Error( 'product_not_found', '商品不存在或已被删除。' );
		}
		$table = Db::table( 'cards' );
		$card  = $wpdb->get_row( $wpdb->prepare( "SELECT id, product_id, status FROM {$table} WHERE id = %d", $card_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部表名。
		if ( ! $card || (int) $card['product_id'] !== $product_id ) {
			return new \WP_Error( 'card_not_found', '卡密不存在或不属于该商品。' );
		}
		if ( 'available' !== $card['status'] ) {
			$message = 'disabled' === $card['status'] ? '该卡密已禁用。' : '仅未售出且未锁定的卡密可以禁用。';
			return new \WP_Error( 'card_not_available', $message );
		}
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'disabled' WHERE id = %d AND product_id = %d AND status = 'available'", $card_id, $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部表名。
		if ( 1 !== (int) $updated ) {
			return new \WP_Error( 'card_disable_failed', '卡密状态已变化，请刷新后重试。' );
		}
		return array(
			'page'   => 'lt-commerce-products',
			'args'   => array_merge(
				array( 'view' => 'inventory', 'product_id' => $product_id ),
				Support::copy_filters( $input, array( 'status', 'q', 'paged' ) )
			),
			'notice' => 'card_disabled',
		);
	}

	public static function action_save_plan( array $input ): array|\WP_Error {
		if ( ! class_exists( Memberships::class ) ) {
			return Support::missing_service( '会员服务' );
		}
		$id = absint( $input['plan_id'] ?? 0 );
		if ( $id > 0 && ! Memberships::plan( $id ) ) {
			return new \WP_Error( 'plan_not_found', '会员方案不存在或已被删除。' );
		}

		$title = Support::in_text( $input, 'title' );
		if ( '' === $title || Support::too_long( $title, 120 ) ) {
			return new \WP_Error( 'invalid_title', '请填写方案名称（最多 120 个字符）。' );
		}
		$subtitle = Support::in_text( $input, 'subtitle' );
		if ( Support::too_long( $subtitle, 190 ) ) {
			return new \WP_Error( 'invalid_subtitle', '方案副标题最多 190 个字符。' );
		}
		$description = wp_kses_post( Support::in_str( $input, 'description' ) );
		if ( Support::too_long( $description, 5000 ) ) {
			return new \WP_Error( 'invalid_description', '方案说明最多 5000 个字符。' );
		}
		$price = Money::parse( Support::in_str( $input, 'price' ) );
		if ( null === $price ) {
			return new \WP_Error( 'invalid_price', '方案售价格式不正确，请输入非负金额（最多两位小数）。' );
		}
		$original_raw = Support::in_str( $input, 'original_price' );
		$original     = '' === $original_raw ? 0 : Money::parse( $original_raw );
		if ( null === $original ) {
			return new \WP_Error( 'invalid_original_price', '方案原价格式不正确，请输入非负金额（最多两位小数）。' );
		}
		$duration = Support::parse_int( Support::in_str( $input, 'duration_days' ), 1, 36500 );
		if ( null === $duration ) {
			return new \WP_Error( 'invalid_duration', '会员时长需为 1–36500 天的整数。' );
		}
		$group_id = absint( $input['group_id'] ?? 0 );
		if ( $group_id > 0 && ! Support::get_group( $group_id ) ) {
			return new \WP_Error( 'invalid_group', '所选会员组不存在，请重新选择。' );
		}
		$badge = Support::in_text( $input, 'badge' );
		if ( Support::too_long( $badge, 32 ) ) {
			return new \WP_Error( 'invalid_badge', '方案角标最多 32 个字符。' );
		}
		$features_raw = sanitize_textarea_field( Support::in_str( $input, 'features' ) );
		$features     = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $features_raw ) ?: array() as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( Support::too_long( $line, 190 ) ) {
				return new \WP_Error( 'invalid_features', '每条权益说明最多 190 个字符。' );
			}
			$features[] = $line;
			if ( count( $features ) >= 50 ) {
				break;
			}
		}
		$discount = Support::parse_int( Support::in_str( $input, 'discount_rate' ), 1, 100 );
		if ( null === $discount ) {
			return new \WP_Error( 'invalid_discount', '会员折扣需为 1–100 的整数（100 表示无折扣）。' );
		}
		$status = Support::in_str( $input, 'status' );
		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			return new \WP_Error( 'invalid_status', '请选择有效的方案状态。' );
		}
		$sort_order = Support::parse_int( Support::in_str( $input, 'sort_order' ), -100000, 100000, 0 );
		if ( null === $sort_order ) {
			return new \WP_Error( 'invalid_sort_order', '排序值需为 -100000 到 100000 的整数。' );
		}

		$data = array(
			'title'          => $title,
			'subtitle'       => $subtitle,
			'description'    => $description,
			'price'          => $price,
			'original_price' => $original,
			'duration_days'  => $duration,
			'group_id'       => $group_id,
			'badge'          => $badge,
			'features'       => $features,
			'discount_rate'  => $discount,
			'status'         => $status,
			'sort_order'     => $sort_order,
		);
		if ( $id > 0 ) {
			$data['id'] = $id;
		}
		if ( array_key_exists( 'saas_meta', $input ) ) {
			$data['saas_meta'] = $input['saas_meta'];
		}
		$saved = Memberships::save_plan( $data );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$saved_id = (int) $saved;
		if ( $saved_id < 1 ) {
			return new \WP_Error( 'plan_save_failed', '保存会员方案失败，请稍后重试。' );
		}
		return array(
			'page'   => 'lt-commerce-plans',
			'args'   => array( 'view' => 'edit', 'plan_id' => $saved_id ),
			'notice' => 'plan_saved',
		);
	}

	public static function action_delete_plan( array $input ): array|\WP_Error {
		if ( ! class_exists( Memberships::class ) ) {
			return Support::missing_service( '会员服务' );
		}
		$id = absint( $input['plan_id'] ?? 0 );
		if ( $id < 1 || ! Memberships::plan( $id ) ) {
			return new \WP_Error( 'plan_not_found', '会员方案不存在或已被删除。' );
		}
		$deleted = Memberships::delete_plan( $id );
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
		$args = Support::copy_filters( $input, array( 'status', 'q', 'paged' ) );
		if ( $deleted ) {
			return array( 'page' => 'lt-commerce-plans', 'args' => $args, 'notice' => 'plan_deleted' );
		}
		return array( 'page' => 'lt-commerce-plans', 'args' => $args, 'notice' => 'plan_inactive' );
	}

	public static function insert_voucher_batch( int $amount, int $qty, string $prefix, string $title, ?string $expires_at ): array|\WP_Error {
		global $wpdb;
		$table    = Db::table( 'vouchers' );
		$batch_no = 'V' . gmdate( 'YmdHis' ) . '-' . strtoupper( Db::random( 2 ) );

		try {
			$codes = Db::tx(
				static function () use ( $wpdb, $table, $batch_no, $amount, $qty, $prefix, $title, $expires_at ) {
					$generated = array();
					$now       = Db::now();
					for ( $i = 0; $i < $qty; $i++ ) {
						$code = '';
						for ( $try = 0; $try < 15; $try++ ) {
							$candidate = ( '' !== $prefix ? $prefix . '-' : '' ) . strtoupper( Db::random( 8 ) );
							$exists    = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE code = %s", $candidate ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部表名。
							if ( ! $exists && ! in_array( $candidate, $generated, true ) ) {
								$code = $candidate;
								break;
							}
						}
						if ( '' === $code ) {
							throw new \RuntimeException( '无法生成唯一券码。' );
						}
						$inserted = $wpdb->insert(
							$table,
							array(
								'code'       => $code,
								'batch_no'   => $batch_no,
								'title'      => $title,
								'amount'     => $amount,
								'status'     => 'available',
								'expires_at' => $expires_at,
								'created_at' => $now,
							),
							array( '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
						);
						if ( ! $inserted ) {
							throw new \RuntimeException( '写入代金券失败。' );
						}
						$generated[] = $code;
					}
					return $generated;
				}
			);
		} catch ( \Throwable $e ) {
			error_log( 'Litheme commerce admin vouchers: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return new \WP_Error( 'voucher_create_failed', '生成代金券失败，请稍后重试。' );
		}

		return array(
			'batch_no' => $batch_no,
			'codes'    => is_array( $codes ) ? $codes : array(),
		);
	}

	public static function action_generate_vouchers( array $input ): array|\WP_Error {
		$amount = Money::parse( Support::in_str( $input, 'amount' ) );
		if ( null === $amount || $amount <= 0 ) {
			return new \WP_Error( 'invalid_amount', '代金券面额需为大于 0 的金额（最多两位小数）。' );
		}
		$quantity = Support::parse_int( Support::in_str( $input, 'quantity' ), 1, 200 );
		if ( null === $quantity ) {
			return new \WP_Error( 'invalid_quantity', '生成数量需为 1–200 的整数。' );
		}
		$prefix_raw = sanitize_text_field( Support::in_str( $input, 'prefix' ) );
		$prefix     = '';
		if ( '' !== $prefix_raw ) {
			if ( ! preg_match( '/^[A-Za-z0-9]{1,12}$/D', $prefix_raw ) ) {
				return new \WP_Error( 'invalid_prefix', '券码前缀仅支持 1–12 位字母或数字。' );
			}
			$prefix = strtoupper( $prefix_raw );
		}
		$title = Support::in_text( $input, 'title' );
		if ( '' === $title || Support::too_long( $title, 160 ) ) {
			return new \WP_Error( 'invalid_title', '请填写代金券标题（最多 160 个字符）。' );
		}
		$expires_utc = null;
		$expires_raw = Support::in_str( $input, 'expires_at' );
		if ( '' !== $expires_raw ) {
			if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $expires_raw, $matches ) || ! checkdate( (int) $matches[2], (int) $matches[3], (int) $matches[1] ) ) {
				return new \WP_Error( 'invalid_expiry', '过期日期格式不正确，请使用有效的日期。' );
			}
			try {
				$local = new \DateTimeImmutable( $expires_raw . ' 23:59:59', wp_timezone() );
				$utc   = $local->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
			} catch ( \Throwable $e ) {
				return new \WP_Error( 'invalid_expiry', '过期日期无法识别，请重新选择。' );
			}
			if ( strtotime( $utc . ' UTC' ) <= time() ) {
				return new \WP_Error( 'expired_date', '过期日期必须晚于当前时间。' );
			}
			$expires_utc = $utc;
		}

		$batch = self::insert_voucher_batch( $amount, $quantity, $prefix, $title, $expires_utc );
		if ( is_wp_error( $batch ) ) {
			return $batch;
		}
		return array(
			'page'  => 'lt-commerce-vouchers',
			'args'  => array(),
			'flash' => array(
				'type'    => 'success',
				'message' => sprintf( '已生成 %d 张面额 %s 的代金券，批次号 %s，可在下方列表查看。', $quantity, Money::format( $amount ), $batch['batch_no'] ),
			),
		);
	}

	public static function action_disable_voucher( array $input ): array|\WP_Error {
		global $wpdb;
		$id = absint( $input['voucher_id'] ?? 0 );
		if ( $id < 1 ) {
			return new \WP_Error( 'voucher_not_found', '代金券不存在。' );
		}
		$table = Db::table( 'vouchers' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT id, status FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部表名。
		if ( ! $row ) {
			return new \WP_Error( 'voucher_not_found', '代金券不存在或已被删除。' );
		}
		if ( 'available' !== $row['status'] ) {
			$message = 'used' === $row['status'] ? '已使用的代金券不可禁用。' : '该代金券已经处于禁用状态。';
			return new \WP_Error( 'voucher_not_available', $message );
		}
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'disabled' WHERE id = %d AND status = 'available'", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部表名。
		if ( 1 !== (int) $updated ) {
			return new \WP_Error( 'voucher_disable_failed', '代金券状态已变化，请刷新后重试。' );
		}
		return array(
			'page'   => 'lt-commerce-vouchers',
			'args'   => Support::copy_filters( $input, array( 'status', 'q', 'paged' ) ),
			'notice' => 'voucher_disabled',
		);
	}
}
