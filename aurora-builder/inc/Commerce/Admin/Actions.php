<?php
namespace Litheme\Commerce\Admin;

use Litheme\Commerce\Admin\Actions\CatalogActions;
use Litheme\Commerce\Admin\Actions\GrowthActions;
use Litheme\Commerce\Admin\Actions\OrderActions;
use Litheme\Commerce\Payouts\PayoutQueue;

defined( 'ABSPATH' ) || exit;

/** 商城运营后台写操作分发入口。 */
final class Actions {
	public static function process( string $action, array $input ): array|\WP_Error {
		switch ( $action ) {
			case 'save_product':
				return CatalogActions::action_save_product( $input );
			case 'delete_product':
				return CatalogActions::action_delete_product( $input );
			case 'import_cards':
				return CatalogActions::action_import_cards( $input );
			case 'disable_card':
				return CatalogActions::action_disable_card( $input );
			case 'save_plan':
				return CatalogActions::action_save_plan( $input );
			case 'delete_plan':
				return CatalogActions::action_delete_plan( $input );
			case 'generate_vouchers':
				return CatalogActions::action_generate_vouchers( $input );
			case 'disable_voucher':
				return CatalogActions::action_disable_voucher( $input );
			case 'cancel_order':
				return OrderActions::action_cancel_order( $input );
			case 'refund_order':
			case 'retry_clawback':
				return OrderActions::action_refund_order( $input, 'retry_clawback' === $action );
			case 'reconcile_payout':
				$result = PayoutQueue::reconcile(
					Support::parse_int( Support::in_str( $input, 'withdrawal_id' ), 1, PHP_INT_MAX ) ?? 0,
					Support::in_text( $input, 'payout_no' ),
					Support::in_text( $input, 'payout_result' ),
					Support::in_text( $input, 'payout_ref' )
				);
				return is_wp_error( $result ) ? $result : Support::fallback_target( $action, $input ) + array( 'notice' => 'payout_reconciled' );
			case 'mark_withdraw_paid':
				return OrderActions::action_mark_withdraw_paid( $input );
			case 'reject_withdraw':
				return OrderActions::action_reject_withdraw( $input );
			case 'save_group':
				return GrowthActions::action_save_group( $input );
			case 'delete_group':
				return GrowthActions::action_delete_group( $input );
			case 'seed_demo':
				return GrowthActions::action_seed_demo();
			default:
				return new \WP_Error( 'unknown_action', '未知的操作请求。' );
		}
	}
}
