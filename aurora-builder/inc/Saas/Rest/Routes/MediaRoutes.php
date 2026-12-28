<?php
/**
 * SaaS REST 路由组：租户隔离的媒体库。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Routes;

use Litheme\Core\Rest as CoreRest;
use Litheme\Saas\Rest\Controllers\MediaController;
use Litheme\Saas\Rest\Permissions;

defined( 'ABSPATH' ) || exit;

/** 注册媒体列表、上传与删除相关路由。 */
final class MediaRoutes {

	public static function register(): void {
		$ns = CoreRest::NS;

		// 租户隔离的媒体库
		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/media',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => Permissions::guard( 'viewer' ),
					'callback'            => array( MediaController::class, 'list_media' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => Permissions::guard( 'editor' ),
					'callback'            => array( MediaController::class, 'upload_media' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/media/(?P<mid>\d+)',
			array(
				'methods'             => 'DELETE',
				'permission_callback' => Permissions::guard( 'editor' ),
				'callback'            => array( MediaController::class, 'delete_media' ),
			)
		);
	}
}
