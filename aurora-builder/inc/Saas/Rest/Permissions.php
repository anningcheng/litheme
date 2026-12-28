<?php
/**
 * SaaS REST 公共权限校验回调。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest;

use Litheme\Saas\Context;
use Litheme\Saas\Workspaces;
use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/** 提供登录、管理员与工作空间 RBAC 角色三类权限校验回调。 */
final class Permissions {

	public static function require_login(): true|WP_Error {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'lt_unauthorized', '请先登录。', array( 'status' => 401 ) );
		}
		return true;
	}

	public static function require_admin(): true|WP_Error {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'lt_unauthorized', '请先登录。', array( 'status' => 401 ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'lt_forbidden', '需要管理员权限。', array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * 构建工作空间 RBAC 权限校验回调。
	 *
	 * @return callable(WP_REST_Request): (true|WP_Error)
	 */
	public static function guard( string $min_role ): callable {
		return static function ( WP_REST_Request $request ) use ( $min_role ): true|WP_Error {
			if ( ! is_user_logged_in() ) {
				return new WP_Error( 'lt_unauthorized', '请先登录。', array( 'status' => 401 ) );
			}
			$wid = (int) $request['wid'];
			if ( $wid <= 0 || ! Workspaces::can( $wid, get_current_user_id(), $min_role ) ) {
				return new WP_Error( 'lt_workspace_forbidden', '你没有权限访问该工作空间。', array( 'status' => 403 ) );
			}
			Context::set_workspace( $wid );
			Context::set_landing_mode( true );
			return true;
		};
	}
}
