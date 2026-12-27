<?php
/**
 * Request-scoped multi-tenant execution context.
 *
 * Keeps tenant isolation state explicit across REST, Preview, Tree validation,
 * Media sanitization and SavedBlocks resolution without polluting globals.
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
	 * Run a callback within a scoped tenant context, restoring prior state.
	 *
	 * @template T
	 * @param int         $workspace_id Active workspace ID.
	 * @param bool        $landing_mode Whether strict landing-page rules apply.
	 * @param callable():T $callback    Callback to run.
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
