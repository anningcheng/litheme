<?php
/**
 * SaaS REST 路由组：公开接口。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Routes;

use Litheme\Core\Rest as CoreRest;
use Litheme\Saas\Rest\Controllers\PublicController;

defined( 'ABSPATH' ) || exit;

/** 注册公开销售线索收集、页内收款与埋点遥测路由。 */
final class PublicRoutes {

	public static function register(): void {
		$ns = CoreRest::NS;

		// 公开销售线索收集、页内收款与埋点遥测
		register_rest_route(
			$ns,
			'/public/payment-methods',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( PublicController::class, 'public_payment_methods' ),
			)
		);

		register_rest_route(
			$ns,
			'/public/landing-orders',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => array( PublicController::class, 'public_create_landing_order' ),
			)
		);

		register_rest_route(
			$ns,
			'/public/leads',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => array( PublicController::class, 'public_submit_lead' ),
			)
		);

		register_rest_route(
			$ns,
			'/public/beacon',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => array( PublicController::class, 'public_beacon' ),
			)
		);
	}
}
