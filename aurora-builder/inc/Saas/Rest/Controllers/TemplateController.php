<?php
/**
 * SaaS REST 控制器：模板库。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Controllers;

use Litheme\Saas\Templates;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/** 处理模板保存、列表、预览与克隆到工作空间接口。 */
final class TemplateController {

	public static function save_template( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_json_params();
		$res    = Templates::save_from_landing( is_array( $params ) ? $params : array() );
		return is_wp_error( $res ) ? $res : new WP_REST_Response( array( 'item' => $res ), 201 );
	}

	public static function list_templates( WP_REST_Request $request ): WP_REST_Response {
		$category = is_string( $request->get_param( 'category' ) ) ? (string) $request->get_param( 'category' ) : '';
		$search   = is_string( $request->get_param( 'search' ) ) ? (string) $request->get_param( 'search' ) : '';
		return new WP_REST_Response( array( 'items' => Templates::list_all( $category, $search ) ), 200 );
	}

	public static function preview_template( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$res = Templates::preview( (int) $request['tid'], (int) $request['wid'] );
		return is_wp_error( $res ) ? $res : new WP_REST_Response( array( 'html' => $res ), 200 );
	}

	public static function clone_template( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();
		$tpl_id = (int) ( $params['templateId'] ?? 0 );
		$name   = isset( $params['name'] ) ? (string) $params['name'] : '';
		$slug   = trim( (string) ( $params['slug'] ?? '' ) );
		$brand  = sanitize_text_field( (string) ( $params['brandName'] ?? '' ) );
		$res    = Templates::clone_to_workspace( $tpl_id, (int) $request['wid'], get_current_user_id(), $name, $slug, $brand );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( array( 'item' => $res ), 201 );
	}
}
