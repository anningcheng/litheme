<?php
/**
 * SaaS REST 控制器：增长分析与 A/B 测试。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Controllers;

use Litheme\Saas\Analytics;
use Litheme\Saas\Variants;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/** 处理第一方增长分析与 A/B 测试变体接口。 */
final class GrowthController {

	public static function get_analytics( WP_REST_Request $request ): WP_REST_Response {
		$data = Analytics::summary(
			(int) $request['wid'],
			absint( $request->get_param( 'landingId' ) ?: 0 ),
			(int) ( $request->get_param( 'days' ) ?: 30 )
		);
		return new WP_REST_Response( $data, 200 );
	}

	public static function get_ab_report( WP_REST_Request $request ): WP_REST_Response {
		$days = (int) ( $request->get_param( 'days' ) ?: 30 );
		return new WP_REST_Response( Variants::ab_report( (int) $request['wid'], (int) $request['lid'], $days ), 200 );
	}

	public static function create_ab_variant( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$p   = $request->get_json_params();
		$p   = is_array( $p ) ? $p : array();
		$res = Variants::create_ab_variant(
			(int) $request['wid'],
			(int) $request['lid'],
			get_current_user_id(),
			(string) ( $p['locale'] ?? '' ),
			(string) ( $p['label'] ?? '' )
		);
		return is_wp_error( $res ) ? $res : new WP_REST_Response( $res, 201 );
	}

	public static function promote_ab_winner( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$res = Variants::promote_winner( (int) $request['wid'], (int) $request['lid'], (int) $request['vid'], get_current_user_id() );
		return is_wp_error( $res ) ? $res : new WP_REST_Response( $res, 200 );
	}
}
