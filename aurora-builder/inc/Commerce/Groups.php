<?php
namespace Litheme\Commerce;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * User groups (用户分组) with optional default group and discount rate.
 *
 * A user's effective groups are: explicit meta `_lt_group_id` plus the group_id of
 * every active membership plan. `discount_rate()` only considers the explicit
 * group (falling back to the default group); membership discounts are handled by
 * Memberships::discount_rate().
 */
final class Groups {
	private static bool $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'user_register', [ self::class, 'assign_default' ], 20 );
	}

	/** @return array<int,array<string,mixed>> */
	public static function all(): array {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY sort_order ASC, id ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
		return array_map( [ self::class, 'shape' ], is_array( $rows ) ? $rows : [] );
	}

	/** @return array<string,mixed>|null */
	public static function get( int $id ): ?array {
		if ( $id <= 0 ) {
			return null;
		}
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
		return $row ? self::shape( $row ) : null;
	}

	/**
	 * Create or update a group.
	 *
	 * @param array $data id?,name,slug?,description?,badge_color?,discount_rate?,is_default?,sort_order?.
	 * @return int|WP_Error Group id.
	 */
	public static function save( array $data ): int|WP_Error {
		global $wpdb;
		$table = self::table();
		$id    = isset( $data['id'] ) ? max( 0, (int) $data['id'] ) : 0;
		if ( $id > 0 && ! self::get( $id ) ) {
			return new WP_Error( 'invalid_group', '要编辑的用户分组不存在。' );
		}

		$name = isset( $data['name'] ) && is_string( $data['name'] ) ? sanitize_text_field( trim( $data['name'] ) ) : '';
		if ( $name === '' || mb_strlen( $name ) > 80 ) {
			return new WP_Error( 'invalid_name', '请填写分组名称（1 至 80 个字）。' );
		}

		$description = isset( $data['description'] ) && is_string( $data['description'] ) ? sanitize_textarea_field( trim( $data['description'] ) ) : '';
		if ( mb_strlen( $description ) > 2000 ) {
			return new WP_Error( 'invalid_description', '分组说明最多 2000 个字。' );
		}

		$badge_color = isset( $data['badge_color'] ) && is_string( $data['badge_color'] ) ? trim( $data['badge_color'] ) : '';
		if ( $badge_color === '' ) {
			$badge_color = '#2563eb';
		}
		if ( ! preg_match( '/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/D', $badge_color ) ) {
			return new WP_Error( 'invalid_badge_color', '徽章颜色需为十六进制颜色值，例如 #2563eb。' );
		}

		$rate_raw = array_key_exists( 'discount_rate', $data ) && $data['discount_rate'] !== '' ? $data['discount_rate'] : 100;
		if ( is_int( $rate_raw ) ) {
			$discount_rate = $rate_raw;
		} elseif ( is_string( $rate_raw ) && preg_match( '/^\d{1,3}$/D', trim( $rate_raw ) ) ) {
			$discount_rate = (int) trim( $rate_raw );
		} else {
			return new WP_Error( 'invalid_discount', '折扣比例需为 1 至 100 的整数（100 表示无折扣）。' );
		}
		if ( $discount_rate < 1 || $discount_rate > 100 ) {
			return new WP_Error( 'invalid_discount', '折扣比例需为 1 至 100 的整数（100 表示无折扣）。' );
		}

		$default_raw = $data['is_default'] ?? 0;
		$is_default  = ( 1 === $default_raw || '1' === $default_raw || true === $default_raw ) ? 1 : 0;
		$sort_order  = isset( $data['sort_order'] ) ? (int) $data['sort_order'] : 0;

		$slug_raw = isset( $data['slug'] ) && is_string( $data['slug'] ) ? trim( $data['slug'] ) : '';
		$slug     = self::unique_slug( $slug_raw !== '' ? $slug_raw : $name, $id );

		$now  = Db::now();
		$row  = [
			'name'          => $name,
			'slug'          => $slug,
			'description'   => $description,
			'badge_color'   => $badge_color,
			'discount_rate' => $discount_rate,
			'is_default'    => $is_default,
			'sort_order'    => $sort_order,
			'updated_at'    => $now,
		];
		$formats = [ '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s' ];

		try {
			$saved_id = Db::tx(
				static function () use ( $wpdb, $table, $id, $row, $formats, $is_default, $now ): int {
					if ( $is_default ) {
						$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET is_default = 0, updated_at = %s WHERE is_default = 1 AND id <> %d", $now, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
					}
					if ( $id > 0 ) {
						$updated = $wpdb->update( $table, $row, [ 'id' => $id ], $formats, [ '%d' ] );
						if ( false === $updated ) {
							throw new \RuntimeException( 'update failed' );
						}
						return $id;
					}
					$row['created_at'] = $now;
					$inserted          = $wpdb->insert( $table, $row, array_merge( $formats, [ '%s' ] ) );
					if ( false === $inserted ) {
						throw new \RuntimeException( 'insert failed' );
					}
					return (int) $wpdb->insert_id;
				}
			);
		} catch ( \Throwable $e ) {
			return new WP_Error( 'group_save_failed', '保存用户分组失败，请稍后重试。' );
		}
		return $saved_id;
	}

	/**
	 * Delete a non-default group and detach it from users and membership plans.
	 * The default group is kept (returns false, no changes).
	 */
	public static function delete( int $id ): bool {
		$group = self::get( $id );
		if ( ! $group || (int) $group['is_default'] === 1 ) {
			return false;
		}
		global $wpdb;
		$table = self::table();
		$now   = Db::now();
		$plans = Db::table( 'plans' );
		try {
			$user_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s",
					'_lt_group_id',
					(string) $id
				)
			);
			Db::tx(
				static function () use ( $wpdb, $table, $plans, $id, $now ): void {
					$wpdb->delete(
						$wpdb->usermeta,
						[
							'meta_key'   => '_lt_group_id',
							'meta_value' => (string) $id,
						],
						[ '%s', '%s' ]
					);
					$wpdb->query( $wpdb->prepare( "UPDATE {$plans} SET group_id = 0, updated_at = %s WHERE group_id = %d", $now, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
					$deleted = $wpdb->delete( $table, [ 'id' => $id ], [ '%d' ] );
					if ( false === $deleted ) {
						throw new \RuntimeException( 'delete failed' );
					}
				}
			);
		} catch ( \Throwable $e ) {
			return false;
		}
		foreach ( is_array( $user_ids ) ? $user_ids : [] as $user_id ) {
			wp_cache_delete( (int) $user_id, 'user_meta' );
		}
		return true;
	}

	/** Assign a group to a user; 0 clears the explicit group. */
	public static function assign( int $user_id, int $group_id ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user instanceof \WP_User ) {
			return false;
		}
		$group_id = max( 0, $group_id );
		if ( 0 === $group_id ) {
			delete_user_meta( $user_id, '_lt_group_id' );
			return true;
		}
		if ( ! self::get( $group_id ) ) {
			return false;
		}
		update_user_meta( $user_id, '_lt_group_id', $group_id );
		return (int) get_user_meta( $user_id, '_lt_group_id', true ) === $group_id;
	}

	/**
	 * All valid group ids for a user: explicit group + active membership plan groups.
	 *
	 * @return int[]
	 */
	public static function user_groups( int $user_id ): array {
		if ( $user_id <= 0 ) {
			return [];
		}
		$ids      = [];
		$explicit = (int) get_user_meta( $user_id, '_lt_group_id', true );
		if ( $explicit > 0 ) {
			$ids[] = $explicit;
		}
		global $wpdb;
		$subs        = Db::table( 'subs' );
		$plans       = Db::table( 'plans' );
		$plan_groups = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.group_id FROM {$subs} s INNER JOIN {$plans} p ON p.id = s.plan_id WHERE s.user_id = %d AND s.status = %s AND s.expires_at > %s AND p.group_id > 0", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from Db::table().
				$user_id,
				'active',
				Db::now()
			)
		);
		foreach ( is_array( $plan_groups ) ? $plan_groups : [] as $group_id ) {
			$ids[] = (int) $group_id;
		}
		$ids = array_values( array_unique( array_filter( $ids ) ) );
		if ( empty( $ids ) ) {
			return [];
		}
		$table        = self::table();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$existing     = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE id IN ({$placeholders})", $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table + placeholder list generated internally.
		$existing     = array_map( 'intval', is_array( $existing ) ? $existing : [] );
		return array_values( array_filter( $ids, static fn( int $gid ): bool => in_array( $gid, $existing, true ) ) );
	}

	public static function in_group( int $user_id, int $group_id ): bool {
		if ( $user_id <= 0 || $group_id <= 0 ) {
			return false;
		}
		return in_array( $group_id, self::user_groups( $user_id ), true );
	}

	/** @return array<string,mixed>|null Explicit group, otherwise the default group. */
	public static function primary( int $user_id ): ?array {
		if ( $user_id <= 0 ) {
			return null;
		}
		$explicit = (int) get_user_meta( $user_id, '_lt_group_id', true );
		if ( $explicit > 0 ) {
			$group = self::get( $explicit );
			if ( $group ) {
				return $group;
			}
		}
		return self::default_group();
	}

	/** Discount rate from the explicit group, else the default group, else 100. */
	public static function discount_rate( int $user_id ): int {
		if ( $user_id <= 0 ) {
			return 100;
		}
		$group = self::primary( $user_id );
		if ( ! $group ) {
			return 100;
		}
		$rate = (int) $group['discount_rate'];
		return ( $rate >= 1 && $rate <= 100 ) ? $rate : 100;
	}

	/** user_register hook: put new users in the default group when one is configured. */
	public static function assign_default( int $user_id ): void {
		if ( $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return;
		}
		$existing = get_user_meta( $user_id, '_lt_group_id', true );
		if ( $existing !== '' && $existing !== false && (int) $existing > 0 ) {
			return;
		}
		$default = self::default_group();
		if ( $default ) {
			update_user_meta( $user_id, '_lt_group_id', (int) $default['id'] );
		}
	}

	/** @return array<string,mixed>|null */
	private static function default_group(): ?array {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( "SELECT * FROM {$table} WHERE is_default = 1 ORDER BY id ASC LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
		return $row ? self::shape( $row ) : null;
	}

	private static function table(): string {
		return Db::table( 'groups' );
	}

	/**
	 * Turn a label into a unique slug. Non-ASCII-only labels fall back to a short
	 * generated ASCII slug so the value stays URL friendly and within 80 chars.
	 */
	private static function unique_slug( string $source, int $ignore_id ): string {
		global $wpdb;
		$table = self::table();
		$slug  = sanitize_title( $source );
		if ( $slug === '' || str_contains( $slug, '%' ) ) {
			$ascii = trim( (string) preg_replace( '/%[0-9a-f]{2}/i', '', $slug ), '-_' );
			$slug  = $ascii !== '' ? $ascii : 'group-' . strtolower( Db::random( 3 ) );
		}
		$slug = trim( $slug, '-' );
		if ( $slug === '' ) {
			$slug = 'group-' . strtolower( Db::random( 3 ) );
		}
		$base      = substr( $slug, 0, 68 );
		$candidate = $base;
		for ( $i = 2; $i <= 60; $i++ ) {
			$exists = $wpdb->get_var(
				$wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s AND id <> %d LIMIT 1", $candidate, $ignore_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
			);
			if ( ! $exists ) {
				return $candidate;
			}
			$candidate = $base . '-' . $i;
		}
		$candidate = substr( $base, 0, 60 ) . '-' . strtolower( Db::random( 4 ) );
		return $candidate;
	}

	/**
	 * @param object $row Database row.
	 * @return array<string,mixed>
	 */
	private static function shape( object $row ): array {
		return [
			'id'            => (int) $row->id,
			'name'          => (string) $row->name,
			'slug'          => (string) $row->slug,
			'description'   => (string) ( $row->description ?? '' ),
			'badge_color'   => (string) $row->badge_color,
			'discount_rate' => (int) $row->discount_rate,
			'is_default'    => (int) $row->is_default,
			'sort_order'    => (int) $row->sort_order,
		];
	}
}
