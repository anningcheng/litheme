<?php
namespace Litheme\Commerce;

defined( 'ABSPATH' ) || exit;

/** 供商城服务使用的事务辅助类，支持保存点嵌套。 */
final class Db {
	private static int $depth = 0;

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'lt_c_' . $name;
	}

	public static function now(): string {
		return current_time( 'mysql', true );
	}

	public static function unix( int $offset = 0 ): int {
		return time() + $offset;
	}

	/**
	 * 在数据库事务中执行回调。嵌套调用使用保存点。
	 *
	 * @template T
	 * @param callable():T $callback 回调。
	 * @return T
	 */
	public static function tx( callable $callback ): mixed {
		global $wpdb;
		$outer = self::$depth === 0;
		$name  = 'lt_sp_' . self::$depth;
		if ( $outer ) {
			$started = $wpdb->query( 'START TRANSACTION' );
			if ( false === $started ) {
				throw new \RuntimeException( '无法开启数据库事务。' );
			}
		} else {
			$wpdb->query( "SAVEPOINT $name" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部保存点名称。
		}
		++self::$depth;
		try {
			$result = $callback();
			--self::$depth;
			if ( $outer ) {
				$wpdb->query( 'COMMIT' );
			} else {
				$wpdb->query( "RELEASE SAVEPOINT $name" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部保存点名称。
			}
			return $result;
		} catch ( \Throwable $e ) {
			--self::$depth;
			if ( $outer ) {
				$wpdb->query( 'ROLLBACK' );
			} else {
				$wpdb->query( "ROLLBACK TO SAVEPOINT $name" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部保存点名称。
				$wpdb->query( "RELEASE SAVEPOINT $name" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部保存点名称。
			}
			throw $e;
		}
	}

	/** 解包服务返回值，出错时回滚外层事务。 */
	public static function ensure( mixed $value ): mixed {
		if ( is_wp_error( $value ) ) {
			throw new \RuntimeException( $value->get_error_message() );
		}
		return $value;
	}

	/** 使用 WordPress 的 CSPRNG 生成 URL 安全的随机值。 */
	public static function random( int $bytes = 16 ): string {
		return bin2hex( random_bytes( $bytes ) );
	}
}
