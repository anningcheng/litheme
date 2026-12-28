<?php
/**
 * 落地页查询与权限判定辅助。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Landings;

use Litheme\Saas\Config;
use Litheme\Saas\Workspaces;

defined( 'ABSPATH' ) || exit;

/**
 * 落地页查询、列表与编辑权限判断。
 */
final class Query {

	/**
	 * 列出工作空间内的落地页。
	 *
	 * @return array{items:array,total:int}
	 */
	public static function list_for_workspace( int $workspace_id, string $search = '', string $status = '', int $limit = 200, int $offset = 0 ): array {
		global $wpdb;
		$landings_tbl = LandingRepository::table( 'landings' );
		$where        = array( 'workspace_id = %d' );
		$params       = array( $workspace_id );

		if ( in_array( $status, array( 'draft', 'pending_review', 'published', 'rejected', 'paused', 'banned' ), true ) ) {
			$where[]  = 'status = %s';
			$params[] = $status;
		}
		$search = trim( $search );
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(name LIKE %s OR slug LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}

		$filter = implode( ' AND ', $where );
		$total  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$landings_tbl} WHERE {$filter}", $params ) );
		$rows   = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$landings_tbl} WHERE {$filter} ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d",
			array_merge( $params, array( max( 1, min( 200, $limit ) ), max( 0, $offset ) ) )
		) );
		$items = array();
		if ( $rows ) {
			$leads = LandingRepository::table( 'leads' );
			$ids   = implode( ',', array_map( 'intval', array_column( $rows, 'id' ) ) );
			$stats = $wpdb->get_results( $wpdb->prepare(
				"SELECT landing_id, COUNT(*) AS total, SUM(status = 'new') AS pending FROM {$leads}
				WHERE workspace_id = %d AND landing_id IN ({$ids}) GROUP BY landing_id", $workspace_id
			), OBJECT_K );
			foreach ( $rows as $row ) {
				$items[] = Presenter::format( $row ) + array(
					'leadCount'    => (int) ( $stats[ $row->id ]->total ?? 0 ),
					'newLeadCount' => (int) ( $stats[ $row->id ]->pending ?? 0 ),
				);
			}
		}
		return compact( 'items', 'total' );
	}

	public static function options( int $workspace_id ): array {
		global $wpdb;
		$table = LandingRepository::table( 'landings' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, name FROM {$table} WHERE workspace_id = %d ORDER BY updated_at DESC, id DESC", $workspace_id ) );
		return array_map( static fn( $row ) => array( 'id' => (int) $row->id, 'name' => $row->name ), $rows );
	}

	/**
	 * 按 ID 获取单个落地页（可选校验工作空间归属）。
	 */
	public static function get( int $landing_id, int $workspace_id = 0 ): ?array {
		if ( $landing_id <= 0 ) {
			return null;
		}
		$row = LandingRepository::find_row( $landing_id, $workspace_id );
		return $row ? Presenter::format( $row ) : null;
	}

	/**
	 * 按公开 slug 获取单个落地页。
	 */
	public static function get_by_slug( string $slug ): ?array {
		$row = LandingRepository::find_by_slug_row( $slug );
		return $row ? Presenter::format( $row ) : null;
	}

	/**
	 * 根据底层 lt_landing 文章 ID 解析落地页及变体记录。
	 */
	public static function find_by_post_id( int $wp_post_id ): ?array {
		global $wpdb;
		if ( $wp_post_id <= 0 ) {
			return null;
		}
		$variants_tbl = LandingRepository::table( 'variants' );
		$variant      = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$variants_tbl} WHERE wp_post_id = %d LIMIT 1", $wp_post_id ) );
		if ( ! $variant ) {
			return null;
		}
		$landing = self::get( (int) $variant->landing_id );
		if ( ! $landing ) {
			return null;
		}
		$landing['currentVariant'] = array(
			'id'         => (int) $variant->id,
			'wpPostId'   => (int) $variant->wp_post_id,
			'locale'     => (string) $variant->locale,
			'variantKey' => (string) $variant->variant_key,
			'label'      => (string) $variant->label,
		);
		return $landing;
	}

	/**
	 * 通过工作空间 RBAC 检查用户能否编辑指定的 lt_landing WordPress 文章 ID。
	 */
	public static function can_edit_post( int $wp_post_id, int $user_id ): bool {
		$post = get_post( $wp_post_id );
		if ( ! $post || Config::CPT_LANDING !== $post->post_type ) {
			return false;
		}
		$info = self::find_by_post_id( $wp_post_id );
		if ( ! $info || 'banned' === $info['status'] ) {
			return false;
		}
		return Workspaces::can( (int) $info['workspaceId'], $user_id, 'editor' );
	}
}
