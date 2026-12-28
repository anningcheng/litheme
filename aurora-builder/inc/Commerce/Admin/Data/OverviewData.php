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

/** 商城运营概览数据。 */
final class OverviewData {
	public static function build(): array {
		return self::build_overview_data();
	}

	private static function overview_stats(): array {
		global $wpdb;
		$orders_t    = Db::table( 'orders' );
		$products_t  = Db::table( 'products' );
		$plans_t     = Db::table( 'plans' );
		$vouchers_t  = Db::table( 'vouchers' );
		$withdrawals = Db::table( 'withdrawals' );

		$counts = array(
			'all'       => 0,
			'pending'   => 0,
			'paid'      => 0,
			'cancelled' => 0,
			'refunded'  => 0,
		);
		foreach ( Support::db_rows( "SELECT status, COUNT(*) AS total FROM {$orders_t} GROUP BY status" ) as $row ) {
			$status = (string) $row['status'];
			$total  = (int) $row['total'];
			$counts['all'] += $total;
			if ( array_key_exists( $status, $counts ) ) {
				$counts[ $status ] = $total;
			}
		}

		$today_utc = get_gmt_from_date( current_time( 'Y-m-d 00:00:00' ) );

		return array_merge(
			$counts,
			array(
				'revenue'                  => Support::db_var( "SELECT COALESCE(SUM(paid_amount), 0) FROM {$orders_t} WHERE status = 'paid'" ),
				'today_revenue'            => Support::db_var( "SELECT COALESCE(SUM(paid_amount), 0) FROM {$orders_t} WHERE status = 'paid' AND paid_at >= %s", array( $today_utc ) ),
				'today_orders'             => Support::db_var( "SELECT COUNT(*) FROM {$orders_t} WHERE status = 'paid' AND paid_at >= %s", array( $today_utc ) ),
				'products_total'           => Support::db_var( "SELECT COUNT(*) FROM {$products_t}" ),
				'products_active'          => Support::db_var( "SELECT COUNT(*) FROM {$products_t} WHERE status = 'active'" ),
				'plans_total'              => Support::db_var( "SELECT COUNT(*) FROM {$plans_t}" ),
				'plans_active'             => Support::db_var( "SELECT COUNT(*) FROM {$plans_t} WHERE status = 'active'" ),
				'vouchers_available_count' => Support::db_var( "SELECT COUNT(*) FROM {$vouchers_t} WHERE status = 'available'" ),
				'vouchers_available_amount' => Support::db_var( "SELECT COALESCE(SUM(amount), 0) FROM {$vouchers_t} WHERE status = 'available'" ),
				'withdraw_pending_count'   => Support::db_var( "SELECT COUNT(*) FROM {$withdrawals} WHERE status = 'pending'" ),
				'withdraw_pending_amount'  => Support::db_var( "SELECT COALESCE(SUM(amount), 0) FROM {$withdrawals} WHERE status = 'pending'" ),
			)
		);
	}

	private static function landing_finances(): ?array {
		if ( ! get_option( 'lt_saas_db_version' ) ) {
			return null;
		}
		$tbl = SaasConfig::table( 'settlements' );
		$wd  = Db::table( 'withdrawals' );
		$sums = Support::db_rows(
			"SELECT SUM(CASE WHEN status IN ('pending','settled') THEN gross_amount ELSE 0 END) AS gross,
			        SUM(CASE WHEN status IN ('pending','settled') THEN platform_fee ELSE 0 END) AS fee,
			        SUM(CASE WHEN status = 'pending' THEN net_amount ELSE 0 END) AS pending,
			        SUM(CASE WHEN status = 'clawback_pending' THEN net_amount ELSE 0 END) AS debt,
			        COUNT(CASE WHEN status = 'clawback_pending' THEN 1 END) AS unresolved
			 FROM {$tbl}"
		);
		// 共用钱包不会追踪每笔提现由哪个收入来源提供资金。
		$withdrawn = Support::db_rows(
			"SELECT SUM(CASE WHEN w.status = 'paid' THEN w.amount ELSE 0 END) AS paid,
			        SUM(CASE WHEN w.status = 'pending' THEN w.amount ELSE 0 END) AS review,
			        SUM(CASE WHEN w.status IN ('queued','processing') THEN w.amount ELSE 0 END) AS processing
			 FROM {$wd} w WHERE EXISTS (SELECT 1 FROM {$tbl} s WHERE s.creator_user_id = w.user_id)"
		);
		if ( ! $sums || ! $withdrawn ) {
			throw new \RuntimeException( '落地页资金汇总查询失败。' );
		}
		$data = array_map( 'intval', $sums[0] + $withdrawn[0] );
		$data['page'] = max( 1, min( Support::query_absint( 'debt_page' ), (int) ceil( $data['unresolved'] / 10 ) ) );
		$data['items'] = Support::db_rows(
			"SELECT order_no, creator_user_id, net_amount FROM {$tbl}
			 WHERE status = 'clawback_pending' ORDER BY id DESC LIMIT 10 OFFSET %d",
			array( ( $data['page'] - 1 ) * 10 )
		);
		return $data;
	}

	private static function build_overview_data(): array {
		$data = array(
			'stats'         => self::overview_stats(),
			'landing_finances' => self::landing_finances(),
			'recent_orders' => array(),
			'orders_error'  => '',
		);
		if ( class_exists( Orders::class ) ) {
			try {
				$recent = Orders::recent( 6, 0, '', '' );
				if ( is_wp_error( $recent ) ) {
					$data['orders_error'] = $recent->get_error_message();
				} elseif ( is_array( $recent ) ) {
					$data['recent_orders'] = $recent;
				}
			} catch ( \Throwable $e ) {
				error_log( 'Litheme commerce admin recent orders: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				$data['orders_error'] = '最近订单暂时无法加载。';
			}
		} else {
			$data['orders_error'] = '订单服务尚未加载，最近订单暂时不可用。';
		}
		return $data;
	}
}
