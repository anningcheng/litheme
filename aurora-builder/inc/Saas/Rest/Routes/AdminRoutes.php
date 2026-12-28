<?php
/**
 * SaaS REST 路由组：平台管理后台。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Routes;

use Litheme\Core\Rest as CoreRest;
use Litheme\Saas\Config;
use Litheme\Saas\Rest;
use Litheme\Saas\Rest\Controllers\AdminController;

defined( 'ABSPATH' ) || exit;

/** 注册平台管理后台就绪检查与审核队列路由。 */
final class AdminRoutes {

	/** 注册就绪检查路由（先于 SaaS 总开关判断，始终注册）。 */
	public static function register_readiness(): void {
		$ns = CoreRest::NS;

		register_rest_route(
			$ns,
			'/saas/admin/readiness',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( Rest::class, 'require_admin' ),
				'callback'            => array( Config::class, 'readiness' ),
			)
		);
	}

	/** 注册平台管理后台审核队列路由。 */
	public static function register_reviews(): void {
		$ns = CoreRest::NS;

		// 平台管理后台审核队列
		register_rest_route(
			$ns,
			'/saas/admin/reviews',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( Rest::class, 'require_admin' ),
				'callback'            => array( AdminController::class, 'admin_list_reviews' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/admin/reviews/(?P<lid>\d+)/(?P<decision>approve|reject|ban)',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( Rest::class, 'require_admin' ),
				'callback'            => array( AdminController::class, 'admin_decide_review' ),
			)
		);
	}
}
