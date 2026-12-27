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
	 * Controlled by LITHEME_SAAS_MODE constant when defined, otherwise enabled
	 * by default on the SaaS platform branch unless explicitly disabled.
	 */
	public static function enabled(): bool {
		if ( defined( 'LITHEME_SAAS_MODE' ) ) {
			return (bool) LITHEME_SAAS_MODE;
		}
		return '0' !== (string) get_option( 'lt_saas_enabled', '1' );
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
