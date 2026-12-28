<?php
namespace Litheme\Saas\Landings;

use Litheme\Saas\Config;

defined( 'ABSPATH' ) || exit;

/** 落地页、线索、变体与发布记录的数据访问入口。 */
final class LandingRepository {
	private const TABLES = [ 'landings', 'leads', 'variants', 'releases' ];

	public static function table( string $name ): string {
		if ( ! in_array( $name, self::TABLES, true ) ) {
			throw new \InvalidArgumentException( '未知的落地页数据表：' . $name );
		}
		return Config::table( $name );
	}

	public static function find_row( int $landing_id, int $workspace_id = 0 ): ?object {
		global $wpdb;
		if ( $landing_id <= 0 ) {
			return null;
		}
		$table = self::table( 'landings' );
		if ( $workspace_id > 0 ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND workspace_id = %d LIMIT 1", $landing_id, $workspace_id ) );
		} else {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $landing_id ) );
		}
		return $row ?: null;
	}

	public static function find_by_slug_row( string $slug ): ?object {
		global $wpdb;
		$slug = sanitize_title( $slug );
		if ( '' === $slug ) {
			return null;
		}
		$table = self::table( 'landings' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE slug = %s LIMIT 1", $slug ) );
		return $row ?: null;
	}
}
