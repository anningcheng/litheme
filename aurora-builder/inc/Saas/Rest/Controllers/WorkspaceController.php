<?php
/**
 * SaaS REST 控制器：工作空间与成员。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Controllers;

use Litheme\Saas\Workspaces;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/** 处理工作空间及其成员的管理接口。 */
final class WorkspaceController {

	public static function list_workspaces(): WP_REST_Response {
		$uid = get_current_user_id();
		Workspaces::ensure_personal( $uid );
		return new WP_REST_Response( array( 'items' => Workspaces::for_user( $uid ) ), 200 );
	}

	public static function create_workspace( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();
		$res    = Workspaces::create(
			get_current_user_id(),
			(string) ( $params['name'] ?? '' ),
			(string) ( $params['defaultLocale'] ?? 'zh-CN' ),
			(string) ( $params['region'] ?? 'global' )
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( array( 'item' => $res ), 201 );
	}

	public static function get_workspace( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ws = Workspaces::get( (int) $request['wid'], get_current_user_id() );
		if ( ! $ws ) {
			return new WP_Error( 'lt_workspace_not_found', '工作空间不存在。', array( 'status' => 404 ) );
		}
		return new WP_REST_Response( array( 'item' => $ws ), 200 );
	}

	public static function update_workspace( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();
		$res    = Workspaces::update( (int) $request['wid'], $params, get_current_user_id() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( array( 'item' => $res ), 200 );
	}

	public static function list_members( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( array( 'items' => Workspaces::members( (int) $request['wid'] ) ), 200 );
	}

	public static function add_member( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();
		$res    = Workspaces::add_member(
			(int) $request['wid'],
			(string) ( $params['email'] ?? '' ),
			(string) ( $params['role'] ?? 'editor' )
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( $res, 201 );
	}

	public static function remove_member( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$res = Workspaces::remove_member( (int) $request['wid'], (int) $request['mid'] );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( array( 'deleted' => true ), 200 );
	}
}
