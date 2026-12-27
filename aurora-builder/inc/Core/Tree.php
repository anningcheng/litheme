<?php
/**
 * Module tree storage, validation, lookup and normalization.
 *
 * This is the single authority for what a valid page tree looks like.
 * Only validated trees are written to the protected post meta.
 *
 * @package Litheme
 */

namespace Litheme\Core;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

final class Tree {

	public const META_KEY      = '_lt_modules';
	public const REVISION_KEY  = '_lt_revision';
	public const SNAPSHOT_KEY  = '_lt_snapshots';
	public const MAX_SNAPSHOTS = 10;
	public const MAX_DEPTH     = 12;
	public const MAX_NODES    = 400;
	public const MAX_REPEAT   = 50;

	/** @var array<int,array> Per-request memoized trees keyed by post ID. */
	private static array $cache = array();

	/**
	 * Read the published page tree. Invalid stored data degrades to an empty tree.
	 *
	 * @param int $post_id Page ID.
	 * @return array
	 */
	public static function load( int $post_id ): array {
		if ( isset( self::$cache[ $post_id ] ) ) {
			return self::$cache[ $post_id ];
		}

		$raw = get_post_meta( $post_id, self::META_KEY, true );
		if ( is_string( $raw ) && '' !== $raw ) {
			$raw = json_decode( $raw, true );
		}
		if ( ! is_array( $raw ) ) {
			self::$cache[ $post_id ] = array();
			return array();
		}

		$assets        = get_post_meta( $post_id, '_lt_used_assets', true );
		$version_match = is_array( $assets ) && ( $assets['version'] ?? '' ) === LITHEME_CACHE_VERSION;
		if ( ! $version_match ) {
			$had_errors = false;
			$normalized = self::normalize_for_read( $raw, $had_errors, true );
			if ( ! $had_errors ) {
				self::save( $post_id, $normalized );
			} else {
				$page                              = Renderer::compile( $normalized );
				$page['assets']['needs_normalize'] = true;
				update_post_meta( $post_id, '_lt_compiled_css', wp_slash( $page['css'] ) );
				update_post_meta( $post_id, '_lt_used_assets', $page['assets'] );
			}
			return self::$cache[ $post_id ] = $normalized;
		}

		if ( ! empty( $assets['needs_normalize'] ) ) {
			$had_errors = false;
			return self::$cache[ $post_id ] = self::normalize_for_read( $raw, $had_errors, true );
		}

		return self::$cache[ $post_id ] = $raw;

	}

	/**
	 * Persist a validated tree as one JSON string.
	 *
	 * @param int   $post_id Page ID.
	 * @param array $tree    Validated tree.
	 * @return void
	 */
	public static function save( int $post_id, array $tree ): void {
		$json = wp_json_encode( $tree, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( is_string( $json ) ) {
			$page = Renderer::compile($tree);
			update_post_meta($post_id,'_lt_compiled_css',wp_slash($page['css']));
			update_post_meta($post_id,'_lt_used_assets',$page['assets']);
			update_post_meta( $post_id, self::META_KEY, wp_slash( $json ) );
			self::$cache[ $post_id ] = $tree;
		}
	}

	/**
	 * Clear the in-memory page cache (used in tests or after bulk updates).
	 *
	 * @param int|null $post_id Optional post ID to clear.
	 * @return void
	 */
	public static function flush_cache( ?int $post_id = null ): void {
		if ( null === $post_id ) {
			self::$cache = array();
		} else {
			unset( self::$cache[ $post_id ] );
		}
	}

	/**
	 * Validate and normalize a complete module tree.
	 *
	 * Unknown fields are stripped, missing fields receive defaults, invalid
	 * values fall back to defaults, structural arrays are resized to match
	 * columns / tab count, and duplicate IDs or unknown module types throw.
	 *
	 * @param mixed $nodes Raw tree.
	 * @return array
	 * @throws InvalidArgumentException When the tree is structurally invalid.
	 */
	public static function validate( $nodes, ?bool $allow_unfiltered = null ): array {
		if ( ! is_array( $nodes ) ) {
			throw new InvalidArgumentException( '模块树必须是一个数组。' );
		}

		// Accept a single root node for convenience while always returning a list.
		if ( isset( $nodes['type'] ) || isset( $nodes['id'] ) ) {
			$nodes = array( $nodes );
		}

		$seen  = array();
		$count = 0;
		$out   = array();
		foreach ( $nodes as $node ) {
			$out[] = self::normalize_node( $node, 0, $seen, $count, $allow_unfiltered );
		}
		return $out;
	}

	/**
	 * Resilient read-time normalization for stored trees and saved blocks.
	 *
	 * Merges the latest module schema defaults while skipping unknown or
	 * malformed nodes instead of throwing uncaught exceptions on front-end reads.
	 *
	 * @param mixed     $nodes            Raw stored nodes.
	 * @param bool      $had_errors       Set to true if any node was invalid/skipped.
	 * @param bool|null $allow_unfiltered Whether to preserve raw code fields (true for trusted DB storage).
	 * @return array
	 */
	public static function normalize_for_read( $nodes, bool &$had_errors = false, ?bool $allow_unfiltered = true ): array {
		if ( ! is_array( $nodes ) ) {
			$had_errors = true;
			return array();
		}

		if ( isset( $nodes['type'] ) || isset( $nodes['id'] ) ) {
			$nodes = array( $nodes );
		}

		$seen  = array();
		$count = 0;
		$out   = array();
		foreach ( $nodes as $node ) {
			$normalized = self::normalize_node_tolerant( $node, 0, $seen, $count, $had_errors, $allow_unfiltered );
			if ( null !== $normalized ) {
				$out[] = $normalized;
			}
		}
		return $out;
	}

	/**
	 * Recursively validate one node and its container slots.
	 *
	 * @param mixed     $node             Raw node.
	 * @param int       $depth            Current depth.
	 * @param array     $seen             Seen IDs (by reference).
	 * @param int       $count            Node count (by reference).
	 * @param bool|null $allow_unfiltered Optional unfiltered HTML override.
	 * @return array
	 * @throws InvalidArgumentException On invalid data.
	 */
	private static function normalize_node( $node, int $depth, array &$seen, int &$count, ?bool $allow_unfiltered = null ): array {
		if ( ! is_array( $node ) ) {
			throw new InvalidArgumentException( '模块节点必须是对象。' );
		}
		if ( $depth > self::MAX_DEPTH ) {
			throw new InvalidArgumentException( '模块嵌套层数超过上限（' . self::MAX_DEPTH . ' 层）。' );
		}
		$count++;
		if ( $count > self::MAX_NODES ) {
			throw new InvalidArgumentException( '模块数量超过上限（' . self::MAX_NODES . ' 个）。' );
		}

		$id = isset( $node['id'] ) && is_scalar( $node['id'] ) ? (string) $node['id'] : '';
		if ( ! preg_match( '/^[A-Za-z0-9_\-]{1,80}$/', $id ) ) {
			throw new InvalidArgumentException( '模块 ID 只能包含字母、数字、下划线和短横线（最长 80 个字符）。' );
		}
		if ( isset( $seen[ $id ] ) ) {
			throw new InvalidArgumentException( '模块 ID 重复：' . $id );
		}
		$seen[ $id ] = true;

		$type = isset( $node['type'] ) && is_scalar( $node['type'] ) ? (string) $node['type'] : '';
		$scope = ( class_exists( \Litheme\Saas\Context::class ) && \Litheme\Saas\Context::is_landing_mode() ) ? 'landing' : 'site';
		$module = ModuleRegistry::get( $type );
		if ( ! $module ) {
			throw new InvalidArgumentException( '未知模块类型：' . $type );
		}
		if ( ! ModuleRegistry::allowed_in_scope( $type, $scope ) ) {
			throw new InvalidArgumentException( '模块「' . $module->label() . '」仅支持整站模式，不可用于落地页。' );
		}

		$raw_settings = isset( $node['settings'] ) && is_array( $node['settings'] ) ? $node['settings'] : array();
		$settings     = FieldValidator::normalize( $module->fields(), $raw_settings, $type . '.' . $id, $allow_unfiltered );
		$settings     = $module->prepare_container_settings( $settings, $raw_settings );
		$slots        = $module->container_slots( $settings );

		if ( $slots ) {
			$validated_slots = array();
			foreach ( $slots as $slot_name => $slot_info ) {
				$validated_slots[ $slot_name ] = array();
				$children = isset( $slot_info['children'] ) && is_array( $slot_info['children'] ) ? $slot_info['children'] : array();
				foreach ( $children as $child ) {
					$validated_slots[ $slot_name ][] = self::normalize_node( $child, $depth + 1, $seen, $count, $allow_unfiltered );
				}
			}
			$settings = $module->with_container_slots( $settings, $validated_slots );
		}

		return array(
			'id'       => $id,
			'type'     => $type,
			'settings' => $settings,
		);
	}

	/**
	 * Tolerant counterpart of normalize_node() used for read-time schema upgrades.
	 *
	 * @param mixed     $node             Raw node.
	 * @param int       $depth            Current depth.
	 * @param array     $seen             Seen IDs (by reference).
	 * @param int       $count            Node count (by reference).
	 * @param bool      $had_errors       Flipped to true if this node or a descendant was skipped.
	 * @param bool|null $allow_unfiltered Optional unfiltered HTML override.
	 * @return array|null
	 */
	private static function normalize_node_tolerant( $node, int $depth, array &$seen, int &$count, bool &$had_errors, ?bool $allow_unfiltered ): ?array {
		if ( ! is_array( $node ) || $depth > self::MAX_DEPTH || $count >= self::MAX_NODES ) {
			$had_errors = true;
			return null;
		}

		$id = isset( $node['id'] ) && is_scalar( $node['id'] ) ? (string) $node['id'] : '';
		if ( ! preg_match( '/^[A-Za-z0-9_\-]{1,80}$/', $id ) || isset( $seen[ $id ] ) ) {
			$had_errors = true;
			return null;
		}

		$type   = isset( $node['type'] ) && is_scalar( $node['type'] ) ? (string) $node['type'] : '';
		$scope  = ( class_exists( \Litheme\Saas\Context::class ) && \Litheme\Saas\Context::is_landing_mode() ) ? 'landing' : 'site';
		$module = ModuleRegistry::get( $type );
		if ( ! $module || ! ModuleRegistry::allowed_in_scope( $type, $scope ) ) {
			$had_errors = true;
			return null;
		}

		$raw_settings = isset( $node['settings'] ) && is_array( $node['settings'] ) ? $node['settings'] : array();
		try {
			$settings = FieldValidator::normalize( $module->fields(), $raw_settings, $type . '.' . $id, $allow_unfiltered );
			$settings = $module->prepare_container_settings( $settings, $raw_settings );
		} catch ( InvalidArgumentException $e ) {
			$had_errors = true;
			return null;
		}

		$seen[ $id ] = true;
		$count++;

		$slots = $module->container_slots( $settings );
		if ( $slots ) {
			$validated_slots = array();
			foreach ( $slots as $slot_name => $slot_info ) {
				$validated_slots[ $slot_name ] = array();
				$children = isset( $slot_info['children'] ) && is_array( $slot_info['children'] ) ? $slot_info['children'] : array();
				foreach ( $children as $child ) {
					$normalized_child = self::normalize_node_tolerant( $child, $depth + 1, $seen, $count, $had_errors, $allow_unfiltered );
					if ( null !== $normalized_child ) {
						$validated_slots[ $slot_name ][] = $normalized_child;
					}
				}
			}
			$settings = $module->with_container_slots( $settings, $validated_slots );
		}

		return array(
			'id'       => $id,
			'type'     => $type,
			'settings' => $settings,
		);
	}

	/**
	 * Return slot definitions (label + children) for a validated node.
	 *
	 * @param array $node Validated node.
	 * @return array<string,array>
	 */
	public static function child_slots( array $node ): array {
		$module = ModuleRegistry::get( isset( $node['type'] ) ? (string) $node['type'] : '' );
		if ( ! $module ) {
			return array();
		}
		return $module->container_slots( isset( $node['settings'] ) && is_array( $node['settings'] ) ? $node['settings'] : array() );
	}

	/**
	 * Validate a single node subtree at a known depth (used by fast partial
	 * preview so editing one module does not re-validate every sibling on the
	 * page).
	 *
	 * @param mixed $node  Raw node.
	 * @param int   $depth Current depth.
	 * @return array
	 * @throws InvalidArgumentException On invalid data.
	 */
	public static function validate_subtree( $node, int $depth = 0, ?bool $allow_unfiltered = null ): array {
		$seen  = array();
		$count = 0;
		return self::normalize_node( $node, $depth, $seen, $count, $allow_unfiltered );
	}

	/**
	 * Locate a raw (unvalidated) node by ID inside an incoming tree without
	 * instantiating sibling module schemas.
	 *
	 * @param mixed  $nodes     Raw node list.
	 * @param string $id        Target node ID.
	 * @param int    $depth     Current depth.
	 * @param string $parent_id Current parent ID.
	 * @return array{node:array,depth:int,parent_id:string}|null
	 */
	public static function find_raw_node( $nodes, string $id, int $depth = 0, string $parent_id = 'root' ): ?array {
		if ( ! is_array( $nodes ) || $depth > self::MAX_DEPTH ) {
			return null;
		}
		if ( isset( $nodes['type'] ) || isset( $nodes['id'] ) ) {
			$nodes = array( $nodes );
		}
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$node_id = isset( $node['id'] ) && is_scalar( $node['id'] ) ? (string) $node['id'] : '';
			if ( $node_id === $id ) {
				return array(
					'node'      => $node,
					'depth'     => $depth,
					'parent_id' => $parent_id,
				);
			}
			$s = isset( $node['settings'] ) && is_array( $node['settings'] ) ? $node['settings'] : array();
			if ( ! empty( $s['modules'] ) && is_array( $s['modules'] ) ) {
				$found = self::find_raw_node( $s['modules'], $id, $depth + 1, $node_id ?: 'root' );
				if ( $found ) {
					return $found;
				}
			}
			if ( ! empty( $s['grids'] ) && is_array( $s['grids'] ) ) {
				foreach ( $s['grids'] as $col ) {
					if ( is_array( $col ) ) {
						$found = self::find_raw_node( $col, $id, $depth + 1, $node_id ?: 'root' );
						if ( $found ) {
							return $found;
						}
					}
				}
			}
			if ( ! empty( $s['tabs'] ) && is_array( $s['tabs'] ) ) {
				foreach ( $s['tabs'] as $panel ) {
					if ( is_array( $panel ) ) {
						$found = self::find_raw_node( $panel, $id, $depth + 1, $node_id ?: 'root' );
						if ( $found ) {
							return $found;
						}
					}
				}
			}
		}
		return null;
	}

	/**
	 * Depth-first search for a node by ID.
	 *
	 * @param array  $nodes Validated tree.
	 * @param string $id    Target node ID.
	 * @param int    $depth Current depth.
	 * @return array{node:array,depth:int}|null
	 */
	public static function find_node( array $nodes, string $id, int $depth = 0, string $parent_id = 'root' ): ?array {
		foreach ( $nodes as $node ) {
			if ( isset( $node['id'] ) && $node['id'] === $id ) {
				return array(
					'node'      => $node,
					'depth'     => $depth,
					'parent_id' => $parent_id,
				);
			}
			foreach ( self::child_slots( $node ) as $slot ) {
				$found = self::find_node( isset( $slot['children'] ) ? $slot['children'] : array(), $id, $depth + 1, isset( $node['id'] ) ? $node['id'] : 'root' );
				if ( $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	/**
	 * Count total nodes across a tree recursively.
	 *
	 * @param array $nodes Tree nodes.
	 * @return int
	 */
	public static function count_nodes( array $nodes ): int {
		$total = 0;
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$total++;
			$s = isset( $node['settings'] ) && is_array( $node['settings'] ) ? $node['settings'] : array();
			if ( ! empty( $s['modules'] ) && is_array( $s['modules'] ) ) {
				$total += self::count_nodes( $s['modules'] );
			}
			if ( ! empty( $s['grids'] ) && is_array( $s['grids'] ) ) {
				foreach ( $s['grids'] as $col ) {
					if ( is_array( $col ) ) {
						$total += self::count_nodes( $col );
					}
				}
			}
			if ( ! empty( $s['tabs'] ) && is_array( $s['tabs'] ) ) {
				foreach ( $s['tabs'] as $panel ) {
					if ( is_array( $panel ) ) {
						$total += self::count_nodes( $panel );
					}
				}
			}
		}
		return $total;
	}

	/**
	 * Record a published snapshot (keeps the newest MAX_SNAPSHOTS records).
	 *
	 * @param int    $post_id  Page ID.
	 * @param array  $tree     Validated module tree.
	 * @param int    $revision Published revision number.
	 * @param string $title    Page title.
	 * @return void
	 */
	public static function push_snapshot( int $post_id, array $tree, int $revision, string $title ): void {
		$raw  = get_post_meta( $post_id, self::SNAPSHOT_KEY, true );
		$list = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : ( is_array( $raw ) ? $raw : array() );
		if ( ! is_array( $list ) ) {
			$list = array();
		}

		$user   = wp_get_current_user();
		$author = ( $user && $user->exists() ) ? $user->display_name : '系统';
		$entry  = array(
			'id'        => 'snap_' . $revision . '_' . time(),
			'revision'  => $revision,
			'savedAt'   => current_time( 'Y-m-d H:i:s' ),
			'title'     => $title,
			'nodeCount' => self::count_nodes( $tree ),
			'author'    => $author,
			'modules'   => $tree,
		);

		array_unshift( $list, $entry );
		$list = array_slice( $list, 0, self::MAX_SNAPSHOTS );
		$json = wp_json_encode( $list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( is_string( $json ) ) {
			update_post_meta( $post_id, self::SNAPSHOT_KEY, wp_slash( $json ) );
		}
	}

	/**
	 * List saved snapshot metadata (without heavy module trees).
	 *
	 * @param int $post_id Page ID.
	 * @return array<int,array{id:string,revision:int,savedAt:string,title:string,nodeCount:int,author:string}>
	 */
	public static function list_snapshots( int $post_id ): array {
		$raw  = get_post_meta( $post_id, self::SNAPSHOT_KEY, true );
		$list = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : ( is_array( $raw ) ? $raw : array() );
		if ( ! is_array( $list ) ) {
			return array();
		}
		$out = array();
		foreach ( $list as $item ) {
			if ( ! is_array( $item ) || empty( $item['id'] ) ) {
				continue;
			}
			$out[] = array(
				'id'        => (string) $item['id'],
				'revision'  => isset( $item['revision'] ) ? (int) $item['revision'] : 1,
				'savedAt'   => isset( $item['savedAt'] ) ? (string) $item['savedAt'] : '',
				'title'     => isset( $item['title'] ) ? (string) $item['title'] : '',
				'nodeCount' => isset( $item['nodeCount'] ) ? (int) $item['nodeCount'] : 0,
				'author'    => isset( $item['author'] ) ? (string) $item['author'] : '',
			);
		}
		return $out;
	}

	/**
	 * Retrieve a single snapshot including its validated module tree.
	 *
	 * @param int    $post_id     Page ID.
	 * @param string $snapshot_id Snapshot ID.
	 * @return array|null
	 */
	public static function get_snapshot( int $post_id, string $snapshot_id ): ?array {
		$raw  = get_post_meta( $post_id, self::SNAPSHOT_KEY, true );
		$list = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : ( is_array( $raw ) ? $raw : array() );
		if ( ! is_array( $list ) ) {
			return null;
		}
		foreach ( $list as $item ) {
			if ( is_array( $item ) && isset( $item['id'] ) && (string) $item['id'] === $snapshot_id ) {
				$modules         = isset( $item['modules'] ) && is_array( $item['modules'] ) ? $item['modules'] : array();
				$had_errors      = false;
				$item['modules'] = self::normalize_for_read( $modules, $had_errors, true );
				return $item;
			}
		}
		return null;
	}
}
