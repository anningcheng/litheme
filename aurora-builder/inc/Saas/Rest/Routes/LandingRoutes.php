<?php
/**
 * SaaS REST 路由组：落地页与静态发布。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Routes;

use Litheme\Core\Rest as CoreRest;
use Litheme\Saas\Rest\Controllers\LandingController;
use Litheme\Saas\Rest\Permissions;

defined( 'ABSPATH' ) || exit;

/** 注册落地页、静态发布与回滚相关路由。 */
final class LandingRoutes {

	public static function register(): void {
		$ns = CoreRest::NS;

		// 落地页
		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/landings',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => Permissions::guard( 'viewer' ),
					'callback'            => array( LandingController::class, 'list_landings' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => Permissions::guard( 'editor' ),
					'callback'            => array( LandingController::class, 'create_landing' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/landings/(?P<lid>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => Permissions::guard( 'viewer' ),
					'callback'            => array( LandingController::class, 'get_landing' ),
				),
				array(
					'methods'             => 'PATCH',
					'permission_callback' => Permissions::guard( 'editor' ),
					'callback'            => array( LandingController::class, 'update_landing' ),
				),
				array(
					'methods'             => 'DELETE',
					'permission_callback' => Permissions::guard( 'editor' ),
					'callback'            => array( LandingController::class, 'delete_landing' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/landings/(?P<lid>\d+)/duplicate',
			array(
				'methods'             => 'POST',
				'permission_callback' => Permissions::guard( 'editor' ),
				'callback'            => array( LandingController::class, 'duplicate_landing' ),
			)
		);

		// 静态发布与回滚
		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/landings/(?P<lid>\d+)/releases',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => Permissions::guard( 'viewer' ),
					'callback'            => array( LandingController::class, 'list_releases' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => Permissions::guard( 'editor' ),
					'callback'            => array( LandingController::class, 'publish_release' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/landings/(?P<lid>\d+)/releases/(?P<rid>\d+)/rollback',
			array(
				'methods'             => 'POST',
				'permission_callback' => Permissions::guard( 'editor' ),
				'callback'            => array( LandingController::class, 'rollback_release' ),
			)
		);
	}
}
