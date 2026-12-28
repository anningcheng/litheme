<?php
/**
 * SaaS REST 控制器：AI 原生引擎。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Controllers;

use Litheme\Saas\AiService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/** 处理 AI 能力目录、生成、改写、Token、翻译与用量账本接口。 */
final class AiController {

	public static function ai_catalog(): WP_REST_Response {
		return new WP_REST_Response( array( 'items' => AiService::compact_catalog() ), 200 );
	}

	public static function ai_generate( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$p   = $request->get_json_params();
		$p   = is_array( $p ) ? $p : array();
		$res = AiService::generate_page(
			(int) $request['wid'],
			get_current_user_id(),
			(string) ( $p['prompt'] ?? '' ),
			(string) ( $p['industry'] ?? 'SaaS' ),
			(string) ( $p['locale'] ?? 'zh-CN' ),
			(string) ( $p['tone'] ?? 'professional' ),
			(int) ( $p['landingId'] ?? 0 )
		);
		return is_wp_error( $res ) ? $res : new WP_REST_Response( $res, 200 );
	}

	public static function ai_rewrite( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$p   = $request->get_json_params();
		$p   = is_array( $p ) ? $p : array();
		$res = AiService::rewrite_node(
			(int) $request['wid'],
			get_current_user_id(),
			is_array( $p['node'] ?? null ) ? $p['node'] : array(),
			(string) ( $p['goal'] ?? 'more_conversion' ),
			(string) ( $p['locale'] ?? 'zh-CN' ),
			(int) ( $p['landingId'] ?? 0 )
		);
		return is_wp_error( $res ) ? $res : new WP_REST_Response( $res, 200 );
	}

	public static function ai_tokens( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$p   = $request->get_json_params();
		$p   = is_array( $p ) ? $p : array();
		$res = AiService::generate_tokens(
			(int) $request['wid'],
			get_current_user_id(),
			(string) ( $p['brandDesc'] ?? '' ),
			(string) ( $p['baseColor'] ?? '' ),
			(int) ( $p['landingId'] ?? 0 )
		);
		return is_wp_error( $res ) ? $res : new WP_REST_Response( $res, 200 );
	}

	public static function ai_translate( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$p   = $request->get_json_params();
		$p   = is_array( $p ) ? $p : array();
		$res = AiService::translate_landing(
			(int) $request['wid'],
			get_current_user_id(),
			(int) ( $p['landingId'] ?? 0 ),
			(string) ( $p['targetLocale'] ?? 'en-US' )
		);
		return is_wp_error( $res ) ? $res : new WP_REST_Response( $res, 200 );
	}

	public static function ai_ledger( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( array( 'items' => AiService::ledger( (int) $request['wid'] ) ), 200 );
	}
}
