<?php
namespace Litheme\Commerce;

use Litheme\Commerce\Content\AdminUi;
use Litheme\Commerce\Content\Parser;
use Litheme\Commerce\Content\Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * 文章付费墙、付费复制、付费内容、付费下载与隐藏下载。
 *
 * 安全模型
 * --------------
 * - 价格始终在服务端根据文章元数据 / 区块属性重新计算；前台只
 *   提交条目引用。`purchase_item()` 是商城前台使用的唯一权威入口。
 * - 未购买访客绝不会在 HTML、REST、Feed 或摘要中收到付费文章正文、付费区块的 InnerBlocks 或
 *   真实下载 URL。
 * - 权益通过 `Entitlements::has()` 校验（该方法同时处理访客 cookie）。
 * - 编辑预览：站点管理员（`manage_options`）和文章作者可以查看其正在查看或编辑的文章中的
 *   每个付费区块 / 付费下载。该绕过特意仅限当前用户，并在
 *   `has_access()` / `can_bypass()` 中明确说明。
 * - 按用户组限制的下载使用 `Groups::in_group()`（显式用户组 + 生效中的会员用户组）。
 */
final class Content {

	public const META_READ       = '_lt_paid_read';
	public const META_READ_PRICE = '_lt_paid_read_price';
	public const META_COPY       = '_lt_paid_copy';
	public const META_COPY_PRICE = '_lt_paid_copy_price';
	public const NONCE_META      = 'lt_paywall_meta';
	public const NONCE_BUY       = 'lt_purchase';

	public const BLOCK_CONTENT   = 'litheme/paid-content';
	public const BLOCK_DOWNLOAD  = 'litheme/paid-download';
	public const BLOCK_HIDDEN    = 'litheme/hidden-download';
	public const BLOCK_COPY_INFO = 'litheme/paid-copy-info';

	public const SCRIPT_BLOCKS = 'lt-commerce-blocks';
	public const SCRIPT_GUARD  = 'lt-content-guard';
	public const STYLE_PAYWALL = 'lt-content-paywall';

	public const TYPES = [ 'read', 'copy', 'download', 'block' ];

	private static bool $booted = false;

	/** 当前由我们渲染的文章（REST 规范化、预览片段）。 */
	private static ?int $forced_post_id = null;

	/** `$forced_post_id` 生效时的渲染模式：rest | fragment。 */
	private static string $forced_mode = '';

	/** 深度保护：值 > 0 时我们的内容过滤器不介入（用于预览格式化）。 */
	private static int $pass_through = 0;

	/** @var array<string,string> 脱敏占位符 => 最终 HTML（付费阅读）。 */
	private static array $tokens = [];

	/** @var array<string,int> 标记 nonce => 文章 ID（复制锁定包裹）。 */
	private static array $markers = [];

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		add_action( 'init', [ self::class, 'register_assets_and_blocks' ] );
		if ( did_action( 'init' ) ) {
			self::register_assets_and_blocks();
		}
		add_action( 'add_meta_boxes', [ self::class, 'add_meta_boxes' ], 10, 2 );
		add_action( 'save_post_post', [ self::class, 'save_meta' ], 10, 2 );
		add_action( 'enqueue_block_editor_assets', [ self::class, 'enqueue_editor_assets' ] );
		add_action( 'wp_enqueue_scripts', [ self::class, 'enqueue_frontend_assets' ], 20 );

		// 优先级 7：早于核心的区块钩子（8）和 do_blocks（9），因此被锁定的正文绝不会被渲染。
		add_filter( 'the_content', [ self::class, 'filter_content_early' ], 7 );
		add_filter( 'the_content', [ self::class, 'filter_content_late' ], 99 );
		add_filter( 'get_the_excerpt', [ self::class, 'filter_excerpt' ], 20, 2 );
		add_filter( 'rest_prepare_post', [ self::class, 'rest_prepare' ], 10, 3 );
		add_filter( 'rest_prepare_page', [ self::class, 'rest_prepare' ], 10, 3 );
		add_action( 'rest_api_init', [ self::class, 'register_rest_filters' ] );
		// 纵深防御：渲染回调因故未注册的区块也在这里渲染。
		add_filter( 'render_block', [ self::class, 'filter_render_block' ], 10, 2 );
	}

	public static function register_assets_and_blocks(): void {
		AdminUi::register_assets_and_blocks();
	}

	public static function enqueue_editor_assets(): void {
		AdminUi::enqueue_editor_assets();
	}

	public static function enqueue_frontend_assets(): void {
		AdminUi::enqueue_frontend_assets();
	}

	public static function add_meta_boxes( $post_type = '', $post = null ): void {
		AdminUi::add_meta_boxes( $post_type, $post );
	}

	public static function render_meta_box( $post ): void {
		AdminUi::render_meta_box( $post );
	}

	public static function save_meta( $post_id, $post = null ): void {
		AdminUi::save_meta( $post_id, $post );
	}

	public static function purchase_item( string $type, int $post_id, string $ref = '' ): array|\WP_Error {
		$type = sanitize_key( $type );
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post instanceof \WP_Post || ! Parser::supports_post( $post )
			|| 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
			return new \WP_Error( 'invalid_post', '该文章当前不可购买。' );
		}

		if ( 'read' === $type || 'copy' === $type ) {
			$meta = 'read' === $type ? self::META_READ : self::META_COPY;
			if ( ! Parser::meta_enabled( $post_id, $meta ) ) {
				return new \WP_Error(
					'not_purchasable',
					'read' === $type ? '该文章未开启付费阅读。' : '该文章未开启付费复制。'
				);
			}
			$price = (int) get_post_meta( $post_id, 'read' === $type ? self::META_READ_PRICE : self::META_COPY_PRICE, true );
			if ( $price <= 0 ) {
				return new \WP_Error( 'invalid_price', '该文章尚未设置有效的价格。' );
			}
			return [
				'type'        => $type,
				'item_id'     => $post_id,
				'item_key'    => (string) $post_id,
				'title'       => Parser::post_title( $post ) . ( 'read' === $type ? ' · 全文阅读' : ' · 复制权限' ),
				'unit_amount' => $price,
			];
		}

		if ( 'download' === $type ) {
			$needle = trim( $ref );
			if ( '' === $needle ) {
				return new \WP_Error( 'invalid_item', '缺少下载项标识。' );
			}
			$item = null;
			foreach ( Parser::download_items( $post ) as $candidate ) {
				if ( hash_equals( (string) $candidate['key'], $needle ) ) {
					$item = $candidate;
					break;
				}
			}
			if ( ! $item ) {
				return new \WP_Error( 'invalid_item', '未找到对应的付费下载项。' );
			}
			if ( (int) $item['price'] <= 0 ) {
				return new \WP_Error( 'invalid_price', '该下载项尚未设置有效价格。' );
			}
			if ( '' === $item['url'] ) {
				return new \WP_Error( 'invalid_file', '该下载项尚未配置有效的文件。' );
			}
			return [
				'type'        => 'download',
				'item_id'     => $post_id,
				'item_key'    => $post_id . ':' . $item['key'],
				'title'       => $item['title'],
				'unit_amount' => (int) $item['price'],
			];
		}

		if ( 'block' === $type ) {
			$needle = trim( $ref );
			if ( '' === $needle ) {
				return new \WP_Error( 'invalid_item', '缺少付费内容标识。' );
			}
			$item = null;
			foreach ( Parser::content_items( $post ) as $candidate ) {
				if ( hash_equals( (string) $candidate['key'], $needle ) ) {
					$item = $candidate;
					break;
				}
			}
			if ( ! $item ) {
				return new \WP_Error( 'invalid_item', '未找到对应的付费内容。' );
			}
			if ( (int) $item['price'] <= 0 ) {
				return new \WP_Error( 'invalid_price', '该付费内容尚未设置有效价格。' );
			}
			return [
				'type'        => 'block',
				'item_id'     => $post_id,
				'item_key'    => $post_id . ':block:' . $item['key'],
				'title'       => $item['title'],
				'unit_amount' => (int) $item['price'],
			];
		}

		return new \WP_Error( 'invalid_type', '不支持的购买类型。' );
	}

	public static function has_access( string $type, int $post_id, string $item_key = '', ?int $user_id = null ): bool {
		$type = sanitize_key( $type );
		if ( ! in_array( $type, self::TYPES, true ) ) {
			return false;
		}
		if ( '' === $item_key && in_array( $type, [ 'read', 'copy' ], true ) ) {
			$item_key = (string) $post_id;
		}
		if ( '' === $item_key || $post_id <= 0 ) {
			return false;
		}

		$is_self = null === $user_id || (int) $user_id === get_current_user_id();
		if ( $is_self && self::can_bypass( $post_id ) ) {
			return true;
		}

		$class = __NAMESPACE__ . '\\Entitlements';
		if ( ! class_exists( $class ) ) {
			return false;
		}
		try {
			return (bool) Entitlements::has( $type, $item_key, $user_id );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	public static function can_read( int $post_id ): bool {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return false;
		}
		if ( ! Parser::meta_enabled( $post_id, self::META_READ ) ) {
			return true;
		}
		return self::has_access( 'read', $post_id, (string) $post_id );
	}

	public static function can_copy( int $post_id ): bool {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return false;
		}
		if ( ! Parser::meta_enabled( $post_id, self::META_COPY ) ) {
			return true;
		}
		return self::has_access( 'copy', $post_id, (string) $post_id );
	}

	public static function can_bypass( int $post_id ): bool {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		if ( $post_id > 0 ) {
			$author = (int) get_post_field( 'post_author', $post_id );
			if ( $author > 0 && $author === get_current_user_id() ) {
				return true;
			}
		}
		return false;
	}

	public static function filter_content_early( $content ) {
		if ( ! is_string( $content ) || '' === $content || self::$pass_through > 0 ) {
			return $content;
		}
		// wp_trim_excerpt() 内部会运行 the_content() 来生成自动摘要。此处不要处理那段
		// 文本；需要时由 filter_excerpt() 替换为安全的摘要。
		if ( doing_filter( 'get_the_excerpt' ) ) {
			return $content;
		}
		$post = self::match_content_post( $content );
		if ( ! $post instanceof \WP_Post || ! Parser::supports_post( $post ) ) {
			return $content;
		}
		$read = Parser::meta_enabled( $post->ID, self::META_READ );
		$copy = Parser::meta_enabled( $post->ID, self::META_COPY );
		if ( ! $read && ! $copy ) {
			return $content;
		}

		if ( $read && ! self::has_access( 'read', $post->ID, (string) $post->ID ) ) {
			$html  = Renderer::render_read_locked_html( $post, self::context_mode( $post ) );
			$token = 'LTPAYWALL' . strtoupper( bin2hex( random_bytes( 8 ) ) );
			self::$tokens[ $token ] = $html;
			// 只有占位符会继续经过核心过滤器；原始正文会被丢弃。
			return $token;
		}

		if ( $copy ) {
			$nonce = bin2hex( random_bytes( 8 ) );
			self::$markers[ $nonce ] = (int) $post->ID;
			return $content . '<!--lt-content:' . (int) $post->ID . ':' . $nonce . '-->';
		}

		return $content;
	}

	public static function filter_content_late( $content ) {
		if ( ! is_string( $content ) || self::$pass_through > 0 ) {
			return $content;
		}
		if ( doing_filter( 'get_the_excerpt' ) ) {
			return $content;
		}

		foreach ( self::$tokens as $token => $html ) {
			if ( false !== strpos( $content, $token ) ) {
				$content = str_replace( '<p>' . $token . '</p>', $html, $content );
				$content = str_replace( $token, $html, $content );
			}
			unset( self::$tokens[ $token ] );
		}

		if ( '' === $content ) {
			return $content;
		}

		$post = self::consume_marker( $content );
		if ( $post instanceof \WP_Post ) {
			if ( Parser::meta_enabled( $post->ID, self::META_READ )
				&& ! self::has_access( 'read', $post->ID, (string) $post->ID ) ) {
				if ( false !== strpos( $content, 'lt-paywall--read' ) ) {
					return $content;
				}
				return Renderer::render_read_locked_html( $post, self::context_mode( $post ) );
			}
			if ( Parser::meta_enabled( $post->ID, self::META_COPY ) ) {
				return Renderer::apply_copy_bar( $post, $content, self::context_mode( $post ) );
			}
			return $content;
		}

		// 核心在没有文章上下文时渲染的 REST 输出，会由 rest_prepare() 重新渲染。
		if ( Parser::is_rest_request() ) {
			return $content;
		}

		// 主循环内容的最后防线：其早期识别被优先级 7 之前的
		// 第三方过滤器绕过时启用。它仅限于在活动循环内生效，因此
		// 绝不会在生成摘要时改写其他文章的内容。
		if ( ! in_the_loop() || did_action( 'loop_end' ) ) {
			return $content;
		}
		$global = get_post();
		if ( ! $global instanceof \WP_Post || ! Parser::supports_post( $global ) ) {
			return $content;
		}
		$read = Parser::meta_enabled( $global->ID, self::META_READ );
		$copy = Parser::meta_enabled( $global->ID, self::META_COPY );
		if ( ! $read && ! $copy ) {
			return $content;
		}
		if ( $read && ! self::has_access( 'read', $global->ID, (string) $global->ID ) ) {
			if ( false !== strpos( $content, 'lt-paywall--read' ) ) {
				return $content;
			}
			return Renderer::render_read_locked_html( $global, self::context_mode( $global ) );
		}
		if ( $copy ) {
			return Renderer::apply_copy_bar( $global, $content, self::context_mode( $global ) );
		}
		return $content;
	}

	public static function filter_excerpt( $excerpt, $post = null ) {
		$post = get_post( $post );
		if ( ! $post instanceof \WP_Post || ! Parser::supports_post( $post ) ) {
			return $excerpt;
		}
		if ( self::can_bypass( $post->ID ) ) {
			return $excerpt;
		}
		$read_locked = Parser::meta_enabled( $post->ID, self::META_READ )
			&& ! self::has_access( 'read', $post->ID, (string) $post->ID );
		$markup = Parser::content_has_paywall_markup( (string) $post->post_content );
		if ( ! $read_locked && ! $markup ) {
			return $excerpt;
		}
		return Parser::protected_excerpt_html( $post, $read_locked );
	}

	public static function register_rest_filters(): void {
		foreach ( get_post_types( [ 'public' => true ], 'names' ) as $type ) {
			if ( in_array( $type, [ 'post', 'page', 'attachment' ], true ) ) {
				continue;
			}
			add_filter( "rest_prepare_{$type}", [ self::class, 'rest_prepare' ], 10, 3 );
		}
	}

	public static function rest_prepare( $response, $post, $request ) {
		if ( ! is_object( $response ) || ! method_exists( $response, 'get_data' ) || ! $post instanceof \WP_Post ) {
			return $response;
		}
		if ( ! Parser::supports_post( $post ) ) {
			return $response;
		}
		$read        = Parser::meta_enabled( $post->ID, self::META_READ );
		$copy        = Parser::meta_enabled( $post->ID, self::META_COPY );
		$read_locked = $read && ! self::has_access( 'read', $post->ID, (string) $post->ID );
		$markup      = Parser::content_has_paywall_markup( (string) $post->post_content );
		if ( ! $read && ! $copy && ! $markup ) {
			return $response;
		}

		$context = ( is_object( $request ) && method_exists( $request, 'get_param' ) )
			? (string) $request->get_param( 'context' )
			: 'view';
		if ( 'edit' === $context ) {
			return $response;
		}

		$bypass = self::can_bypass( $post->ID );
		$data   = $response->get_data();
		if ( ! is_array( $data ) ) {
			return $response;
		}
		$changed = false;

		if ( isset( $data['content'] ) && is_array( $data['content'] ) ) {
			// 在 view 上下文中绝不暴露原始区块属性（其中可能包含文件 URL）。
			unset( $data['content']['raw'], $data['content']['block_version'] );
			$data['content']['rendered'] = self::render_post_content( $post, 'rest' );
			$changed                     = true;
		}

		if ( ! $bypass && ( $read_locked || $markup ) && isset( $data['excerpt'] ) && is_array( $data['excerpt'] ) ) {
			unset( $data['excerpt']['raw'] );
			$data['excerpt']['rendered'] = Parser::protected_excerpt_html( $post, $read_locked );
			$changed                     = true;
		}

		if ( $changed && method_exists( $response, 'set_data' ) ) {
			$response->set_data( $data );
		}
		return $response;
	}

	public static function filter_render_block( $block_content, $block = [] ) {
		if ( ! is_array( $block ) ) {
			return $block_content;
		}
		$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		if ( ! in_array( $name, [ self::BLOCK_CONTENT, self::BLOCK_DOWNLOAD, self::BLOCK_HIDDEN, self::BLOCK_COPY_INFO ], true ) ) {
			return $block_content;
		}
		$registry = \WP_Block_Type_Registry::get_instance();
		if ( $registry->is_registered( $name ) ) {
			$type = $registry->get_registered( $name );
			if ( $type && $type->render_callback ) {
				return $block_content;
			}
		}

		$attrs   = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : [];
		$post_id = isset( $block['context']['postId'] ) ? (int) $block['context']['postId'] : self::current_post_id();

		if ( self::BLOCK_CONTENT === $name ) {
			$key   = Parser::content_key( $attrs, $block );
			$inner = '';
			// 仅当查看者拥有权益时才渲染内部区块；否则它们绝不会执行。
			if ( $post_id > 0 && self::has_access( 'block', $post_id, $post_id . ':block:' . $key ) ) {
				foreach ( (array) ( $block['innerBlocks'] ?? [] ) as $inner_block ) {
					if ( is_array( $inner_block ) ) {
						$inner .= (string) \render_block( $inner_block );
					}
				}
			}
			return Renderer::render_paid_content( $attrs, $inner, $post_id, $key, false );
		}
		if ( self::BLOCK_DOWNLOAD === $name ) {
			return Renderer::render_paid_download( $attrs, $post_id );
		}
		if ( self::BLOCK_HIDDEN === $name ) {
			return Renderer::render_hidden_download( $attrs, $post_id );
		}
		return Renderer::render_copy_info( $attrs, $post_id );
	}

	public static function render_paid_content_block( $attributes = [], $content = '', $block = null ): string {
		$attributes = is_array( $attributes ) ? $attributes : [];
		$parsed     = ( $block instanceof \WP_Block && isset( $block->parsed_block ) && is_array( $block->parsed_block ) )
			? $block->parsed_block
			: [];
		$key        = Parser::content_key( $attributes, $parsed );
		return Renderer::render_paid_content( $attributes, (string) $content, self::block_post_id( $block ), $key, false );
	}

	public static function render_paid_download_block( $attributes = [], $content = '', $block = null ): string {
		return Renderer::render_paid_download( is_array( $attributes ) ? $attributes : [], self::block_post_id( $block ) );
	}

	public static function render_hidden_download_block( $attributes = [], $content = '', $block = null ): string {
		return Renderer::render_hidden_download( is_array( $attributes ) ? $attributes : [], self::block_post_id( $block ) );
	}

	public static function render_paid_copy_info_block( $attributes = [], $content = '', $block = null ): string {
		return Renderer::render_copy_info( is_array( $attributes ) ? $attributes : [], self::block_post_id( $block ) );
	}

	public static function shortcode_paid_download( $atts = [], $content = '', $tag = '' ): string {
		return Renderer::render_paid_download( is_array( $atts ) ? $atts : [], self::current_post_id() );
	}

	public static function shortcode_hidden_download( $atts = [], $content = '', $tag = '' ): string {
		return Renderer::render_hidden_download( is_array( $atts ) ? $atts : [], self::current_post_id() );
	}

	public static function shortcode_paid_content( $atts = [], $content = '', $tag = '' ): string {
		$raw   = is_array( $atts ) ? $atts : [];
		$inner = is_string( $content ) ? $content : '';
		$key   = Parser::shortcode_content_key( $raw, $inner );
		return Renderer::render_paid_content( $raw, $inner, self::current_post_id(), $key, true );
	}

	private static function match_content_post( string $content ): ?\WP_Post {
		if ( self::$forced_post_id ) {
			$forced = get_post( self::$forced_post_id );
			if ( $forced instanceof \WP_Post ) {
				return $forced;
			}
		}
		$candidates = [];
		$global     = get_post();
		if ( $global instanceof \WP_Post ) {
			$candidates[] = $global;
		}
		if ( ! Parser::is_rest_request() ) {
			$queried = get_queried_object();
			if ( $queried instanceof \WP_Post && $queried->ID !== ( $global instanceof \WP_Post ? $global->ID : 0 ) ) {
				$candidates[] = $queried;
			}
		}
		foreach ( $candidates as $post ) {
			if ( $content === $post->post_content ) {
				return $post;
			}
		}
		if ( $global instanceof \WP_Post && in_array( $global, $candidates, true ) ) {
			$derived = get_the_content();
			if ( is_string( $derived ) && '' !== $derived && $content === $derived ) {
				return $global;
			}
		}
		return null;
	}

	private static function context_mode( \WP_Post $post ): string {
		if ( '' !== self::$forced_mode ) {
			return self::$forced_mode;
		}
		if ( Parser::is_rest_request() ) {
			return 'rest';
		}
		if ( is_feed() ) {
			return 'feed';
		}
		if ( is_admin() ) {
			return 'admin';
		}
		if ( is_singular() && (int) get_queried_object_id() === (int) $post->ID ) {
			return 'front';
		}
		// CLI/单元测试环境中，在没有任何查询的情况下将 the_content 应用于当前文章。
		$global = get_post();
		if ( $global instanceof \WP_Post && (int) $global->ID === (int) $post->ID
			&& ! is_archive() && ! is_search() && ! is_home() && ! is_category() && ! is_tag() && ! is_tax() && ! is_author() && ! is_date() ) {
			return 'front';
		}
		return 'archive';
	}

	private static function consume_marker( string &$content ): ?\WP_Post {
		if ( ! self::$markers || ! preg_match_all( '/<!--lt-content:(\d+):([a-f0-9]+)-->/', $content, $matches, PREG_SET_ORDER ) ) {
			return null;
		}
		$post = null;
		foreach ( $matches as $m ) {
			$nonce = (string) $m[2];
			if ( ! isset( self::$markers[ $nonce ] ) || (int) self::$markers[ $nonce ] !== (int) $m[1] ) {
				continue;
			}
			$candidate = get_post( (int) $m[1] );
			if ( $candidate instanceof \WP_Post ) {
				$post = $candidate;
			}
			unset( self::$markers[ $nonce ] );
			// wpautop 可能会把独立注释包裹在各自的段落中。
			$content = str_replace( '<p>' . $m[0] . '</p>', '', $content );
			$content = str_replace( $m[0], '', $content );
		}
		return $post;
	}

	private static function render_post_content( \WP_Post $post, string $mode = 'rest' ): string {
		$prev_forced = self::$forced_post_id;
		$prev_mode   = self::$forced_mode;
		$prev_pass   = self::$pass_through;
		$prev_global = $GLOBALS['post'] ?? null;

		self::$forced_post_id = (int) $post->ID;
		self::$forced_mode    = $mode;
		self::$pass_through   = 0;
		$GLOBALS['post']      = $post;

		try {
			$html = apply_filters( 'the_content', $post->post_content );
		} finally {
			self::$forced_post_id = $prev_forced;
			self::$forced_mode    = $prev_mode;
			self::$pass_through   = $prev_pass;
			if ( $prev_global instanceof \WP_Post ) {
				$GLOBALS['post'] = $prev_global;
			} else {
				unset( $GLOBALS['post'] );
			}
		}
		return is_string( $html ) ? $html : '';
	}

	public static function format_fragment( string $html, \WP_Post $post ): string {
		if ( '' === trim( $html ) ) {
			return '';
		}
		$prev_forced = self::$forced_post_id;
		$prev_mode   = self::$forced_mode;
		$prev_pass   = self::$pass_through;
		$prev_global = $GLOBALS['post'] ?? null;

		self::$forced_post_id = (int) $post->ID;
		self::$forced_mode    = 'fragment';
		self::$pass_through   = $prev_pass + 1;
		$GLOBALS['post']      = $post;

		try {
			$has_blocks = function_exists( 'has_blocks' ) && has_blocks( $html );
			if ( $has_blocks ) {
				// do_blocks() 会在过滤器运行期间移动 the_content 上的 wpautop()。撤销这一
				// 登记变更，使外层的 the_content 处理过程及后续渲染不受影响。
				$wpautop_before = has_filter( 'the_content', 'wpautop' );
				$restore_before = has_filter( 'the_content', '_restore_wpautop_hook' );
				$html           = do_blocks( $html );
				$restore_after  = has_filter( 'the_content', '_restore_wpautop_hook' );
				if ( false === $restore_before && false !== $restore_after ) {
					remove_filter( 'the_content', '_restore_wpautop_hook', $restore_after );
					if ( false !== $wpautop_before && false === has_filter( 'the_content', 'wpautop' ) ) {
						add_filter( 'the_content', 'wpautop', $wpautop_before );
					}
				}
			}
			$html = wptexturize( $html );
			if ( ! $has_blocks ) {
				$html = wpautop( $html );
				$html = shortcode_unautop( $html );
			}
			$html = do_shortcode( $html );
			if ( function_exists( 'wp_filter_content_tags' ) ) {
				$html = wp_filter_content_tags( $html );
			}
			$html = convert_smilies( $html );
			$out  = $html;
		} finally {
			self::$forced_post_id = $prev_forced;
			self::$forced_mode    = $prev_mode;
			self::$pass_through   = $prev_pass;
			if ( $prev_global instanceof \WP_Post ) {
				$GLOBALS['post'] = $prev_global;
			} else {
				unset( $GLOBALS['post'] );
			}
		}
		return is_string( $out ) ? $out : '';
	}

	private static function current_post_id(): int {
		if ( self::$forced_post_id ) {
			return (int) self::$forced_post_id;
		}
		$post = get_post();
		if ( $post instanceof \WP_Post ) {
			return (int) $post->ID;
		}
		if ( is_singular() ) {
			return (int) get_queried_object_id();
		}
		return 0;
	}

	private static function block_post_id( $block ): int {
		if ( $block instanceof \WP_Block && ! empty( $block->context['postId'] ) ) {
			return (int) $block->context['postId'];
		}
		if ( is_array( $block ) && ! empty( $block['context']['postId'] ) ) {
			return (int) $block['context']['postId'];
		}
		return self::current_post_id();
	}
}
