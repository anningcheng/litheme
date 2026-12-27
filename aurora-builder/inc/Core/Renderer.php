<?php
/**
 * Single server-side renderer for both the front end and the editor preview.
 *
 * Outputs:
 *  - HTML for a node subtree (wrapper section + module view)
 *  - Per-node CSS overrides for the rules in assets/css/main.css
 *
 * @package Litheme
 */

namespace Litheme\Core;

use Litheme\Support\Media;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

final class Renderer {

	/** @var array<int,bool> Tracks whether #lt-page-css was already printed in <head>. */
	private static array $preview_css_printed = array();

	/**
	 * Print initial preview page CSS inside <head>.
	 *
	 * @param int $post_id Page ID.
	 * @return void
	 */
	public static function print_preview_css( int $post_id ): void {
		if ( ! empty( self::$preview_css_printed[ $post_id ] ) ) {
			return;
		}
		$tree = Tree::load( $post_id );
		echo '<style id="lt-page-css">' . self::compile( $tree )['css'] . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- compiled CSS from validated schema.
		self::$preview_css_printed[ $post_id ] = true;
	}

	/**
	 * Reset per-request printed state (used in tests).
	 *
	 * @return void
	 */
	public static function reset_preview_css_state(): void {
		self::$preview_css_printed = array();
	}

	/**
	 * Render a full builder page (used by page-builder.php and front-page.php).
	 *
	 * @param int  $post_id Page ID.
	 * @param bool $preview Whether this is the iframe editor preview.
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
				? self::empty_preview_html() // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static HTML.
				: '<div class="lt-page-empty"><p>此页面尚未添加内容。</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo self::render_nodes( $tree, 0, 'root', $preview ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		if ( $preview ) {
			echo self::add_button_html( 'root', 'modules' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup.
		}

		echo '</div>';
	}

	/**
	 * Build the REST preview payload for a full page or one target node.
	 *
	 * Full mode returns the inner HTML of `.lt-page` (plus a root add button in
	 * preview mode). Node mode returns a single `<section data-lt-id>` subtree.
	 *
	 * @param array       $tree      Validated tree.
	 * @param string|null $target_id Target node ID; null/empty means full page.
	 * @return array{html:string,css:string,targetId:string|null,bodyClasses:array}
	 * @throws InvalidArgumentException When target_id is not found.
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
	 * Fast single-node preview from an already-validated subtree, avoiding full
	 * page validation on every keystroke in the inspector.
	 *
	 * @param array  $node        Validated target node.
	 * @param int    $depth       Node depth.
	 * @param string $parent_id   Parent node ID or "root".
	 * @param array  $raw_modules Raw top-level modules (used only to compute first-module header body classes).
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
	 * Render a list of nodes.
	 *
	 * @param array  $nodes     Validated nodes.
	 * @param int    $depth     Current depth.
	 * @param string $parent_id Parent node ID or "root".
	 * @param bool   $preview   Editor preview mode.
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
	 * Render one node wrapper and its module view.
	 *
	 * @param array  $node      Validated node.
	 * @param int    $depth     Depth (0 for top-level nodes).
	 * @param string $parent_id Parent node ID or "root".
	 * @param bool   $preview   Editor preview mode.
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
	 * Determine whether a rendered module produces visible elements inside the
	 * visual editor canvas (excluding scripts, styles and hidden slot buttons).
	 *
	 * @param string $html Rendered inner HTML of one module node.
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
	 * Preview-only clickable placeholder shown when a newly dragged module has
	 * empty default data (e.g. accordion, gallery, pricing table, slider).
	 *
	 * @param string $label Module label.
	 * @param string $type  Module type ID.
	 * @return string
	 */
	private static function empty_node_placeholder_html( string $label, string $type ): string {
		return '<div class="lt-node-empty" data-lt-action="settings" data-lt-empty-type="' . esc_attr( $type ) . '" role="button" tabindex="0">'
			. '<span class="lt-node-empty__name">' . esc_html( $label ) . '</span>'
			. '<span class="lt-node-empty__tip">模块已添加，点击此处或左上角编辑按钮配置内容</span>'
			. '</div>';
	}

	/**
	 * Render a container slot with stable data attributes used by drag and drop and
	 * by the parent Vue app when rebuilding module order.
	 *
	 * @param array  $nodes       Child nodes.
	 * @param int    $depth       Depth for children.
	 * @param string $parent_id   Parent node ID or "root".
	 * @param string $slot        Slot key: modules, grid:0, tabs:0.
	 * @param string $extra_class Extra CSS class.
	 * @param string $tag         Wrapper tag.
	 * @param bool   $preview     Editor preview mode.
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
	 * Preview-only "add module" button shown inside every slot.
	 *
	 * @param string $parent_id Slot parent ID.
	 * @param string $slot      Slot key.
	 * @return string
	 */
	public static function add_button_html( string $parent_id, string $slot ): string {
		// Intentionally no data-lt-slot attribute here: the button lives inside
		// its slot, and preview.js resolves the slot with closest('[data-lt-slot]').
		// Slot-only attributes also prevent collectSlots() from treating buttons
		// as nested containers.
		return '<button type="button" class="lt-slot-add" data-lt-slot-add><span aria-hidden="true">+</span> 添加模块</button>';
	}

	/**
	 * Empty-state markup used only in preview.
	 *
	 * @return string
	 */
	private static function empty_preview_html(): string {
		return '<div class="lt-empty-preview"><strong>页面还是空的</strong><p>从左侧选择一个模块，开始搭建你的页面。</p></div>';
	}

	/** Only compiled data is cached. Dynamic queries and post visibility stay live. */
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
