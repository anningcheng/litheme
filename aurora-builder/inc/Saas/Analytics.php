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
		if ( ! Config::enabled() ) {
			return;
		}
		add_action( 'init', array( self::class, 'maybe_prune_old_events' ), 25 );
	}

	/**
	 * Prune analytics events older than retention window (default 180 days) once per day.
	 */
	public static function maybe_prune_old_events(): void {
		if ( ! Installer::ready() || get_transient( 'lt_saas_events_pruned' ) ) {
			return;
		}
		set_transient( 'lt_saas_events_pruned', 1, DAY_IN_SECONDS );
		global $wpdb;
		$tbl = Config::table( 'events' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tbl ) ) !== $tbl ) {
			return;
		}
		$days   = max( 7, (int) apply_filters( 'lt_saas_event_retention_days', 180 ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$tbl} WHERE created_at < %s LIMIT 5000", $cutoff ) );
	}

	public static function record_beacon( array $payload ): bool {
		global $wpdb;
		$landing_id = absint( $payload['landingId'] ?? 0 );
		$event      = sanitize_key( (string) ( $payload['event'] ?? '' ) );
		if ( $landing_id <= 0 || ! in_array( $event, self::ALLOWED_EVENTS, true ) ) {
			return false;
		}
		$landing = Landings::get( $landing_id );
		if ( ! $landing || ! Landings::is_live( $landing ) ) {
			return false;
		}

		$variant_key = mb_substr( sanitize_text_field( (string) ( $payload['variantKey'] ?? '' ) ), 0, 16 ) ?: 'A';
		$locale      = mb_substr( sanitize_text_field( (string) ( $payload['locale'] ?? '' ) ), 0, 16 ) ?: (string) $landing['defaultLocale'];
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

		$all_rows = self::visitor_stats( $where, $params, 'all' );
		$all      = $all_rows[0] ?? (object) array(
			'pv'          => 0,
			'uv'          => 0,
			'submissions' => 0,
			'converted'   => 0,
			'depth25'     => 0,
			'depth50'     => 0,
			'depth75'     => 0,
			'depth100'    => 0,
		);
		$uv       = (int) $all->uv;

		$funnel = array();
		foreach ( array( 25, 50, 75, 100 ) as $mark ) {
			$cnt = (int) $all->{ 'depth' . $mark };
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

		$sources = array();
		foreach ( self::visitor_stats( $where, $params, 'source' ) as $r ) {
			$sources[] = array( 'source' => $r->utm_source ?: '直接访问', 'views' => (int) $r->pv ) + self::conversion_stats( $r );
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

		$variants = array();
		foreach ( self::visitor_stats( $where, $params, 'variant' ) as $r ) {
			$variants[] = array( 'locale' => $r->locale, 'variantKey' => $r->variant_key ) + self::conversion_stats( $r );
		}

		$stats = self::conversion_stats( $all );
		return array(
			'days'              => $days,
			'pv'                => (int) $all->pv,
			'uv'                => $uv,
			'conversions'       => $stats['conversions'],
			'convertedVisitors' => $stats['convertedVisitors'],
			'conversionRate'    => $stats['rate'],
			'funnel'         => $funnel,
			'topClicks'      => $top_clicks,
			'sources'        => $sources,
			'daily'          => $daily,
			'variants'       => $variants,
		);
	}

	/** Count all submissions, but each visitor only once and only if a pageview was recorded. */
	private static function visitor_stats( string $where, array $params, string $group ): array {
		global $wpdb;
		$table = Config::table( 'events' );
		$columns = match ( $group ) {
			'all'     => '',
			'source'  => 'utm_source, ',
			'variant' => 'locale, variant_key, ',
		};
		$order = match ( $group ) {
			'all'     => '',
			'source'  => 'GROUP BY utm_source ORDER BY pv DESC LIMIT 10',
			'variant' => 'GROUP BY locale, variant_key ORDER BY locale, variant_key',
		};
		$sql = "SELECT {$columns}SUM(views) AS pv, SUM(views > 0) AS uv, SUM(submissions) AS submissions,
				SUM(views > 0 AND submissions > 0) AS converted,
				SUM(views > 0 AND depth >= 25) AS depth25, SUM(views > 0 AND depth >= 50) AS depth50,
				SUM(views > 0 AND depth >= 75) AS depth75, SUM(views > 0 AND depth >= 100) AS depth100
			FROM (
				SELECT {$columns}visitor_hash, SUM(event_type = 'pageview') AS views,
					SUM(event_type = 'conversion') AS submissions,
					MAX(CASE WHEN event_type = 'scroll' THEN scroll_depth ELSE 0 END) AS depth
				FROM {$table} WHERE {$where} AND event_type IN ('pageview','conversion','scroll')
				GROUP BY {$columns}visitor_hash
			) visitors {$order}";
		return $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
	}

	private static function conversion_stats( object $row ): array {
		$uv = (int) $row->uv;
		return array(
			'uv'                => $uv,
			'conversions'       => (int) $row->submissions,
			'convertedVisitors' => (int) $row->converted,
			'rate'              => $uv > 0 ? round( $row->converted * 100 / $uv, 2 ) : 0.0,
		);
	}
}
