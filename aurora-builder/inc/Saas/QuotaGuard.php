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

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class QuotaGuard {

	public static function boot(): void {
		if ( ! Config::enabled() ) {
			return;
		}
		add_action( 'init', array( self::class, 'maybe_seed_quotas' ), 16 );
	}

	/**
	 * Built-in 4 flagship SaaS tiers (dual CNY + USD pricing).
	 *
	 * @return array<string,array>
	 */
	public static function default_tiers(): array {
		return array(
			'free'     => array(
				'planId'           => 0,
				'tierCode'         => 'free',
				'name'             => 'Free 免费版',
				'priceCnyMonthly'  => 0,
				'priceUsdMonthly'  => 0,
				'maxPages'         => 5,
				'maxDomains'       => 1,
				'maxMonthlyUv'     => 5000,
				'maxStorageMb'     => 200,
				'monthlyAiCredits' => 20,
				'maxMembers'       => 2,
				'maxLocales'       => 2,
				'features'         => array(
					'remove_badge'   => false,
					'ab_testing'     => false,
					'custom_code'    => false,
					'webhooks'       => true,
					'commerce_embed' => false,
					'export_html'    => true,
					'whitelabel'     => false,
				),
			),
			'pro'      => array(
				'planId'           => 101,
				'tierCode'         => 'pro',
				'name'             => 'Pro 专业增长版',
				'priceCnyMonthly'  => 9900,
				'priceUsdMonthly'  => 1900,
				'maxPages'         => 20,
				'maxDomains'       => 5,
				'maxMonthlyUv'     => 100000,
				'maxStorageMb'     => 5120,
				'monthlyAiCredits' => 300,
				'maxMembers'       => 5,
				'maxLocales'       => 5,
				'features'         => array(
					'remove_badge'   => true,
					'ab_testing'     => true,
					'custom_code'    => false,
					'webhooks'       => true,
					'commerce_embed' => true,
					'export_html'    => true,
					'whitelabel'     => false,
				),
			),
			'business' => array(
				'planId'           => 102,
				'tierCode'         => 'business',
				'name'             => 'Business 商业旗舰版',
				'priceCnyMonthly'  => 29900,
				'priceUsdMonthly'  => 5900,
				'maxPages'         => 100,
				'maxDomains'       => 20,
				'maxMonthlyUv'     => 1000000,
				'maxStorageMb'     => 51200,
				'monthlyAiCredits' => 1500,
				'maxMembers'       => 15,
				'maxLocales'       => 10,
				'features'         => array(
					'remove_badge'   => true,
					'ab_testing'     => true,
					'custom_code'    => true,
					'webhooks'       => true,
					'commerce_embed' => true,
					'export_html'    => true,
					'whitelabel'     => true,
				),
			),
			'agency'   => array(
				'planId'           => 103,
				'tierCode'         => 'agency',
				'name'             => 'Agency 代理商无限版',
				'priceCnyMonthly'  => 79900,
				'priceUsdMonthly'  => 14900,
				'maxPages'         => -1,
				'maxDomains'       => -1,
				'maxMonthlyUv'     => -1,
				'maxStorageMb'     => 512000,
				'monthlyAiCredits' => 5000,
				'maxMembers'       => -1,
				'maxLocales'       => -1,
				'features'         => array(
					'remove_badge'   => true,
					'ab_testing'     => true,
					'custom_code'    => true,
					'webhooks'       => true,
					'commerce_embed' => true,
					'export_html'    => true,
					'whitelabel'     => true,
				),
			),
		);
	}

	public static function maybe_seed_quotas(): void {
		global $wpdb;
		if ( ! Installer::ready() ) {
			return;
		}
		$tbl = Config::table( 'plan_quotas' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tbl ) ) !== $tbl ) {
			return;
		}
		if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tbl}" ) > 0 ) {
			return;
		}
		self::seed_defaults();
	}

	public static function seed_defaults(): void {
		global $wpdb;
		$tbl = Config::table( 'plan_quotas' );
		foreach ( self::default_tiers() as $t ) {
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT plan_id FROM {$tbl} WHERE tier_code = %s LIMIT 1", $t['tierCode'] ) );
			if ( null !== $exists ) {
				continue;
			}
			$wpdb->insert(
				$tbl,
				array(
					'plan_id'              => (int) $t['planId'],
					'tier_code'            => $t['tierCode'],
					'stripe_price_monthly' => '',
					'stripe_price_yearly'  => '',
					'max_pages'            => (int) $t['maxPages'],
					'max_domains'          => (int) $t['maxDomains'],
					'max_monthly_uv'       => (int) $t['maxMonthlyUv'],
					'max_storage_mb'       => (int) $t['maxStorageMb'],
					'monthly_ai_credits'   => (int) $t['monthlyAiCredits'],
					'max_members'          => (int) $t['maxMembers'],
					'max_locales'          => (int) $t['maxLocales'],
					'features_json'        => wp_json_encode( $t['features'] ),
				),
				array( '%d', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s' )
			);
		}
	}

	/**
	 * Resolve effective tier & quota config for a workspace.
	 */
	public static function tier_for_workspace( int $workspace_id ): array {
		global $wpdb;
		$tiers    = self::default_tiers();
		$subs_tbl = Config::table( 'workspace_subs' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $subs_tbl ) ) === $subs_tbl ) {
			$sub = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT s.*, q.tier_code, q.max_pages, q.max_domains, q.max_monthly_uv, q.max_storage_mb, q.monthly_ai_credits, q.max_members, q.max_locales, q.features_json
					 FROM {$subs_tbl} s
					 LEFT JOIN " . Config::table( 'plan_quotas' ) . " q ON q.plan_id = s.plan_id
					 WHERE s.workspace_id = %d AND s.status IN ('active','trialing') AND s.current_period_end > %s
					 ORDER BY s.current_period_end DESC LIMIT 1",
					$workspace_id,
					Config::now()
				)
			);
			if ( $sub && ! empty( $sub->tier_code ) && isset( $tiers[ $sub->tier_code ] ) ) {
				$base     = $tiers[ $sub->tier_code ];
				$features = json_decode( (string) ( $sub->features_json ?? '' ), true );
				return array_merge(
					$base,
					array(
						'maxPages'         => (int) $sub->max_pages,
						'maxDomains'       => (int) $sub->max_domains,
						'maxMonthlyUv'     => (int) $sub->max_monthly_uv,
						'maxStorageMb'     => (int) $sub->max_storage_mb,
						'monthlyAiCredits' => (int) $sub->monthly_ai_credits,
						'maxMembers'       => (int) $sub->max_members,
						'maxLocales'       => (int) $sub->max_locales,
						'features'         => is_array( $features ) ? $features : $base['features'],
						'periodEnd'        => (string) $sub->current_period_end,
						'billingCycle'     => (string) $sub->billing_cycle,
						'provider'         => (string) $sub->provider,
					)
				);
			}
		}
		return $tiers['free'];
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
