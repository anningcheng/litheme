<?php
namespace Litheme\Commerce;

use Litheme\Core\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/** User follow graph (follower → following) stored in the lt_c_follows table. */
final class Follows {
	private static bool $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'deleted_user', [ self::class, 'cleanup_user' ] );
	}

	public static function enabled(): bool {
		return (string) Settings::get( 'social_follow', '1' ) === '1';
	}

	/**
	 * Follow a user. Idempotent: following an already followed user returns true.
	 *
	 * @return bool|WP_Error
	 */
	public static function follow( int $follower, int $following ): bool|WP_Error {
		if ( ! self::enabled() ) {
			return new WP_Error( 'follow_disabled', '关注功能暂未开启。' );
		}
		$valid = self::validate_pair( $follower, $following );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		global $wpdb;
		$table  = self::table();
		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE follower_id = %d AND following_id = %d LIMIT 1", $follower, $following ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
		if ( $exists ) {
			return true;
		}
		$previous = $wpdb->suppress_errors( true );
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$table} (follower_id, following_id, created_at) VALUES (%d, %d, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
				$follower,
				$following,
				Db::now()
			)
		);
		$wpdb->suppress_errors( $previous );
		if ( false === $inserted ) {
			return new WP_Error( 'follow_failed', '关注失败，请稍后重试。' );
		}
		return true;
	}

	public static function unfollow( int $follower, int $following ): bool {
		if ( $follower <= 0 || $following <= 0 || $follower === $following ) {
			return false;
		}
		global $wpdb;
		$deleted = $wpdb->delete(
			self::table(),
			[
				'follower_id'  => $follower,
				'following_id' => $following,
			],
			[ '%d', '%d' ]
		);
		return false !== $deleted;
	}

	public static function is_following( int $follower, int $following ): bool {
		if ( $follower <= 0 || $following <= 0 || $follower === $following ) {
			return false;
		}
		global $wpdb;
		$table = self::table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE follower_id = %d AND following_id = %d LIMIT 1", $follower, $following ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
	}

	/**
	 * Toggle follow state.
	 *
	 * @return bool|WP_Error New state (true = now following), or error.
	 */
	public static function toggle( int $follower, int $following ): bool|WP_Error {
		if ( ! self::enabled() ) {
			return new WP_Error( 'follow_disabled', '关注功能暂未开启。' );
		}
		$valid = self::validate_pair( $follower, $following );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		if ( self::is_following( $follower, $following ) ) {
			return self::unfollow( $follower, $following ) ? false : new WP_Error( 'unfollow_failed', '取消关注失败，请稍后重试。' );
		}
		$result = self::follow( $follower, $following );
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Users that $user_id follows.
	 *
	 * @return array<int,array{id:int,name:string,avatar:string,bio:string,is_following:bool}>
	 */
	public static function following( int $user_id, int $limit = 20, int $offset = 0 ): array {
		if ( $user_id <= 0 ) {
			return [];
		}
		global $wpdb;
		$table  = self::table();
		$limit  = max( 1, min( 100, $limit ) );
		$offset = max( 0, $offset );
		$ids    = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT following_id FROM {$table} WHERE follower_id = %d ORDER BY created_at DESC, following_id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
				$user_id,
				$limit,
				$offset
			)
		);
		return self::shape_list( array_map( 'intval', is_array( $ids ) ? $ids : [] ) );
	}

	/**
	 * Users that follow $user_id.
	 *
	 * @return array<int,array{id:int,name:string,avatar:string,bio:string,is_following:bool}>
	 */
	public static function followers( int $user_id, int $limit = 20, int $offset = 0 ): array {
		if ( $user_id <= 0 ) {
			return [];
		}
		global $wpdb;
		$table  = self::table();
		$limit  = max( 1, min( 100, $limit ) );
		$offset = max( 0, $offset );
		$ids    = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT follower_id FROM {$table} WHERE following_id = %d ORDER BY created_at DESC, follower_id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
				$user_id,
				$limit,
				$offset
			)
		);
		return self::shape_list( array_map( 'intval', is_array( $ids ) ? $ids : [] ) );
	}

	public static function count_following( int $user_id ): int {
		if ( $user_id <= 0 ) {
			return 0;
		}
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE follower_id = %d", $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
	}

	public static function count_followers( int $user_id ): int {
		if ( $user_id <= 0 ) {
			return 0;
		}
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE following_id = %d", $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
	}

	/**
	 * Suggested users to follow: excludes self and already followed users, non-admins first.
	 *
	 * @return array<int,array{id:int,name:string,avatar:string,bio:string,is_following:bool}>
	 */
	public static function suggestions( int $user_id, int $limit = 6 ): array {
		$limit = max( 1, min( 50, $limit ) );
		if ( $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return [];
		}
		$exclude_ids = array_values( array_unique( array_merge( [ $user_id ], self::following_ids( $user_id ) ) ) );
		$users       = get_users(
			[
				'role__not_in' => [ 'administrator' ],
				'exclude'      => $exclude_ids,
				'number'       => $limit,
				'orderby'      => 'ID',
				'order'        => 'DESC',
				'fields'       => 'all',
			]
		);
		$users = is_array( $users ) ? $users : [];
		if ( count( $users ) < $limit ) {
			$taken = array_merge( $exclude_ids, array_map( static fn( $u ): int => (int) $u->ID, $users ) );
			$fill  = get_users(
				[
					'exclude' => $taken,
					'number'  => $limit - count( $users ),
					'orderby' => 'ID',
					'order'   => 'DESC',
					'fields'  => 'all',
				]
			);
			if ( is_array( $fill ) ) {
				$users = array_merge( $users, $fill );
			}
		}
		return self::shape_users( $users );
	}

	/** Remove follow rows when a user is deleted. */
	public static function cleanup_user( int $user_id ): void {
		if ( $user_id <= 0 ) {
			return;
		}
		global $wpdb;
		$table = self::table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE follower_id = %d OR following_id = %d", $user_id, $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
	}

	private static function table(): string {
		return Db::table( 'follows' );
	}

	/** @return bool|WP_Error */
	private static function validate_pair( int $follower, int $following ): bool|WP_Error {
		if ( $follower <= 0 || $following <= 0 ) {
			return new WP_Error( 'invalid_user', '用户不存在。' );
		}
		if ( $follower === $following ) {
			return new WP_Error( 'self_follow', '不能关注自己。' );
		}
		if ( ! get_userdata( $follower ) || ! get_userdata( $following ) ) {
			return new WP_Error( 'invalid_user', '用户不存在。' );
		}
		return true;
	}

	/** @return int[] */
	private static function following_ids( int $user_id ): array {
		global $wpdb;
		$table = self::table();
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT following_id FROM {$table} WHERE follower_id = %d", $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
		return array_map( 'intval', is_array( $ids ) ? $ids : [] );
	}

	/**
	 * Which of $ids does $viewer follow?
	 *
	 * @param int[] $ids Candidate ids.
	 * @return array<int,bool>
	 */
	private static function following_set( int $viewer, array $ids ): array {
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( $viewer <= 0 || empty( $ids ) ) {
			return [];
		}
		global $wpdb;
		$table        = self::table();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows         = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT following_id FROM {$table} WHERE follower_id = %d AND following_id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table + placeholder list generated internally.
				array_merge( [ $viewer ], $ids )
			)
		);
		$set = [];
		foreach ( is_array( $rows ) ? $rows : [] as $id ) {
			$set[ (int) $id ] = true;
		}
		return $set;
	}

	/**
	 * @param int[] $ids Ordered user ids.
	 * @return array<int,array{id:int,name:string,avatar:string,bio:string,is_following:bool}>
	 */
	private static function shape_list( array $ids ): array {
		$ids = array_values( array_filter( $ids ) );
		if ( empty( $ids ) ) {
			return [];
		}
		$viewer = get_current_user_id();
		$set    = self::following_set( $viewer, $ids );
		$out    = [];
		foreach ( $ids as $id ) {
			$out[] = self::shape_person( $id, isset( $set[ $id ] ) );
		}
		return $out;
	}

	/**
	 * @param \WP_User[] $users
	 * @return array<int,array{id:int,name:string,avatar:string,bio:string,is_following:bool}>
	 */
	private static function shape_users( array $users ): array {
		$ids = array_map( static fn( $u ): int => (int) $u->ID, $users );
		if ( empty( $ids ) ) {
			return [];
		}
		$viewer = get_current_user_id();
		$set    = self::following_set( $viewer, $ids );
		$out    = [];
		foreach ( $users as $user ) {
			$id    = (int) $user->ID;
			$out[] = self::shape_person( $id, isset( $set[ $id ] ) );
		}
		return $out;
	}

	/** @return array{id:int,name:string,avatar:string,bio:string,is_following:bool} */
	private static function shape_person( int $id, bool $is_following ): array {
		$user   = get_userdata( $id );
		$avatar = $user && get_option( 'show_avatars' ) ? (string) get_avatar_url( $id, [ 'size' => 96 ] ) : '';
		return [
			'id'           => $id,
			'name'         => $user instanceof \WP_User ? wp_specialchars_decode( $user->display_name, ENT_QUOTES ) : '已注销用户',
			'avatar'       => $avatar,
			'bio'          => $user instanceof \WP_User ? trim( wp_strip_all_tags( (string) $user->description ) ) : '',
			'is_following' => $is_following,
		];
	}
}
