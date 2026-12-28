<?php
/**
 * SaaS REST 路由组：AI 原生引擎。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Routes;

use Litheme\Core\Rest as CoreRest;
use Litheme\Saas\Rest;
use Litheme\Saas\Rest\Controllers\AiController;
use Litheme\Saas\Rest\Permissions;

defined( 'ABSPATH' ) || exit;

/** 注册 AI 能力目录与工作空间 AI 接口路由。 */
final class AiRoutes {

	public static function register(): void {
		$ns = CoreRest::NS;

		// AI 原生引擎
		register_rest_route(
			$ns,
			'/saas/ai/catalog',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( Rest::class, 'require_login' ),
				'callback'            => array( AiController::class, 'ai_catalog' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/ai/generate',
			array(
				'methods'             => 'POST',
				'permission_callback' => Permissions::guard( 'editor' ),
				'callback'            => array( AiController::class, 'ai_generate' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/ai/rewrite',
			array(
				'methods'             => 'POST',
				'permission_callback' => Permissions::guard( 'editor' ),
				'callback'            => array( AiController::class, 'ai_rewrite' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/ai/tokens',
			array(
				'methods'             => 'POST',
				'permission_callback' => Permissions::guard( 'editor' ),
				'callback'            => array( AiController::class, 'ai_tokens' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/ai/translate',
			array(
				'methods'             => 'POST',
				'permission_callback' => Permissions::guard( 'editor' ),
				'callback'            => array( AiController::class, 'ai_translate' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/ai/ledger',
			array(
				'methods'             => 'GET',
				'permission_callback' => Permissions::guard( 'viewer' ),
				'callback'            => array( AiController::class, 'ai_ledger' ),
			)
		);
	}
}
