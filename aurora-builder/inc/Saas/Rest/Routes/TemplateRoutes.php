<?php
/**
 * SaaS REST 路由组：模板库。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Routes;

use Litheme\Core\Rest as CoreRest;
use Litheme\Saas\Rest;
use Litheme\Saas\Rest\Controllers\TemplateController;
use Litheme\Saas\Rest\Permissions;

defined( 'ABSPATH' ) || exit;

/** 注册模板保存、列表、预览与克隆相关路由。 */
final class TemplateRoutes {

	public static function register(): void {
		$ns = CoreRest::NS;

		// 模板库
		register_rest_route(
			$ns,
			'/saas/templates/from-landing',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( Rest::class, 'require_admin' ),
				'callback'            => array( TemplateController::class, 'save_template' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/templates',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( Rest::class, 'require_login' ),
				'callback'            => array( TemplateController::class, 'list_templates' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/templates/(?P<tid>\d+)/preview',
			array(
				'methods'             => 'GET',
				'permission_callback' => Permissions::guard( 'viewer' ),
				'callback'            => array( TemplateController::class, 'preview_template' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/landings/from-template',
			array(
				'methods'             => 'POST',
				'permission_callback' => Permissions::guard( 'editor' ),
				'callback'            => array( TemplateController::class, 'clone_template' ),
			)
		);
	}
}
