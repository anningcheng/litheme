<?php
/**
 * SaaS REST 控制器：平台管理后台审核队列。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Controllers;

use Litheme\Saas\Moderation;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/** 处理平台管理后台的审核队列查询与审核决策接口。 */
final class AdminController {

	public static function admin_list_reviews( WP_REST_Request $request ): WP_REST_Response {
		$filter = is_string( $request->get_param( 'filter' ) ) ? sanitize_key( (string) $request->get_param( 'filter' ) ) : 'pending';
		return new WP_REST_Response( array(
			'items'         => Moderation::list_queue( $filter ),
			'pendingCount'  => Moderation::pending_count(),
			'reasonOptions' => Moderation::REJECTION_REASONS,
		), 200 );
	}

	public static function admin_decide_review( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$p        = $request->get_json_params();
		$note     = is_string( $p['note'] ?? null ) ? $p['note'] : '';
		$lid      = (int) $request['lid'];
		$uid      = get_current_user_id();
		$decision = (string) $request['decision'];
		$res      = match ( $decision ) {
			'approve' => Moderation::approve( $lid, $uid, $note, $p['pendingReviewId'] ?? null ),
			'reject'  => Moderation::reject( $lid, $uid, $note ),
			'ban'     => Moderation::ban( $lid, $uid, $note ),
			default   => new WP_Error( 'invalid_decision', '无效操作。', array( 'status' => 400 ) ),
		};
		return is_wp_error( $res ) ? $res : new WP_REST_Response( $res, 200 );
	}
}
