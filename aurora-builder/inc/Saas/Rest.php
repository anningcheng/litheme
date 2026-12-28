<?php
/**
 * SaaS 落地页平台的 REST API 端点。
 *
 * 命名空间：litheme/v1/saas/*
 * 每个工作空间范围的端点都会在访问数据前强制执行 Workspaces::can() RBAC 校验。
 *
 * 本类保留启动入口、路由组合注册与对外兼容方法；
 * 各资源域路由组位于 Rest\Routes\*，回调处理器位于 Rest\Controllers\*。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use Litheme\Saas\Rest\Controllers\PublicController;
use Litheme\Saas\Rest\Permissions;
use Litheme\Saas\Rest\Routes\AdminRoutes;
use Litheme\Saas\Rest\Routes\AiRoutes;
use Litheme\Saas\Rest\Routes\BillingRoutes;
use Litheme\Saas\Rest\Routes\GrowthRoutes;
use Litheme\Saas\Rest\Routes\LandingRoutes;
use Litheme\Saas\Rest\Routes\LeadsRoutes;
use Litheme\Saas\Rest\Routes\MediaRoutes;
use Litheme\Saas\Rest\Routes\PublicRoutes;
use Litheme\Saas\Rest\Routes\TemplateRoutes;
use Litheme\Saas\Rest\Routes\WorkspaceRoutes;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Rest {

	public static function boot(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * 注册全部 SaaS REST 路由（按原实现顺序依次调用各资源域路由组）。
	 */
	public static function register_routes(): void {
		// 平台管理后台就绪检查：先于 SaaS 总开关注册。
		AdminRoutes::register_readiness();
		if ( ! Config::enabled() ) {
			return;
		}

		WorkspaceRoutes::register();
		LandingRoutes::register();
		AiRoutes::register();
		LeadsRoutes::register();
		GrowthRoutes::register();
		BillingRoutes::register();
		AdminRoutes::register_reviews();
		PublicRoutes::register();
		TemplateRoutes::register();
		MediaRoutes::register();
	}

	public static function require_login(): true|WP_Error {
		return Permissions::require_login();
	}

	public static function require_admin(): true|WP_Error {
		return Permissions::require_admin();
	}

	/**
	 * 公开接口限流校验（保留兼容委托，供 Router 等外部调用）。
	 */
	public static function check_public_rate_limit( string $bucket, int $max_hits, int $window = 60 ): ?WP_Error {
		return PublicController::check_public_rate_limit( $bucket, $max_hits, $window );
	}
}
