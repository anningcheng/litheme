<?php
/**
 * SaaS REST 路由组：增长分析与 A/B 测试。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Routes;

use Litheme\Core\Rest as CoreRest;
use Litheme\Saas\Rest\Controllers\GrowthController;
use Litheme\Saas\Rest\Permissions;

defined( 'ABSPATH' ) || exit;

/** 注册第一方增长分析与 A/B 测试变体相关路由。 */
final class GrowthRoutes {

	public static function register(): void {
		$ns = CoreRest::NS;

		// 第一方增长分析
		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/analytics',
			array(
				'methods'             => 'GET',
				'permission_callback' => Permissions::guard( 'viewer' ),
				'callback'            => array( GrowthController::class, 'get_analytics' ),
			)
		);

		// A/B 测试与变体
		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/landings/(?P<lid>\d+)/ab',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => Permissions::guard( 'viewer' ),
					'callback'            => array( GrowthController::class, 'get_ab_report' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => Permissions::guard( 'editor' ),
					'callback'            => array( GrowthController::class, 'create_ab_variant' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/landings/(?P<lid>\d+)/ab/(?P<vid>\d+)/promote',
			array(
				'methods'             => 'POST',
				'permission_callback' => Permissions::guard( 'editor' ),
				'callback'            => array( GrowthController::class, 'promote_ab_winner' ),
			)
		);
	}
}
