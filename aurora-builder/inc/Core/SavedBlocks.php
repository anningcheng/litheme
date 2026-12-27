<?php
/**
 * Database-backed "My Modules" library (persisted as an internal CPT).
 *
 * Replaces browser-only localStorage so saved modules sync across browsers,
 * devices and editors, and also power the `saved-block` reference block.
 *
 * @package Litheme
 */

namespace Litheme\Core;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

final class SavedBlocks {

	public const POST_TYPE = 'lt_saved_module';
	public const META_DATA = '_lt_saved_module_data';
	public const META_TYPE = '_lt_saved_module_type';
	public const META_ICON = '_lt_saved_module_icon';
	public const META_HASH = '_lt_saved_module_hash';

	/**
	 * Register post type hook.
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'init', array( self::class, 'register_post_type' ), 5 );
	}

	/**
	 * Register internal CPT for saved modules.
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
	 * List all saved modules stored in the database (newest first).
	 *
	 * @return array<int,array{id:string,dbId:int,label:string,type:string,icon:string,settings:array,updatedAt:string}>
	 */
	public static function all(): array {
		$posts = get_posts(
			array(
				'post_type'              => self::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => 100,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);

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
	 * Load one saved module by post ID.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	public static function get( int $post_id ): ?array {
		if ( $post_id <= 0 ) {
			return null;
		}
		$post = get_post( $post_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}
		return self::format_post( $post );
	}

	/**
	 * Compute a canonical SHA-256 fingerprint for a validated module type & settings,
	 * ignoring transient node IDs and internal UI keys so structurally identical
	 * modules cannot be saved repeatedly.
	 *
	 * @param string $type     Module type id.
	 * @param array  $settings Validated settings array.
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
	 * Recursively strip volatile IDs / UI keys and sort associative keys.
	 *
	 * @param mixed $value Arbitrary value.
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
	 * Locate an existing saved module with the exact same type & canonical hash.
	 *
	 * @param string $type Module type id.
	 * @param string $hash SHA-256 fingerprint.
	 * @return array|null Existing saved module DTO or null.
	 */
	public static function find_duplicate( string $type, string $hash ): ?array {
		$posts = get_posts([
			'post_type'=>self::POST_TYPE, 'post_status'=>'publish', 'posts_per_page'=>1,
			'meta_key'=>self::META_HASH, 'meta_value'=>$hash,
			'no_found_rows'=>true, 'update_post_term_cache'=>false,
		]);
		return $posts ? self::format_post($posts[0]) : null;
	}

	/**
	 * Validate and persist a module snapshot to the database, rejecting identical
	 * duplicates so the same module configuration cannot be saved repeatedly.
	 *
	 * @param string $label    Display label.
	 * @param string $type     Module type id.
	 * @param array  $settings Raw module settings (including nested children).
	 * @return array{item:array,duplicate:bool}
	 * @throws InvalidArgumentException On invalid module data.
	 */
	public static function create_unique( string $label, string $type, array $settings ): array {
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

		$existing = self::find_duplicate( $type, $hash );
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

		$saved = self::get( (int) $post_id );
		if ( ! $saved ) {
			throw new InvalidArgumentException( '读取已保存模块失败。' );
		}
		return array(
			'item'      => $saved,
			'duplicate' => false,
		);
	}

	/**
	 * Backwards-compatible wrapper returning the saved module DTO.
	 *
	 * @param string $label    Display label.
	 * @param string $type     Module type id.
	 * @param array  $settings Raw module settings.
	 * @return array
	 * @throws InvalidArgumentException On invalid module data.
	 */
	public static function create( string $label, string $type, array $settings ): array {
		$res = self::create_unique( $label, $type, $settings );
		return $res['item'];
	}

	/**
	 * Rename an existing saved module.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $label   New display name.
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
		return self::get( $post_id );
	}

	/**
	 * Permanently remove a saved module from the database.
	 *
	 * @param int $post_id Post ID.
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
	 * Whether the current user may rename/modify a saved module.
	 *
	 * Authors may manage their own saved modules; modifying another user's saved
	 * module requires both edit_others_pages and object-level edit_post.
	 *
	 * @param \WP_Post $post Saved module post.
	 * @return bool
	 */
	public static function user_can_edit( \WP_Post $post ): bool {
		if ( self::POST_TYPE !== $post->post_type || ! current_user_can( 'edit_pages' ) ) {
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
	 * Whether the current user may permanently delete a saved module.
	 *
	 * Authors may delete their own saved modules (with delete_post or delete_pages);
	 * deleting another user's saved module requires delete_others_pages and delete_post.
	 *
	 * @param \WP_Post $post Saved module post.
	 * @return bool
	 */
	public static function user_can_delete( \WP_Post $post ): bool {
		if ( self::POST_TYPE !== $post->post_type || ! current_user_can( 'edit_pages' ) ) {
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
	 * Format a CPT record into the editor/API DTO, merging latest module schema
	 * defaults and safely rejecting unknown/removed module types.
	 *
	 * @param \WP_Post $post Post object.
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
