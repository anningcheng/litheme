<?php
/**
 * 基于数据库的「我的模块」库（以内部自定义文章类型持久化）。
 *
 * 取代仅存于浏览器的 localStorage，使已保存模块可在不同浏览器、
 * 设备和编辑器之间同步，同时也为 `saved-block` 引用区块提供支持。
 *
 * @package Litheme
 */

namespace Litheme\Core;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

final class SavedBlocks {

	public const POST_TYPE      = 'lt_saved_module';
	public const META_DATA      = '_lt_saved_module_data';
	public const META_TYPE      = '_lt_saved_module_type';
	public const META_ICON      = '_lt_saved_module_icon';
	public const META_HASH      = '_lt_saved_module_hash';
	public const META_WORKSPACE = '_lt_workspace_id';

	/**
	 * 注册文章类型钩子。
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'init', array( self::class, 'register_post_type' ), 5 );
	}

	/**
	 * 为已保存模块注册内部自定义文章类型。
	 *
	 * @return void
	 */
	public static function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => '我的模块',
					'singular_name' => '我的模块',
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'rewrite'             => false,
				'query_var'           => false,
				'capability_type'     => 'page',
				'map_meta_cap'        => true,
				'supports'            => array( 'title', 'author' ),
			)
		);
	}

	/**
	 * 解析实际生效的工作空间 ID（显式参数优先于当前上下文）。
	 */
	private static function effective_workspace( ?int $workspace_id ): int {
		if ( null !== $workspace_id ) {
			return max( 0, $workspace_id );
		}
		return class_exists( \Litheme\Saas\Context::class ) ? \Litheme\Saas\Context::workspace_id() : 0;
	}

	/**
	 * 列出限定在 SaaS 工作空间（>0）或经典站点（0）范围内的已保存模块。
	 *
	 * @param int|null $workspace_id 可选显式指定的工作空间 ID。
	 * @return array<int,array{id:string,dbId:int,label:string,type:string,icon:string,settings:array,updatedAt:string}>
	 */
	public static function all( ?int $workspace_id = null ): array {
		$ws_id = self::effective_workspace( $workspace_id );
		$args  = array(
			'post_type'              => self::POST_TYPE,
			'post_status'            => 'publish',
			'posts_per_page'         => 100,
			'orderby'                => 'modified',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		);
		if ( $ws_id > 0 ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => self::META_WORKSPACE,
					'value' => $ws_id,
				),
			);
		} else {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'OR',
				array(
					'key'     => self::META_WORKSPACE,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'   => self::META_WORKSPACE,
					'value' => '0',
				),
			);
		}

		$posts = get_posts( $args );

		$items = array();
		foreach ( $posts as $post ) {
			$item = self::format_post( $post );
			if ( $item ) {
				$items[] = $item;
			}
		}
		return $items;
	}

	/**
	 * 按文章 ID 加载一个已保存模块；在 SaaS 上下文中强制工作空间隔离。
	 *
	 * @param int      $post_id      文章 ID。
	 * @param int|null $workspace_id 可选显式指定的工作空间 ID。
	 * @return array|null
	 */
	public static function get( int $post_id, ?int $workspace_id = null ): ?array {
		if ( $post_id <= 0 ) {
			return null;
		}
		$post = get_post( $post_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}
		$ws_id      = self::effective_workspace( $workspace_id );
		$post_ws_id = (int) get_post_meta( $post_id, self::META_WORKSPACE, true );
		if ( $ws_id > 0 && $post_ws_id !== $ws_id ) {
			return null;
		}
		if ( 0 === $ws_id && $post_ws_id > 0 ) {
			return null;
		}
		return self::format_post( $post );
	}

	/**
	 * 为已校验的模块类型与设置计算规范的 SHA-256 指纹，
	 * 忽略临时节点 ID 和内部 UI 键，从而使结构完全相同的模块
	 * 不能被反复保存。
	 *
	 * @param string $type     模块类型 ID。
	 * @param array  $settings 已校验的设置数组。
	 * @return string
	 */
	public static function fingerprint( string $type, array $settings ): string {
		$canonical = array(
			'type'     => $type,
			'settings' => self::normalize_for_hash( $settings ),
		);
		$encoded   = wp_json_encode( $canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		return hash( 'sha256', (string) $encoded );
	}

	/**
	 * 递归剔除易变的 ID / UI 键，并对关联键排序。
	 *
	 * @param mixed $value 任意值。
	 * @return mixed
	 */
	private static function normalize_for_hash( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( array_is_list( $value ) ) {
			$list = array();
			foreach ( $value as $item ) {
				$list[] = self::normalize_for_hash( $item );
			}
			return $list;
		}
		$out = array();
		foreach ( $value as $k => $v ) {
			$key = (string) $k;
			if ( ('id' === $key && isset($value['type'],$value['settings'])) || 0 === strpos( $key, '__' ) ) {
				continue;
			}
			$out[ $key ] = self::normalize_for_hash( $v );
		}
		ksort( $out );
		return $out;
	}

	/**
	 * 查找类型和规范哈希完全相同的现有已保存模块。
	 *
	 * @param string $type 模块类型 ID。
	 * @param string $hash SHA-256 指纹。
	 * @return array|null 已存在的已保存模块 DTO，或 null。
	 */
	public static function find_duplicate( string $type, string $hash, ?int $workspace_id = null ): ?array {
		$ws_id      = self::effective_workspace( $workspace_id );
		$meta_query = array(
			array(
				'key'   => self::META_HASH,
				'value' => $hash,
			),
		);
		if ( $ws_id > 0 ) {
			$meta_query[] = array(
				'key'   => self::META_WORKSPACE,
				'value' => $ws_id,
			);
		} else {
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key'     => self::META_WORKSPACE,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'   => self::META_WORKSPACE,
					'value' => '0',
				),
			);
		}
		$posts = get_posts(
			array(
				'post_type'              => self::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'meta_query'             => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);
		return $posts ? self::format_post( $posts[0] ) : null;
	}

	/**
	 * 校验并将模块快照持久化到数据库，拒绝完全相同的重复项，
	 * 使同一模块配置不能被反复保存。
	 *
	 * @param string   $label        显示标签。
	 * @param string   $type         模块类型 ID。
	 * @param array    $settings     原始模块设置（包含嵌套子项）。
	 * @param int|null $workspace_id 可选显式指定的工作空间 ID。
	 * @return array{item:array,duplicate:bool}
	 * @throws InvalidArgumentException 当模块数据无效时抛出。
	 */
	public static function create_unique( string $label, string $type, array $settings, ?int $workspace_id = null ): array {
		$ws_id  = self::effective_workspace( $workspace_id );
		$module = ModuleRegistry::get( $type );
		if ( ! $module ) {
			throw new InvalidArgumentException( '未知模块类型：' . $type );
		}

		$candidate = array(
			'id'       => 'saved_tpl',
			'type'     => $type,
			'settings' => $settings,
		);
		$validated = Tree::validate( array( $candidate ) );
		$node      = $validated[0];
		$check = static function(array $node) use (&$check): void {
			if ($node['type']==='saved-block') throw new InvalidArgumentException('请保存源模块，引用不能再次保存到模块库。');
			foreach (Tree::child_slots($node) as $slot) foreach ($slot['children'] as $child) $check($child);
		};
		$check($node);
		$hash      = self::fingerprint( $type, isset( $node['settings'] ) && is_array( $node['settings'] ) ? $node['settings'] : array() );

		$existing = self::find_duplicate( $type, $hash, $ws_id );
		if ( $existing ) {
			return array(
				'item'      => $existing,
				'duplicate' => true,
			);
		}

		$clean_label = trim( sanitize_text_field( $label ) );
		if ( '' === $clean_label ) {
			$clean_label = $module->label() . ' · 我的';
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $clean_label,
				'post_author' => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			throw new InvalidArgumentException( is_wp_error( $post_id ) ? $post_id->get_error_message() : '保存模块失败。' );
		}

		$json = wp_json_encode( $node, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		update_post_meta( $post_id, self::META_DATA, wp_slash( (string) $json ) );
		update_post_meta( $post_id, self::META_TYPE, $type );
		update_post_meta( $post_id, self::META_ICON, $module->icon() );
		update_post_meta( $post_id, self::META_HASH, $hash );
		if ( $ws_id > 0 ) {
			update_post_meta( $post_id, self::META_WORKSPACE, $ws_id );
		}

		$saved = self::get( (int) $post_id, $ws_id );
		if ( ! $saved ) {
			throw new InvalidArgumentException( '读取已保存模块失败。' );
		}
		return array(
			'item'      => $saved,
			'duplicate' => false,
		);
	}

	/**
	 * 向后兼容的包装方法，返回已保存模块 DTO。
	 *
	 * @param string $label    显示标签。
	 * @param string $type     模块类型 ID。
	 * @param array  $settings 原始模块设置。
	 * @return array
	 * @throws InvalidArgumentException 当模块数据无效时抛出。
	 */
	public static function create( string $label, string $type, array $settings ): array {
		$res = self::create_unique( $label, $type, $settings );
		return $res['item'];
	}

	/**
	 * 重命名现有的已保存模块。
	 *
	 * @param int    $post_id 文章 ID。
	 * @param string $label   新的显示名称。
	 * @return array|null
	 */
	public static function rename( int $post_id, string $label ): ?array {
		$post = get_post( $post_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}
		$clean = trim( sanitize_text_field( $label ) );
		if ( '' === $clean ) {
			return self::format_post( $post );
		}
		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => $clean,
			)
		);
		$ws_id = (int) get_post_meta( $post_id, self::META_WORKSPACE, true );
		return self::get( $post_id, $ws_id );
	}

	/**
	 * 从数据库中永久移除已保存模块。
	 *
	 * @param int $post_id 文章 ID。
	 * @return bool
	 */
	public static function delete( int $post_id ): bool {
		$post = get_post( $post_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return false;
		}
		return (bool) wp_delete_post( $post_id, true );
	}

	/**
	 * 当前用户是否可以重命名/修改已保存模块。
	 *
	 * 作者可管理自己的已保存模块；修改其他用户的已保存模块
	 * 需要同时具备 edit_others_pages 和对象级 edit_post 权限。
	 *
	 * @param \WP_Post $post 已保存模块对应的文章。
	 * @return bool
	 */
	public static function user_can_edit( \WP_Post $post ): bool {
		if ( self::POST_TYPE !== $post->post_type ) {
			return false;
		}
		$ws_id = (int) get_post_meta( $post->ID, self::META_WORKSPACE, true );
		if ( $ws_id > 0 ) {
			return class_exists( \Litheme\Saas\Workspaces::class ) && \Litheme\Saas\Workspaces::can( $ws_id, get_current_user_id(), 'editor' );
		}
		if ( ! current_user_can( 'edit_pages' ) ) {
			return false;
		}
		$user_id  = get_current_user_id();
		$is_owner = $user_id > 0 && (int) $post->post_author === $user_id;
		if ( $is_owner ) {
			return current_user_can( 'edit_post', $post->ID ) || current_user_can( 'edit_pages' );
		}
		return current_user_can( 'edit_others_pages' ) && current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * 当前用户是否可以永久删除已保存模块。
	 *
	 * 作者可删除自己的已保存模块（需具备 delete_post 或 delete_pages）；
	 * 删除其他用户的已保存模块需要 delete_others_pages 和 delete_post。
	 *
	 * @param \WP_Post $post 已保存模块对应的文章。
	 * @return bool
	 */
	public static function user_can_delete( \WP_Post $post ): bool {
		if ( self::POST_TYPE !== $post->post_type ) {
			return false;
		}
		$ws_id = (int) get_post_meta( $post->ID, self::META_WORKSPACE, true );
		if ( $ws_id > 0 ) {
			return class_exists( \Litheme\Saas\Workspaces::class ) && \Litheme\Saas\Workspaces::can( $ws_id, get_current_user_id(), 'editor' );
		}
		if ( ! current_user_can( 'edit_pages' ) ) {
			return false;
		}
		$user_id  = get_current_user_id();
		$is_owner = $user_id > 0 && (int) $post->post_author === $user_id;
		if ( $is_owner ) {
			return current_user_can( 'delete_post', $post->ID ) || current_user_can( 'delete_pages' );
		}
		return current_user_can( 'delete_others_pages' ) && current_user_can( 'delete_post', $post->ID );
	}

	/**
	 * 将自定义文章类型记录格式化为编辑器/API DTO，合并最新的模块字段结构
	 * 默认值，并安全地拒绝未知或已移除的模块类型。
	 *
	 * @param \WP_Post $post 文章对象。
	 * @return array|null
	 */
	private static function format_post( \WP_Post $post ): ?array {
		$raw  = get_post_meta( $post->ID, self::META_DATA, true );
		$node = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : ( is_array( $raw ) ? $raw : null );
		if ( ! is_array( $node ) || empty( $node['type'] ) || ! is_scalar( $node['type'] ) ) {
			return null;
		}
		$type   = (string) $node['type'];
		$module = ModuleRegistry::get( $type );
		if ( ! $module ) {
			return null;
		}

		$candidate  = array(
			'id'       => 'saved_' . (int) $post->ID,
			'type'     => $type,
			'settings' => isset( $node['settings'] ) && is_array( $node['settings'] ) ? $node['settings'] : array(),
		);
		$had_errors = false;
		$normalized = Tree::normalize_for_read( array( $candidate ), $had_errors, true );
		if ( empty( $normalized[0] ) || ! is_array( $normalized[0]['settings'] ?? null ) ) {
			return null;
		}

		$icon     = (string) get_post_meta( $post->ID, self::META_ICON, true );
		$settings = $normalized[0]['settings'];
		$hash     = (string) get_post_meta( $post->ID, self::META_HASH, true );

		return array(
			'id'        => 'db_' . (int) $post->ID,
			'dbId'      => (int) $post->ID,
			'label'     => (string) $post->post_title,
			'type'      => $type,
			'icon'      => '' !== $icon ? $icon : $module->icon(),
			'settings'  => $settings,
			'hash'      => $hash,
			'updatedAt' => (string) $post->post_modified,
			'authorId'  => (int) $post->post_author,
			'canEdit'   => self::user_can_edit( $post ),
			'canDelete' => self::user_can_delete( $post ),
		);
	}
}
