<?php
/**
 * Multi-tenant Workspace & RBAC membership service.
 *
 * Role hierarchy: viewer (10) < editor (20) < admin (30) < owner (40).
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use Litheme\Commerce\Db;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Workspaces {

	private const ROLE_RANK = array(
		'viewer' => 10,
		'editor' => 20,
		'admin'  => 30,
		'owner'  => 40,
	);

	public static function boot(): void {
		// Workspaces are created lazily on first SaaS access or via REST.
	}

	/**
	 * Compare role rank against minimum required role.
	 */
	public static function role_allows( ?string $actual, string $required ): bool {
		if ( null === $actual || ! isset( self::ROLE_RANK[ $actual ], self::ROLE_RANK[ $required ] ) ) {
			return false;
		}
		return self::ROLE_RANK[ $actual ] >= self::ROLE_RANK[ $required ];
	}

	/**
	 * The first active workspace owned by this user is their personal workspace.
	 * A team invitation must never redirect the user's purchases to another owner.
	 *
	 * @return array|WP_Error
	 */
	public static function ensure_personal( int $user_id ): array|WP_Error {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return new WP_Error( 'lt_unauthorized', '请先登录账号。', array( 'status' => 401 ) );
		}
		$table = Config::table( 'workspaces' );
		$sql   = $wpdb->prepare(
			"SELECT * FROM {$table} WHERE owner_user_id = %d AND status = 'active' ORDER BY id LIMIT 1", $user_id
		);
		$personal = $wpdb->get_row( $sql );
		if ( $personal ) {
			return self::format( $personal, 'owner' );
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return new WP_Error( 'lt_user_not_found', '用户不存在。', array( 'status' => 404 ) );
		}
		$display = trim( (string) $user->display_name );
		$name    = '' !== $display ? $display . ' 的工作空间' : '我的工作空间';
		try {
			return Db::tx(
				static function () use ( $wpdb, $user_id, $sql, $name ) {
					// Serialize first access from the storefront and the workspace dashboard.
					if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE ID = %d FOR UPDATE", $user_id ) ) ) {
						throw new \RuntimeException( '无法锁定工作空间所有者。' );
					}
					$existing = $wpdb->get_row( $sql . ' FOR UPDATE' );
					return $existing ? self::format( $existing, 'owner' ) : Db::ensure( self::create( $user_id, $name ) );
				}
			);
		} catch ( \RuntimeException $e ) {
			return new WP_Error( 'lt_db_error', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/** Apply or reverse an order snapshot inside the caller's locked order transaction. */
	public static function apply_pack( array $order, bool $refund = false ): void {
		global $wpdb;
		$ws_id = (int) $order['meta']['workspace_id'];
		$units = (int) $order['meta']['pack_units'];
		$table = Config::table( 'workspaces' );
		$row   = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$table} WHERE id = %d AND owner_user_id = %d FOR UPDATE", $ws_id, $order['user_id']
		) );
		if ( ! $row || ( ! $refund && 'active' !== $row->status ) || $units < 1 ) {
			throw new \RuntimeException( '个人工作空间或权益数量无效。' );
		}

		$delta = $refund ? -$units : $units;
		$now   = Config::now();
		if ( 'ai_credits' === $order['item_key'] ) {
			$fields = AiService::monthly_balance( $row, QuotaGuard::tier_for_workspace( $ws_id ) );
			$fields['ai_credits_balance'] += $delta;
			// A refund after consumption may leave a debt. Offset it once against available or future credits.
			$fields['ai_pack_balance'] = max( $fields['ai_pack_balance'] + $delta, min( 0, $fields['ai_credits_balance'] ) );
			$inserted = $wpdb->insert(
				Config::table( 'ai_ledger' ),
				array(
					'workspace_id'  => $ws_id,
					'user_id'       => $order['user_id'],
					'order_id'      => $order['id'],
					'action'        => $refund ? 'refund' : 'recharge',
					'credits_delta' => $delta,
					'created_at'    => $now,
				),
				array( '%d', '%d', '%d', '%s', '%d', '%s' )
			);
			if ( false === $inserted ) {
				throw new \RuntimeException( 'AI 点数流水写入失败。' );
			}
		} elseif ( 'page_bonus' === $order['item_key'] && (int) $row->page_bonus + $delta >= 0 ) {
			$fields = array( 'page_bonus' => (int) $row->page_bonus + $delta );
		} else {
			throw new \RuntimeException( '工作空间权益包数据无效。' );
		}
		$fields['updated_at'] = $now;
		if ( false === $wpdb->update( $table, $fields, array( 'id' => $ws_id ) ) ) {
			throw new \RuntimeException( '工作空间权益更新失败。' );
		}
	}

	/**
	 * Create a new workspace and attach the creator as active owner.
	 *
	 * @return array|WP_Error
	 */
	public static function create( int $owner_id, string $name, string $locale = 'zh-CN', string $region = 'global' ): array|WP_Error {
		global $wpdb;
		if ( $owner_id <= 0 || ! get_userdata( $owner_id ) ) {
			return new WP_Error( 'lt_invalid_owner', '无效的创建者账号。', array( 'status' => 400 ) );
		}
		$name = trim( sanitize_text_field( $name ) );
		if ( '' === $name ) {
			return new WP_Error( 'lt_invalid_name', '请填写工作空间名称。', array( 'status' => 400 ) );
		}
		$name   = mb_substr( $name, 0, 120 );
		$locale = self::sanitize_locale( $locale );
		$region = in_array( $region, array( 'global', 'cn' ), true ) ? $region : 'global';
		$slug   = self::unique_slug( $name );
		$now    = Config::now();
		$uuid   = Config::uuid();

		$ws_table  = Config::table( 'workspaces' );
		$mem_table = Config::table( 'workspace_members' );

		$inserted = $wpdb->insert(
			$ws_table,
			array(
				'uuid'               => $uuid,
				'owner_user_id'      => $owner_id,
				'name'               => $name,
				'slug'               => $slug,
				'default_locale'     => $locale,
				'region'             => $region,
				'brand_json'         => wp_json_encode( array( 'showBadge' => true ), JSON_UNESCAPED_UNICODE ),
				'storage_used_bytes' => 0,
				'ai_credits_balance' => Config::default_ai_credits(),
				'status'             => 'active',
				'created_at'         => $now,
				'updated_at'         => $now,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'lt_db_error', '创建工作空间失败，请稍后重试。', array( 'status' => 500 ) );
		}

		$ws_id = (int) $wpdb->insert_id;
		$user  = get_userdata( $owner_id );
		$attached = $wpdb->insert(
			$mem_table,
			array(
				'workspace_id' => $ws_id,
				'user_id'      => $owner_id,
				'invite_email' => $user ? (string) $user->user_email : '',
				'role'         => 'owner',
				'status'       => 'active',
				'invite_token' => '',
				'created_at'   => $now,
				'joined_at'    => $now,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( false === $attached ) {
			return new WP_Error( 'lt_db_error', '添加工作空间所有者失败。', array( 'status' => 500 ) );
		}

		$ws = self::get( $ws_id, $owner_id );
		return $ws ?: new WP_Error( 'lt_not_found', '读取新建工作空间失败。', array( 'status' => 500 ) );
	}

	/**
	 * Fetch one workspace by ID, optionally hydrated with the caller's role.
	 */
	public static function get( int $workspace_id, int $for_user_id = 0 ): ?array {
		global $wpdb;
		if ( $workspace_id <= 0 ) {
			return null;
		}
		$ws_table = Config::table( 'workspaces' );
		$row      = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$ws_table} WHERE id = %d", $workspace_id ) );
		if ( ! $row ) {
			return null;
		}
		$role = $for_user_id > 0 ? self::member_role( $workspace_id, $for_user_id ) : null;
		return self::format( $row, $role );
	}

	/**
	 * List all active workspaces a user belongs to.
	 *
	 * @return array<int,array>
	 */
	public static function for_user( int $user_id ): array {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return array();
		}
		$ws_table  = Config::table( 'workspaces' );
		$mem_table = Config::table( 'workspace_members' );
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
		if ( ! $rows ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = self::format( $row, (string) $row->member_role );
		}
		return $out;
	}

	/**
	 * Get a user's active role in a workspace, or null if not an active member.
	 */
	public static function member_role( int $workspace_id, int $user_id ): ?string {
		global $wpdb;
		if ( $workspace_id <= 0 || $user_id <= 0 ) {
			return null;
		}
		$ws_table  = Config::table( 'workspaces' );
		$mem_table = Config::table( 'workspace_members' );
		$role      = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT m.role
				 FROM {$mem_table} m
				 INNER JOIN {$ws_table} w ON w.id = m.workspace_id
				 WHERE m.workspace_id = %d AND m.user_id = %d AND m.status = 'active' AND w.status = 'active'
				 LIMIT 1",
				$workspace_id,
				$user_id
			)
		);
		return is_string( $role ) && isset( self::ROLE_RANK[ $role ] ) ? $role : null;
	}

	/**
	 * Whether a user satisfies the minimum role for a workspace.
	 */
	public static function can( int $workspace_id, int $user_id, string $min_role = 'viewer' ): bool {
		return self::role_allows( self::member_role( $workspace_id, $user_id ), $min_role );
	}

	/**
	 * Update workspace metadata (name, defaultLocale, region, brand).
	 *
	 * @return array|WP_Error
	 */
	public static function update( int $workspace_id, array $data, int $actor_user_id = 0 ): array|WP_Error {
		global $wpdb;
		$existing = self::get( $workspace_id );
		if ( ! $existing ) {
			return new WP_Error( 'lt_workspace_not_found', '工作空间不存在。', array( 'status' => 404 ) );
		}
		$fields  = array();
		$formats = array();

		if ( array_key_exists( 'name', $data ) ) {
			$name = trim( sanitize_text_field( (string) $data['name'] ) );
			if ( '' === $name ) {
				return new WP_Error( 'lt_invalid_name', '工作空间名称不能为空。', array( 'status' => 400 ) );
			}
			$fields['name'] = mb_substr( $name, 0, 120 );
			$formats[]      = '%s';
		}
		if ( array_key_exists( 'defaultLocale', $data ) ) {
			$fields['default_locale'] = self::sanitize_locale( (string) $data['defaultLocale'] );
			$formats[]                = '%s';
		}
		if ( array_key_exists( 'region', $data ) ) {
			$region           = in_array( $data['region'], array( 'global', 'cn' ), true ) ? (string) $data['region'] : $existing['region'];
			$fields['region'] = $region;
			$formats[]        = '%s';
		}
		if ( array_key_exists( 'brand', $data ) && is_array( $data['brand'] ) ) {
			$brand                = array(
				'showBadge' => ! empty( $data['brand']['showBadge'] ),
				'logoUrl'   => \Litheme\Support\Sanitizer::image_url( $data['brand']['logoUrl'] ?? '' ),
			);
			$fields['brand_json'] = wp_json_encode( $brand, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$formats[]            = '%s';
		}

		if ( ! empty( $fields ) ) {
			$fields['updated_at'] = Config::now();
			$formats[]            = '%s';
			$wpdb->update(
				Config::table( 'workspaces' ),
				$fields,
				array( 'id' => $workspace_id ),
				$formats,
				array( '%d' )
			);
		}

		return self::get( $workspace_id, $actor_user_id ) ?: $existing;
	}

	/**
	 * List members of a workspace.
	 *
	 * @return array<int,array>
	 */
	public static function members( int $workspace_id ): array {
		global $wpdb;
		$mem_table = Config::table( 'workspace_members' );
		$rows      = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$mem_table} WHERE workspace_id = %d AND status != 'revoked' ORDER BY FIELD(role,'owner','admin','editor','viewer'), id ASC",
				$workspace_id
			)
		);
		$out       = array();
		foreach ( $rows ?: array() as $row ) {
			$uid  = (int) $row->user_id;
			$user = $uid > 0 ? get_userdata( $uid ) : null;
			$out[] = array(
				'id'       => (int) $row->id,
				'userId'   => $uid,
				'name'     => $user ? (string) $user->display_name : (string) $row->invite_email,
				'email'    => $user ? (string) $user->user_email : (string) $row->invite_email,
				'avatar'   => $uid > 0 ? (string) get_avatar_url( $uid, array( 'size' => 72 ) ) : '',
				'role'     => (string) $row->role,
				'status'   => (string) $row->status,
				'joinedAt' => (string) ( $row->joined_at ?: $row->created_at ),
			);
		}
		return $out;
	}

	/**
	 * Add an existing registered user to a workspace by email, or record pending invite.
	 *
	 * @return array|WP_Error
	 */
	public static function add_member( int $workspace_id, string $email, string $role = 'editor' ): array|WP_Error {
		global $wpdb;
		$email = sanitize_email( trim( $email ) );
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'lt_invalid_email', '请输入有效的邮箱地址。', array( 'status' => 400 ) );
		}
		if ( ! in_array( $role, array( 'admin', 'editor', 'viewer' ), true ) ) {
			return new WP_Error( 'lt_invalid_role', '无效的成员角色。', array( 'status' => 400 ) );
		}

		$quota_check = QuotaGuard::check_limit( $workspace_id, 'members', count( self::members( $workspace_id ) ) );
		if ( is_wp_error( $quota_check ) ) {
			return $quota_check;
		}

		$mem_table = Config::table( 'workspace_members' );
		$user      = get_user_by( 'email', $email );
		$user_id   = $user ? (int) $user->ID : 0;

		if ( $user_id > 0 ) {
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$mem_table} WHERE workspace_id = %d AND user_id = %d AND status = 'active' LIMIT 1",
					$workspace_id,
					$user_id
				)
			);
			if ( $exists ) {
				return new WP_Error( 'lt_already_member', '该用户已在工作空间中。', array( 'status' => 409 ) );
			}
		} else {
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$mem_table} WHERE workspace_id = %d AND invite_email = %s AND status = 'invited' LIMIT 1",
					$workspace_id,
					$email
				)
			);
			if ( $exists ) {
				return new WP_Error( 'lt_already_invited', '已向该邮箱发送过邀请。', array( 'status' => 409 ) );
			}
		}

		$now    = Config::now();
		$status = $user_id > 0 ? 'active' : 'invited';
		$token  = $user_id > 0 ? '' : hash( 'sha256', bin2hex( random_bytes( 24 ) ) );

		$wpdb->insert(
			$mem_table,
			array(
				'workspace_id' => $workspace_id,
				'user_id'      => $user_id,
				'invite_email' => $email,
				'role'         => $role,
				'status'       => $status,
				'invite_token' => $token,
				'created_at'   => $now,
				'joined_at'    => $user_id > 0 ? $now : null,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		$member_id = (int) $wpdb->insert_id;
		$members   = self::members( $workspace_id );
		return array(
			'memberId' => $member_id,
			'status'   => $status,
			'items'    => $members,
		);
	}

	/**
	 * Remove a non-owner member from a workspace.
	 *
	 * @return true|WP_Error
	 */
	public static function remove_member( int $workspace_id, int $member_id ): true|WP_Error {
		global $wpdb;
		$mem_table = Config::table( 'workspace_members' );
		$row       = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$mem_table} WHERE id = %d AND workspace_id = %d LIMIT 1",
				$member_id,
				$workspace_id
			)
		);
		if ( ! $row ) {
			return new WP_Error( 'lt_member_not_found', '成员记录不存在。', array( 'status' => 404 ) );
		}
		if ( 'owner' === $row->role ) {
			return new WP_Error( 'lt_cannot_remove_owner', '无法移除工作空间所有者。', array( 'status' => 400 ) );
		}
		$wpdb->update(
			$mem_table,
			array( 'status' => 'revoked' ),
			array( 'id' => $member_id, 'workspace_id' => $workspace_id ),
			array( '%s' ),
			array( '%d', '%d' )
		);
		return true;
	}

	/**
	 * Atomically adjust workspace storage_used_bytes (never dropping below 0).
	 */
	public static function adjust_storage( int $workspace_id, int $delta_bytes ): void {
		global $wpdb;
		$ws_table = Config::table( 'workspaces' );
		if ( $delta_bytes >= 0 ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$ws_table} SET storage_used_bytes = storage_used_bytes + %d, updated_at = %s WHERE id = %d",
					$delta_bytes,
					Config::now(),
					$workspace_id
				)
			);
		} else {
			$abs = abs( $delta_bytes );
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$ws_table} SET storage_used_bytes = GREATEST(0, CAST(storage_used_bytes AS SIGNED) - %d), updated_at = %s WHERE id = %d",
					$abs,
					Config::now(),
					$workspace_id
				)
			);
		}
	}

	private static function format( object $row, ?string $role ): array {
		global $wpdb;
		$ws_id         = (int) $row->id;
		$landings_tbl  = Config::table( 'landings' );
		$landing_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$landings_tbl} WHERE workspace_id = %d", $ws_id ) );
		$brand         = is_string( $row->brand_json ?? null ) && '' !== $row->brand_json
			? json_decode( $row->brand_json, true )
			: array();

		$tier = QuotaGuard::tier_for_workspace( $ws_id );

		return array(
			'id'                => $ws_id,
			'uuid'              => (string) $row->uuid,
			'ownerUserId'       => (int) $row->owner_user_id,
			'name'              => (string) $row->name,
			'slug'              => (string) $row->slug,
			'defaultLocale'     => (string) $row->default_locale,
			'region'            => (string) $row->region,
			'brand'             => is_array( $brand ) ? $brand : array(),
			'role'              => $role,
			'status'            => (string) $row->status,
			'tierCode'          => (string) $tier['tierCode'],
			'tierName'          => (string) $tier['name'],
			'features'          => $tier['features'],
			'membershipExpired' => ! empty( $tier['membershipExpired'] ),
			'commissionRate'    => (int) $tier['commissionRate'],
			'storageUsedBytes'  => (int) $row->storage_used_bytes,
			'storageLimitBytes' => (int) $tier['maxStorageMb'] * 1024 * 1024,
			'landingCount'      => $landing_count,
			'maxLandings'       => (int) $tier['maxPages'],
			'aiCredits'         => AiService::monthly_balance( $row, $tier )['ai_credits_balance'],
			'createdAt'         => (string) $row->created_at,
		);
	}

	private static function sanitize_locale( string $locale ): string {
		$locale = trim( $locale );
		return preg_match( '/^[a-z]{2}(?:-[A-Z]{2})?$/', $locale ) ? $locale : 'zh-CN';
	}

	private static function unique_slug( string $name ): string {
		global $wpdb;
		$base = sanitize_title( $name );
		if ( '' === $base || strlen( $base ) < 3 ) {
			$base = 'ws-' . strtolower( substr( bin2hex( random_bytes( 4 ) ), 0, 6 ) );
		}
		$base     = substr( $base, 0, 64 );
		$ws_table = Config::table( 'workspaces' );
		$slug     = $base;
		$i        = 0;
		while ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$ws_table} WHERE slug = %s LIMIT 1", $slug ) ) ) {
			$i++;
			$slug = substr( $base, 0, 56 ) . '-' . substr( bin2hex( random_bytes( 3 ) ), 0, 6 );
			if ( $i > 10 ) {
				$slug = 'ws-' . bin2hex( random_bytes( 6 ) );
				break;
			}
		}
		return $slug;
	}
}
