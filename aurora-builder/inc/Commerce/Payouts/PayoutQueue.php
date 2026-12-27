<?php
namespace Litheme\Commerce\Payouts;

use Litheme\Commerce\Db;
use Litheme\Commerce\Installer;
use Litheme\Commerce\Money;
use Litheme\Commerce\Wallet;
use Litheme\Core\Notifications;
use Litheme\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Hybrid risk classifier, async payout queue, polling reconciler and WeChat callback handler.
 *
 * Invariants:
 * - Every auto-payout receives one immutable payout_no on enqueue.
 * - Status transitions queued -> processing commit BEFORE any outbound transfer HTTP call.
 * - Only confirmed terminal outcomes (paid / failed) release the hold or refund the wallet.
 */
final class PayoutQueue {
	public const CRON_HOOK   = 'lt_commerce_process_payouts';
	private const MAX_CHECKS = 12;
	private const BACKOFF    = [ 120, 300, 900, 1800, 3600, 7200, 14400, 28800, 43200, 43200, 86400, 86400 ];

	public static function boot(): void {
		add_filter( 'cron_schedules', [ self::class, 'cron_schedules' ] );
		add_action( 'init', [ self::class, 'ensure_schedule' ] );
		add_action( self::CRON_HOOK, [ self::class, 'process' ] );
		add_action( 'switch_theme', static fn() => wp_unschedule_hook( self::CRON_HOOK ) );
		add_action( 'rest_api_init', [ self::class, 'register_routes' ] );
	}

	public static function cron_schedules( array $schedules ): array {
		if ( ! isset( $schedules['lt_five_minutes'] ) ) {
			$schedules['lt_five_minutes'] = [
				'interval' => 5 * MINUTE_IN_SECONDS,
				'display'  => 'Every 5 Minutes (Litheme Payouts)',
			];
		}
		return $schedules;
	}

	public static function ensure_schedule(): void {
		if ( ! Installer::ready() ) {
			return;
		}
		if ( 'auto' === self::setting( 'saas_withdraw_mode', 'manual' ) && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'lt_five_minutes', self::CRON_HOOK );
		}
	}

	public static function schedule( int $delay = 0 ): void {
		$at = time() + max( 0, $delay );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) || $delay <= 60 ) {
			wp_schedule_single_event( $at, self::CRON_HOOK );
		}
	}

	public static function register_routes(): void {
		register_rest_route(
			'litheme/v1',
			'/payouts/wechat',
			[
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => [ self::class, 'handle_wechat_callback' ],
			]
		);
	}

	public static function gateway( string $method ): ?PayoutGatewayInterface {
		return match ( $method ) {
			'alipay' => new AlipayTransfer(),
			'wechat' => new WeChatTransfer(),
			default  => null,
		};
	}

	/**
	 * Evaluate hybrid risk rules inside the caller's withdrawal transaction.
	 *
	 * Returns column values to merge into the withdrawals insert row.
	 *
	 * @return array{
	 *   auto:bool,
	 *   status:'pending'|'queued',
	 *   account_info:string,
	 *   note:string,
	 *   payout_no:?string,
	 *   payout_merchant:string,
	 *   payout_day:?string,
	 *   payout_check_at:?string
	 * }
	 */
	public static function classify( int $user_id, int $cents, string $method, string $account ): array {
		$manual = static fn( string $note ): array => [
			'auto'            => false,
			'status'          => 'pending',
			'account_info'    => $account,
			'note'            => $note,
			'payout_no'       => null,
			'payout_merchant' => '',
			'payout_day'      => null,
			'payout_check_at' => null,
		];

		if ( 'auto' !== self::setting( 'saas_withdraw_mode', 'manual' ) || ! Installer::ready() ) {
			return $manual( '' );
		}

		$gw = self::gateway( $method );
		if ( ! $gw ) {
			return $manual( '该打款方式需人工核对打款' );
		}

		$limit_yuan  = self::setting( 'saas_withdraw_auto_limit', '200' );
		$limit_cents = Money::parse( $limit_yuan );
		if ( null === $limit_cents || $limit_cents <= 0 || $cents > $limit_cents ) {
			return $manual( '超出自动打款单笔上限，转人工审核' );
		}

		$daily_limit = (int) self::setting( 'saas_withdraw_daily_limit', '10' );
		if ( $daily_limit <= 0 ) {
			return $manual( '单日自动打款上限为 0，转人工审核' );
		}

		$merchant = $gw->merchant();
		$dest     = '' !== $merchant ? $gw->destination( $user_id, $account, $cents ) : '';
		if ( '' === $merchant || '' === $dest ) {
			return $manual( '收款信息或打款通道未满足自动打款要求，转人工审核' );
		}

		global $wpdb;
		$table = Db::table( 'withdrawals' );

		if ( '1' === self::setting( 'saas_withdraw_first_review', '1' ) ) {
			$has_paid = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT 1 FROM {$table} WHERE user_id = %d AND status = 'paid' LIMIT 1", $user_id )
			);
			if ( 1 !== $has_paid ) {
				return $manual( '首次提现，转人工复核' );
			}
		}

		// Serialize the site-wide daily counter against a deterministic existing row to avoid gap-lock deadlocks.
		$wpdb->get_var(
			$wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s FOR UPDATE", 'lt_commerce_db_version' )
		);
		$today = wp_date( 'Y-m-d' );
		$used  = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE payout_day = %s", $today )
		);
		if ( $used >= $daily_limit ) {
			return $manual( '已达今日自动打款笔数上限，转人工审核' );
		}

		return [
			'auto'            => true,
			'status'          => 'queued',
			'account_info'    => $dest,
			'note'            => '',
			'payout_no'       => 'LT' . bin2hex( random_bytes( 15 ) ),
			'payout_merchant' => $merchant,
			'payout_day'      => $today,
			'payout_check_at' => Db::now(),
		];
	}

	/**
	 * Process queued submissions and due processing polls.
	 *
	 * @return array{submitted:int,polled:int,paid:int,failed:int}
	 */
	public static function process( int $limit = 10 ): array {
		global $wpdb;
		$stats = [ 'submitted' => 0, 'polled' => 0, 'paid' => 0, 'failed' => 0 ];
		if ( ! Installer::ready() ) {
			return $stats;
		}
		$limit = max( 1, min( 50, $limit ) );
		$table = Db::table( 'withdrawals' );
		$now   = Db::now();

		// 1. Submit queued withdrawals (claim queued -> processing before outbound HTTP).
		$queued_ids = $wpdb->get_col(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE status = 'queued' ORDER BY id ASC LIMIT %d", $limit )
		);
		foreach ( $queued_ids ?: [] as $raw_id ) {
			$id      = (int) $raw_id;
			$next_at = self::next_check_at( 1 );
			$claimed = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET status = 'processing', payout_checks = 1, payout_check_at = %s WHERE id = %d AND status = 'queued'",
					$next_at,
					$id
				)
			);
			if ( 1 !== (int) $claimed ) {
				continue;
			}
			$row = self::row( $id );
			if ( ! $row ) {
				continue;
			}
			$gw = self::gateway( (string) $row['method'] );
			if ( ! $gw || '' === (string) $row['payout_no'] || '' === (string) $row['payout_merchant'] ) {
				// No outbound call has been made; safely refund.
				$applied = self::apply_outcome( $row, [ 'status' => 'failed' ], 0, '自动打款通道不可用，已退回余额' );
				if ( ! is_wp_error( $applied ) ) {
					++$stats['failed'];
				}
				continue;
			}
			++$stats['submitted'];
			$outcome = $gw->submit( $row );
			$applied = self::apply_outcome( $row, $outcome );
			if ( ! is_wp_error( $applied ) ) {
				if ( 'paid' === ( $outcome['status'] ?? '' ) ) {
					++$stats['paid'];
				} elseif ( 'failed' === ( $outcome['status'] ?? '' ) ) {
					++$stats['failed'];
				}
			}
		}

		// 2. Poll processing withdrawals whose next check time has arrived.
		$due = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, payout_checks, payout_check_at FROM {$table}
				 WHERE status = 'processing' AND payout_check_at IS NOT NULL AND payout_check_at <= %s
				 ORDER BY payout_check_at ASC, id ASC LIMIT %d",
				$now,
				$limit
			),
			ARRAY_A
		);
		foreach ( $due ?: [] as $item ) {
			$id     = (int) $item['id'];
			$checks = (int) $item['payout_checks'] + 1;
			$next   = $checks >= self::MAX_CHECKS ? null : self::next_check_at( $checks );
			if ( null === $next ) {
				$claimed = $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$table} SET payout_checks = %d, payout_check_at = NULL,
						 note = CASE WHEN note = '' THEN %s ELSE note END
						 WHERE id = %d AND status = 'processing' AND payout_check_at = %s",
						$checks,
						'自动对账超时，请核对支付渠道凭证后人工对账',
						$id,
						(string) $item['payout_check_at']
					)
				);
			} else {
				$claimed = $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$table} SET payout_checks = %d, payout_check_at = %s
						 WHERE id = %d AND status = 'processing' AND payout_check_at = %s",
						$checks,
						$next,
						$id,
						(string) $item['payout_check_at']
					)
				);
			}
			if ( 1 !== (int) $claimed ) {
				continue;
			}
			$row = self::row( $id );
			if ( ! $row ) {
				continue;
			}
			$gw = self::gateway( (string) $row['method'] );
			if ( ! $gw ) {
				continue;
			}
			++$stats['polled'];
			$outcome = $gw->query( $row );
			$applied = self::apply_outcome( $row, $outcome );
			if ( ! is_wp_error( $applied ) ) {
				if ( 'paid' === ( $outcome['status'] ?? '' ) ) {
					++$stats['paid'];
				} elseif ( 'failed' === ( $outcome['status'] ?? '' ) ) {
					++$stats['failed'];
				}
			}
		}

		return $stats;
	}

	/** Handle signed WeChat Pay v3 merchant transfer batch callbacks. */
	public static function handle_wechat_callback( \WP_REST_Request $request ): \WP_REST_Response {
		$wx    = new WeChatTransfer();
		$batch = $wx->notification( $request );
		if ( null === $batch ) {
			return new \WP_REST_Response( [ 'code' => 'FAIL', 'message' => '回调验签或解密失败' ], 401 );
		}

		global $wpdb;
		$table = Db::table( 'withdrawals' );
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE payout_no = %s LIMIT 1", (string) $batch['out_batch_no'] ),
			ARRAY_A
		);
		if ( ! $row ) {
			return new \WP_REST_Response( [ 'code' => 'FAIL', 'message' => '未找到对应的打款批次' ], 404 );
		}
		if ( in_array( $row['status'], [ 'paid', 'rejected' ], true ) ) {
			return new \WP_REST_Response( [ 'code' => 'SUCCESS', 'message' => '成功' ], 200 );
		}

		$outcome = $wx->outcome( $batch, $row );
		if ( null === $outcome ) {
			return new \WP_REST_Response( [ 'code' => 'FAIL', 'message' => '批次信息不匹配' ], 400 );
		}

		$applied = self::apply_outcome( $row, $outcome );
		if ( is_wp_error( $applied ) ) {
			return new \WP_REST_Response( [ 'code' => 'FAIL', 'message' => '状态更新失败' ], 500 );
		}
		return new \WP_REST_Response( [ 'code' => 'SUCCESS', 'message' => '成功' ], 200 );
	}

	/**
	 * Admin manual reconciliation for a `processing` auto-payout after checking the provider console.
	 *
	 * @return true|\WP_Error
	 */
	public static function reconcile( int $id, string $payout_no, string $result, string $ref = '' ): true|\WP_Error {
		if ( $id < 1 ) {
			return new \WP_Error( 'withdraw_not_found', '提现记录不存在。' );
		}
		if ( ! in_array( $result, [ 'paid', 'failed' ], true ) ) {
			return new \WP_Error( 'invalid_reconcile_result', '请选择有效的对账结果（已到账或已失败）。' );
		}
		$row = self::row( $id );
		if ( ! $row ) {
			return new \WP_Error( 'withdraw_not_found', '提现记录不存在或已被删除。' );
		}
		if ( 'processing' !== (string) $row['status'] ) {
			return new \WP_Error( 'withdraw_not_processing', '仅「渠道对账中」的自动打款记录可手工对账。' );
		}
		$stored_no = (string) ( $row['payout_no'] ?? '' );
		if ( '' === $stored_no || $payout_no !== $stored_no ) {
			return new \WP_Error( 'payout_no_mismatch', '请核对原打款单号（payout_no）一致后再提交对账。' );
		}
		$clean_ref = trim( $ref );
		if ( '' === $clean_ref ) {
			$clean_ref = (string) ( $row['payout_ref'] ?? '' );
		}
		if ( 'paid' === $result ) {
			if ( '' === $clean_ref || 1 !== preg_match( '/^[a-z0-9_-]{1,80}$/iD', $clean_ref ) ) {
				return new \WP_Error( 'payout_ref_required', '标记渠道已到账必须填写有效的渠道打款凭证号（字母、数字、短横线或下划线，最多 80 位）。' );
			}
		} elseif ( '' !== $clean_ref && 1 !== preg_match( '/^[a-z0-9_-]{1,80}$/iD', $clean_ref ) ) {
			return new \WP_Error( 'payout_ref_invalid', '渠道凭证号格式无效。' );
		}

		$note = 'failed' === $result ? '人工核对渠道打款失败，已退回余额' : '';
		return self::apply_outcome(
			$row,
			[ 'status' => $result, 'ref' => $clean_ref ],
			get_current_user_id(),
			$note
		);
	}

	/**
	 * Apply a gateway or manual reconciliation outcome atomically.
	 *
	 * @param array{status:string,ref?:string} $outcome
	 * @return true|\WP_Error
	 */
	private static function apply_outcome( array $row, array $outcome, int $admin_id = 0, string $fail_note = '自动打款失败，已退回钱包余额' ): true|\WP_Error {
		global $wpdb;
		$table  = Db::table( 'withdrawals' );
		$id     = (int) $row['id'];
		$status = (string) ( $outcome['status'] ?? 'processing' );
		$ref    = isset( $outcome['ref'] ) && is_string( $outcome['ref'] ) && preg_match( '/^[a-z0-9_-]{1,80}$/iD', $outcome['ref'] )
			? $outcome['ref']
			: (string) ( $row['payout_ref'] ?? '' );
		$now    = Db::now();

		if ( 'processing' === $status ) {
			if ( '' !== $ref && $ref !== (string) ( $row['payout_ref'] ?? '' ) ) {
				$wpdb->query(
					$wpdb->prepare(
						"UPDATE {$table} SET payout_ref = %s WHERE id = %d AND status IN ('queued', 'processing')",
						$ref,
						$id
					)
				);
			}
			return true;
		}

		if ( 'paid' === $status ) {
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET status = 'paid', payout_ref = %s, handled_at = %s, handled_by = %d, payout_check_at = NULL
					 WHERE id = %d AND status IN ('queued', 'processing')",
					$ref,
					$now,
					$admin_id,
					$id
				)
			);
			if ( false === $updated ) {
				return new \WP_Error( 'payout_update_failed', '更新打款完成状态失败。' );
			}
			if ( 1 === (int) $updated ) {
				self::notify(
					(int) $row['user_id'],
					'提现已到账',
					sprintf( '您的提现申请 #%d（%s）已完成打款。', $id, Money::format( (int) $row['amount'] ) )
				);
			}
			return true;
		}

		if ( 'failed' === $status ) {
			$user_id = (int) $row['user_id'];
			$amount  = (int) $row['amount'];
			$note    = mb_substr( sanitize_text_field( $fail_note ), 0, 255 );
			try {
				$refunded = Db::tx(
					static function () use ( $wpdb, $table, $id, $user_id, $amount, $ref, $note, $now, $admin_id ) {
						$updated = $wpdb->query(
							$wpdb->prepare(
								"UPDATE {$table} SET status = 'rejected', payout_ref = %s, note = %s, handled_at = %s, handled_by = %d, payout_check_at = NULL
								 WHERE id = %d AND status IN ('queued', 'processing')",
								$ref,
								$note,
								$now,
								$admin_id,
								$id
							)
						);
						if ( false === $updated ) {
							throw new \RuntimeException( '更新提现失败状态失败。' );
						}
						if ( 1 !== (int) $updated ) {
							return false;
						}
						$credit = Wallet::credit(
							$user_id,
							$amount,
							'withdraw_refund',
							'withdrawal',
							$id,
							$note,
							'withdraw_refund_' . $id
						);
						if ( is_wp_error( $credit ) ) {
							throw new \RuntimeException( $credit->get_error_message() );
						}
						return true;
					}
				);
			} catch ( \Throwable $e ) {
				error_log( 'Litheme payout refund #' . $id . ': ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				return new \WP_Error( 'payout_refund_failed', '打款失败退回余额时出错，请稍后重试。' );
			}
			if ( $refunded ) {
				self::notify(
					$user_id,
					'提现打款失败已退回',
					sprintf( '您的提现申请 #%d（%s）打款未成功，冻结金额已自动退回钱包余额。', $id, Money::format( $amount ) )
				);
			}
			return true;
		}

		return new \WP_Error( 'invalid_outcome', '无效的打款状态。' );
	}

	private static function row( int $id ): ?array {
		global $wpdb;
		$table = Db::table( 'withdrawals' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	private static function next_check_at( int $checks ): string {
		$idx   = max( 0, min( count( self::BACKOFF ) - 1, $checks - 1 ) );
		$delay = self::BACKOFF[ $idx ];
		return gmdate( 'Y-m-d H:i:s', time() + $delay );
	}

	private static function notify( int $user_id, string $title, string $message ): void {
		if ( $user_id <= 0 || ! class_exists( Notifications::class ) ) {
			return;
		}
		try {
			Notifications::send( $user_id, $title, $message );
		} catch ( \Throwable $e ) {
			// Best-effort notification.
		}
	}

	private static function setting( string $key, string $default = '' ): string {
		$value = Settings::get( $key, $default );
		return is_scalar( $value ) ? (string) $value : $default;
	}
}
