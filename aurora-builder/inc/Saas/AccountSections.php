<?php
namespace Litheme\Saas;

use Litheme\Commerce\Money;
use Litheme\Core\AccountSectionProvider;

defined( 'ABSPATH' ) || exit;

/** 向用户中心注入落地页入口、待结算与会员创作者权益。 */
final class AccountSections implements AccountSectionProvider {
	public function member_sections(): array { return []; }
	public function guest_sections(): array { return []; }

	public function menu_items( int $user_id ): array {
		if ( ! Config::enabled() ) return [];
		return [
			'landings' => [
				'icon' => 'layout-dashboard',
				'label' => '我的落地页',
				'group' => '资产',
				'url' => Config::app_url(),
				'full' => true,
				'order' => 90,
			],
		];
	}

	public function member_view( string $section, int $user_id, int $page, array $context ): ?array {
		return null;
	}

	public function view_extras( string $section, int $user_id, int $page, array $data, array $context ): array {
		if ( 'wallet' === $section ) {
			$enabled = Config::enabled();
			$extras = [ 'landingsUrl' => $enabled ? Config::app_url() : '' ];
			if ( $enabled && Config::withdraw_enabled() ) {
				$extras['withdrawEnabled'] = true;
				if ( empty( $data['withdrawEnabled'] ) ) {
					$extras['withdrawals'] = \Litheme\Commerce\Account\WalletProvider::withdrawal_rows( $user_id );
				}
			}
			if ( class_exists( Settlements::class ) ) {
				try {
					$pending = (int) Settlements::pending_for_user( $user_id );
					$extras['pendingSettlement'] = $pending;
					$extras['pendingSettlementLabel'] = Money::format( $pending );
				} catch ( \Throwable $e ) {
					// 数据表升级前忽略该错误。
				}
			}
			return $extras;
		}
		if ( 'membership' === $section && Config::enabled() ) {
			$plans = is_array( $data['plans'] ?? null ) ? $data['plans'] : [];
			foreach ( $plans as &$plan ) {
				if ( is_array( $plan ) ) $plan['creatorBenefits'] = QuotaGuard::vip_benefits( $plan );
			}
			unset( $plan );
			return [ 'showCreatorBenefits' => true, 'plans' => $plans ];
		}
		return [];
	}

	public function guest_view( string $section, array $context ): array { return []; }
	public function handle_post( string $section, int $user_id, string $action, array $context ): ?array { return null; }
}
