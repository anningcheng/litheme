<?php
namespace Litheme\Saas\Workspaces;

use Litheme\Saas\Config;

defined( 'ABSPATH' ) || exit;

/** 工作空间及其成员表的数据访问入口。 */
final class WorkspaceRepository {
	private const TABLES = [ 'workspaces', 'workspace_members', 'landings', 'ai_ledger' ];

	public static function table( string $name ): string {
		if ( ! in_array( $name, self::TABLES, true ) ) {
			throw new \InvalidArgumentException( '未知的工作空间数据表：' . $name );
		}
		return Config::table( $name );
	}

	/** 按 ID 读取工作空间原始行。 */
	public static function find_row( int $workspace_id ): ?object {
		global $wpdb;
		if ( $workspace_id <= 0 ) {
			return null;
		}
		$ws_table = self::table( 'workspaces' );
		$row      = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$ws_table} WHERE id = %d", $workspace_id ) );
		return $row ?: null;
	}

	/** @return object[] 用户所属的活跃工作空间及成员角色。 */
	public static function for_user_rows( int $user_id ): array {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return [];
		}
		$ws_table  = self::table( 'workspaces' );
		$mem_table = self::table( 'workspace_members' );
		$rows      = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT w.*, m.role AS member_role
				 FROM {$ws_table} w
				 INNER JOIN {$mem_table} m ON m.workspace_id = w.id
				 WHERE m.user_id = %d AND m.status = 'active' AND w.status != 'deleted'
				 ORDER BY FIELD(m.role, 'owner', 'admin', 'editor', 'viewer'), w.id ASC",
				$user_id
			)
		);
		return $rows ?: [];
	}
}
