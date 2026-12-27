<?php
/**
 * SaaS Plan Tier Quotas & Feature Gate Enforcement (Slice 6).
 *
 * Single source of truth for workspace limits across landings, custom domains,
 * media storage, team members and high-tier feature switches.
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use Litheme\Commerce\Memberships;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class QuotaGuard {

	public static function boot(): void {
		// Quotas are resolved dynamically from site Memberships, Groups, and Settings.
	}

	public static function has_vip_membership( int $user_id ): bool {
		return null !== self::active_plan( $user_id );
	}

	public static function active_plan_title( int $user_id ): string {
		return self::active_plan( $user_id )['title'] ?? '';
	}

	private static function active_plan( int $user_id ): ?array {
		if ( $user_id <= 0 || ! class_exists( Memberships::class ) ) {
			return null;
		}
		return Memberships::active_for_user( $user_id )['plan'] ?? null;
	}

	/** Resolve each entitlement independently for both the pricing table and the workspace. */
	public static function vip_benefits( array $plan ): array {
		$meta = $plan['saas_meta'] ?? [];
		return [
			'max_pages'          => $meta['max_pages'] ?? (int) Config::setting( 'saas_vip_max_pages', 30 ),
			'commission_rate'    => $meta['commission_rate'] ?? (int) Config::setting( 'saas_vip_commission_rate', 2 ),
			'monthly_ai_credits' => $meta['monthly_ai_credits'] ?? (int) Config::setting( 'saas_vip_monthly_ai_credits', 300 ),
			'skip_review'        => $meta['skip_review'] ?? ( '1' === (string) Config::setting( 'saas_vip_skip_review', '0' ) ),
			'remove_badge'       => $meta['remove_badge'] ?? ( '1' === (string) Config::setting( 'saas_vip_remove_badge', '1' ) ),
			'pro_templates'      => $meta['pro_templates'] ?? ( '1' === (string) Config::setting( 'saas_vip_pro_templates', '1' ) ),
		];
	}

	public static function skip_review_for_user( int $user_id ): bool {
		$plan = self::active_plan( $user_id );
		return null !== $plan && self::vip_benefits( $plan )['skip_review'];
	}

	public static function in_allowed_group( int $user_id ): bool {
		$allowed = Config::allowed_group_ids();
		if ( $user_id <= 0 || empty( $allowed ) || ! class_exists( \Litheme\Commerce\Groups::class ) ) {
			return false;
		}
		try {
			$user_groups = \Litheme\Commerce\Groups::user_groups( $user_id );
			return ! empty( array_intersect( $allowed, $user_groups ) );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Check whether a user satisfies the site's SaaS creation gate (`all` or `membership`).
	 *
	 * @return true|WP_Error
	 */
	public static function can_create_landings( int $user_id ): true|WP_Error {
		if ( $user_id <= 0 ) {
			return new WP_Error( 'lt_unauthorized', '请先登录账号。', array( 'status' => 401 ) );
		}
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}
		if ( 'all' === Config::access_mode() ) {
			return true;
		}
		if ( self::has_vip_membership( $user_id ) || self::in_allowed_group( $user_id ) ) {
			return true;
		}
		return new WP_Error(
			'lt_saas_membership_required',
			'当前站点仅限有效会员或指定用户组创建落地页，请前往会员中心开通会员后再试。',
			array(
				'status'        => 403,
				'membershipUrl' => \Litheme\Core\Account::url( 'membership' ),
			)
		);
	}

	/**
	 * Effective platform commission rate (%) for a creator's landing page sales.
	 */
	public static function commission_rate_for_user( int $user_id ): int {
		if ( $user_id > 0 && user_can( $user_id, 'manage_options' ) ) {
			return 0;
		}
		$plan = self::active_plan( $user_id );
		if ( $plan || self::in_allowed_group( $user_id ) ) {
			return self::vip_benefits( $plan ?? [] )['commission_rate'];
		}
		return (int) Config::setting( 'saas_commission_rate', 5 );
	}

	/**
	 * Workspace limits follow the owner even if an editor is performing the action.
	 */
	public static function tier_for_workspace( int $workspace_id ): array {
		global $wpdb;
		$ws_tbl   = Config::table( 'workspaces' );
		$row      = $wpdb->get_row( $wpdb->prepare( "SELECT owner_user_id, page_bonus FROM {$ws_tbl} WHERE id = %d LIMIT 1", $workspace_id ) );
		$owner_id = (int) ( $row->owner_user_id ?? 0 );
		$bonus    = (int) ( $row->page_bonus ?? 0 );

		if ( $owner_id > 0 && user_can( $owner_id, 'manage_options' ) ) {
			return array(
				'planId'           => 0,
				'tierCode'         => 'admin',
				'name'             => '站点管理员',
				'priceCnyMonthly'  => 0,
				'priceUsdMonthly'  => 0,
				'maxPages'         => -1,
				'maxDomains'       => -1,
				'maxMonthlyUv'     => -1,
				'maxStorageMb'     => 10240,
				'monthlyAiCredits' => 9999,
				'maxMembers'       => -1,
				'maxLocales'       => -1,
				'commissionRate'   => 0,
				'features'         => array(
					'remove_badge'   => true,
					'pro_templates'  => true,
					'skip_review'    => true,
					'ab_testing'     => true,
					'custom_code'    => true,
					'webhooks'       => true,
					'commerce_embed' => true,
					'export_html'    => Config::allow_zip_export(),
					'whitelabel'     => true,
				),
			);
		}

		$plan = self::active_plan( $owner_id );
		if ( $plan || self::in_allowed_group( $owner_id ) ) {
			$benefits = self::vip_benefits( $plan ?? [] );
			return array(
				'planId'           => $plan['id'] ?? 0,
				'tierCode'         => 'vip',
				'name'             => $plan['title'] ?? '指定用户组',
				'priceCnyMonthly'  => 0,
				'priceUsdMonthly'  => 0,
				'maxPages'         => $benefits['max_pages'] < 0 ? -1 : $benefits['max_pages'] + $bonus,
				'maxDomains'       => 0,
				'maxMonthlyUv'     => -1,
				'maxStorageMb'     => 2048,
				'monthlyAiCredits' => $benefits['monthly_ai_credits'],
				'maxMembers'       => 5,
				'maxLocales'       => 10,
				'commissionRate'   => $benefits['commission_rate'],
				'features'         => array(
					'remove_badge'   => $benefits['remove_badge'],
					'pro_templates'  => $benefits['pro_templates'],
					'skip_review'    => null !== $plan && $benefits['skip_review'],
					'ab_testing'     => true,
					'custom_code'    => false,
					'webhooks'       => true,
					'commerce_embed' => Config::payments_enabled(),
					'export_html'    => Config::allow_zip_export(),
					'whitelabel'     => false,
				),
			);
		}

		$free_pages = max( 1, (int) Config::setting( 'saas_free_max_pages', 3 ) );
		return array(
			'planId'           => 0,
			'tierCode'         => 'member',
			'name'             => '注册用户',
			'priceCnyMonthly'  => 0,
			'priceUsdMonthly'  => 0,
			'maxPages'         => $free_pages + $bonus,
			'maxDomains'       => 0,
			'maxMonthlyUv'     => -1,
			'maxStorageMb'     => 200,
			'monthlyAiCredits' => Config::default_ai_credits(),
			'maxMembers'       => 2,
			'maxLocales'       => 5,
			'commissionRate'   => (int) Config::setting( 'saas_commission_rate', 5 ),
			'membershipExpired' => class_exists( Memberships::class ) && Memberships::has_expired( $owner_id ),
			'features'         => array(
				'remove_badge'   => false,
				'pro_templates'  => false,
				'skip_review'    => false,
				'ab_testing'     => true,
				'custom_code'    => false,
				'webhooks'       => true,
				'commerce_embed' => Config::payments_enabled(),
				'export_html'    => Config::allow_zip_export(),
				'whitelabel'     => false,
			),
		);
	}

	/**
	 * Enforce numeric quota ceiling (-1 means unlimited).
	 *
	 * @return true|WP_Error
	 */
	public static function check_limit( int $workspace_id, string $metric, int $current_count ): true|WP_Error {
		$tier = self::tier_for_workspace( $workspace_id );
		$map  = array(
			'landings'      => array( (int) $tier['maxPages'], '当前套餐落地页数量已达上限，请升级套餐。' ),
			'domains'       => array( (int) $tier['maxDomains'], '当前套餐自定义域名数已达上限，请升级套餐。' ),
			'members'       => array( (int) $tier['maxMembers'], '当前套餐团队成员数已达上限，请升级套餐。' ),
			'storage_bytes' => array( (int) $tier['maxStorageMb'] * 1024 * 1024, '工作空间媒体存储空间不足，请清理文件或升级套餐。' ),
		);
		if ( ! isset( $map[ $metric ] ) ) {
			return true;
		}
		list( $limit, $msg ) = $map[ $metric ];
		if ( $limit >= 0 && $current_count >= $limit ) {
			return new WP_Error( 'lt_quota_exceeded', $msg, array( 'status' => 403, 'tier' => $tier['tierCode'], 'limit' => $limit ) );
		}
		return true;
	}

	public static function has_feature( int $workspace_id, string $feature ): bool {
		$tier = self::tier_for_workspace( $workspace_id );
		return ! empty( $tier['features'][ $feature ] );
	}
}
