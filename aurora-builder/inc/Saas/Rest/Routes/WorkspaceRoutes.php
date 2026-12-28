<?php
/**
 * SaaS REST 路由组：工作空间与成员。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Routes;

use Litheme\Core\Rest as CoreRest;
use Litheme\Saas\Rest;
use Litheme\Saas\Rest\Controllers\WorkspaceController;
use Litheme\Saas\Rest\Permissions;

defined( 'ABSPATH' ) || exit;

/** 注册工作空间与成员相关路由。 */
final class WorkspaceRoutes {

	public static function register(): void {
		$ns = CoreRest::NS;

		// 工作空间
		register_rest_route(
			$ns,
			'/saas/workspaces',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => array( Rest::class, 'require_login' ),
					'callback'            => array( WorkspaceController::class, 'list_workspaces' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => array( Rest::class, 'require_login' ),
					'callback'            => array( WorkspaceController::class, 'create_workspace' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => Permissions::guard( 'viewer' ),
					'callback'            => array( WorkspaceController::class, 'get_workspace' ),
				),
				array(
					'methods'             => 'PATCH',
					'permission_callback' => Permissions::guard( 'admin' ),
					'callback'            => array( WorkspaceController::class, 'update_workspace' ),
				),
			)
		);

		// 工作空间成员
		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/members',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => Permissions::guard( 'viewer' ),
					'callback'            => array( WorkspaceController::class, 'list_members' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => Permissions::guard( 'admin' ),
					'callback'            => array( WorkspaceController::class, 'add_member' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/members/(?P<mid>\d+)',
			array(
				'methods'             => 'DELETE',
				'permission_callback' => Permissions::guard( 'admin' ),
				'callback'            => array( WorkspaceController::class, 'remove_member' ),
			)
		);
	}
}
