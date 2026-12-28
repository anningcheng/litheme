<?php
/**
 * SaaS REST 控制器：落地页与静态发布。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Controllers;

use Litheme\Saas\Landings;
use Litheme\Saas\Moderation;
use Litheme\Saas\StaticCompiler;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/** 处理落地页增删改查、复制以及静态发布与回滚接口。 */
final class LandingController {

	public static function list_landings( WP_REST_Request $request ): WP_REST_Response {
		$wid    = (int) $request['wid'];
		if ( 'options' === $request->get_param( 'fields' ) ) {
			return new WP_REST_Response( array( 'items' => Landings::options( $wid ) ), 200 );
		}
		$search = is_string( $request->get_param( 'search' ) ) ? (string) $request->get_param( 'search' ) : '';
		$status = is_string( $request->get_param( 'status' ) ) ? (string) $request->get_param( 'status' ) : '';
		return new WP_REST_Response(
			Landings::list_for_workspace( $wid, $search, $status, (int) ( $request->get_param( 'limit' ) ?? 200 ), (int) $request->get_param( 'offset' ) ),
			200
		);
	}

	public static function create_landing( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();
		$res    = Landings::create( (int) $request['wid'], get_current_user_id(), $params );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( array( 'item' => $res ), 201 );
	}

	public static function get_landing( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$item = Landings::get( (int) $request['lid'], (int) $request['wid'] );
		if ( ! $item ) {
			return new WP_Error( 'lt_landing_not_found', '落地页不存在。', array( 'status' => 404 ) );
		}
		return new WP_REST_Response( array( 'item' => $item ), 200 );
	}

	public static function update_landing( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();
		$res    = Landings::update( (int) $request['wid'], (int) $request['lid'], $params );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( array( 'item' => $res ), 200 );
	}

	public static function delete_landing( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ok = Landings::delete( (int) $request['wid'], (int) $request['lid'] );
		if ( ! $ok ) {
			return new WP_Error( 'lt_landing_not_found', '落地页不存在。', array( 'status' => 404 ) );
		}
		return new WP_REST_Response( array( 'deleted' => true ), 200 );
	}

	public static function duplicate_landing( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$res = Landings::duplicate( (int) $request['wid'], (int) $request['lid'], get_current_user_id() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( array( 'item' => $res ), 201 );
	}

	public static function list_releases( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response(
			array( 'items' => StaticCompiler::list_releases( (int) $request['wid'], (int) $request['lid'] ) ),
			200
		);
	}

	public static function publish_release( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$res = Moderation::submit_or_publish( (int) $request['wid'], (int) $request['lid'], get_current_user_id() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = ! empty( $res['submittedForReview'] ) ? 202 : 201;
		return new WP_REST_Response( array( 'item' => $res ), $code );
	}

	public static function rollback_release( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$res = StaticCompiler::rollback( (int) $request['wid'], (int) $request['lid'], (int) $request['rid'] );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( $res, 200 );
	}
}
