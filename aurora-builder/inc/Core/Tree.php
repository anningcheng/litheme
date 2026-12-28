<?php
/**
 * 模块树的存储、校验、查找与规范化。
 *
 * 这里是判断有效页面树形态的唯一权威。
 * 只有通过校验的树才会写入受保护的文章元数据。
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

	/** @var array<int,array> 按文章 ID 缓存的每次请求记忆化页面树。 */
	private static array $cache = array();

	/**
	 * 读取已发布的页面树。无效的存储数据会降级为空树。
	 *
	 * @param int $post_id 页面 ID。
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
	 * 将已校验的树持久化为单个 JSON 字符串。
	 *
	 * @param int   $post_id 页面 ID。
	 * @param array $tree    已校验的树。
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
	 * 清空内存中的页面缓存（用于测试或批量更新之后）。
	 *
	 * @param int|null $post_id 可选的要清除缓存的文章 ID。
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
	 * 校验并规范化完整的模块树。
	 *
	 * 未知字段会被剔除，缺失字段会获得默认值，无效值会回退到默认值，
	 * 结构数组会按列数 / 标签页数量调整大小，重复的 ID 或未知模块类型
	 * 会抛出异常。
	 *
	 * @param mixed $nodes 原始树。
	 * @return array
	 * @throws InvalidArgumentException 当树结构无效时抛出。
	 */
	public static function validate( $nodes, ?bool $allow_unfiltered = null ): array {
		if ( ! is_array( $nodes ) ) {
			throw new InvalidArgumentException( '模块树必须是一个数组。' );
		}

		// 为方便调用，也接受单个根节点，但始终返回列表。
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
	 * 针对已存储的树和已保存模块的读取时容错规范化。
	 *
	 * 合并最新的模块字段结构默认值，同时跳过未知或畸形节点，
	 * 而不是在前台读取时抛出未捕获的异常。
	 *
	 * @param mixed     $nodes            存储的原始节点。
	 * @param bool      $had_errors       如果任一节点无效/被跳过，则设为 true。
	 * @param bool|null $allow_unfiltered 是否保留原始代码字段（对受信任的数据库存储为 true）。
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
	 * 递归校验单个节点及其容器插槽。
	 *
	 * @param mixed     $node             原始节点。
	 * @param int       $depth            当前深度。
	 * @param array     $seen             已出现的 ID（按引用传递）。
	 * @param int       $count            节点计数（按引用传递）。
	 * @param bool|null $allow_unfiltered 可选的未过滤 HTML 覆盖开关。
	 * @return array
	 * @throws InvalidArgumentException 当数据无效时抛出。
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
	 * normalize_node() 的容错版本，用于读取时的字段结构升级。
	 *
	 * @param mixed     $node             原始节点。
	 * @param int       $depth            当前深度。
	 * @param array     $seen             已出现的 ID（按引用传递）。
	 * @param int       $count            节点计数（按引用传递）。
	 * @param bool      $had_errors       如果该节点或其后代被跳过，则翻转为 true。
	 * @param bool|null $allow_unfiltered 可选的未过滤 HTML 覆盖开关。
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
	 * 返回已校验节点的插槽定义（标签 + 子节点）。
	 *
	 * @param array $node 已校验的节点。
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
	 * 在已知深度校验单个节点子树（供快速局部预览使用，
	 * 使得编辑一个模块时不会重新校验页面上的
	 * 每个兄弟节点）。
	 *
	 * @param mixed $node  原始节点。
	 * @param int   $depth 当前深度。
	 * @return array
	 * @throws InvalidArgumentException 当数据无效时抛出。
	 */
	public static function validate_subtree( $node, int $depth = 0, ?bool $allow_unfiltered = null ): array {
		$seen  = array();
		$count = 0;
		return self::normalize_node( $node, $depth, $seen, $count, $allow_unfiltered );
	}

	/**
	 * 在传入的树中按 ID 定位原始（未校验）节点，且不实例化
	 * 兄弟模块的字段结构。
	 *
	 * @param mixed  $nodes     原始节点列表。
	 * @param string $id        目标节点 ID。
	 * @param int    $depth     当前深度。
	 * @param string $parent_id 当前父节点 ID。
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
	 * 按 ID 深度优先搜索节点。
	 *
	 * @param array  $nodes 已校验的树。
	 * @param string $id    目标节点 ID。
	 * @param int    $depth 当前深度。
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
	 * 递归统计整棵树中的节点总数。
	 *
	 * @param array $nodes 树节点。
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
	 * 记录一次已发布快照（保留最新的 MAX_SNAPSHOTS 条记录）。
	 *
	 * @param int    $post_id  页面 ID。
	 * @param array  $tree     已校验的模块树。
	 * @param int    $revision 已发布的修订版本号。
	 * @param string $title    页面标题。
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
	 * 列出已保存快照的元数据（不包含体积较大的模块树）。
	 *
	 * @param int $post_id 页面 ID。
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
	 * 获取单个快照，包含已校验的模块树。
	 *
	 * @param int    $post_id     页面 ID。
	 * @param string $snapshot_id 快照 ID。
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
