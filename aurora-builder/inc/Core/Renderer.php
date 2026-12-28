<?php
/**
 * 前台与编辑器预览共用的单一服务端渲染器。
 *
 * 输出：
 *  - 节点子树的 HTML（包装 section + 模块视图）
 *  - 针对 assets/css/main.css 中规则的按节点 CSS 覆写
 *
 * @package Litheme
 */

namespace Litheme\Core;

use Litheme\Support\Media;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

final class Renderer {

	/** @var array<int,bool> 记录 #lt-page-css 是否已在 <head> 中输出。 */
	private static array $preview_css_printed = array();

	/**
	 * 在 <head> 内输出初始预览页面 CSS。
	 *
	 * @param int $post_id 页面 ID。
	 * @return void
	 */
	public static function print_preview_css( int $post_id ): void {
		if ( ! empty( self::$preview_css_printed[ $post_id ] ) ) {
			return;
		}
		$tree = Tree::load( $post_id );
		echo '<style id="lt-page-css">' . self::compile( $tree )['css'] . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 由已校验字段结构编译生成的 CSS。
		self::$preview_css_printed[ $post_id ] = true;
	}

	/**
	 * 重置每次请求的已输出状态（用于测试）。
	 *
	 * @return void
	 */
	public static function reset_preview_css_state(): void {
		self::$preview_css_printed = array();
	}

	/**
	 * 渲染完整的搭建器页面（供 page-builder.php 和 front-page.php 使用）。
	 *
	 * @param int  $post_id 页面 ID。
	 * @param bool $preview 是否为 iframe 编辑器预览。
	 * @return void
	 */
	public static function render_page( int $post_id, bool $preview = false ): void {
		$tree = Tree::load( $post_id );

		if ( $preview && empty( self::$preview_css_printed[ $post_id ] ) ) {
			self::print_preview_css( $post_id );
		}
		echo '<div class="lt-page"'.($preview ? ' data-lt-slot="modules" data-lt-parent-id="root"' : '').'>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		if ( ! $tree ) {
			echo $preview
				? self::empty_preview_html() // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 静态 HTML。
				: '<div class="lt-page-empty"><p>此页面尚未添加内容。</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo self::render_nodes( $tree, 0, 'root', $preview ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		if ( $preview ) {
			echo self::add_button_html( 'root', 'modules' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 静态标记。
		}

		echo '</div>';
	}

	/**
	 * 为整页或单个目标节点构建 REST 预览响应数据。
	 *
	 * 完整模式返回 `.lt-page` 的内部 HTML（预览模式下还会附带根级添加按钮）。
	 * 节点模式返回单个 `<section data-lt-id>` 子树。
	 *
	 * @param array       $tree      已校验的页面树。
	 * @param string|null $target_id 目标节点 ID；null 或空表示整页。
	 * @return array{html:string,css:string,targetId:string|null,bodyClasses:array}
	 * @throws InvalidArgumentException 当找不到 target_id 时抛出。
	 */
	public static function preview( array $tree, ?string $target_id ): array {
		$body_classes = Theme::first_module_body_classes( $tree );

		if ( null === $target_id || '' === $target_id ) {
			$html = '';
			if ( ! $tree ) {
				$html .= self::empty_preview_html();
			} else {
				$html .= self::render_nodes( $tree, 0, 'root', true );
			}
			$html .= self::add_button_html( 'root', 'modules' );

			return array(
				'html'        => $html,
				'css'         => self::compile( $tree )['css'],
				'targetId'    => null,
				'bodyClasses' => $body_classes,
			);
		}

		$found = Tree::find_node( $tree, $target_id );
		if ( ! $found ) {
			throw new InvalidArgumentException( '目标模块不存在，请刷新页面后重试。' );
		}

		$node = $found['node'];
		return array(
			'html'        => self::render_node( $node, $found['depth'], isset( $found['parent_id'] ) ? $found['parent_id'] : 'root', true ),
			'css'         => self::compile( [ $node ] )['css'],
			'targetId'    => $target_id,
			'bodyClasses' => $body_classes,
		);
	}

	/**
	 * 基于已校验子树的快速单节点预览，避免在属性面板中每次按键
	 * 都重新校验整页。
	 *
	 * @param array  $node        已校验的目标节点。
	 * @param int    $depth       节点深度。
	 * @param string $parent_id   父节点 ID 或 "root"。
	 * @param array  $raw_modules 原始顶层模块（仅用于计算首个模块的页头 body 类名）。
	 * @return array{html:string,css:string,targetId:string,bodyClasses:array}
	 */
	public static function preview_subtree( array $node, int $depth, string $parent_id, array $raw_modules = array() ): array {
		$body_classes = Theme::first_module_body_classes( $raw_modules );

		return array(
			'html'        => self::render_node( $node, $depth, $parent_id, true ),
			'css'         => self::compile( [ $node ] )['css'],
			'targetId'    => (string) $node['id'],
			'bodyClasses' => $body_classes,
		);
	}

	/**
	 * 渲染节点列表。
	 *
	 * @param array  $nodes     已校验的节点。
	 * @param int    $depth     当前深度。
	 * @param string $parent_id 父节点 ID 或 "root"。
	 * @param bool   $preview   编辑器预览模式。
	 * @return string
	 */
	public static function render_nodes( array $nodes, int $depth, string $parent_id, bool $preview ): string {
		$html = '';
		foreach ( $nodes as $i=>$node ) {
			if ($depth===0) Media::first_section($i===0);
			$html .= self::render_node( $node, $depth, $parent_id, $preview );
		}
		if ($depth===0) Media::first_section(false);
		return $html;
	}

	/**
	 * 渲染单个节点包装层及其模块视图。
	 *
	 * @param array  $node      已校验的节点。
	 * @param int    $depth     深度（顶层节点为 0）。
	 * @param string $parent_id 父节点 ID 或 "root"。
	 * @param bool   $preview   编辑器预览模式。
	 * @return string
	 */
	public static function render_node( array $node, int $depth, string $parent_id, bool $preview ): string {
		$module = ModuleRegistry::get( isset( $node['type'] ) ? (string) $node['type'] : '' );
		if ( ! $module ) {
			return '';
		}

		$settings = isset( $node['settings'] ) && is_array( $node['settings'] ) ? $node['settings'] : array();
		$context  = array(
			'id'        => (string) $node['id'],
			'depth'     => $depth,
			'parent_id' => $parent_id,
			'preview'   => $preview,
		);

		$classes = ['lt-node','lt-node--'.$module->id(),isset($settings['customClass']) && is_string($settings['customClass']) ? $settings['customClass'] : ''];
		if ( ! empty( $settings['background'] ) && \Litheme\Support\Color::pale( $settings['background'] ) ) $classes[] = 'lt-pale';
		if (isset($settings['hideOn']) && is_array($settings['hideOn'])) {
			foreach ($settings['hideOn'] as $device=>$hide) if ($hide) $classes[] = 'lt-hide-'.$device;
		}
		$html = '<section id="lt-node-'.esc_attr($node['id']).'" class="'.esc_attr(trim(implode(' ',$classes))).'"';
		if ($preview) {
			$html .= ' data-lt-id="'.esc_attr($node['id']).'" data-lt-type="'.$module->id().'" data-lt-label="'.esc_attr($module->label()).'"';
		}
		$animate = isset($settings['animate']) && is_string($settings['animate']) ? $settings['animate'] : 'none';
		if ($animate !== 'none') $html .= ' data-lt-animate="'.esc_attr($animate).'"';
		$html .= '>';
		if (!empty($settings['anchor']) && is_string($settings['anchor'])) $html .= '<span class="lt-anchor" id="'.esc_attr($settings['anchor']).'"></span>';
		$inner_html = $module->render($settings,$context,new self());

		if ( $preview && ! self::has_visible_preview_content( $inner_html ) ) {
			$inner_html .= self::empty_node_placeholder_html( $module->label(), (string) $node['type'] );
		}

		$html .= $inner_html;
		$html .= '</section>';

		return $html;
	}

	/**
	 * 判断已渲染的模块是否在可视化编辑器画布内产生可见元素
	 * （不包含脚本、样式和隐藏的插槽按钮）。
	 *
	 * @param string $html 单个模块节点渲染后的内部 HTML。
	 * @return bool
	 */
	private static function has_visible_preview_content( string $html ): bool {
		if ( '' === trim( $html ) ) {
			return false;
		}
		if ( preg_match( '/class="(?:[^"]*\s)?(lt-slot|lt-btn|lt-divider)(?:\s|")/i', $html ) ) {
			return true;
		}
		if ( preg_match( '/<(img|svg|video|audio|iframe|canvas|hr|input|textarea|select)\b/i', $html ) ) {
			return true;
		}
		$stripped = preg_replace( '/<(script|style|noscript)\b[^>]*>.*?<\/\1>/is', '', $html );
		$stripped = preg_replace( '/<button\b[^>]*class="[^"]*lt-slot-add[^"]*"[^>]*>.*?<\/button>/is', '', (string) $stripped );
		$text     = trim( html_entity_decode( wp_strip_all_tags( (string) $stripped ), ENT_QUOTES, 'UTF-8' ) );
		return '' !== $text;
	}

	/**
	 * 仅用于预览的可点击占位符，当新拖入的模块默认数据为空时显示
	 * （例如折叠面板、图库、价格表、轮播）。
	 *
	 * @param string $label 模块标签。
	 * @param string $type  模块类型 ID。
	 * @return string
	 */
	private static function empty_node_placeholder_html( string $label, string $type ): string {
		return '<div class="lt-node-empty" data-lt-action="settings" data-lt-empty-type="' . esc_attr( $type ) . '" role="button" tabindex="0">'
			. '<span class="lt-node-empty__name">' . esc_html( $label ) . '</span>'
			. '<span class="lt-node-empty__tip">模块已添加，点击此处或左上角编辑按钮配置内容</span>'
			. '</div>';
	}

	/**
	 * 渲染容器插槽，并附带稳定的 data 属性，供拖放和父级 Vue 应用
	 * 重建模块顺序时使用。
	 *
	 * @param array  $nodes       子节点。
	 * @param int    $depth       子节点的深度。
	 * @param string $parent_id   父节点 ID 或 "root"。
	 * @param string $slot        插槽键：modules、grid:0、tabs:0。
	 * @param string $extra_class 额外的 CSS 类名。
	 * @param string $tag         包装标签。
	 * @param bool   $preview     编辑器预览模式。
	 * @return string
	 */
	public function render_slot( array $nodes, int $depth, string $parent_id, string $slot, string $extra_class = '', string $tag = 'div', bool $preview = false ): string {
		$tag = in_array( $tag, array( 'div', 'section', 'aside', 'nav' ), true ) ? $tag : 'div';

		$html  = '<' . $tag . ' class="' . esc_attr( trim( 'lt-slot ' . $extra_class ) ) . '"';
		if ($preview) {
			$html .= ' data-lt-parent-id="' . esc_attr($parent_id) . '" data-lt-slot="' . esc_attr($slot) . '"';
		}
		$html .= '>';
		$html .= self::render_nodes( $nodes, $depth, $parent_id, $preview );
		if ( $preview ) {
			$html .= self::add_button_html( $parent_id, $slot );
		}
		$html .= '</' . $tag . '>';

		return $html;
	}

	/**
	 * 仅用于预览的「添加模块」按钮，显示在每个插槽内。
	 *
	 * @param string $parent_id 插槽的父节点 ID。
	 * @param string $slot      插槽键。
	 * @return string
	 */
	public static function add_button_html( string $parent_id, string $slot ): string {
		// 这里有意不添加 data-lt-slot 属性：该按钮位于插槽内部，
		// 而 preview.js 通过 closest('[data-lt-slot]') 解析所属插槽。
		// 仅给插槽添加该属性还能防止 collectSlots() 把按钮
		// 误判为嵌套容器。
		return '<button type="button" class="lt-slot-add" data-lt-slot-add><span aria-hidden="true">+</span> 添加模块</button>';
	}

	/**
	 * 仅用于预览的空状态标记。
	 *
	 * @return string
	 */
	private static function empty_preview_html(): string {
		return '<div class="lt-empty-preview"><strong>页面还是空的</strong><p>从左侧选择一个模块，开始搭建你的页面。</p></div>';
	}

	/** 只缓存编译后的数据。动态查询和文章可见性仍实时生效。 */
	public static function compile(array $nodes): array {
		$css = '';
		$walk = static function(array $nodes) use (&$walk,&$css): void {
			foreach ($nodes as $node) {
				if (!is_array($node) || empty($node['type']) || empty($node['id']) || !is_scalar($node['type']) || !is_scalar($node['id'])) {
					continue;
				}
				$m = ModuleRegistry::get((string)$node['type']);
				if (!$m) {
					continue;
				}
				$s = isset($node['settings']) && is_array($node['settings']) ? $node['settings'] : [];
				if ($m instanceof \Litheme\Modules\Layout\SavedBlockModule) {
					$ref = $m->resolve($s,(string)$node['id']);
					if ($ref) $walk([$ref]);
				}
				$css .= $m->style_css($s,(string)$node['id']);
				foreach ($m->container_slots($s) as $slot) {
					if (!empty($slot['children']) && is_array($slot['children'])) {
						$walk($slot['children']);
					}
				}
			}
		};
		$walk($nodes);
		return ['css' => $css, 'assets' => ['version' => LITHEME_CACHE_VERSION]];
	}
}
