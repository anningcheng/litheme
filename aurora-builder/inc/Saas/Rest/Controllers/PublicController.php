<?php
/**
 * SaaS REST 控制器：公开线索收集、页内收款、埋点遥测与限流。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Controllers;

use Litheme\Saas\Analytics;
use Litheme\Saas\Leads;
use Litheme\Saas\Settlements;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/** 处理无需登录的公开接口及其限流校验。 */
final class PublicController {

	public static function check_public_rate_limit( string $bucket, int $max_hits, int $window = 60 ): ?WP_Error {
		$ip  = (string) ( $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0' );
		$key = 'lt_pub_rl_' . $bucket . '_' . substr( hash( 'sha256', wp_salt( 'nonce' ) . '|' . $ip ), 0, 16 );
		$cnt = (int) get_transient( $key );
		if ( $cnt >= $max_hits ) {
			return new WP_Error( 'lt_rate_limited', '请求过于频繁，请稍后再试。', array( 'status' => 429 ) );
		}
		set_transient( $key, $cnt + 1, $window );
		return null;
	}

	public static function public_payment_methods(): WP_REST_Response {
		return new WP_REST_Response( Settlements::available_payment_methods(), 200 );
	}

	public static function public_create_landing_order( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limited = self::check_public_rate_limit( 'order', 15, 60 );
		if ( $limited ) {
			return $limited;
		}
		$p   = $request->get_json_params();
		$res = Settlements::create_public_order( is_array( $p ) ? $p : array() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( $res, 201 );
	}

	public static function public_submit_lead( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limited = self::check_public_rate_limit( 'lead', 20, 60 );
		if ( $limited ) {
			return $limited;
		}
		$p   = $request->get_json_params();
		$res = Leads::submit_public( is_array( $p ) ? $p : array() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$resp = new WP_REST_Response( $res, 201 );
		$resp->header( 'Access-Control-Allow-Origin', '*' );
		return $resp;
	}

	public static function public_beacon( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limited = self::check_public_rate_limit( 'beacon', 120, 60 );
		if ( $limited ) {
			return $limited;
		}
		$p = $request->get_json_params();
		if ( ! is_array( $p ) ) {
			$p = json_decode( (string) $request->get_body(), true );
		}
		Analytics::record_beacon( is_array( $p ) ? $p : array() );
		$resp = new WP_REST_Response( array( 'ok' => true ), 202 );
		$resp->header( 'Access-Control-Allow-Origin', '*' );
		return $resp;
	}
}
