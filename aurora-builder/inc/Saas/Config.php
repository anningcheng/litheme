<?php
/**
 * SaaS Landing Page Platform configuration and URL helpers.
 *
 * Dual-mode architecture: the same theme works both as a classic WordPress
 * theme and as a multi-tenant Landing Page SaaS control plane.
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

defined( 'ABSPATH' ) || exit;

final class Config {

	public const ROLE_USER     = 'lt_saas_user';
	public const CPT_LANDING   = 'lt_landing';
	public const QUERY_APP     = 'lt_app';
	public const QUERY_LANDING = 'lt_lp';
	public const QUERY_PREVIEW = 'lt_lp_preview';

	/**
	 * Whether SaaS Landing Page mode is active.
	 *
	 * Controlled by LITHEME_SAAS_MODE constant when defined. Otherwise reads the
	 * Theme Settings toggle `saas_enabled` (fresh installs default to OFF so the
	 * host theme stays pure until explicitly enabled; existing upgraded sites
	 * with `lt_saas_db_version` stay active seamlessly).
	 */
	public static function enabled(): bool {
		if ( defined( 'LITHEME_SAAS_MODE' ) ) {
			return (bool) LITHEME_SAAS_MODE;
		}
		$saved = get_option( \Litheme\Core\Settings::OPTION, array() );
		if ( is_array( $saved ) && array_key_exists( 'saas_enabled', $saved ) ) {
			return '1' === (string) $saved['saas_enabled'];
		}
		$legacy = get_option( 'lt_saas_enabled', null );
		if ( null !== $legacy && false !== $legacy ) {
			return '0' !== (string) $legacy;
		}
		return false !== get_option( 'lt_saas_db_version', false );
	}

	public static function setting( string $key, mixed $default = '' ): mixed {
		return \Litheme\Core\Settings::get( $key, $default );
	}

	public static function access_mode(): string {
		$mode = (string) self::setting( 'saas_access_mode', 'all' );
		return in_array( $mode, array( 'all', 'membership' ), true ) ? $mode : 'all';
	}

	public static function review_mode(): string {
		$mode = (string) self::setting( 'saas_review_mode', 'ai_then_manual' );
		return in_array( $mode, array( 'manual', 'ai_then_manual', 'ai_auto', 'off' ), true ) ? $mode : 'ai_then_manual';
	}

	/** Use the same configured gateways as checkout, even before SaaS is enabled. */
	public static function readiness(): array {
		$gateways = \Litheme\Commerce\Gateways\Manager::available();
		return array(
			'enabled'           => self::enabled(),
			'paymentsEnabled'   => self::payments_enabled(),
			'gatewayCount'      => count( $gateways ),
			'guestGatewayCount' => count( array_filter( $gateways, static fn( array $gateway ): bool => 'external' === $gateway['type'] ) ),
			'reviewMode'        => self::review_mode(),
			'aiConfigured'      => AiService::configured(),
			'prettyPermalinks'  => self::has_pretty_permalinks(),
		);
	}

	public static function payments_enabled(): bool {
		return '1' === (string) self::setting( 'saas_payments_enabled', '1' );
	}

	public static function withdraw_enabled(): bool {
		return '1' === (string) self::setting( 'saas_withdraw_enabled', '1' );
	}

	public static function allow_zip_export(): bool {
		return '1' === (string) self::setting( 'saas_allow_zip_export', '0' );
	}

	/**
	 * Allowed user group IDs when access_mode is `membership`.
	 *
	 * @return array<int,int>
	 */
	public static function allowed_group_ids(): array {
		$raw = trim( (string) self::setting( 'saas_allowed_groups', '' ) );
		if ( '' === $raw ) {
			return array();
		}
		$ids = array();
		foreach ( explode( ',', $raw ) as $part ) {
			$id = absint( trim( $part ) );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Prefixed SaaS database table name ({prefix}lt_s_{name}).
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'lt_s_' . $name;
	}

	/**
	 * Current UTC datetime in MySQL format.
	 */
	public static function now(): string {
		return current_time( 'mysql', true );
	}

	/**
	 * Generate a RFC 4122 v4 UUID using CSPRNG.
	 */
	public static function uuid(): string {
		$bytes    = random_bytes( 16 );
		$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
		$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
		return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $bytes ), 4 ) );
	}

	/**
	 * Whether WordPress pretty permalinks are enabled.
	 */
	public static function has_pretty_permalinks(): bool {
		return '' !== (string) get_option( 'permalink_structure', '' );
	}

	/**
	 * Standalone white-label SaaS workspace entry URL.
	 */
	public static function app_url( string $hash_route = '' ): string {
		$base = self::has_pretty_permalinks()
			? home_url( '/app' )
			: add_query_arg( self::QUERY_APP, '1', home_url( '/' ) );
		if ( '' !== $hash_route ) {
			return $base . '#/' . ltrim( $hash_route, '/' );
		}
		return $base;
	}

	/**
	 * Public URL for a landing page by slug.
	 */
	public static function landing_url( string $slug ): string {
		$slug = sanitize_title( $slug );
		if ( '' === $slug ) {
			return home_url( '/' );
		}
		if ( self::has_pretty_permalinks() ) {
			return home_url( '/p/' . rawurlencode( $slug ) );
		}
		return add_query_arg( self::QUERY_LANDING, $slug, home_url( '/' ) );
	}

	/**
	 * Default per-workspace media storage quota in bytes (200 MB).
	 */
	public static function default_storage_quota_bytes(): int {
		return 200 * 1024 * 1024;
	}

	/**
	 * Default per-workspace max landing pages before Slice 6 QuotaGuard overrides.
	 */
	public static function default_max_landings(): int {
		return 50;
	}

	/**
	 * Default starter AI credits for newly created workspaces.
	 */
	public static function default_ai_credits(): int {
		return 20;
	}
}
