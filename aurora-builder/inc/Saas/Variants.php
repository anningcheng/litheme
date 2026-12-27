<?php
/**
 * Native A/B Split Testing & Multi-Locale Variant Manager (Slice 6).
 *
 * Clones control variants into B/C challengers, calculates two-proportion
 * Z-test statistical confidence, and promotes winning variants atomically.
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use Litheme\Core\Tree;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Variants {

	public static function boot(): void {
		// Ready for REST calls.
	}

	/**
	 * Clone the control variant for a locale into a new A/B challenger (B/C/D).
	 *
	 * @return array|WP_Error
	 */
	public static function create_ab_variant( int $workspace_id, int $landing_id, int $user_id, string $locale = '', string $label = '' ): array|WP_Error {
		global $wpdb;
		$landing = Landings::get( $landing_id, $workspace_id );
		if ( ! $landing || empty( $landing['primaryPostId'] ) ) {
			return new WP_Error( 'lt_landing_not_found', '落地页不存在。', array( 'status' => 404 ) );
		}
		if ( '' === $locale ) {
			$locale = (string) $landing['defaultLocale'];
		}

		$tbl      = Config::table( 'variants' );
		$existing = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$tbl} WHERE landing_id = %d AND locale = %s ORDER BY variant_key ASC", $landing_id, $locale )
		);
		$keys     = array_map( static fn( object $r ): string => (string) $r->variant_key, $existing ?: array() );

		$next_key = '';
		foreach ( array( 'B', 'C', 'D', 'E' ) as $candidate ) {
			if ( ! in_array( $candidate, $keys, true ) ) {
				$next_key = $candidate;
				break;
			}
		}
		if ( '' === $next_key ) {
			return new WP_Error( 'lt_variant_limit', '同一语言下最多创建 5 个 A/B 变体。', array( 'status' => 400 ) );
		}

		$source_post_id = ! empty( $existing[0] ) ? (int) $existing[0]->wp_post_id : (int) $landing['primaryPostId'];
		$source_tree    = Context::run( $workspace_id, true, static fn(): array => Tree::load( $source_post_id ) );

		$new_post_id = (int) wp_insert_post(
			array(
				'post_type'   => Config::CPT_LANDING,
				'post_status' => 'publish',
				'post_title'  => $landing['name'] . ' · 变体 ' . $next_key,
				'post_author' => $user_id,
			),
			true
		);
		if ( $new_post_id <= 0 ) {
			return new WP_Error( 'lt_variant_create_failed', '创建变体失败。', array( 'status' => 500 ) );
		}

		$total_after = count( $keys ) + 1;
		$even_weight = (int) floor( 100 / $total_after );
		$ctrl_weight = 100 - $even_weight * ( $total_after - 1 );
		$now         = Config::now();

		$wpdb->insert(
			$tbl,
			array(
				'landing_id'     => $landing_id,
				'wp_post_id'     => $new_post_id,
				'locale'         => $locale,
				'variant_key'    => $next_key,
				'label'          => mb_substr( sanitize_text_field( '' !== trim( $label ) ? $label : '变体 ' . $next_key ), 0, 80 ),
				'traffic_weight' => $even_weight,
				'is_control'     => 0,
				'status'         => 'active',
				'created_at'     => $now,
				'updated_at'     => $now,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
		);

		// Rebalance existing active variants cleanly.
		foreach ( $existing ?: array() as $row ) {
			$w = ! empty( $row->is_control ) ? $ctrl_weight : $even_weight;
			$wpdb->update( $tbl, array( 'traffic_weight' => $w, 'updated_at' => $now ), array( 'id' => (int) $row->id ), array( '%d', '%s' ), array( '%d' ) );
		}

		$wpdb->update(
			Config::table( 'landings' ),
			array( 'ab_enabled' => 1, 'updated_at' => $now ),
			array( 'id' => $landing_id, 'workspace_id' => $workspace_id ),
			array( '%d', '%s' ),
			array( '%d', '%d' )
		);

		update_post_meta( $new_post_id, Landings::META_WORKSPACE, $workspace_id );
		update_post_meta( $new_post_id, Landings::META_LANDING, $landing_id );
		update_post_meta( $new_post_id, Landings::META_VARIANT, $next_key );
		update_post_meta( $new_post_id, Tree::REVISION_KEY, 1 );
		Context::run(
			$workspace_id,
			true,
			static function () use ( $new_post_id, $source_tree ): void {
				Tree::save( $new_post_id, $source_tree );
			}
		);

		return array(
			'variantKey' => $next_key,
			'wpPostId'   => $new_post_id,
			'previewUrl' => Landings::preview_url( $new_post_id ),
			'landing'    => Landings::get( $landing_id, $workspace_id ),
		);
	}

	/**
	 * Promote a winning variant to 100% control traffic and re-publish static release.
	 *
	 * @return array|WP_Error
	 */
	public static function promote_winner( int $workspace_id, int $landing_id, int $variant_id, int $user_id ): array|WP_Error {
		global $wpdb;
		$landing = Landings::get( $landing_id, $workspace_id );
		if ( ! $landing ) {
			return new WP_Error( 'lt_landing_not_found', '落地页不存在。', array( 'status' => 404 ) );
		}
		$tbl = Config::table( 'variants' );
		$win = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE id = %d AND landing_id = %d LIMIT 1", $variant_id, $landing_id ) );
		if ( ! $win ) {
			return new WP_Error( 'lt_variant_not_found', '变体不存在。', array( 'status' => 404 ) );
		}
		$now = Config::now();

		// Pause all other variants in the same locale and mark winner 100% control.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$tbl} SET is_control = 0, traffic_weight = 0, status = 'paused', updated_at = %s WHERE landing_id = %d AND locale = %s AND id != %d",
				$now,
				$landing_id,
				(string) $win->locale,
				$variant_id
			)
		);
		$wpdb->update(
			$tbl,
			array( 'is_control' => 1, 'traffic_weight' => 100, 'status' => 'active', 'updated_at' => $now ),
			array( 'id' => $variant_id ),
			array( '%d', '%d', '%s', '%s' ),
			array( '%d' )
		);
		$wpdb->update(
			Config::table( 'landings' ),
			array( 'ab_enabled' => 0, 'updated_at' => $now ),
			array( 'id' => $landing_id, 'workspace_id' => $workspace_id ),
			array( '%d', '%s' ),
			array( '%d', '%d' )
		);

		if ( 'published' === $landing['status'] ) {
			StaticCompiler::publish_release( $workspace_id, $landing_id, $user_id );
		}

		return array(
			'winnerVariantId' => $variant_id,
			'landing'         => Landings::get( $landing_id, $workspace_id ),
		);
	}

	/**
	 * Compute A/B conversion comparison with two-proportion Z-test statistical confidence.
	 */
	public static function ab_report( int $workspace_id, int $landing_id, int $days = 30 ): array {
		$landing = Landings::get( $landing_id, $workspace_id );
		if ( ! $landing ) {
			return array( 'variants' => array(), 'recommendedWinner' => null );
		}
		$summary = Analytics::summary( $workspace_id, $landing_id, $days );
		$by_key  = array();
		foreach ( $summary['variants'] as $row ) {
			$by_key[ $row['variantKey'] ] = $row;
		}

		$ctrl_uv   = (int) ( $by_key['A']['uv'] ?? 0 );
		$ctrl_conv = (int) ( $by_key['A']['conversions'] ?? 0 );
		$ctrl_rate = $ctrl_uv > 0 ? $ctrl_conv / $ctrl_uv : 0.0;

		$out         = array();
		$best_winner = null;
		$best_rate   = $ctrl_rate;

		foreach ( $landing['variants'] as $v ) {
			$k    = (string) $v['variantKey'];
			$uv   = (int) ( $by_key[ $k ]['uv'] ?? 0 );
			$conv = (int) ( $by_key[ $k ]['conversions'] ?? 0 );
			$rate = $uv > 0 ? $conv / $uv : 0.0;
			$conf = 0.0;
			$uplift = $ctrl_rate > 0 ? round( ( ( $rate - $ctrl_rate ) / $ctrl_rate ) * 100, 1 ) : 0.0;

			if ( 'A' !== $k && $ctrl_uv >= 10 && $uv >= 10 ) {
				$pooled = ( $ctrl_conv + $conv ) / ( $ctrl_uv + $uv );
				$se     = sqrt( max( 1e-12, $pooled * ( 1.0 - $pooled ) * ( 1.0 / $ctrl_uv + 1.0 / $uv ) ) );
				$z      = abs( $rate - $ctrl_rate ) / $se;
				$conf   = round( self::normal_cdf_confidence( $z ) * 100, 1 );
				if ( $conf >= 95.0 && $rate > $best_rate ) {
					$best_rate   = $rate;
					$best_winner = $k;
				}
			}

			$out[] = array(
				'id'            => (int) $v['id'],
				'variantKey'    => $k,
				'locale'        => (string) $v['locale'],
				'label'         => (string) $v['label'],
				'wpPostId'      => (int) $v['wpPostId'],
				'previewUrl'    => (string) $v['previewUrl'],
				'trafficWeight' => (int) $v['trafficWeight'],
				'isControl'     => (bool) $v['isControl'],
				'status'        => (string) $v['status'],
				'uv'            => $uv,
				'conversions'   => $conv,
				'rate'          => round( $rate * 100, 2 ),
				'uplift'        => $uplift,
				'confidence'    => $conf,
			);
		}

		return array(
			'abEnabled'         => ! empty( $landing['abEnabled'] ),
			'variants'          => $out,
			'recommendedWinner' => $best_winner,
		);
	}

	/**
	 * Two-sided confidence level (1 - p) from Z-score using Abramowitz & Stegun erf approx.
	 */
	private static function normal_cdf_confidence( float $z ): float {
		$x  = $z / sqrt( 2.0 );
		$t  = 1.0 / ( 1.0 + 0.3275911 * $x );
		$a1 = 0.254829592;
		$a2 = -0.284496736;
		$a3 = 1.421413741;
		$a4 = -1.453152027;
		$a5 = 1.061405429;
		$erf = 1.0 - ( ( ( ( ( $a5 * $t + $a4 ) * $t + $a3 ) * $t + $a2 ) * $t + $a1 ) * $t * exp( -$x * $x ) );
		return max( 0.0, min( 0.9999, $erf ) );
	}
}
