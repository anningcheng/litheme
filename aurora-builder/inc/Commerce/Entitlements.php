<?php
namespace Litheme\Commerce;

defined( 'ABSPATH' ) || exit;

/** Content access grants for members and guests. */
final class Entitlements {
	private const TYPES              = [ 'read', 'copy', 'download', 'block' ];
	private const COOKIE             = 'lt_guest_orders';
	private const MAX_COOKIE_ORDERS  = 20;
	private const COOKIE_LIFETIME    = 2592000; // 30 days.

	/**
	 * Grant an entitlement. Later expiry wins; a permanent grant is never shortened.
	 *
	 * @param int         $user_id    User id, 0 for guests.
	 * @param string      $guest_key  Order access key for guests.
	 * @param string      $type       read|copy|download|block.
	 * @param string      $key        Item key.
	 * @param int         $order_id   Order id.
	 * @param string|null $expires_at UTC mysql datetime, null for permanent.
	 */
	public static function grant( int $user_id, string $guest_key, string $type, string $key, int $order_id = 0, ?string $expires_at = null ): bool {
		global $wpdb;

		$type = strtolower( trim( $type ) );
		$key  = trim( $key );
		if ( ! in_array( $type, self::TYPES, true ) || $key === '' || mb_strlen( $key ) > 191 ) {
			return false;
		}
		if ( $user_id < 0 ) {
			return false;
		}
		if ( $user_id > 0 ) {
			if ( ! get_userdata( $user_id ) ) {
				return false;
			}
			$guest_key = '';
		} else {
			$guest_key = trim( $guest_key );
			if ( $guest_key === '' || mb_strlen( $guest_key ) > 64 ) {
				return false;
			}
		}
		if ( null !== $expires_at ) {
			$expires_at = trim( $expires_at );
			if ( $expires_at === '' ) {
				$expires_at = null;
			} elseif ( ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $expires_at ) ) {
				$ts = strtotime( $expires_at );
				if ( false === $ts ) {
					return false;
				}
				$expires_at = gmdate( 'Y-m-d H:i:s', $ts );
			}
		}

		$table      = Db::table( 'entitlements' );
		$now        = Db::now();
		$expiry_sql = null === $expires_at ? 'NULL' : $wpdb->prepare( '%s', $expires_at );

		$sql = $wpdb->prepare(
			"INSERT INTO {$table} (user_id, guest_key, item_type, item_key, order_id, expires_at, created_at)
			VALUES (%d, %s, %s, %s, %d, {$expiry_sql}, %s)
			ON DUPLICATE KEY UPDATE
				order_id = IF(
					expires_at IS NULL,
					IF( VALUES(expires_at) IS NULL, VALUES(order_id), order_id ),
					IF( VALUES(expires_at) IS NULL, VALUES(order_id), IF( VALUES(expires_at) > expires_at, VALUES(order_id), order_id ) )
				),
				expires_at = IF(
					expires_at IS NULL,
					NULL,
					IF( VALUES(expires_at) IS NULL, NULL, GREATEST( expires_at, VALUES(expires_at) ) )
				)",
			$user_id,
			$guest_key,
			$type,
			$key,
			max( 0, $order_id ),
			$now
		);

		return false !== $wpdb->query( $sql );
	}

	/**
	 * Whether the user (or the current guest via cookie) owns an unexpired grant.
	 */
	public static function has( string $type, string $key, ?int $user_id = null ): bool {
		global $wpdb;

		$type = strtolower( trim( $type ) );
		$key  = trim( $key );
		if ( ! in_array( $type, self::TYPES, true ) || $key === '' ) {
			return false;
		}

		$table = Db::table( 'entitlements' );
		$now   = Db::now();
		$uid   = null === $user_id ? get_current_user_id() : max( 0, $user_id );

		if ( $uid > 0 ) {
			return (bool) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table}
					WHERE user_id = %d AND guest_key = '' AND item_type = %s AND item_key = %s
					AND ( expires_at IS NULL OR expires_at > %s )
					LIMIT 1",
					$uid,
					$type,
					$key,
					$now
				)
			);
		}

		$keys = self::guest_keys();
		foreach ( array_chunk( $keys, 50 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$sql          = $wpdb->prepare(
				"SELECT id FROM {$table}
				WHERE user_id = 0 AND guest_key IN ({$placeholders}) AND item_type = %s AND item_key = %s
				AND ( expires_at IS NULL OR expires_at > %s )
				LIMIT 1",
				array_merge( $chunk, [ $type, $key, $now ] )
			);
			if ( $wpdb->get_var( $sql ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Remember an order's access key in the guest cookie.
	 *
	 * Keeps at most the latest 20 orders. Also updated in-memory so that the
	 * current request (and CLI tests) can read the key back via guest_keys().
	 */
	public static function remember_order( array $order ): void {
		$order_no   = isset( $order['order_no'] ) && is_scalar( $order['order_no'] ) ? trim( (string) $order['order_no'] ) : '';
		$access_key = isset( $order['access_key'] ) && is_scalar( $order['access_key'] ) ? trim( (string) $order['access_key'] ) : '';
		if ( $order_no === '' || $access_key === '' || strlen( $order_no ) > 32 || strlen( $access_key ) > 64 ) {
			return;
		}

		$map = self::guest_map();
		unset( $map[ $order_no ] );
		$map[ $order_no ] = $access_key;
		if ( count( $map ) > self::MAX_COOKIE_ORDERS ) {
			$map = array_slice( $map, -self::MAX_COOKIE_ORDERS, null, true );
		}

		$payload = wp_json_encode( $map );
		if ( ! is_string( $payload ) ) {
			return;
		}
		$_COOKIE[ self::COOKIE ] = $payload;

		if ( headers_sent() || 'cli' === PHP_SAPI ) {
			return;
		}

		$options = [
			'expires'  => time() + self::COOKIE_LIFETIME,
			'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		];
		if ( defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ) {
			$options['domain'] = COOKIE_DOMAIN;
		}
		setcookie( self::COOKIE, $payload, $options );
	}

	/**
	 * Access keys currently remembered by the visitor.
	 *
	 * @return string[]
	 */
	public static function guest_keys(): array {
		return array_values( array_unique( array_values( self::guest_map() ) ) );
	}

	/**
	 * Entitlements owned by a registered user.
	 */
	public static function for_user( int $user_id, int $limit = 50 ): array {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return [];
		}
		$limit = max( 1, min( 500, $limit ) );
		$table = Db::table( 'entitlements' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE user_id = %d AND guest_key = '' ORDER BY id DESC LIMIT %d",
				$user_id,
				$limit
			)
		);
		return array_map( [ self::class, 'format' ], $rows ?: [] );
	}

	/**
	 * Entitlements created by an order.
	 */
	public static function for_order( int $order_id ): array {
		global $wpdb;
		if ( $order_id <= 0 ) {
			return [];
		}
		$table = Db::table( 'entitlements' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE order_id = %d ORDER BY id ASC",
				$order_id
			)
		);
		return array_map( [ self::class, 'format' ], $rows ?: [] );
	}

	/**
	 * Parsed lt_guest_orders cookie map (order_no => access_key).
	 *
	 * @return array<string,string>
	 */
	private static function guest_map(): array {
		if ( empty( $_COOKIE[ self::COOKIE ] ) || ! is_string( $_COOKIE[ self::COOKIE ] ) ) {
			return [];
		}
		$raw     = wp_unslash( $_COOKIE[ self::COOKIE ] );
		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			$decoded = json_decode( rawurldecode( $raw ), true );
		}
		if ( ! is_array( $decoded ) ) {
			return [];
		}
		$map = [];
		foreach ( $decoded as $order_no => $key ) {
			if ( ! is_string( $order_no ) || ! is_string( $key ) ) {
				continue;
			}
			$order_no = trim( $order_no );
			$key      = trim( $key );
			if ( $order_no === '' || $key === '' || strlen( $order_no ) > 32 || strlen( $key ) > 64 ) {
				continue;
			}
			$map[ $order_no ] = $key;
		}
		return $map;
	}

	/**
	 * Normalise a database row.
	 */
	private static function format( $row ): array {
		$data = is_object( $row ) ? get_object_vars( $row ) : (array) $row;
		foreach ( [ 'id', 'user_id', 'order_id' ] as $key ) {
			$data[ $key ] = (int) ( $data[ $key ] ?? 0 );
		}
		$data['guest_key'] = (string) ( $data['guest_key'] ?? '' );
		$data['item_type'] = (string) ( $data['item_type'] ?? '' );
		$data['item_key']  = (string) ( $data['item_key'] ?? '' );
		return $data;
	}
}
