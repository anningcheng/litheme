<?php
/**
 * SaaS REST 路由组：销售线索 CRM 与 Webhook。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Routes;

use Litheme\Core\Rest as CoreRest;
use Litheme\Saas\Rest\Controllers\LeadsController;
use Litheme\Saas\Rest\Permissions;

defined( 'ABSPATH' ) || exit;

/** 注册销售线索与 Webhook 通知规则相关路由。 */
final class LeadsRoutes {

	public static function register(): void {
		$ns = CoreRest::NS;

		// 销售线索 CRM 与 Webhook
		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/leads',
			array(
				'methods'             => 'GET',
				'permission_callback' => Permissions::guard( 'viewer' ),
				'callback'            => array( LeadsController::class, 'list_leads' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/leads/(?P<lead_id>\d+)',
			array(
				array(
					'methods'             => 'PATCH',
					'permission_callback' => Permissions::guard( 'editor' ),
					'callback'            => array( LeadsController::class, 'update_lead' ),
				),
				array(
					'methods'             => 'DELETE',
					'permission_callback' => Permissions::guard( 'editor' ),
					'callback'            => array( LeadsController::class, 'delete_lead' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/webhooks',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => Permissions::guard( 'viewer' ),
					'callback'            => array( LeadsController::class, 'list_webhooks' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => Permissions::guard( 'admin' ),
					'callback'            => array( LeadsController::class, 'create_webhook' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/webhooks/(?P<wh_id>\d+)',
			array(
				'methods'             => 'DELETE',
				'permission_callback' => Permissions::guard( 'admin' ),
				'callback'            => array( LeadsController::class, 'delete_webhook' ),
			)
		);
	}
}
