<?php
/**
 * SaaS REST 控制器：销售线索 CRM 与 Webhook。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Controllers;

use Litheme\Saas\Leads;
use Litheme\Saas\Webhooks;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/** 处理销售线索与 Webhook 通知规则接口。 */
final class LeadsController {

	public static function list_leads( WP_REST_Request $request ): WP_REST_Response {
		$res = Leads::list_for_workspace(
			(int) $request['wid'],
			array(
				'landingId' => $request->get_param( 'landingId' ),
				'status'    => $request->get_param( 'status' ),
				'search'    => $request->get_param( 'search' ),
				'limit'     => $request->get_param( 'limit' ) ?: 50,
				'offset'    => $request->get_param( 'offset' ) ?: 0,
			)
		);
		return new WP_REST_Response( $res, 200 );
	}

	public static function update_lead( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$p   = $request->get_json_params();
		$res = Leads::update( (int) $request['wid'], (int) $request['lead_id'], is_array( $p ) ? $p : array() );
		return is_wp_error( $res ) ? $res : new WP_REST_Response( array( 'item' => $res ), 200 );
	}

	public static function delete_lead( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ok = Leads::delete( (int) $request['wid'], (int) $request['lead_id'] );
		return $ok ? new WP_REST_Response( array( 'deleted' => true ), 200 ) : new WP_Error( 'lt_lead_not_found', '线索不存在。', array( 'status' => 404 ) );
	}

	public static function list_webhooks( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( array( 'items' => Webhooks::list_for_workspace( (int) $request['wid'] ) ), 200 );
	}

	public static function create_webhook( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$p   = $request->get_json_params();
		$res = Webhooks::create( (int) $request['wid'], is_array( $p ) ? $p : array() );
		return is_wp_error( $res ) ? $res : new WP_REST_Response( array( 'item' => $res ), 201 );
	}

	public static function delete_webhook( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ok = Webhooks::delete( (int) $request['wid'], (int) $request['wh_id'] );
		return $ok ? new WP_REST_Response( array( 'deleted' => true ), 200 ) : new WP_Error( 'lt_webhook_not_found', '通知规则不存在。', array( 'status' => 404 ) );
	}
}
