<?php
namespace Litheme\Saas\Settlements;

use Litheme\Saas\Config;

defined( 'ABSPATH' ) || exit;

/** 结算表的数据访问入口。 */
final class SettlementRepository {
	public static function table(): string {
		return Config::table( 'settlements' );
	}

	public static function clawback_pending_for_user( int $user_id ): int {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return 0;
		}
		$tbl = self::table();
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tbl ) ) !== $tbl ) {
			return 0;
		}
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COALESCE(SUM(net_amount), 0) FROM {$tbl} WHERE creator_user_id = %d AND status = 'clawback_pending'", $user_id )
		);
	}

	public static function pending_for_user( int $user_id ): int {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return 0;
		}
		$tbl = self::table();
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tbl ) ) !== $tbl ) {
			return 0;
		}
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COALESCE(SUM(net_amount), 0) FROM {$tbl} WHERE creator_user_id = %d AND status = 'pending'", $user_id )
		);
	}
}
