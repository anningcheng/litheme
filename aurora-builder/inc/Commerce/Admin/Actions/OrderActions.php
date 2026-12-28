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

/** 订单退款、取消与提现对账/打款写操作。 */
final class OrderActions {
	public static function action_refund_order( array $input, bool $retry ): array|\WP_Error {
		$id = Support::parse_int( Support::in_str( $input, 'order_id' ), 1, PHP_INT_MAX );
		$order = $id ? Orders::get( $id ) : null;
		if ( ! $order || $order['order_no'] !== Support::in_text( $input, 'order_no' ) ) {
			return new \WP_Error( 'order_not_found', '订单号与订单不匹配，请刷新页面。' );
		}
		if ( $retry ) {
			if ( 'landing' !== $order['item_type'] || 'refunded' !== $order['status'] ) {
				return new \WP_Error( 'lt_not_refunded', '仅已退款落地页订单可重试冲正。' );
			}
			$result = Settlements::reverse_settlement( $id, (string) ( $order['meta']['refund_reason'] ?? '' ) );
			if ( 'clawback_pending' === $result ) {
				return new \WP_Error( 'lt_pending', '扣回未完成，请核对钱包余额及流水。' );
			}
		} else {
			$reason = trim( Support::in_text( $input, 'refund_reason' ) );
			if ( '' === $reason || Support::too_long( $reason, 300 ) || '1' !== Support::in_str( $input, 'refund_confirmed' ) ) {
				return new \WP_Error( 'refund_reason_required', '请确认已向买家全额退款并填写退款原因，最多 300 字。' );
			}
			$result = Orders::mark_refunded( $id, $reason );
		}
		return is_wp_error( $result ) ? $result : array(
			'page'   => 'lt-commerce-orders',
			'args'   => array( 'order_no' => $order['order_no'] ),
			'notice' => $retry ? 'clawback_done' : 'order_refunded',
		);
	}

	public static function action_cancel_order( array $input ): array|\WP_Error {
		if ( ! class_exists( Orders::class ) ) {
			return Support::missing_service( '订单服务' );
		}
		$id    = absint( $input['order_id'] ?? 0 );
		$order = $id > 0 ? Orders::get( $id ) : null;
		if ( ! $order ) {
			return new \WP_Error( 'order_not_found', '订单不存在或已被删除。' );
		}
		$result = Orders::cancel( $id, 0 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( 'list' === Support::in_str( $input, 'from' ) ) {
			return array(
				'page'   => 'lt-commerce-orders',
				'args'   => Support::copy_filters( $input, array( 'status', 'q', 'paged' ) ),
				'notice' => 'order_cancelled',
			);
		}
		return array(
			'page'   => 'lt-commerce-orders',
			'args'   => array( 'order_no' => (string) $order['order_no'] ),
			'notice' => 'order_cancelled',
		);
	}

	public static function action_mark_withdraw_paid( array $input ): array|\WP_Error {
		global $wpdb;
		$id = absint( $input['withdrawal_id'] ?? 0 );
		if ( $id < 1 ) {
			return new \WP_Error( 'withdraw_not_found', '提现申请不存在。' );
		}
		$table = Db::table( 'withdrawals' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部表名。
		if ( ! $row ) {
			return new \WP_Error( 'withdraw_not_found', '提现申请不存在或已被删除。' );
		}
		if ( 'pending' !== $row['status'] ) {
			return new \WP_Error( 'withdraw_not_pending', '仅待处理的提现申请可标记为已打款（当前状态：' . Support::withdraw_status_label( (string) $row['status'] ) . '）。' );
		}
		$now     = Db::now();
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'paid', handled_at = %s, handled_by = %d WHERE id = %d AND status = 'pending'", $now, get_current_user_id(), $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部表名。
		if ( 1 !== (int) $updated ) {
			return new \WP_Error( 'withdraw_state_changed', '提现状态已变化，请刷新后重试。' );
		}
		return array(
			'page'   => 'lt-commerce-affiliates',
			'args'   => Support::copy_filters( $input, array( 'wd_status', 'wd_q', 'wd_paged', 'ref_status', 'ref_q', 'ref_paged' ) ),
			'notice' => 'withdrawal_paid',
		);
	}

	public static function action_reject_withdraw( array $input ): array|\WP_Error {
		global $wpdb;
		if ( ! class_exists( Wallet::class ) ) {
			return Support::missing_service( '钱包服务' );
		}
		$id = absint( $input['withdrawal_id'] ?? 0 );
		if ( $id < 1 ) {
			return new \WP_Error( 'withdraw_not_found', '提现申请不存在。' );
		}
		$table = Db::table( 'withdrawals' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部表名。
		if ( ! $row ) {
			return new \WP_Error( 'withdraw_not_found', '提现申请不存在或已被删除。' );
		}
		if ( 'pending' !== $row['status'] ) {
			return new \WP_Error( 'withdraw_not_pending', '仅待处理的提现申请可拒绝（当前状态：' . Support::withdraw_status_label( (string) $row['status'] ) . '）。' );
		}
		$amount  = (int) $row['amount'];
		$user_id = (int) $row['user_id'];
		if ( $amount <= 0 || $user_id <= 0 ) {
			return new \WP_Error( 'withdraw_invalid', '提现申请数据异常，无法退回钱包，请人工核查。' );
		}

		$now   = Db::now();
		$admin = get_current_user_id();
		try {
			Db::tx(
				static function () use ( $wpdb, $table, $id, $user_id, $amount, $now, $admin ) {
					$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'rejected', handled_at = %s, handled_by = %d WHERE id = %d AND status = 'pending'", $now, $admin, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部表名。
					if ( 1 !== (int) $updated ) {
						throw new \RuntimeException( '提现状态已变化，请刷新后重试。' );
					}
					$credit = Wallet::credit(
						$user_id,
						$amount,
						'withdraw_refund',
						'withdrawal',
						$id,
						'提现被拒绝，退回余额',
						'withdraw_refund_' . $id
					);
					if ( is_wp_error( $credit ) ) {
						throw new \RuntimeException( $credit->get_error_message() );
					}
				}
			);
		} catch ( \RuntimeException $e ) {
			return new \WP_Error( 'withdraw_reject_failed', $e->getMessage() );
		} catch ( \Throwable $e ) {
			error_log( 'Litheme commerce admin reject withdraw: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return new \WP_Error( 'withdraw_reject_failed', '拒绝提现失败，请稍后重试。' );
		}
		return array(
			'page'   => 'lt-commerce-affiliates',
			'args'   => Support::copy_filters( $input, array( 'wd_status', 'wd_q', 'wd_paged', 'ref_status', 'ref_q', 'ref_paged' ) ),
			'notice' => 'withdrawal_rejected',
		);
	}
}
