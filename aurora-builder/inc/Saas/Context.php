<?php
/**
 * 请求级多租户执行上下文。
 *
 * 在 REST、预览、Tree 校验、
 * 媒体清理与 SavedBlocks 解析过程中显式维护租户隔离状态，而不污染全局状态。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

defined( 'ABSPATH' ) || exit;

final class Context {

	private static int $workspace_id  = 0;
	private static bool $landing_mode = false;

	public static function workspace_id(): int {
		return self::$workspace_id;
	}

	public static function set_workspace( int $workspace_id ): void {
		self::$workspace_id = max( 0, $workspace_id );
	}

	public static function is_landing_mode(): bool {
		return self::$landing_mode;
	}

	public static function set_landing_mode( bool $active ): void {
		self::$landing_mode = $active;
	}

	public static function reset(): void {
		self::$workspace_id = 0;
		self::$landing_mode = false;
	}

	/**
	 * 在限定作用域的租户上下文中运行回调，并在结束后恢复先前的状态。
	 *
	 * @template T
	 * @param int         $workspace_id 当前活动的工作空间 ID。
	 * @param bool        $landing_mode 是否应用严格的落地页规则。
	 * @param callable():T $callback    要运行的回调函数。
	 * @return T
	 */
	public static function run( int $workspace_id, bool $landing_mode, callable $callback ): mixed {
		$prev_ws      = self::$workspace_id;
		$prev_landing = self::$landing_mode;
		self::set_workspace( $workspace_id );
		self::set_landing_mode( $landing_mode );
		try {
			return $callback();
		} finally {
			self::$workspace_id = $prev_ws;
			self::$landing_mode = $prev_landing;
		}
	}
}
