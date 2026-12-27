<?php
/**
 * Dual-Market SaaS Billing, Subscription Lifecycle & Encrypted Tenant Merchant Configs (Slice 6).
 *
 * Bridges Litheme's existing Commerce payment gateways (WeChat Pay v3, Alipay,
 * PayPal, Epay, Hupijiao, Wallet) + new StripeGateway into Workspace subscriptions.
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Billing {

	public static function boot(): void {
		if ( ! Config::enabled() ) {
			return;
		}
		add_action( 'lt_order_paid', array( self::class, 'on_commerce_order_paid' ), 10, 2 );
	}

	/**
	 * Auto-upgrade workspace subscription when a Commerce membership/plan order completes.
	 */
	public static function on_commerce_order_paid( int $order_id, array $order ): void {
		$meta = is_array( $order['meta'] ?? null ) ? $order['meta'] : array();
		if ( empty( $meta['saas_workspace_id'] ) || empty( $meta['saas_tier'] ) ) {
			return;
		}
		self::activate_tier(
			(int) $meta['saas_workspace_id'],
			(string) $meta['saas_tier'],
			(string) ( $meta['saas_cycle'] ?? 'monthly' ),
			(string) ( $order['gateway'] ?? 'commerce_oneoff' ),
			(string) ( $order['order_no'] ?? (string) $order_id )
		);
	}

	/**
	 * Return full billing overview for a workspace.
	 */
	public static function overview( int $workspace_id ): array {
		QuotaGuard::maybe_seed_quotas();
		$ws       = Workspaces::get( $workspace_id );
		$tier     = QuotaGuard::tier_for_workspace( $workspace_id );
		$plans    = array_values( QuotaGuard::default_tiers() );
		$gateways = class_exists( \Litheme\Commerce\Gateways\Manager::class )
			? \Litheme\Commerce\Gateways\Manager::available( true )
			: array();

		return array(
			'currentTier'    => $tier,
			'plans'          => $plans,
			'gateways'       => $gateways,
			'usage'          => array(
				'landings'          => $ws ? $ws['landingCount'] : 0,
				'domains'           => count( Domains::list_for_workspace( $workspace_id ) ),
				'members'           => count( Workspaces::members( $workspace_id ) ),
				'storageUsedBytes'  => $ws ? $ws['storageUsedBytes'] : 0,
				'storageLimitBytes' => (int) $tier['maxStorageMb'] * 1024 * 1024,
				'aiCredits'         => $ws ? $ws['aiCredits'] : 0,
			),
			'tenantPayments' => self::list_tenant_payments( $workspace_id ),
		);
	}

	/**
	 * Activate or renew a workspace tier and grant its monthly AI credits.
	 *
	 * @return array|WP_Error
	 */
	public static function activate_tier(
		int $workspace_id,
		string $tier_code,
		string $cycle = 'monthly',
		string $provider = 'commerce_oneoff',
		string $external_sub_id = ''
	): array|WP_Error {
		global $wpdb;
		QuotaGuard::seed_defaults();
		$tiers = QuotaGuard::default_tiers();
		if ( ! isset( $tiers[ $tier_code ] ) ) {
			return new WP_Error( 'lt_invalid_tier', '无效的套餐档位。', array( 'status' => 400 ) );
		}
		$tier = $tiers[ $tier_code ];
		$days = 'yearly' === $cycle ? 365 : 30;
		$now  = Config::now();
		$end  = gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS );

		$subs_tbl = Config::table( 'workspace_subs' );
		$wpdb->insert(
			$subs_tbl,
			array(
				'workspace_id'         => $workspace_id,
				'plan_id'              => (int) $tier['planId'],
				'provider'             => sanitize_key( $provider ),
				'external_sub_id'      => mb_substr( sanitize_text_field( $external_sub_id ), 0, 128 ),
				'external_customer_id' => '',
				'billing_cycle'        => 'yearly' === $cycle ? 'yearly' : 'monthly',
				'status'               => 'active',
				'cancel_at_period_end' => 0,
				'current_period_start' => $now,
				'current_period_end'   => $end,
				'updated_at'           => $now,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);

		// Grant monthly AI credits bonus upon activation.
		$ws_tbl  = Config::table( 'workspaces' );
		$credits = (int) $tier['monthlyAiCredits'];
		if ( $credits > 0 ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$ws_tbl} SET ai_credits_balance = GREATEST(ai_credits_balance, %d), updated_at = %s WHERE id = %d",
					$credits,
					$now,
					$workspace_id
				)
			);
		}

		return self::overview( $workspace_id );
	}

	/**
	 * List tenant's own merchant accounts (for direct page-embed checkout — zero platform second-clearing).
	 *
	 * @return array<int,array>
	 */
	public static function list_tenant_payments( int $workspace_id ): array {
		global $wpdb;
		$tbl  = Config::table( 'tenant_payments' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE workspace_id = %d ORDER BY id DESC", $workspace_id ) );
		$out  = array();
		foreach ( $rows ?: array() as $r ) {
			$creds  = json_decode( Crypto::decrypt( (string) $r->credentials_encrypted ), true );
			$acc_id = is_array( $creds ) ? (string) ( $creds['accountId'] ?? '' ) : '';
			$masked = strlen( $acc_id ) > 8 ? substr( $acc_id, 0, 4 ) . '****' . substr( $acc_id, -4 ) : ( '' !== $acc_id ? '****' : '' );
			$out[]  = array(
				'id'             => (int) $r->id,
				'provider'       => (string) $r->provider,
				'label'          => (string) $r->label,
				'accountPreview' => $masked,
				'isLive'         => (bool) $r->is_live,
				'status'         => (string) $r->status,
				'updatedAt'      => (string) $r->updated_at,
			);
		}
		return $out;
	}

	/**
	 * Encrypt and save a tenant's own merchant payment configuration.
	 *
	 * @return array|WP_Error
	 */
	public static function save_tenant_payment( int $workspace_id, array $data ): array|WP_Error {
		global $wpdb;
		$provider = sanitize_key( (string) ( $data['provider'] ?? '' ) );
		if ( ! in_array( $provider, array( 'stripe_connect', 'wechat', 'alipay', 'paypal', 'epay' ), true ) ) {
			return new WP_Error( 'lt_invalid_provider', '不支持的收款商户类型。', array( 'status' => 400 ) );
		}
		$label      = mb_substr( trim( sanitize_text_field( (string) ( $data['label'] ?? '' ) ) ), 0, 100 );
		$account_id = trim( sanitize_text_field( (string) ( $data['accountId'] ?? '' ) ) );
		$secret     = trim( (string) ( $data['secret'] ?? '' ) );
		if ( '' === $label || '' === $account_id ) {
			return new WP_Error( 'lt_invalid_merchant', '请填写商户备注名与商户号 / Account ID。', array( 'status' => 400 ) );
		}

		$now = Config::now();
		$tbl = Config::table( 'tenant_payments' );
		$wpdb->insert(
			$tbl,
			array(
				'workspace_id'          => $workspace_id,
				'provider'              => $provider,
				'label'                 => $label,
				'credentials_encrypted' => Crypto::encrypt( (string) wp_json_encode( array( 'accountId' => $account_id, 'secret' => $secret ) ) ),
				'is_live'               => ! empty( $data['isLive'] ) ? 1 : 0,
				'status'                => 'active',
				'created_at'            => $now,
				'updated_at'            => $now,
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
		return array( 'items' => self::list_tenant_payments( $workspace_id ) );
	}

	public static function delete_tenant_payment( int $workspace_id, int $id ): bool {
		global $wpdb;
		return $wpdb->delete( Config::table( 'tenant_payments' ), array( 'id' => $id, 'workspace_id' => $workspace_id ), array( '%d', '%d' ) ) > 0;
	}
}
