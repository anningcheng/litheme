<?php
/**
 * Theme supports, sidebars, image sizes, body classes and Module hooks.
 *
 * @package Litheme
 */

namespace Litheme\Core;
use Litheme\Support\Sanitizer;

defined( 'ABSPATH' ) || exit;

final class Theme {

	/**
	 * Register theme hooks.
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'after_setup_theme', array( self::class, 'setup' ), 10 );
		add_action( 'widgets_init', array( self::class, 'register_sidebars' ) );
		add_action( 'wp_head', array( self::class, 'head_meta' ), 2 );
		add_action( 'wp_head', array( self::class, 'head_custom_code' ), 99 );
		add_action( 'wp_footer', array( self::class, 'footer_custom_code' ), 99 );
		add_filter( 'document_title_separator', array( self::class, 'title_separator' ) );
		add_filter( 'pre_get_document_title', array( self::class, 'home_document_title' ) );
		add_filter( 'body_class', array( self::class, 'body_class' ), 20 );
		add_filter( 'excerpt_length', array( self::class, 'excerpt_length' ), 999 );
		add_filter( 'excerpt_more', array( self::class, 'excerpt_more' ) );
		add_filter( 'wp_handle_upload_prefilter', array( self::class, 'rename_upload_file' ) );
		add_filter( 'use_block_editor_for_post', array( self::class, 'use_block_editor_for_post' ), 10, 2 );
		add_filter( 'comments_open', array( self::class, 'filter_comments_open' ), 20, 2 );
		add_action( 'pre_comment_on_post', array( self::class, 'block_comment_submission' ), 1 );
		add_filter( 'rest_pre_insert_comment', array( self::class, 'block_rest_comment' ), 10, 2 );
	}

	/**
	 * Standard WordPress theme supports, Module image sizes and perf tweaks.
	 *
	 * @return void
	 */
	public static function setup(): void {
		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		$thumb_w = max( 100, (int) Settings::get( 'thumb_width', 480 ) );
		$thumb_h = max( 100, (int) Settings::get( 'thumb_height', 320 ) );
		set_post_thumbnail_size( $thumb_w, $thumb_h, true );
		add_image_size( 'default', $thumb_w, $thumb_h, true );
		add_image_size( 'product-large', 800, 800, true );
		add_image_size( 'product-small', 150, 150, true );

		add_filter( 'pre_option_link_manager_enabled', '__return_true' );
		if ( '1' === (string) Settings::get( 'classic_widgets', '0' ) ) {
			add_filter( 'gutenberg_use_widgets_block_editor', '__return_false' );
			add_filter( 'use_widgets_block_editor', '__return_false' );
		}

		add_theme_support( 'custom-logo', array( 'height' => 64, 'width' => 200, 'flex-height' => true, 'flex-width' => true ) );
		add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );
		add_theme_support( 'responsive-embeds' );
		add_theme_support( 'align-wide' );
		add_theme_support( 'automatic-feed-links' );
		register_nav_menus(
			array(
				'primary' => '主导航',
				'footer'  => '页脚导航',
			)
		);
		$GLOBALS['content_width'] = 1200;


		if ( '1' === (string) Settings::get( 'disable_emoji', '1' ) ) {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'embed_head', 'print_emoji_detection_script' );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
			remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
			remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
			add_filter( 'emoji_svg_url', '__return_false' );
		}
	}

	/**
	 * Register primary and footer sidebars used by inner pages, sidebar-layout
	 * module and footer.php.
	 *
	 * @return void
	 */
	public static function register_sidebars(): void {
		register_sidebar(
			array(
				'name'          => '默认侧边栏',
				'id'            => 'primary',
				'description'   => '显示在文章、分类、页面及「边栏布局」模块中的侧边栏小工具。',
				'before_widget' => '<div id="%1$s" class="widget %2$s">',
				'after_widget'  => '</div>',
				'before_title'  => '<h3 class="widget-title">',
				'after_title'   => '</h3>',
			)
		);

		register_sidebar(
			array(
				'name'          => '页脚工具',
				'id'            => 'footer',
				'description'   => '多列风格页脚的小工具栏区域。',
				'before_widget' => '<div id="%1$s" class="col-md-4 col-sm-8 hidden-xs widget %2$s">',
				'after_widget'  => '</div>',
				'before_title'  => '<h3 class="widget-title">',
				'after_title'   => '</h3>',
			)
		);
	}

	public static function first_module_body_classes(array $modules): array {
		$first = $modules[0] ?? [];
		return ($first['type'] ?? '') === 'section' && !empty($first['settings']['overlayHeader']) ? ['lt-overlay'] : [];
	}

	/**
	 * Header-related body classes and whether each applies. The builder toggles
	 * the same set when header settings change.
	 *
	 * @return array<string,bool>
	 */
	public static function header_classes(): array {
		return array(
			'lt-showcase'          => Settings::get( 'visual_style' ) === 'showcase',
			'header-fixed'         => Settings::get( 'header_fixed' ) === '1',
			'mobile-header-center' => Settings::get( 'mobile_header_style' ) === '1',
			'lt-header-floating'   => Settings::get( 'header_layout' ) === 'floating',
			'lt-has-topbar'        => self::has_topbar(),
			'lt-header-light-ink'  => Settings::get( 'header_bg' ) && Settings::get( 'header_style' ) === '1',
		);
	}

	/**
	 * Utility bar links that have both a label and a URL.
	 *
	 * @return array
	 */
	public static function topbar_links(): array {
		if ( Settings::get( 'topbar_enable' ) !== '1' ) {
			return array();
		}
		return array_filter( Settings::get( 'topbar_links' ), static fn( $row ) => $row['title'] !== '' && $row['link']['url'] );
	}

	public static function has_topbar(): bool {
		return Settings::get( 'topbar_enable' ) === '1' && ( self::topbar_links() || trim( Settings::get( 'topbar_tel' ) ) !== '' );
	}

	/**
	 * Body classes for header mode, locale, transparent overlay and preview mode.
	 *
	 * @param array $classes Existing classes.
	 * @return array
	 */
	public static function body_class( array $classes ): array {
		$classes[] = 'lt-theme';

		$classes = array_merge( $classes, array_keys( array_filter( self::header_classes() ) ) );
		if ( Settings::get( 'visual_style' ) === 'showcase' && ( is_search() || is_category() || is_tag() || is_home() ) ) {
			$view = litheme_current_view();
			if ( $view !== '' ) $classes[] = 'lt-view-' . $view;
		}

		$locale    = get_locale();
		$classes[] = ( 0 === strpos( $locale, 'zh_' ) ) ? 'lang-cn' : 'lang-other';

		$font = (string) Settings::get( 'font_style', 'system' );
		if ( in_array( $font, array( 'system', 'editorial' ), true ) ) {
			$classes[] = 'lt-font--' . $font;
		}

		if ( Preview::is_active() ) {
			$classes[] = 'lt-preview-mode';
		}

		// Builder page: derive abs / menu-white / menu-default from first module.
		$queried_id = (int) get_queried_object_id();
		if ( Account::active() ) {
			$classes[] = 'lt-account-active';
		} elseif ( $queried_id && is_page() && 'page-builder.php' === get_page_template_slug( $queried_id ) ) {
			$tree    = Tree::load( $queried_id );
			$classes = array_merge( $classes, self::first_module_body_classes( $tree ) );
		} elseif ( ! is_singular( [ Docs::TYPE, Products::TYPE ] ) && ( ! is_post_type_archive( Docs::TYPE ) || Settings::get( 'visual_style' ) === 'showcase' ) ) {
			// Only templates that render a banner can have a merged transparent header.
			if (
				'1' === (string) Settings::get( 'enable_banner', '1' )
				&& '2' === (string) Settings::get( 'banner_style', '1' )
			) {
				$classes[] = 'abs';
				$classes[] = '1' === (string) Settings::get( 'banner_color', '0' ) ? 'menu-default' : 'menu-white';
				if ( '' !== (string) Settings::get( 'logo_light', '' ) ) {
					$classes[] = 'better-logo';
				}
			}
		}

		return apply_filters('litheme_body_classes',array_values(array_unique($classes)));
	}

	/**
	 * Render the mobile menu toggle button at either the left (style=1) or
	 * right (style=0) slot in header.php.
	 *
	 * @param int $slot Slot position (0 right, 1 left).
	 * @return string
	 */
	public static function mobile_menu_toggle( int $slot = 0 ): string {
		$configured = (int) Settings::get( 'mobile_header_style', '0' );
		if ( $slot !== $configured ) {
			return '';
		}
		return '<div class="header-mobile-menu navbar-toggle collapsed" role="button" tabindex="0" aria-label="打开导航菜单" aria-expanded="false" aria-controls="lt-module-nav" ><svg class="header-mobile-menu-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24"><path d="M3 6h18"/><path d="M3 12h18"/><path d="M3 18h18"/></svg></div>';
	}

	/**
	 * Excerpt length aligned with Module defaults.
	 *
	 * @param int $length Default length.
	 * @return int
	 */
	public static function excerpt_length( $length ): int {
		$lang = get_locale();
		return ( 0 === strpos( $lang, 'zh_' ) ) ? 180 : 120;
	}

	/**
	 * Excerpt ellipsis.
	 *
	 * @param string $more Default suffix.
	 * @return string
	 */
	public static function excerpt_more( $more ): string {
		return '…';
	}

	/**
	 * Builder pages use the classic editor as a fallback for page content;
	 * all page structure lives in the builder.
	 *
	 * @param bool    $use  Whether to use the block editor.
	 * @param \WP_Post $post Post object.
	 * @return bool
	 */
	public static function use_block_editor_for_post( $use, $post ) {
		if ( $post && isset( $post->ID ) && 'page-builder.php' === get_page_template_slug( $post->ID ) ) {
			return false;
		}
		return $use;
	}

	/**
	 * Output favicon, SEO meta tags, Open Graph and attachment noindex.
	 *
	 * @return void
	 */
	public static function head_meta(): void {
		$fav = (string) Settings::get( 'favicon', '' );
		if (!$fav && !has_site_icon()) {
			echo '<link rel="icon" type="image/svg+xml" href="'.esc_url(LITHEME_URI.'assets/images/mark.svg').'">';
		}
		if ( '' !== $fav ) {
			$fav_url = (string) \Litheme\Support\Media::url($fav);
			if ( '' !== $fav_url ) {
				echo '<link rel="icon" href="' . esc_url( $fav_url ) . '">' . "\n";
			}
		}

		if ( Account::active() || '1' !== (string) Settings::get( 'seo_enable', '1' ) ) {
			return;
		}

		if ( is_attachment() && '1' === (string) Settings::get( 'noindex_attachment', '1' ) ) {
			echo '<meta name="robots" content="noindex,follow">' . "\n";
		}

		if (is_singular('post') && !post_password_required()) {
			$id = get_queried_object_id();
			echo \Litheme\Support\Html::json_ld('Article', [
				'headline'=>get_the_title($id), 'url'=>get_permalink($id),
				'datePublished'=>get_the_date(DATE_W3C,$id), 'dateModified'=>get_the_modified_date(DATE_W3C,$id),
				'author'=>['@type'=>'Person','name'=>get_the_author_meta('display_name',get_post_field('post_author',$id))],
				'image'=>get_the_post_thumbnail_url($id,'full') ?: []
			]);
		}
		$title = wp_get_document_title();
		$desc  = '';
		$kw    = '';

		if ( is_front_page() || is_home() ) {
			$kw   = trim( (string) Settings::get( 'home_keywords', '' ) );
			$desc = trim( (string) Settings::get( 'home_description', '' ) );
			if ( '' === $desc ) {
				$desc = (string) get_bloginfo( 'description' );
			}
		} elseif ( is_singular() ) {
			$post      = get_queried_object();
			$protected = $post instanceof \WP_Post ? post_password_required( $post ) : post_password_required();
			if ( ! $protected ) {
				if ( $post && isset( $post->post_content ) ) {
					$desc = wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_excerpt ? $post->post_excerpt : $post->post_content ) ), 40, '' );
				}
				$tags = get_the_tags();
				if ( is_array( $tags ) ) {
					$kw = implode( ',', wp_list_pluck( $tags, 'name' ) );
				}
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$desc = trim( wp_strip_all_tags( (string) term_description() ) );
		}

		if ( '' !== $kw ) {
			echo '<meta name="keywords" content="' . esc_attr( $kw ) . '">' . "\n";
		}
		if ( '' !== $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
		}

		if ( '1' === (string) Settings::get( 'open_graph', '1' ) ) {
			echo '<meta property="og:type" content="' . ( is_singular( 'post' ) ? 'article' : 'website' ) . '">' . "\n";
			echo '<meta property="og:title" content="' . esc_attr( $title ) . '">' . "\n";
			if ( '' !== $desc ) {
				echo '<meta property="og:description" content="' . esc_attr( $desc ) . '">' . "\n";
			}
			echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '">' . "\n";
			if ( is_singular() && ! post_password_required() && has_post_thumbnail() ) {
				$thumb = get_the_post_thumbnail_url( get_queried_object_id(), 'large' );
				if ( $thumb ) {
					echo '<meta property="og:image" content="' . esc_url( $thumb ) . '">' . "\n";
				}
			}
		}
	}

	/**
	 * Custom title separator when built-in SEO is active.
	 *
	 * @param string $sep Default separator.
	 * @return string
	 */
	public static function title_separator( string $sep ): string {
		if ( '1' !== (string) Settings::get( 'seo_enable', '1' ) ) {
			return $sep;
		}
		$custom = trim( (string) Settings::get( 'title_sep', '|' ) );
		return '' !== $custom ? $custom : $sep;
	}

	/**
	 * Custom front-page document title when configured.
	 *
	 * @param string $title Existing title.
	 * @return string
	 */
	public static function home_document_title( string $title ): string {
		if ( '1' === (string) Settings::get( 'seo_enable', '1' ) && ( is_front_page() || is_home() ) ) {
			$custom = trim( (string) Settings::get( 'home_title', '' ) );
			if ( '' !== $custom ) {
				return $custom;
			}
		}
		return $title;
	}

	/**
	 * Print admin-configured head code on public front-end pages.
	 *
	 * @return void
	 */
	public static function head_custom_code(): void {
		if ( Preview::is_active() ) {
			return;
		}
		$code = (string) Settings::get( 'head_code', '' );
		if ( '' !== trim( $code ) ) {
			echo "\n" . $code . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- admin-only custom head snippet.
		}
	}

	/**
	 * Print admin-configured footer code on public front-end pages.
	 *
	 * @return void
	 */
	public static function footer_custom_code(): void {
		if ( Preview::is_active() ) {
			return;
		}
		$code = (string) Settings::get( 'footer_code', '' );
		if ( '' !== trim( $code ) ) {
			echo "\n" . $code . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- admin-only custom footer snippet.
		}
	}

	/**
	 * Enforce global "启用文章评论区" toggle at WordPress core level.
	 *
	 * @param bool $open    Current open state.
	 * @param int  $post_id Post ID.
	 * @return bool
	 */
	public static function filter_comments_open( bool $open, $post_id ): bool {
		if ( '1' !== (string) Settings::get( 'comments_open', '1' ) ) {
			return false;
		}
		return $open;
	}

	/**
	 * Block direct POST submissions to wp-comments-post.php when comments are disabled.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function block_comment_submission( int $post_id ): void {
		if ( '1' !== (string) Settings::get( 'comments_open', '1' ) ) {
			wp_die( '本站评论功能已关闭。', '评论已关闭', array( 'response' => 403 ) );
		}
	}

	/**
	 * Block WP REST API comment submissions when comments are disabled.
	 *
	 * @param array|\WP_Error  $prepared_comment Prepared comment array.
	 * @param \WP_REST_Request $request          REST request.
	 * @return array|\WP_Error
	 */
	public static function block_rest_comment( $prepared_comment, $request ) {
		if ( '1' !== (string) Settings::get( 'comments_open', '1' ) ) {
			return new \WP_Error( 'lt_comments_closed', '本站评论功能已关闭。', array( 'status' => 403 ) );
		}
		return $prepared_comment;
	}

	/**
	 * Optionally rename uploaded filenames to safe timestamped hashes.
	 *
	 * @param array $file Upload array.
	 * @return array
	 */
	public static function rename_upload_file( array $file ): array {
		if ( '1' !== (string) Settings::get( 'file_upload_rename', '0' ) || empty( $file['name'] ) ) {
			return $file;
		}
		$info = pathinfo( (string) $file['name'] );
		$ext  = ! empty( $info['extension'] ) ? '.' . strtolower( (string) $info['extension'] ) : '';
		$file['name'] = gmdate( 'YmdHis' ) . '-' . substr( md5( $file['name'] . wp_rand() ), 0, 8 ) . $ext;
		return $file;
	}
}
