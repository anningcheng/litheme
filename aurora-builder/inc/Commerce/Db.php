<?php
namespace Litheme\Commerce;

defined( 'ABSPATH' ) || exit;

/** Transaction helper with savepoint nesting for commerce services. */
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
	 * Run a callback inside a database transaction. Nested calls use savepoints.
	 *
	 * @template T
	 * @param callable():T $callback Callback.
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
			$wpdb->query( "SAVEPOINT $name" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal savepoint name.
		}
		++self::$depth;
		try {
			$result = $callback();
			--self::$depth;
			if ( $outer ) {
				$wpdb->query( 'COMMIT' );
			} else {
				$wpdb->query( "RELEASE SAVEPOINT $name" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal savepoint name.
			}
			return $result;
		} catch ( \Throwable $e ) {
			--self::$depth;
			if ( $outer ) {
				$wpdb->query( 'ROLLBACK' );
			} else {
				$wpdb->query( "ROLLBACK TO SAVEPOINT $name" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal savepoint name.
				$wpdb->query( "RELEASE SAVEPOINT $name" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal savepoint name.
			}
			throw $e;
		}
	}

	/** Unwrap a service result, rolling back the surrounding transaction on error. */
	public static function ensure( mixed $value ): mixed {
		if ( is_wp_error( $value ) ) {
			throw new \RuntimeException( $value->get_error_message() );
		}
		return $value;
	}

	/** Generate URL-safe randomness using WordPress' CSPRNG. */
	public static function random( int $bytes = 16 ): string {
		return bin2hex( random_bytes( $bytes ) );
	}
}
