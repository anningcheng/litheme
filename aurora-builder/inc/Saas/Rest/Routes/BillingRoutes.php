<?php
/**
 * SaaS REST 路由组：创作者收益与结算。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Routes;

use Litheme\Core\Rest as CoreRest;
use Litheme\Saas\Rest\Controllers\BillingController;
use Litheme\Saas\Rest\Permissions;

defined( 'ABSPATH' ) || exit;

/** 注册创作者收益与月度对账单相关路由。 */
final class BillingRoutes {

	public static function register(): void {
		$ns = CoreRest::NS;

		// 创作者收益与结算
		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/earnings',
			array(
				'methods'             => 'GET',
				'permission_callback' => Permissions::guard( 'viewer' ),
				'callback'            => array( BillingController::class, 'get_earnings' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/earnings/statement',
			array(
				'methods'             => 'GET',
				'permission_callback' => Permissions::guard( 'owner' ),
				'callback'            => array( BillingController::class, 'earnings_statement' ),
			)
		);
	}
}
