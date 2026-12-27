<?php
/**
 * First-Party Privacy-Friendly Growth Analytics & A/B Attribution Service (Slice 5).
 *
 * Collects cookie-less daily-salted UV, PV, scroll depth funnel (25/50/75/100),
 * CTA clicks, UTM attribution and per-variant conversion rates.
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

defined( 'ABSPATH' ) || exit;

final class Analytics {

	private const ALLOWED_EVENTS = array( 'pageview', 'scroll', 'click', 'conversion' );

	public static function boot(): void {
		// Ready for public Beacon & workspace dashboard queries.
	}

	public static function record_beacon( array $payload ): bool {
		global $wpdb;
		$landing_id = absint( $payload['landingId'] ?? 0 );
		$event      = sanitize_key( (string) ( $payload['event'] ?? '' ) );
		if ( $landing_id <= 0 || ! in_array( $event, self::ALLOWED_EVENTS, true ) ) {
			return false;
		}
		$landing = Landings::get( $landing_id );
		if ( ! $landing ) {
			return false;
		}

		$variant_key = mb_substr( sanitize_text_field( (string) ( $payload['variantKey'] ?? 'A' ) ), 0, 16 );
		$locale      = mb_substr( sanitize_text_field( (string) ( $payload['locale'] ?? $landing['defaultLocale'] ) ), 0, 16 );
		$target      = mb_substr( sanitize_text_field( (string) ( $payload['target'] ?? '' ) ), 0, 80 );
		$depth       = min( 100, max( 0, (int) ( $payload['depth'] ?? 0 ) ) );
		$utm         = is_array( $payload['utm'] ?? null ) ? $payload['utm'] : array();
		$utm_source  = mb_substr( sanitize_text_field( (string) ( $utm['utm_source'] ?? '' ) ), 0, 64 );
		$ua          = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' );
		$ip          = (string) ( $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0' );
		$visitor_key = substr( hash( 'sha256', gmdate( 'Y-m-d' ) . '|' . wp_salt( 'auth' ) . '|' . $ip . '|' . $ua ), 0, 32 );

		$wpdb->insert(
			Config::table( 'events' ),
			array(
				'workspace_id' => (int) $landing['workspaceId'],
				'landing_id'   => $landing_id,
				'variant_key'  => $variant_key,
				'locale'       => $locale,
				'event_type'   => $event,
				'target_label' => $target,
				'scroll_depth' => $depth,
				'utm_source'   => $utm_source,
				'visitor_hash' => $visitor_key,
				'created_at'   => Config::now(),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
		return true;
	}

	/**
	 * Aggregated analytics dashboard DTO for a workspace or one landing page.
	 */
	public static function summary( int $workspace_id, int $landing_id = 0, int $days = 30 ): array {
		global $wpdb;
		$days   = max( 1, min( 90, $days ) );
		$since  = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$tbl    = Config::table( 'events' );
		$where  = 'workspace_id = %d AND created_at >= %s';
		$params = array( $workspace_id, $since );
		if ( $landing_id > 0 ) {
			$where   .= ' AND landing_id = %d';
			$params[] = $landing_id;
		}

		$pv   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tbl} WHERE {$where} AND event_type = 'pageview'", $params ) );
		$uv   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT visitor_hash) FROM {$tbl} WHERE {$where} AND event_type = 'pageview'", $params ) );
		$conv = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tbl} WHERE {$where} AND event_type = 'conversion'", $params ) );
		$cvr  = $uv > 0 ? round( ( $conv / $uv ) * 100, 2 ) : 0.0;

		// Scroll depth funnel
		$funnel = array();
		foreach ( array( 25, 50, 75, 100 ) as $mark ) {
			$cnt      = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(DISTINCT visitor_hash) FROM {$tbl} WHERE {$where} AND event_type = 'scroll' AND scroll_depth >= %d",
					array_merge( $params, array( $mark ) )
				)
			);
			$funnel[] = array(
				'depth' => $mark,
				'users' => $cnt,
				'rate'  => $uv > 0 ? round( ( $cnt / $uv ) * 100, 1 ) : 0.0,
			);
		}

		// Top CTA clicks
		$click_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT target_label, COUNT(*) AS cnt FROM {$tbl} WHERE {$where} AND event_type = 'click' AND target_label != '' GROUP BY target_label ORDER BY cnt DESC LIMIT 10",
				$params
			)
		);
		$top_clicks = array();
		foreach ( $click_rows ?: array() as $r ) {
			$top_clicks[] = array( 'label' => (string) $r->target_label, 'clicks' => (int) $r->cnt );
		}

		// UTM source attribution
		$utm_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COALESCE(NULLIF(utm_source,''), '直接访问') AS src,
				        SUM(CASE WHEN event_type = 'pageview' THEN 1 ELSE 0 END) AS views,
				        SUM(CASE WHEN event_type = 'conversion' THEN 1 ELSE 0 END) AS convs
				 FROM {$tbl} WHERE {$where}
				 GROUP BY src ORDER BY views DESC LIMIT 10",
				$params
			)
		);
		$sources = array();
		foreach ( $utm_rows ?: array() as $r ) {
			$v         = (int) $r->views;
			$c         = (int) $r->convs;
			$sources[] = array(
				'source'      => (string) $r->src,
				'views'       => $v,
				'conversions' => $c,
				'rate'        => $v > 0 ? round( ( $c / $v ) * 100, 2 ) : 0.0,
			);
		}

		// Daily trend
		$daily_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(created_at) AS d,
				        SUM(CASE WHEN event_type = 'pageview' THEN 1 ELSE 0 END) AS pv,
				        SUM(CASE WHEN event_type = 'conversion' THEN 1 ELSE 0 END) AS conv
				 FROM {$tbl} WHERE {$where}
				 GROUP BY DATE(created_at) ORDER BY d ASC",
				$params
			)
		);
		$daily = array();
		foreach ( $daily_rows ?: array() as $r ) {
			$daily[] = array( 'date' => (string) $r->d, 'pv' => (int) $r->pv, 'conversions' => (int) $r->conv );
		}

		// Variant A/B breakdown
		$var_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT variant_key,
				        COUNT(DISTINCT CASE WHEN event_type = 'pageview' THEN visitor_hash END) AS uv,
				        SUM(CASE WHEN event_type = 'conversion' THEN 1 ELSE 0 END) AS conv
				 FROM {$tbl} WHERE {$where}
				 GROUP BY variant_key ORDER BY variant_key ASC",
				$params
			)
		);
		$variants = array();
		foreach ( $var_rows ?: array() as $r ) {
			$v_uv       = (int) $r->uv;
			$v_conv     = (int) $r->conv;
			$variants[] = array(
				'variantKey'  => (string) $r->variant_key,
				'uv'          => $v_uv,
				'conversions' => $v_conv,
				'rate'        => $v_uv > 0 ? round( ( $v_conv / $v_uv ) * 100, 2 ) : 0.0,
			);
		}

		return array(
			'days'           => $days,
			'pv'             => $pv,
			'uv'             => $uv,
			'conversions'    => $conv,
			'conversionRate' => $cvr,
			'funnel'         => $funnel,
			'topClicks'      => $top_clicks,
			'sources'        => $sources,
			'daily'          => $daily,
			'variants'       => $variants,
		);
	}
}
