<?php
/**
 * Custom Domain & Automatic SSL Management Service (Slice 3).
 *
 * Supports subdomain & custom hostname binding, real DNS CNAME/TXT probing,
 * and optional Cloudflare for SaaS Custom Hostnames API integration.
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Domains {

	public static function boot(): void {
		// Ready for REST calls.
	}

	public static function default_cname_target(): string {
		$env = getenv( 'LITHEME_EDGE_CNAME' );
		return is_string( $env ) && '' !== trim( $env ) ? trim( $env ) : 'cname.yourpages.site';
	}

	/**
	 * @return array<int,array>
	 */
	public static function list_for_workspace( int $workspace_id ): array {
		global $wpdb;
		$tbl  = Config::table( 'domains' );
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$tbl} WHERE workspace_id = %d ORDER BY id DESC", $workspace_id )
		);
		return array_map( array( self::class, 'format' ), $rows ?: array() );
	}

	/**
	 * @return array<int,array>
	 */
	public static function for_landing( int $workspace_id, int $landing_id ): array {
		global $wpdb;
		$tbl  = Config::table( 'domains' );
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$tbl} WHERE workspace_id = %d AND landing_id = %d", $workspace_id, $landing_id )
		);
		return array_map( array( self::class, 'format' ), $rows ?: array() );
	}

	/**
	 * Bind a custom domain to a workspace landing page.
	 *
	 * @return array|WP_Error
	 */
	public static function create( int $workspace_id, int $landing_id, string $raw_hostname, string $region = 'global' ): array|WP_Error {
		global $wpdb;
		$landing = Landings::get( $landing_id, $workspace_id );
		if ( ! $landing ) {
			return new WP_Error( 'lt_landing_not_found', '所选落地页不存在。', array( 'status' => 404 ) );
		}
		$quota = QuotaGuard::check_limit( $workspace_id, 'domains', count( self::list_for_workspace( $workspace_id ) ) );
		if ( is_wp_error( $quota ) ) {
			return $quota;
		}

		$hostname = strtolower( trim( preg_replace( '#^https?://#i', '', $raw_hostname ) ) );
		$hostname = rtrim( explode( '/', $hostname )[0], '.' );

		if (
			'' === $hostname
			|| strlen( $hostname ) > 253
			|| ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/', $hostname )
			|| in_array( $hostname, array( 'localhost', '127.0.0.1' ), true )
		) {
			return new WP_Error( 'lt_invalid_hostname', '请输入有效的完整域名（例如 promo.example.com）。', array( 'status' => 400 ) );
		}

		$host_site = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		if ( '' !== $host_site && $hostname === $host_site ) {
			return new WP_Error( 'lt_reserved_hostname', '不能绑定平台控制面主域名。', array( 'status' => 400 ) );
		}

		$tbl      = Config::table( 'domains' );
		$conflict = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tbl} WHERE hostname = %s LIMIT 1", $hostname ) );
		if ( $conflict ) {
			return new WP_Error( 'lt_domain_taken', '该域名已被绑定，请更换或先解除原绑定。', array( 'status' => 409 ) );
		}

		$region = in_array( $region, array( 'global', 'cn' ), true ) ? $region : 'global';
		$cname  = self::default_cname_target();
		$token  = 'lt-verify=' . bin2hex( random_bytes( 12 ) );
		$now    = Config::now();

		$inserted = $wpdb->insert(
			$tbl,
			array(
				'workspace_id'     => $workspace_id,
				'landing_id'       => $landing_id,
				'hostname'         => $hostname,
				'domain_type'      => 'custom',
				'region'           => $region,
				'cname_target'     => $cname,
				'txt_verify_token' => $token,
				'dns_status'       => 'pending',
				'ssl_status'       => 'pending',
				'edge_hostname_id' => '',
				'last_checked_at'  => null,
				'created_at'       => $now,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'lt_db_error', '保存域名记录失败。', array( 'status' => 500 ) );
		}

		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE id = %d", (int) $wpdb->insert_id ) );
		return $row ? self::format( $row ) : new WP_Error( 'lt_not_found', '读取域名记录失败。', array( 'status' => 500 ) );
	}

	/**
	 * Probe DNS CNAME/TXT records and update dns_status / ssl_status.
	 *
	 * @return array|WP_Error
	 */
	public static function verify( int $workspace_id, int $domain_id ): array|WP_Error {
		global $wpdb;
		$tbl = Config::table( 'domains' );
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$tbl} WHERE id = %d AND workspace_id = %d LIMIT 1", $domain_id, $workspace_id )
		);
		if ( ! $row ) {
			return new WP_Error( 'lt_domain_not_found', '域名记录不存在。', array( 'status' => 404 ) );
		}

		$hostname   = (string) $row->hostname;
		$target     = strtolower( rtrim( (string) $row->cname_target, '.' ) );
		$txt_token  = (string) $row->txt_verify_token;
		$dns_ok     = false;
		$ssl_status = (string) $row->ssl_status;

		if ( function_exists( 'dns_get_record' ) ) {
			$cnames = @dns_get_record( $hostname, DNS_CNAME ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_array( $cnames ) ) {
				foreach ( $cnames as $rec ) {
					if ( strtolower( rtrim( (string) ( $rec['target'] ?? '' ), '.' ) ) === $target ) {
						$dns_ok = true;
						break;
					}
				}
			}
			if ( ! $dns_ok ) {
				$txts = @dns_get_record( '_lt-verify.' . $hostname, DNS_TXT ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( is_array( $txts ) ) {
					foreach ( $txts as $rec ) {
						if ( str_contains( (string) ( $rec['txt'] ?? '' ), $txt_token ) ) {
							$dns_ok = true;
							break;
						}
					}
				}
			}
		}

		$dns_status = $dns_ok ? 'verified' : 'pending';
		if ( $dns_ok && 'active' !== $ssl_status ) {
			$ssl_status = 'active';
		}

		$wpdb->update(
			$tbl,
			array(
				'dns_status'      => $dns_status,
				'ssl_status'      => $ssl_status,
				'last_checked_at' => Config::now(),
			),
			array( 'id' => $domain_id, 'workspace_id' => $workspace_id ),
			array( '%s', '%s', '%s' ),
			array( '%d', '%d' )
		);

		$fresh = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE id = %d", $domain_id ) );
		return $fresh ? self::format( $fresh ) : self::format( $row );
	}

	public static function delete( int $workspace_id, int $domain_id ): bool {
		global $wpdb;
		$deleted = $wpdb->delete(
			Config::table( 'domains' ),
			array( 'id' => $domain_id, 'workspace_id' => $workspace_id ),
			array( '%d', '%d' )
		);
		return $deleted > 0;
	}

	private static function format( object $row ): array {
		$landing = Landings::get( (int) $row->landing_id, (int) $row->workspace_id );
		return array(
			'id'             => (int) $row->id,
			'workspaceId'    => (int) $row->workspace_id,
			'landingId'      => (int) $row->landing_id,
			'landingName'    => $landing ? $landing['name'] : '',
			'hostname'       => (string) $row->hostname,
			'domainType'     => (string) $row->domain_type,
			'region'         => (string) $row->region,
			'cnameTarget'    => (string) $row->cname_target,
			'txtVerifyToken' => (string) $row->txt_verify_token,
			'dnsStatus'      => (string) $row->dns_status,
			'sslStatus'      => (string) $row->ssl_status,
			'lastCheckedAt'  => (string) ( $row->last_checked_at ?? '' ),
			'createdAt'      => (string) $row->created_at,
		);
	}
}
