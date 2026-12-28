<?php
/**
 * SaaS REST 控制器：创作者收益与结算。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Controllers;

use Litheme\Saas\Settlements;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/** 处理创作者收益概览与月度对账单接口。 */
final class BillingController {

	public static function get_earnings( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( Settlements::overview( (int) $request['wid'], get_current_user_id() ), 200 );
	}

	public static function earnings_statement( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$month = $request->get_param( 'month' );
		if ( ! is_string( $month ) || ! preg_match( '/^20\d{2}-(0[1-9]|1[0-2])$/D', $month ) ) {
			return new WP_Error( 'lt_bad_month', '请按 YYYY-MM 选择对账月份。', array( 'status' => 400 ) );
		}
		$csv = Settlements::monthly_statement( (int) $request['wid'], $month );
		return is_wp_error( $csv ) ? $csv : new WP_REST_Response( array( 'csv' => $csv ), 200, array( 'Cache-Control' => 'private, no-store' ) );
	}
}
