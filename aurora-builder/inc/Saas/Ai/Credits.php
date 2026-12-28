<?php
namespace Litheme\Saas\Ai;

use InvalidArgumentException;
use Litheme\Commerce\Db;
use Litheme\Core\ModuleRegistry;
use Litheme\Core\Tree;
use Litheme\Saas\Config;
use Litheme\Saas\QuotaGuard;
use Litheme\Support\Sanitizer;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/** AI 密钥、月度点数、事务扣减与调用流水。 */
final class Credits {
	public static function api_key(): string {
		$from_settings = trim( (string) \Litheme\Core\Settings::get( 'saas_ai_api_key', '' ) );
		if ( '' !== $from_settings ) {
			return $from_settings;
		}
		$env = getenv( 'LITHEME_AI_API_KEY' );
		if ( is_string( $env ) && '' !== trim( $env ) ) {
			return trim( $env );
		}
		return trim( (string) get_option( 'lt_saas_ai_api_key', '' ) );
	}

	public static function configured(): bool {
		return '' !== self::api_key();
	}

	public static function monthly_balance( object $workspace, array $tier ): array {
		$month   = gmdate( 'Y-m' );
		$monthly = max( 0, (int) $tier['monthlyAiCredits'] );
		$prior   = (string) $workspace->ai_month;
		$granted = (int) $workspace->ai_month_quota;
		$pack    = (int) $workspace->ai_pack_balance;
		$total   = (int) $workspace->ai_credits_balance;

		// v1.7 将月度赠额标记保存在一个配置项中。绝不重复发放已用过的赠额。
		if ( '' === $prior && get_option( 'lt_saas_ai_month_' . $workspace->id ) === $month ) {
			$prior   = $month;
			$granted = match ( $tier['tierCode'] ) {
				'admin' => 9999,
				'vip'   => 300,
				default => Config::default_ai_credits(),
			};
		}
		if ( $prior !== $month ) {
			$total   = $pack + $monthly;
			$granted = $monthly;
		} elseif ( $monthly > $granted ) {
			// 升级时只补发差额。来回切换套餐无法重复补充点数。
			$total  += $monthly - $granted;
			$granted = $monthly;
		}
		return array(
			'ai_month'           => $month,
			'ai_month_quota'     => $granted,
			'ai_pack_balance'    => max( $pack, min( 0, $total ) ),
			'ai_credits_balance' => $total,
		);
	}

	public static function reserve_credits( int $workspace_id, int $cost ): true|WP_Error {
		global $wpdb;
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		$tbl  = Config::table( 'workspaces' );
		$tier = QuotaGuard::tier_for_workspace( $workspace_id );
		try {
			return Db::tx(
				static function () use ( $wpdb, $tbl, $workspace_id, $tier, $cost ) {
					$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE id = %d FOR UPDATE", $workspace_id ) );
					if ( ! $row ) {
						throw new \RuntimeException( '读取工作空间失败。' );
					}
					$fields = self::monthly_balance( $row, $tier );
					$enough = $fields['ai_credits_balance'] >= $cost;
					if ( $enough ) {
						// 先消耗即将过期的点数，再消耗购买的余额。
						$fields['ai_credits_balance'] -= $cost;
						$fields['ai_pack_balance']     = min( $fields['ai_pack_balance'], $fields['ai_credits_balance'] );
					}
					$fields['updated_at'] = Config::now();
					if ( false === $wpdb->update( $tbl, $fields, array( 'id' => $workspace_id ) ) ) {
						throw new \RuntimeException( '更新 AI 点数失败。' );
					}
					return $enough ? true : new WP_Error( 'lt_insufficient_ai_credits', 'AI 点数不足，可购买加油包、升级会员或等待下月刷新。', array( 'status' => 403 ) );
				}
			);
		} catch ( \RuntimeException $e ) {
			return new WP_Error( 'lt_db_error', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	public static function log_ledger(
		int $workspace_id,
		int $user_id,
		int $landing_id,
		string $action,
		string $model,
		int $prompt_tokens,
		int $completion_tokens,
		int $credits_delta,
		string $status,
		string $error_code = ''
	): void {
		global $wpdb;
		$wpdb->insert(
			Config::table( 'ai_ledger' ),
			array(
				'workspace_id'      => $workspace_id,
				'user_id'           => $user_id,
				'landing_id'        => $landing_id,
				'action'            => $action,
				'model'             => $model,
				'prompt_tokens'     => $prompt_tokens,
				'completion_tokens' => $completion_tokens,
				'credits_delta'     => $credits_delta,
				'status'            => $status,
				'error_code'        => $error_code,
				'created_at'        => Config::now(),
			),
			array( '%d', '%d', '%d', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s' )
		);
	}

	public static function ledger( int $workspace_id, int $limit = 30 ): array {
		global $wpdb;
		$tbl  = Config::table( 'ai_ledger' );
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$tbl} WHERE workspace_id = %d ORDER BY id DESC LIMIT %d", $workspace_id, max( 1, min( 100, $limit ) ) )
		);
		$out  = array();
		foreach ( $rows ?: array() as $r ) {
			$out[] = array(
				'id'           => (int) $r->id,
				'action'       => (string) $r->action,
				'model'        => (string) $r->model,
				'creditsDelta' => (int) $r->credits_delta,
				'orderId'      => (int) ( $r->order_id ?? 0 ),
				'status'       => (string) $r->status,
				'createdAt'    => (string) $r->created_at,
			);
		}
		return $out;
	}
}
