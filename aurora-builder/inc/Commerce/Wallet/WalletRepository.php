<?php
namespace Litheme\Commerce\Wallet;

use Litheme\Commerce\Db;

defined( 'ABSPATH' ) || exit;

/** 钱包、钱包流水、代金券与提现表的数据访问入口。 */
final class WalletRepository {
	private const TABLES = [ 'wallets', 'wallet_log', 'vouchers', 'withdrawals' ];

	public static function table( string $name ): string {
		if ( ! in_array( $name, self::TABLES, true ) ) {
			throw new \InvalidArgumentException( '未知的钱包数据表：' . $name );
		}
		return Db::table( $name );
	}

	public static function balance( int $user_id ): int {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return 0;
		}
		$wallets = self::table( 'wallets' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT balance FROM {$wallets} WHERE user_id = %d", $user_id ) );
	}

	/** @return object[] 原始钱包流水行（最新在前）。 */
	public static function transaction_rows( int $user_id, int $limit = 20, int $offset = 0 ): array {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return [];
		}
		$limit  = max( 1, min( 200, $limit ) );
		$offset = max( 0, $offset );
		$logs   = self::table( 'wallet_log' );
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$logs} WHERE user_id = %d ORDER BY id DESC LIMIT %d OFFSET %d",
				$user_id,
				$limit,
				$offset
			)
		);
		return $rows ?: [];
	}

	public static function count_transactions( int $user_id ): int {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return 0;
		}
		$logs = self::table( 'wallet_log' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$logs} WHERE user_id = %d", $user_id ) );
	}
}
