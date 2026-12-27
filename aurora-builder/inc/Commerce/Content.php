<?php
namespace Litheme\Commerce;

defined( 'ABSPATH' ) || exit;

/**
 * Article paywall, paid copy, paid content, paid download and hidden download.
 *
 * Security model
 * --------------
 * - Prices are always recomputed server-side from post meta / block attributes; the front end only
 *   submits an item reference.  `purchase_item()` is the single authority used by the storefront.
 * - Visitors who have not purchased never receive paid article bodies, paid block InnerBlocks or
 *   real download URLs in HTML, REST, feeds or excerpts.
 * - Entitlements are checked through `Entitlements::has()` (which also handles the guest cookie).
 * - Editorial preview: site administrators (`manage_options`) and the post author can see every
 *   paid block / download for the article they are viewing or editing.  This bypass is deliberately
 *   limited to the current user and is spelled out in `has_access()` / `can_bypass()`.
 * - Group gated downloads use `Groups::in_group()` (explicit groups + active membership groups).
 */
final class Content {

	private const META_READ       = '_lt_paid_read';
	private const META_READ_PRICE = '_lt_paid_read_price';
	private const META_COPY       = '_lt_paid_copy';
	private const META_COPY_PRICE = '_lt_paid_copy_price';
	private const NONCE_META      = 'lt_paywall_meta';
	private const NONCE_BUY       = 'lt_purchase';

	private const BLOCK_CONTENT   = 'litheme/paid-content';
	private const BLOCK_DOWNLOAD  = 'litheme/paid-download';
	private const BLOCK_HIDDEN    = 'litheme/hidden-download';
	private const BLOCK_COPY_INFO = 'litheme/paid-copy-info';

	private const SCRIPT_BLOCKS = 'lt-commerce-blocks';
	private const SCRIPT_GUARD  = 'lt-content-guard';
	private const STYLE_PAYWALL = 'lt-content-paywall';

	private const TYPES = [ 'read', 'copy', 'download', 'block' ];

	private static bool $booted = false;

	/** Post currently being rendered by us (REST normalisation, preview fragments). */
	private static ?int $forced_post_id = null;

	/** Rendering mode while `$forced_post_id` is active: rest | fragment. */
	private static string $forced_mode = '';

	/** Depth guard: while > 0 our content filters stay out of the way (preview formatting). */
	private static int $pass_through = 0;

	/** @var array<string,string> Redacted placeholders => final HTML (paid-read). */
	private static array $tokens = [];

	/** @var array<string,int> Marker nonce => post ID (copy lock wrapping). */
	private static array $markers = [];

	/* ---------------------------------------------------------------------
	 * Bootstrap
	 * ------------------------------------------------------------------ */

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

		// Priority 7: before core's block hooks (8) and do_blocks (9), so locked bodies are never rendered.
		add_filter( 'the_content', [ self::class, 'filter_content_early' ], 7 );
		add_filter( 'the_content', [ self::class, 'filter_content_late' ], 99 );
		add_filter( 'get_the_excerpt', [ self::class, 'filter_excerpt' ], 20, 2 );
		add_filter( 'rest_prepare_post', [ self::class, 'rest_prepare' ], 10, 3 );
		add_filter( 'rest_prepare_page', [ self::class, 'rest_prepare' ], 10, 3 );
		add_action( 'rest_api_init', [ self::class, 'register_rest_filters' ] );
		// Defence in depth: blocks whose render callback somehow is not registered are rendered here.
		add_filter( 'render_block', [ self::class, 'filter_render_block' ], 10, 2 );
	}

	/* ---------------------------------------------------------------------
	 * Assets + block / shortcode registration
	 * ------------------------------------------------------------------ */

	private static function theme_dir(): string {
		return defined( 'LITHEME_DIR' ) ? LITHEME_DIR : dirname( __DIR__, 2 );
	}

	private static function theme_uri(): string {
		return defined( 'LITHEME_URI' ) ? LITHEME_URI : trailingslashit( get_template_directory_uri() );
	}

	private static function asset_version( string $relative ): string {
		$path = self::theme_dir() . '/' . ltrim( $relative, '/' );
		if ( is_readable( $path ) ) {
			$time = filemtime( $path );
			if ( $time ) {
				return (string) $time;
			}
		}
		return defined( 'LITHEME_VERSION' ) ? LITHEME_VERSION : '1.0.0';
	}

	public static function register_assets_and_blocks(): void {
		$script = 'assets/blocks/commerce-blocks.js';
		wp_register_script(
			self::SCRIPT_BLOCKS,
			self::theme_uri() . $script,
			[ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ],
			self::asset_version( $script ),
			true
		);

		$registry = \WP_Block_Type_Registry::get_instance();
		$blocks   = [
			self::BLOCK_CONTENT   => [
				'render_callback' => [ self::class, 'render_paid_content_block' ],
				'attributes'      => [
					'key'    => [ 'type' => 'string', 'default' => '' ],
					'title'  => [ 'type' => 'string', 'default' => '' ],
					'price'  => [ 'type' => 'string', 'default' => '' ],
					'teaser' => [ 'type' => 'string', 'default' => '' ],
				],
			],
			self::BLOCK_DOWNLOAD  => [
				'render_callback' => [ self::class, 'render_paid_download_block' ],
				'attributes'      => [
					'key'           => [ 'type' => 'string', 'default' => '' ],
					'title'         => [ 'type' => 'string', 'default' => '' ],
					'file'          => [ 'type' => 'string', 'default' => '' ],
					'attachment_id' => [ 'type' => 'number', 'default' => 0 ],
					'price'         => [ 'type' => 'string', 'default' => '' ],
					'note'          => [ 'type' => 'string', 'default' => '' ],
				],
			],
			self::BLOCK_HIDDEN    => [
				'render_callback' => [ self::class, 'render_hidden_download_block' ],
				'attributes'      => [
					'title'         => [ 'type' => 'string', 'default' => '' ],
					'file'          => [ 'type' => 'string', 'default' => '' ],
					'attachment_id' => [ 'type' => 'number', 'default' => 0 ],
					'access'        => [ 'type' => 'string', 'default' => 'all' ],
					'group_id'      => [ 'type' => 'number', 'default' => 0 ],
					'button_label'  => [ 'type' => 'string', 'default' => '' ],
				],
			],
			self::BLOCK_COPY_INFO => [
				'render_callback' => [ self::class, 'render_paid_copy_info_block' ],
				'attributes'      => [
					'text' => [ 'type' => 'string', 'default' => '' ],
				],
			],
		];

		foreach ( $blocks as $name => $args ) {
			if ( $registry->is_registered( $name ) ) {
				continue;
			}
			register_block_type(
				$name,
				array_merge(
					[
						'api_version'   => 2,
						'editor_script' => self::SCRIPT_BLOCKS,
					],
					$args
				)
			);
		}

		add_shortcode( 'lt_paid_download', [ self::class, 'shortcode_paid_download' ] );
		add_shortcode( 'lt_hidden_download', [ self::class, 'shortcode_hidden_download' ] );
		add_shortcode( 'lt_paid_content', [ self::class, 'shortcode_paid_content' ] );
	}

	public static function enqueue_editor_assets(): void {
		if ( ! wp_script_is( self::SCRIPT_BLOCKS, 'registered' ) ) {
			self::register_assets_and_blocks();
		}
		wp_enqueue_script( self::SCRIPT_BLOCKS );
	}

	public static function enqueue_frontend_assets(): void {
		if ( is_admin() || is_feed() ) {
			return;
		}

		$css    = 'assets/css/content-paywall.css';
		$deps   = [];
		if ( wp_style_is( 'lt-base', 'registered' ) || wp_style_is( 'lt-base', 'enqueued' ) ) {
			$deps[] = 'lt-base';
		}
		wp_enqueue_style( self::STYLE_PAYWALL, self::theme_uri() . $css, $deps, self::asset_version( $css ) );

		// Copy guard + unlocked copy button are only needed on single posts with paid copy enabled.
		if ( is_singular( 'post' ) ) {
			$post_id = (int) get_queried_object_id();
			if ( $post_id <= 0 ) {
				$post_id = (int) get_the_ID();
			}
			if ( $post_id > 0 && self::meta_enabled( $post_id, self::META_COPY ) ) {
				$js = 'assets/js/content-guard.js';
				wp_enqueue_script( self::SCRIPT_GUARD, self::theme_uri() . $js, [], self::asset_version( $js ), true );
				wp_localize_script(
					self::SCRIPT_GUARD,
					'LithemeContentGuard',
					[
						'copyOk'        => '已复制全文。',
						'copyFail'      => '复制失败，请手动选择文本后复制。',
						'copyEmpty'     => '没有可复制的内容。',
						'lockedCopy'    => '本文已开启复制保护，购买复制权限后可复制全文。',
						'lockedAction'  => '本文内容受保护，暂不支持复制或右键菜单。',
						'copiedLabel'   => '已复制',
					]
				);
			}
		}
	}

	/* ---------------------------------------------------------------------
	 * Meta box
	 * ------------------------------------------------------------------ */

	/**
	 * @param string  $post_type Post type being edited.
	 * @param \WP_Post|null $post Post object.
	 */
	public static function add_meta_boxes( $post_type = '', $post = null ): void {
		if ( 'post' !== $post_type ) {
			return;
		}
		add_meta_box( 'lt-paywall', '付费与下载', [ self::class, 'render_meta_box' ], 'post', 'normal', 'high' );
	}

	public static function render_meta_box( $post ): void {
		if ( ! $post instanceof \WP_Post ) {
			return;
		}
		$id         = (int) $post->ID;
		$read       = self::meta_enabled( $id, self::META_READ );
		$read_price = (int) get_post_meta( $id, self::META_READ_PRICE, true );
		$copy       = self::meta_enabled( $id, self::META_COPY );
		$copy_price = (int) get_post_meta( $id, self::META_COPY_PRICE, true );

		$groups = [];
		if ( class_exists( __NAMESPACE__ . '\\Groups' ) && method_exists( __NAMESPACE__ . '\\Groups', 'all' ) ) {
			try {
				$groups = (array) Groups::all();
			} catch ( \Throwable $e ) {
				$groups = [];
			}
		}

		wp_nonce_field( self::NONCE_META, '_lt_paywall_nonce' );
		?>
		<style>
			.lt-paywall-meta { margin: 0; }
			.lt-paywall-meta__intro { margin: 0 0 12px; color: #50575e; }
			.lt-paywall-meta__grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 14px; }
			.lt-paywall-meta__card { margin: 0; padding: 14px 16px; border: 1px solid #dcdcde; border-radius: 8px; background: #fff; }
			.lt-paywall-meta__card legend { padding: 0 6px; font-weight: 600; color: #1d2327; }
			.lt-paywall-meta__card label { display: block; margin: 10px 0 6px; font-weight: 500; }
			.lt-paywall-meta__card label:first-of-type { display: flex; align-items: center; gap: 6px; margin-top: 4px; }
			.lt-paywall-meta__card input[type='text'] { width: 100%; max-width: 220px; }
			.lt-paywall-meta__card .description { display: block; margin-top: 6px; color: #646970; }
			.lt-paywall-meta__help { margin-top: 14px; padding: 12px 14px; border-radius: 8px; background: #f6f7f7; color: #3c434a; }
			.lt-paywall-meta__help ul { margin: 6px 0 0; list-style: disc; padding-left: 20px; }
			.lt-paywall-meta__help li { margin: 4px 0; }
			.lt-paywall-meta__help code { background: #e9eaec; }
		</style>
		<div class="lt-paywall-meta">
			<p class="lt-paywall-meta__intro">价格按「元」填写（最多两位小数），保存后以「分」存储；只有价格大于 0 且已开启对应选项时才会开放购买。</p>
			<div class="lt-paywall-meta__grid">
				<fieldset class="lt-paywall-meta__card">
					<legend>付费阅读</legend>
					<label for="_lt_paid_read"><input type="checkbox" id="_lt_paid_read" name="_lt_paid_read" value="1" <?php checked( $read ); ?>> 开启全文付费阅读</label>
					<p class="description">未购买访客只能看到 <code>&lt;!--more--&gt;</code> 之前的内容（没有分隔符时显示自动摘要）与付费墙；不会输出分隔符之后的正文。</p>
					<label for="_lt_paid_read_price">全文阅读价格（元）</label>
					<input type="text" id="_lt_paid_read_price" name="_lt_paid_read_price" value="<?php echo esc_attr( $read_price > 0 ? Money::plain( $read_price ) : '' ); ?>" placeholder="例如 9.90" inputmode="decimal" autocomplete="off">
					<span class="description">关闭付费阅读时仍会保留此价格。</span>
				</fieldset>
				<fieldset class="lt-paywall-meta__card">
					<legend>付费复制</legend>
					<label for="_lt_paid_copy"><input type="checkbox" id="_lt_paid_copy" name="_lt_paid_copy" value="1" <?php checked( $copy ); ?>> 开启付费复制</label>
					<p class="description">未购买复制权限时禁用正文的复制、剪切与右键菜单，并在文末显示购买条；购买后显示「复制全文」按钮。复制权限与全文阅读权限分开购买。</p>
					<label for="_lt_paid_copy_price">复制权限价格（元）</label>
					<input type="text" id="_lt_paid_copy_price" name="_lt_paid_copy_price" value="<?php echo esc_attr( $copy_price > 0 ? Money::plain( $copy_price ) : '' ); ?>" placeholder="例如 2.00" inputmode="decimal" autocomplete="off">
					<span class="description">关闭付费复制时仍会保留此价格。</span>
				</fieldset>
			</div>
			<div class="lt-paywall-meta__help">
				<strong>区块与短代码</strong>
				<ul>
					<li>付费内容区块 <code>litheme/paid-content</code>（或短代码 <code>[lt_paid_content key="..." title="..." price="..." teaser="..."]隐藏内容[/lt_paid_content]</code>）：未购买时不输出 InnerBlocks，支持单独购买。</li>
					<li>付费下载区块 <code>litheme/paid-download</code>（或 <code>[lt_paid_download id="..." title="..." file="..." price="..."]</code>）：未购买时不输出文件地址。</li>
					<li>隐藏下载区块 <code>litheme/hidden-download</code>（或 <code>[lt_hidden_download title="..." file="..." attachment_id="..." access="all|login|comment|group" group_id="..." button_label="..."]</code>）。</li>
				</ul>
				<?php if ( $groups ) : ?>
					<p style="margin:8px 0 0">用户组 ID：<?php
					$items = [];
					foreach ( $groups as $group ) {
						if ( is_array( $group ) && isset( $group['id'], $group['name'] ) ) {
							$items[] = '#' . (int) $group['id'] . ' ' . sanitize_text_field( (string) $group['name'] );
						}
					}
					echo esc_html( implode( '；', $items ) );
					?></p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * @param int            $post_id Post ID.
	 * @param \WP_Post|mixed $post Post object.
	 */
	public static function save_meta( $post_id, $post = null ): void {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$nonce = isset( $_POST['_lt_paywall_nonce'] ) && is_string( $_POST['_lt_paywall_nonce'] )
			? sanitize_text_field( wp_unslash( $_POST['_lt_paywall_nonce'] ) )
			: '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_META ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type ) {
			return;
		}

		foreach ( [ self::META_READ, self::META_COPY ] as $field ) {
			$value = isset( $_POST[ $field ] ) && is_scalar( $_POST[ $field ] ) ? (string) wp_unslash( $_POST[ $field ] ) : '';
			update_post_meta( $post_id, $field, '1' === $value ? '1' : '0' );
		}

		foreach ( [ self::META_READ_PRICE, self::META_COPY_PRICE ] as $field ) {
			if ( ! isset( $_POST[ $field ] ) || ! is_scalar( $_POST[ $field ] ) ) {
				continue;
			}
			$raw = trim( sanitize_text_field( wp_unslash( (string) $_POST[ $field ] ) ) );
			if ( '' === $raw ) {
				update_post_meta( $post_id, $field, '0' );
				continue;
			}
			$cents = Money::parse( $raw );
			if ( null !== $cents ) {
				// Stored as an integer string of cents.
				update_post_meta( $post_id, $field, (string) $cents );
			}
		}
	}

	/* ---------------------------------------------------------------------
	 * Purchase item + access checks
	 * ------------------------------------------------------------------ */

	/**
	 * Server-authoritative purchasable item description for the unified buy endpoint.
	 *
	 * @param string $type    read|copy|download|block.
	 * @param int    $post_id Post ID.
	 * @param string $ref     Download key / paid-content key.
	 * @return array{type:string,item_id:int,item_key:string,title:string,unit_amount:int}|\WP_Error
	 */
	public static function purchase_item( string $type, int $post_id, string $ref = '' ): array|\WP_Error {
		$type = sanitize_key( $type );
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post instanceof \WP_Post || ! self::supports_post( $post )
			|| 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
			return new \WP_Error( 'invalid_post', '该文章当前不可购买。' );
		}

		if ( 'read' === $type || 'copy' === $type ) {
			$meta = 'read' === $type ? self::META_READ : self::META_COPY;
			if ( ! self::meta_enabled( $post_id, $meta ) ) {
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
				'title'       => self::post_title( $post ) . ( 'read' === $type ? ' · 全文阅读' : ' · 复制权限' ),
				'unit_amount' => $price,
			];
		}

		if ( 'download' === $type ) {
			$needle = trim( $ref );
			if ( '' === $needle ) {
				return new \WP_Error( 'invalid_item', '缺少下载项标识。' );
			}
			$item = null;
			foreach ( self::download_items( $post ) as $candidate ) {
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
			foreach ( self::content_items( $post ) as $candidate ) {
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

	/**
	 * Whether the current user (or a specific guest) owns an entitlement.
	 *
	 * Administrators (`manage_options`) and the author of the post are treated as entitled for
	 * editorial preview (read, copy, paid blocks, paid downloads and hidden downloads).
	 * The bypass only applies to the current user; passing another user's ID checks that user's
	 * real entitlements through `Entitlements::has()`.
	 */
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
		if ( ! self::meta_enabled( $post_id, self::META_READ ) ) {
			return true;
		}
		return self::has_access( 'read', $post_id, (string) $post_id );
	}

	public static function can_copy( int $post_id ): bool {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return false;
		}
		if ( ! self::meta_enabled( $post_id, self::META_COPY ) ) {
			return true;
		}
		return self::has_access( 'copy', $post_id, (string) $post_id );
	}

	/**
	 * Editorial preview bypass: site administrators and the post author can see everything in the
	 * article they are viewing.  Other users (including editors of someone else's post on the front
	 * end) go through the normal entitlement checks.
	 */
	private static function can_bypass( int $post_id ): bool {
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

	/* ---------------------------------------------------------------------
	 * Content / excerpt / REST protection
	 * ------------------------------------------------------------------ */

	/**
	 * Early gate (priority 7, before do_blocks): identifies the post the content belongs to.
	 * - Paid-read and locked: replace the body with an opaque placeholder and remember the safe HTML.
	 * - Copy protection: append an ownership marker so the late filter only wraps this post's content.
	 */
	public static function filter_content_early( $content ) {
		if ( ! is_string( $content ) || '' === $content || self::$pass_through > 0 ) {
			return $content;
		}
		// wp_trim_excerpt() runs the_content() internally to build an automatic excerpt. Leave that
		// text alone here; filter_excerpt() replaces it with a safe excerpt when needed.
		if ( doing_filter( 'get_the_excerpt' ) ) {
			return $content;
		}
		$post = self::match_content_post( $content );
		if ( ! $post instanceof \WP_Post || ! self::supports_post( $post ) ) {
			return $content;
		}
		$read = self::meta_enabled( $post->ID, self::META_READ );
		$copy = self::meta_enabled( $post->ID, self::META_COPY );
		if ( ! $read && ! $copy ) {
			return $content;
		}

		if ( $read && ! self::has_access( 'read', $post->ID, (string) $post->ID ) ) {
			$html  = self::render_read_locked_html( $post, self::context_mode( $post ) );
			$token = 'LTPAYWALL' . strtoupper( bin2hex( random_bytes( 8 ) ) );
			self::$tokens[ $token ] = $html;
			// Only the placeholder continues through core filters; the original body is discarded.
			return $token;
		}

		if ( $copy ) {
			$nonce = bin2hex( random_bytes( 8 ) );
			self::$markers[ $nonce ] = (int) $post->ID;
			return $content . '<!--lt-content:' . (int) $post->ID . ':' . $nonce . '-->';
		}

		return $content;
	}

	/**
	 * Late filter (priority 99, after core formatting): swaps placeholders, consumes our marker and
	 * applies the copy-protection wrappers / copy bars.
	 */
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
			if ( self::meta_enabled( $post->ID, self::META_READ )
				&& ! self::has_access( 'read', $post->ID, (string) $post->ID ) ) {
				if ( false !== strpos( $content, 'lt-paywall--read' ) ) {
					return $content;
				}
				return self::render_read_locked_html( $post, self::context_mode( $post ) );
			}
			if ( self::meta_enabled( $post->ID, self::META_COPY ) ) {
				return self::apply_copy_bar( $post, $content, self::context_mode( $post ) );
			}
			return $content;
		}

		// REST output rendered by core without post context is re-rendered by rest_prepare().
		if ( self::is_rest_request() ) {
			return $content;
		}

		// Last-resort guard for main-loop content whose early identification was bypassed by a
		// third-party filter running before priority 7.  It is restricted to an active loop so it
		// never rewrites another post's content while generating excerpts.
		if ( ! in_the_loop() || did_action( 'loop_end' ) ) {
			return $content;
		}
		$global = get_post();
		if ( ! $global instanceof \WP_Post || ! self::supports_post( $global ) ) {
			return $content;
		}
		$read = self::meta_enabled( $global->ID, self::META_READ );
		$copy = self::meta_enabled( $global->ID, self::META_COPY );
		if ( ! $read && ! $copy ) {
			return $content;
		}
		if ( $read && ! self::has_access( 'read', $global->ID, (string) $global->ID ) ) {
			if ( false !== strpos( $content, 'lt-paywall--read' ) ) {
				return $content;
			}
			return self::render_read_locked_html( $global, self::context_mode( $global ) );
		}
		if ( $copy ) {
			return self::apply_copy_bar( $global, $content, self::context_mode( $global ) );
		}
		return $content;
	}

	/**
	 * Safe excerpt for archives, feeds and REST.
	 *
	 * @param string       $excerpt Excerpt.
	 * @param \WP_Post|int $post    Post.
	 * @return string
	 */
	public static function filter_excerpt( $excerpt, $post = null ) {
		$post = get_post( $post );
		if ( ! $post instanceof \WP_Post || ! self::supports_post( $post ) ) {
			return $excerpt;
		}
		if ( self::can_bypass( $post->ID ) ) {
			return $excerpt;
		}
		$read_locked = self::meta_enabled( $post->ID, self::META_READ )
			&& ! self::has_access( 'read', $post->ID, (string) $post->ID );
		$markup = self::content_has_paywall_markup( (string) $post->post_content );
		if ( ! $read_locked && ! $markup ) {
			return $excerpt;
		}
		return self::protected_excerpt_html( $post, $read_locked );
	}

	public static function register_rest_filters(): void {
		foreach ( get_post_types( [ 'public' => true ], 'names' ) as $type ) {
			if ( in_array( $type, [ 'post', 'page', 'attachment' ], true ) ) {
				continue;
			}
			add_filter( "rest_prepare_{$type}", [ self::class, 'rest_prepare' ], 10, 3 );
		}
	}

	/**
	 * Normalises REST `content.rendered` / `excerpt.rendered` for view requests.
	 * The edit context keeps raw content untouched because WordPress already requires `edit_post`.
	 *
	 * @param mixed $response Response.
	 * @param mixed $post     Post.
	 * @param mixed $request  Request.
	 * @return mixed
	 */
	public static function rest_prepare( $response, $post, $request ) {
		if ( ! is_object( $response ) || ! method_exists( $response, 'get_data' ) || ! $post instanceof \WP_Post ) {
			return $response;
		}
		if ( ! self::supports_post( $post ) ) {
			return $response;
		}
		$read        = self::meta_enabled( $post->ID, self::META_READ );
		$copy        = self::meta_enabled( $post->ID, self::META_COPY );
		$read_locked = $read && ! self::has_access( 'read', $post->ID, (string) $post->ID );
		$markup      = self::content_has_paywall_markup( (string) $post->post_content );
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
			// Never expose raw block attributes (which may contain file URLs) in view context.
			unset( $data['content']['raw'], $data['content']['block_version'] );
			$data['content']['rendered'] = self::render_post_content( $post, 'rest' );
			$changed                     = true;
		}

		if ( ! $bypass && ( $read_locked || $markup ) && isset( $data['excerpt'] ) && is_array( $data['excerpt'] ) ) {
			unset( $data['excerpt']['raw'] );
			$data['excerpt']['rendered'] = self::protected_excerpt_html( $post, $read_locked );
			$changed                     = true;
		}

		if ( $changed && method_exists( $response, 'set_data' ) ) {
			$response->set_data( $data );
		}
		return $response;
	}

	/**
	 * Handle our blocks if their render callback is unavailable (e.g. block type unregistered).
	 *
	 * @param string $block_content Rendered HTML.
	 * @param array  $block         Parsed block.
	 * @return string
	 */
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
			$key   = self::content_key( $attrs, $block );
			$inner = '';
			// Only render inner blocks when the viewer is entitled; otherwise they never execute.
			if ( $post_id > 0 && self::has_access( 'block', $post_id, $post_id . ':block:' . $key ) ) {
				foreach ( (array) ( $block['innerBlocks'] ?? [] ) as $inner_block ) {
					if ( is_array( $inner_block ) ) {
						$inner .= (string) \render_block( $inner_block );
					}
				}
			}
			return self::render_paid_content( $attrs, $inner, $post_id, $key, false );
		}
		if ( self::BLOCK_DOWNLOAD === $name ) {
			return self::render_paid_download( $attrs, $post_id );
		}
		if ( self::BLOCK_HIDDEN === $name ) {
			return self::render_hidden_download( $attrs, $post_id );
		}
		return self::render_copy_info( $attrs, $post_id );
	}

	/* ---------------------------------------------------------------------
	 * Block + shortcode callbacks
	 * ------------------------------------------------------------------ */

	/**
	 * @param array         $attributes Block attributes.
	 * @param string        $content    Rendered InnerBlocks.
	 * @param \WP_Block|null $block     Block instance.
	 */
	public static function render_paid_content_block( $attributes = [], $content = '', $block = null ): string {
		$attributes = is_array( $attributes ) ? $attributes : [];
		$parsed     = ( $block instanceof \WP_Block && isset( $block->parsed_block ) && is_array( $block->parsed_block ) )
			? $block->parsed_block
			: [];
		$key        = self::content_key( $attributes, $parsed );
		return self::render_paid_content( $attributes, (string) $content, self::block_post_id( $block ), $key, false );
	}

	public static function render_paid_download_block( $attributes = [], $content = '', $block = null ): string {
		return self::render_paid_download( is_array( $attributes ) ? $attributes : [], self::block_post_id( $block ) );
	}

	public static function render_hidden_download_block( $attributes = [], $content = '', $block = null ): string {
		return self::render_hidden_download( is_array( $attributes ) ? $attributes : [], self::block_post_id( $block ) );
	}

	public static function render_paid_copy_info_block( $attributes = [], $content = '', $block = null ): string {
		return self::render_copy_info( is_array( $attributes ) ? $attributes : [], self::block_post_id( $block ) );
	}

	public static function shortcode_paid_download( $atts = [], $content = '', $tag = '' ): string {
		return self::render_paid_download( is_array( $atts ) ? $atts : [], self::current_post_id() );
	}

	public static function shortcode_hidden_download( $atts = [], $content = '', $tag = '' ): string {
		return self::render_hidden_download( is_array( $atts ) ? $atts : [], self::current_post_id() );
	}

	public static function shortcode_paid_content( $atts = [], $content = '', $tag = '' ): string {
		$raw   = is_array( $atts ) ? $atts : [];
		$inner = is_string( $content ) ? $content : '';
		$key   = self::shortcode_content_key( $raw, $inner );
		return self::render_paid_content( $raw, $inner, self::current_post_id(), $key, true );
	}

	/* ---------------------------------------------------------------------
	 * Renderers
	 * ------------------------------------------------------------------ */

	private static function render_paid_content( array $attributes, string $inner_html, int $post_id, string $key, bool $format_inner ): string {
		if ( $post_id <= 0 ) {
			return '';
		}
		$key = self::normalize_key( $key );
		if ( '' === $key ) {
			$key = 'b' . substr( hash( 'sha256', $inner_html . '|' . (string) wp_json_encode( $attributes ) ), 0, 16 );
		}
		$item_key = $post_id . ':block:' . $key;
		$title    = self::clean_text( $attributes['title'] ?? '' );
		$title    = '' !== $title ? $title : '付费内容';
		$teaser   = isset( $attributes['teaser'] ) && is_scalar( $attributes['teaser'] ) ? (string) $attributes['teaser'] : '';
		$price    = Money::parse( $attributes['price'] ?? '' );
		$price    = null === $price ? 0 : $price;
		$dom      = self::dom_id( $key );

		if ( self::has_access( 'block', $post_id, $item_key ) ) {
			if ( $format_inner && '' !== $inner_html ) {
				$post = get_post( $post_id );
				if ( $post instanceof \WP_Post ) {
					$inner_html = self::format_fragment( $inner_html, $post );
				}
			}
			return '<div class="lt-paid-content lt-paid-content--unlocked" id="lt-paid-block-' . esc_attr( $dom ) . '">' . $inner_html . '</div>';
		}

		$html  = '<div class="lt-paid-content lt-paid-content--locked" id="lt-paid-block-' . esc_attr( $dom ) . '">';
		$html .= '<div class="lt-paid-content__head"><span class="lt-badge">' . self::icon( 'lock' ) . '<span>付费内容</span></span><h3 class="lt-paid-content__title">' . esc_html( $title ) . '</h3></div>';
		if ( '' !== trim( $teaser ) ) {
			$html .= '<div class="lt-paid-content__teaser">' . wp_kses_post( wpautop( $teaser ) ) . '</div>';
		}
		if ( $price > 0 ) {
			$html .= '<div class="lt-purchase"><div class="lt-purchase__price"><span class="lt-purchase__label">解锁完整内容</span><strong class="lt-purchase__amount">' . esc_html( Money::format( $price ) ) . '</strong></div>' . self::buy_form( 'block', $post_id, $key, '购买并查看', 'lt-paid-block-' . $dom ) . '</div>';
			$html .= self::guest_note( $post_id );
		} else {
			$html .= '<p class="lt-purchase__unavailable">' . esc_html( current_user_can( 'manage_options' ) ? '管理员提示：请为该付费内容设置大于 0 的价格（单位：元）。' : '该内容暂未开放购买。' ) . '</p>';
		}
		$html .= '</div>';
		return $html;
	}

	private static function render_paid_download( array $attrs, int $post_id ): string {
		$key = self::download_key( $attrs );
		if ( '' === $key || $post_id <= 0 ) {
			return '';
		}
		$title    = self::clean_text( $attrs['title'] ?? '' );
		$title    = '' !== $title ? $title : '付费下载';
		$note     = isset( $attrs['note'] ) && is_scalar( $attrs['note'] ) ? (string) $attrs['note'] : '';
		$price    = Money::parse( $attrs['price'] ?? '' );
		$price    = null === $price ? 0 : $price;
		$url      = self::resolve_file_url( $attrs );
		$item_key = $post_id . ':' . $key;
		$unlocked = self::has_access( 'download', $post_id, $item_key );
		$dom      = self::dom_id( $key );
		$is_admin = current_user_can( 'manage_options' );

		if ( '' === $url ) {
			if ( $unlocked ) {
				return self::config_card( 'lt-paid-download', $title, '下载文件暂不可用，请联系站长。', $is_admin );
			}
			if ( $is_admin ) {
				return self::config_card( 'lt-paid-download', $title, '管理员提示：请为该付费下载项填写有效的文件 URL 或选择附件。', true );
			}
			return '';
		}

		if ( $unlocked ) {
			$filename = self::file_label( $url, $attrs );
			$html     = '<div class="lt-download-card lt-paid-download lt-paid-download--unlocked" id="lt-paid-download-' . esc_attr( $dom ) . '">';
			$html    .= '<span class="lt-download-card__icon">' . self::icon( 'download' ) . '</span>';
			$html    .= '<div class="lt-download-card__body"><div class="lt-download-card__head"><h3 class="lt-download-card__title">' . esc_html( $title ) . '</h3><span class="lt-badge">' . self::icon( 'circle-check' ) . '<span>已解锁</span></span></div>';
			if ( '' !== $filename ) {
				$html .= '<p class="lt-download-card__meta">' . self::icon( 'file-text' ) . '<span>' . esc_html( $filename ) . '</span></p>';
			}
			if ( '' !== trim( $note ) ) {
				$html .= '<div class="lt-download-card__note">' . wp_kses_post( wpautop( $note ) ) . '</div>';
			}
			$html .= '<div class="lt-download-card__actions"><a class="lt-btn lt-download-button" href="' . esc_url( $url ) . '" download rel="nofollow noopener">' . self::icon( 'download' ) . '<span>下载文件</span></a></div>';
			$html .= '</div></div>';
			return $html;
		}

		$html  = '<div class="lt-download-card lt-paid-download lt-paid-download--locked" id="lt-paid-download-' . esc_attr( $dom ) . '">';
		$html .= '<span class="lt-download-card__icon">' . self::icon( 'lock' ) . '</span>';
		$html .= '<div class="lt-download-card__body"><div class="lt-download-card__head"><h3 class="lt-download-card__title">' . esc_html( $title ) . '</h3><span class="lt-badge">付费下载</span></div>';
		if ( '' !== trim( $note ) ) {
			$html .= '<div class="lt-download-card__note">' . wp_kses_post( wpautop( $note ) ) . '</div>';
		}
		if ( $price > 0 ) {
			$html .= '<div class="lt-download-card__purchase"><div class="lt-download-card__price"><span>解锁下载</span><strong>' . esc_html( Money::format( $price ) ) . '</strong></div>' . self::buy_form( 'download', $post_id, $key, '购买并下载', 'lt-paid-download-' . $dom ) . '</div>';
			$html .= self::guest_note( $post_id );
		} else {
			$html .= '<p class="lt-download-card__hint">' . esc_html( $is_admin ? '管理员提示：请为该付费下载项设置大于 0 的价格（单位：元）。' : '该下载项暂未开放购买。' ) . '</p>';
		}
		$html .= '</div></div>';
		return $html;
	}

	private static function render_hidden_download( array $attrs, int $post_id ): string {
		$title   = self::clean_text( $attrs['title'] ?? '' );
		$title   = '' !== $title ? $title : '资源下载';
		$access  = isset( $attrs['access'] ) && is_scalar( $attrs['access'] ) ? sanitize_key( (string) $attrs['access'] ) : 'all';
		if ( '' === $access ) {
			$access = 'all';
		}
		$group_id = isset( $attrs['group_id'] ) ? absint( $attrs['group_id'] ) : 0;
		$button   = self::clean_text( $attrs['button_label'] ?? '' );
		$button   = '' !== $button ? $button : '下载文件';
		$url      = self::resolve_file_url( $attrs );
		$is_admin = current_user_can( 'manage_options' );

		if ( '' === $url ) {
			if ( ! $is_admin ) {
				return '';
			}
			return self::config_card( 'lt-hidden-download', $title, '管理员提示：请为该下载区块填写有效的文件 URL 或选择附件。', true );
		}

		$allowed = self::can_bypass( $post_id ) || self::hidden_download_allowed( $access, $post_id, $group_id );
		if ( $allowed ) {
			$filename = self::file_label( $url, $attrs );
			$html     = '<div class="lt-download-card lt-hidden-download lt-hidden-download--unlocked">';
			$html    .= '<span class="lt-download-card__icon">' . self::icon( 'download' ) . '</span>';
			$html    .= '<div class="lt-download-card__body"><div class="lt-download-card__head"><h3 class="lt-download-card__title">' . esc_html( $title ) . '</h3></div>';
			if ( '' !== $filename ) {
				$html .= '<p class="lt-download-card__meta">' . self::icon( 'file-text' ) . '<span>' . esc_html( $filename ) . '</span></p>';
			}
			$html .= '<div class="lt-download-card__actions"><a class="lt-btn lt-download-button" href="' . esc_url( $url ) . '" download rel="nofollow noopener">' . self::icon( 'download' ) . '<span>' . esc_html( $button ) . '</span></a></div>';
			$html .= '</div></div>';
			return $html;
		}

		// Requirement not met: prompt card only. The real URL is intentionally absent from the DOM.
		[ $message, $cta_url, $cta_label ] = self::hidden_download_prompt( $access, $post_id, $group_id );
		$html  = '<div class="lt-download-card lt-hidden-download lt-hidden-download--locked" role="note">';
		$html .= '<span class="lt-download-card__icon">' . self::icon( 'lock' ) . '</span>';
		$html .= '<div class="lt-download-card__body"><div class="lt-download-card__head"><h3 class="lt-download-card__title">' . esc_html( $title ) . '</h3><span class="lt-badge">' . esc_html( self::hidden_access_label( $access ) ) . '</span></div>';
		$html .= '<p class="lt-download-card__hint">' . esc_html( $message ) . '</p>';
		if ( '' !== $cta_url ) {
			$html .= '<div class="lt-download-card__actions"><a class="lt-btn" href="' . esc_url( $cta_url ) . '">' . esc_html( $cta_label ) . '</a></div>';
		}
		$html .= '</div></div>';
		return $html;
	}

	private static function render_copy_info( array $attrs, int $post_id ): string {
		if ( $post_id <= 0 || ! self::meta_enabled( $post_id, self::META_COPY ) ) {
			if ( current_user_can( 'manage_options' ) ) {
				return '<div class="lt-copy-bar lt-copy-bar--config"><span class="lt-copy-bar__hint">管理员提示：在文章「付费与下载」中开启「付费复制」后，此处会显示复制权限提示。</span></div>';
			}
			return '';
		}
		$custom = isset( $attrs['text'] ) && is_scalar( $attrs['text'] ) ? trim( (string) $attrs['text'] ) : '';
		$front  = ! self::is_rest_request() && ! is_feed() && ! is_admin();

		if ( self::has_access( 'copy', $post_id, (string) $post_id ) ) {
			$html  = '<div class="lt-copy-bar lt-copy-bar--unlocked"><div class="lt-copy-bar__text">';
			$html .= '' !== $custom ? wp_kses_post( wpautop( $custom ) ) : '<strong>复制已解锁</strong><span>你可以复制本文全文内容。</span>';
			$html .= '</div>';
			if ( $front ) {
				$html .= '<button type="button" class="lt-btn lt-copy-full-button" data-lt-copy-content="#lt-article-content">复制全文</button><span class="lt-copy-feedback" role="status" aria-live="polite"></span>';
			}
			$html .= '</div>';
			return $html;
		}

		$price = (int) get_post_meta( $post_id, self::META_COPY_PRICE, true );
		$html  = '<div class="lt-copy-bar lt-copy-bar--locked"><div class="lt-copy-bar__text">';
		$html .= '' !== $custom ? wp_kses_post( wpautop( $custom ) ) : '<strong>复制受限</strong><span>本文受版权保护，购买复制权限后可复制全文内容。</span>';
		$html .= '</div>';
		if ( $price > 0 ) {
			$html .= '<div class="lt-copy-bar__action"><span class="lt-copy-bar__price">' . esc_html( Money::format( $price ) ) . '</span>' . self::buy_form( 'copy', $post_id, (string) $post_id, '购买复制权限', 'lt-copy-bar' ) . '</div>';
		} else {
			$html .= '<span class="lt-copy-bar__hint">' . esc_html( current_user_can( 'manage_options' ) ? '管理员提示：尚未设置有效的复制价格。' : '复制权限暂未开放购买。' ) . '</span>';
		}
		$html .= '</div>';
		return $html;
	}

	/* ---------------------------------------------------------------------
	 * Reader helpers (paid read / copy)
	 * ------------------------------------------------------------------ */

	/**
	 * Paid-read view for users without access: preview + paywall card (+ optional copy notice).
	 */
	private static function render_read_locked_html( \WP_Post $post, string $mode ): string {
		$preview = self::preview_html( $post );
		$card    = self::read_paywall_card( $post );
		$inner   = $preview . $card;

		if ( 'front' === $mode && self::meta_enabled( $post->ID, self::META_COPY )
			&& ! self::has_access( 'copy', $post->ID, (string) $post->ID ) ) {
			// Copy bar purchase CTA never exposes content after <!--more-->; only the visible preview is wrapped.
			$inner = '<div class="lt-copy-locked" data-lt-copy-guard="1">' . $inner . self::copy_locked_bar( $post ) . '</div>';
		}
		return $inner;
	}

	private static function preview_html( \WP_Post $post ): string {
		$raw = (string) $post->post_content;
		$pos = strpos( $raw, '<!--more' );
		if ( false !== $pos ) {
			// Everything after the first more tag is never touched for a locked reader.
			$part = substr( $raw, 0, $pos );
			$html = self::format_fragment( $part, $post );
			return '<div class="lt-paywall-preview">' . $html . '</div>';
		}
		$plain = self::plain_text( self::strip_paywall_markup( $raw ), 120, 200 );
		if ( '' === $plain ) {
			return '';
		}
		return '<div class="lt-paywall-preview">' . self::text_to_html( $plain ) . '</div>';
	}

	private static function read_paywall_card( \WP_Post $post ): string {
		$price    = (int) get_post_meta( $post->ID, self::META_READ_PRICE, true );
		$is_admin = current_user_can( 'manage_options' );
		$html     = '<div class="lt-paywall lt-paywall--read" id="lt-paywall-read" role="region" aria-label="付费阅读">';
		$html    .= '<div class="lt-paywall__head"><span class="lt-badge">' . self::icon( 'lock' ) . '<span>付费阅读</span></span></div>';
		$html    .= '<h3 class="lt-paywall__title">继续阅读全文</h3>';
		$html    .= '<p class="lt-paywall__desc">以上为本文试读内容。购买全文阅读权限后，即可立即解锁剩余内容。</p>';
		$html    .= '<ul class="lt-paywall__benefits"><li>一次购买，长期解锁本文全文</li><li>支持登录账号或访客订单找回权益</li><li>数字内容，支付完成后即时生效</li></ul>';

		if ( $price > 0 ) {
			$html .= '<div class="lt-paywall__offer"><div class="lt-purchase__price"><span class="lt-purchase__label">全文阅读</span><strong class="lt-purchase__amount">' . esc_html( Money::format( $price ) ) . '</strong></div><div class="lt-paywall__actions">' . self::buy_form( 'read', $post->ID, (string) $post->ID, '解锁全文', 'lt-paywall-read' );
			if ( ! is_user_logged_in() ) {
				$login = self::login_url( $post->ID );
				if ( '' !== $login ) {
					$html .= '<a class="lt-btn lt-btn--ghost lt-login-button" href="' . esc_url( $login ) . '">登录后查看</a>';
				}
			}
			$html .= '</div></div>';
			$html .= self::guest_note( $post->ID, false );
		} else {
			$html .= '<p class="lt-purchase__unavailable">' . esc_html( $is_admin ? '管理员提示：请在文章「付费与下载」中为付费阅读设置大于 0 的价格。' : '全文阅读暂未开放购买。' ) . '</p>';
		}
		$html .= '</div>';
		return $html;
	}

	private static function copy_locked_bar( \WP_Post $post ): string {
		$price    = (int) get_post_meta( $post->ID, self::META_COPY_PRICE, true );
		$is_admin = current_user_can( 'manage_options' );
		$html     = '<div class="lt-copy-bar lt-copy-bar--locked" id="lt-copy-bar" role="note">';
		$html    .= '<div class="lt-copy-bar__text"><strong>复制受限</strong><span>本文受版权保护，购买复制权限后可复制全文内容。</span></div>';
		if ( $price > 0 ) {
			$html .= '<div class="lt-copy-bar__action"><span class="lt-copy-bar__price">' . esc_html( Money::format( $price ) ) . '</span>' . self::buy_form( 'copy', $post->ID, (string) $post->ID, '购买复制权限', 'lt-copy-bar' ) . '</div>';
		} else {
			$html .= '<span class="lt-copy-bar__hint">' . esc_html( $is_admin ? '管理员提示：尚未设置有效的复制价格。' : '复制权限暂未开放购买。' ) . '</span>';
		}
		$html .= self::guest_note( $post->ID );
		$html .= '</div>';
		return $html;
	}

	private static function copy_unlocked_bar( \WP_Post $post ): string {
		return '<div class="lt-copy-bar lt-copy-bar--unlocked" id="lt-copy-bar" role="note"><div class="lt-copy-bar__text"><strong>复制已解锁</strong><span>你可以复制本文全文内容。</span></div><button type="button" class="lt-btn lt-copy-full-button" data-lt-copy-content="#lt-article-content">复制全文</button><span class="lt-copy-feedback" role="status" aria-live="polite"></span></div>';
	}

	private static function apply_copy_bar( \WP_Post $post, string $content, string $mode ): string {
		if ( 'front' !== $mode ) {
			return $content;
		}
		if ( self::has_access( 'copy', $post->ID, (string) $post->ID ) ) {
			if ( false !== strpos( $content, 'id="lt-article-content"' ) ) {
				return $content;
			}
			return '<div id="lt-article-content" class="lt-copy-unlocked" data-lt-copy-ready="1">' . $content . '</div>' . self::copy_unlocked_bar( $post );
		}
		if ( false !== strpos( $content, 'data-lt-copy-guard="1"' ) ) {
			return $content;
		}
		return '<div class="lt-copy-locked" data-lt-copy-guard="1">' . $content . self::copy_locked_bar( $post ) . '</div>';
	}

	/**
	 * @return array{0:string,1:string,2:string} Message, CTA URL, CTA label.
	 */
	private static function hidden_download_prompt( string $access, int $post_id, int $group_id ): array {
		$login = self::login_url( $post_id );
		if ( 'login' === $access ) {
			return [ '登录后即可下载该文件。', $login, '登录后下载' ];
		}
		if ( 'comment' === $access ) {
			if ( ! is_user_logged_in() ) {
				return [ '登录并发表评论后即可下载该文件。', $login, '登录后下载' ];
			}
			$permalink = get_permalink( $post_id );
			$cta       = $permalink ? $permalink . '#respond' : '';
			return [ '发表评论后即可下载该文件。', $cta, '发表评论' ];
		}
		if ( 'group' === $access ) {
			if ( ! is_user_logged_in() ) {
				return [ '登录并加入指定用户组后即可下载该文件。', $login, '登录后下载' ];
			}
			$cta = '';
			if ( class_exists( '\Litheme\Core\Account' ) && method_exists( '\Litheme\Core\Account', 'enabled' )
				&& method_exists( '\Litheme\Core\Account', 'url' ) ) {
				try {
					if ( \Litheme\Core\Account::enabled() ) {
						$cta = (string) \Litheme\Core\Account::url( 'membership' );
					}
				} catch ( \Throwable $e ) {
					$cta = '';
				}
			}
			return [ '加入指定用户组后即可下载该文件。', $cta, '查看会员与用户组' ];
		}
		// Unknown/empty access rule: fail closed.
		return [ '当前暂不可下载该文件。', '', '' ];
	}

	private static function hidden_access_label( string $access ): string {
		switch ( $access ) {
			case 'all':
				return '公开下载';
			case 'login':
				return '登录可下载';
			case 'comment':
				return '评论可下载';
			case 'group':
				return '用户组可下载';
		}
		return '隐藏下载';
	}

	/**
	 * Whether a visitor satisfies the hidden-download rule (admin/author bypass is applied by caller).
	 */
	private static function hidden_download_allowed( string $access, int $post_id, int $group_id ): bool {
		switch ( $access ) {
			case 'all':
				return true;
			case 'login':
				return is_user_logged_in();
			case 'comment':
				if ( ! is_user_logged_in() || $post_id <= 0 ) {
					return false;
				}
				$count = get_comments(
					[
						'user_id' => get_current_user_id(),
						'post_id' => $post_id,
						'status'  => 'approve',
						'count'   => true,
						'type'    => 'comment',
					]
				);
				return (int) $count > 0;
			case 'group':
				if ( ! is_user_logged_in() || $group_id <= 0 ) {
					return false;
				}
				$class = __NAMESPACE__ . '\\Groups';
				if ( ! class_exists( $class ) ) {
					return false;
				}
				try {
					return (bool) Groups::in_group( get_current_user_id(), $group_id );
				} catch ( \Throwable $e ) {
					return false;
				}
		}
		return false;
	}

	private static function config_card( string $kind, string $title, string $message, bool $for_admin ): string {
		$html  = '<div class="lt-download-card ' . esc_attr( $kind ) . ' lt-download-card--config">';
		$html .= '<span class="lt-download-card__icon">' . self::icon( 'info' ) . '</span>';
		$html .= '<div class="lt-download-card__body"><div class="lt-download-card__head"><h3 class="lt-download-card__title">' . esc_html( $title ) . '</h3></div>';
		$html .= '<p class="lt-download-card__hint">' . esc_html( $message ) . '</p>';
		$html .= '</div></div>';
		return $html;
	}

	/* ---------------------------------------------------------------------
	 * Buy form + note snippets
	 * ------------------------------------------------------------------ */

	private static function buy_form( string $type, int $post_id, string $item_ref, string $label, string $anchor = '' ): string {
		$action = add_query_arg( 'lt_buy', '1', home_url( '/' ) );
		$return = get_permalink( $post_id );
		if ( ! is_string( $return ) || '' === $return ) {
			$return = home_url( '/' );
		}
		if ( '' !== $anchor ) {
			$return .= '#' . $anchor;
		}
		$html  = '<form class="lt-buy-form" method="post" action="' . esc_url( $action ) . '">';
		$html .= '<input type="hidden" name="_lt_nonce" value="' . esc_attr( wp_create_nonce( self::NONCE_BUY ) ) . '">';
		$html .= '<input type="hidden" name="type" value="' . esc_attr( $type ) . '">';
		$html .= '<input type="hidden" name="post_id" value="' . esc_attr( (string) $post_id ) . '">';
		$html .= '<input type="hidden" name="item_ref" value="' . esc_attr( $item_ref ) . '">';
		$html .= '<input type="hidden" name="return_to" value="' . esc_attr( $return ) . '">';
		$html .= '<button type="submit" class="lt-btn lt-buy-button">' . esc_html( $label ) . '</button>';
		$html .= '</form>';
		return $html;
	}

	private static function guest_note( int $post_id, bool $with_login = true ): string {
		if ( is_user_logged_in() ) {
			return '';
		}
		$html = '<p class="lt-purchase__guest">访客可直接购买，结算时填写邮箱即可找回权益。';
		if ( $with_login ) {
			$login = self::login_url( $post_id );
			if ( '' !== $login ) {
				$html .= '<a class="lt-login-link" href="' . esc_url( $login ) . '">登录后购买</a>';
			}
		}
		$html .= '</p>';
		return $html;
	}

	private static function login_url( int $post_id ): string {
		$return = $post_id > 0 ? get_permalink( $post_id ) : '';
		if ( ! is_string( $return ) || '' === $return ) {
			$return = home_url( '/' );
		}
		if ( class_exists( '\Litheme\Core\Account' ) && method_exists( '\Litheme\Core\Account', 'entry_url' ) ) {
			try {
				return (string) \Litheme\Core\Account::entry_url( $return );
			} catch ( \Throwable $e ) {
				// Fall through to wp_login_url().
			}
		}
		return wp_login_url( $return );
	}

	/* ---------------------------------------------------------------------
	 * Content item discovery (purchase authority)
	 * ------------------------------------------------------------------ */

	/**
	 * Paid-content blocks + shortcodes in a post.
	 *
	 * @return array<string,array{key:string,title:string,price:int}>
	 */
	private static function content_items( \WP_Post $post ): array {
		$items = [];
		$raw   = (string) $post->post_content;
		self::walk_blocks(
			parse_blocks( $raw ),
			static function ( array $block ) use ( &$items ): void {
				if ( ( $block['blockName'] ?? '' ) !== self::BLOCK_CONTENT ) {
					return;
				}
				$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : [];
				$key   = self::content_key( $attrs, $block );
				if ( '' === $key || isset( $items[ $key ] ) ) {
					return;
				}
				$price         = Money::parse( $attrs['price'] ?? '' );
				$title         = self::clean_text( $attrs['title'] ?? '' );
				$items[ $key ] = [
					'key'   => $key,
					'title' => '' !== $title ? $title : '付费内容',
					'price' => null === $price ? 0 : $price,
				];
			}
		);

		$pattern = get_shortcode_regex( [ 'lt_paid_content' ] );
		if ( preg_match_all( "/$pattern/s", $raw, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				if ( '[' === ( $m[1] ?? '' ) || 'lt_paid_content' !== ( $m[2] ?? '' ) ) {
					continue;
				}
				$parsed = shortcode_parse_atts( $m[3] ?? '' );
				if ( ! is_array( $parsed ) ) {
					$parsed = [];
				}
				$inner = (string) ( $m[5] ?? '' );
				$key   = self::shortcode_content_key( $parsed, $inner );
				if ( '' === $key || isset( $items[ $key ] ) ) {
					continue;
				}
				$price         = Money::parse( $parsed['price'] ?? '' );
				$title         = self::clean_text( $parsed['title'] ?? '' );
				$items[ $key ] = [
					'key'   => $key,
					'title' => '' !== $title ? $title : '付费内容',
					'price' => null === $price ? 0 : $price,
				];
			}
		}
		return $items;
	}

	/**
	 * Paid-download blocks + shortcodes in a post.
	 *
	 * @return array<string,array{key:string,title:string,price:int,url:string}>
	 */
	private static function download_items( \WP_Post $post ): array {
		$items = [];
		$raw   = (string) $post->post_content;
		self::walk_blocks(
			parse_blocks( $raw ),
			static function ( array $block ) use ( &$items ): void {
				if ( ( $block['blockName'] ?? '' ) !== self::BLOCK_DOWNLOAD ) {
					return;
				}
				$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : [];
				$key   = self::download_key( $attrs );
				if ( '' === $key || isset( $items[ $key ] ) ) {
					return;
				}
				$price         = Money::parse( $attrs['price'] ?? '' );
				$title         = self::clean_text( $attrs['title'] ?? '' );
				$items[ $key ] = [
					'key'   => $key,
					'title' => '' !== $title ? $title : '付费下载',
					'price' => null === $price ? 0 : $price,
					'url'   => self::resolve_file_url( $attrs ),
				];
			}
		);

		$pattern = get_shortcode_regex( [ 'lt_paid_download' ] );
		if ( preg_match_all( "/$pattern/s", $raw, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				if ( '[' === ( $m[1] ?? '' ) || 'lt_paid_download' !== ( $m[2] ?? '' ) ) {
					continue;
				}
				$parsed = shortcode_parse_atts( $m[3] ?? '' );
				if ( ! is_array( $parsed ) ) {
					$parsed = [];
				}
				$key = self::download_key( $parsed );
				if ( '' === $key || isset( $items[ $key ] ) ) {
					continue;
				}
				$price         = Money::parse( $parsed['price'] ?? '' );
				$title         = self::clean_text( $parsed['title'] ?? '' );
				$items[ $key ] = [
					'key'   => $key,
					'title' => '' !== $title ? $title : '付费下载',
					'price' => null === $price ? 0 : $price,
					'url'   => self::resolve_file_url( $parsed ),
				];
			}
		}
		return $items;
	}

	private static function walk_blocks( array $blocks, callable $callback ): void {
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$callback( $block );
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				self::walk_blocks( $block['innerBlocks'], $callback );
			}
		}
	}

	/* ---------------------------------------------------------------------
	 * Keys
	 * ------------------------------------------------------------------ */

	private static function normalize_key( string $key ): string {
		$key = trim( wp_strip_all_tags( $key ) );
		if ( '' === $key ) {
			return '';
		}
		return mb_substr( $key, 0, 80, 'UTF-8' );
	}

	/** Deterministic key for a paid-content block (explicit attr or hash of attrs + inner HTML). */
	private static function content_key( array $attrs, array $parsed_block = [] ): string {
		$explicit = isset( $attrs['key'] ) && is_scalar( $attrs['key'] ) ? trim( (string) $attrs['key'] ) : '';
		if ( '' !== $explicit ) {
			return self::normalize_key( $explicit );
		}
		$raw = $attrs;
		if ( isset( $parsed_block['attrs'] ) && is_array( $parsed_block['attrs'] ) ) {
			$raw = $parsed_block['attrs'];
		}
		unset( $raw['key'] );
		$canonical = [
			'title'  => isset( $raw['title'] ) && is_scalar( $raw['title'] ) ? (string) $raw['title'] : '',
			'price'  => isset( $raw['price'] ) && is_scalar( $raw['price'] ) ? (string) $raw['price'] : '',
			'teaser' => isset( $raw['teaser'] ) && is_scalar( $raw['teaser'] ) ? (string) $raw['teaser'] : '',
		];
		$html      = isset( $parsed_block['innerHTML'] ) ? (string) $parsed_block['innerHTML'] : '';
		$inner     = '';
		if ( ! empty( $parsed_block['innerBlocks'] ) && is_array( $parsed_block['innerBlocks'] ) && function_exists( 'serialize_blocks' ) ) {
			$inner = (string) serialize_blocks( $parsed_block['innerBlocks'] );
		}
		$payload = 'lt-block|' . (string) wp_json_encode( $canonical ) . '|' . $html . '|' . $inner;
		return 'b' . substr( hash( 'sha256', $payload ), 0, 16 );
	}

	private static function shortcode_content_key( array $atts, string $inner ): string {
		$explicit = isset( $atts['key'] ) && is_scalar( $atts['key'] ) ? trim( (string) $atts['key'] ) : '';
		if ( '' !== $explicit ) {
			return self::normalize_key( $explicit );
		}
		$canonical = [
			'title'  => isset( $atts['title'] ) && is_scalar( $atts['title'] ) ? (string) $atts['title'] : '',
			'price'  => isset( $atts['price'] ) && is_scalar( $atts['price'] ) ? (string) $atts['price'] : '',
			'teaser' => isset( $atts['teaser'] ) && is_scalar( $atts['teaser'] ) ? (string) $atts['teaser'] : '',
		];
		$payload = 'lt-sc|' . (string) wp_json_encode( $canonical ) . '|' . $inner;
		return 's' . substr( hash( 'sha256', $payload ), 0, 16 );
	}

	/** Deterministic key for a paid-download item ("key"/"id" attr or hash of its settings). */
	private static function download_key( array $attrs ): string {
		foreach ( [ 'key', 'id' ] as $field ) {
			if ( isset( $attrs[ $field ] ) && is_scalar( $attrs[ $field ] ) ) {
				$explicit = self::normalize_key( (string) $attrs[ $field ] );
				if ( '' !== $explicit ) {
					return $explicit;
				}
			}
		}
		$canonical = [
			'title'         => isset( $attrs['title'] ) && is_scalar( $attrs['title'] ) ? (string) $attrs['title'] : '',
			'file'          => isset( $attrs['file'] ) && is_scalar( $attrs['file'] ) ? trim( (string) $attrs['file'] ) : '',
			'attachment_id' => isset( $attrs['attachment_id'] ) ? absint( $attrs['attachment_id'] ) : 0,
			'price'         => isset( $attrs['price'] ) && is_scalar( $attrs['price'] ) ? (string) $attrs['price'] : '',
			'note'          => isset( $attrs['note'] ) && is_scalar( $attrs['note'] ) ? (string) $attrs['note'] : '',
		];
		$payload = 'lt-download|' . (string) wp_json_encode( $canonical );
		return 'd' . substr( hash( 'sha256', $payload ), 0, 16 );
	}

	private static function dom_id( string $key ): string {
		$id = preg_replace( '/[^A-Za-z0-9_-]/', '-', $key );
		return is_string( $id ) && '' !== $id ? $id : 'item';
	}

	/* ---------------------------------------------------------------------
	 * URL + text helpers
	 * ------------------------------------------------------------------ */

	private static function is_http_url( string $url ): bool {
		if ( '' === $url || preg_match( '/[\x00-\x1f\x7f]/', $url ) ) {
			return false;
		}
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		$host   = wp_parse_url( $url, PHP_URL_HOST );
		return in_array( $scheme, [ 'http', 'https' ], true ) && is_string( $host ) && '' !== $host;
	}

	private static function resolve_file_url( array $attrs ): string {
		$attachment_id = isset( $attrs['attachment_id'] ) ? absint( $attrs['attachment_id'] ) : 0;
		if ( $attachment_id > 0 ) {
			$url = wp_get_attachment_url( $attachment_id );
			if ( is_string( $url ) && self::is_http_url( $url ) ) {
				return (string) esc_url_raw( $url, [ 'http', 'https' ] );
			}
		}
		$file = isset( $attrs['file'] ) && is_scalar( $attrs['file'] ) ? trim( (string) $attrs['file'] ) : '';
		if ( '' !== $file && self::is_http_url( $file ) ) {
			return (string) esc_url_raw( $file, [ 'http', 'https' ] );
		}
		return '';
	}

	/** Human readable file label shown only after access is granted. */
	private static function file_label( string $url, array $attrs ): string {
		$attachment_id = isset( $attrs['attachment_id'] ) ? absint( $attrs['attachment_id'] ) : 0;
		$path          = (string) wp_parse_url( $url, PHP_URL_PATH );
		$name          = rawurldecode( basename( $path ) );
		$name          = sanitize_text_field( $name );
		$info          = [];
		if ( $attachment_id > 0 ) {
			$mime = get_post_mime_type( $attachment_id );
			if ( is_string( $mime ) && '' !== $mime ) {
				$info[] = strtoupper( (string) preg_replace( '/^.*\//', '', $mime ) );
			}
			$file = get_attached_file( $attachment_id );
			if ( is_string( $file ) && '' !== $file && is_readable( $file ) ) {
				$size = @filesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- local file size is optional.
				if ( is_int( $size ) && $size > 0 ) {
					$info[] = size_format( $size );
				}
			}
		}
		$label = '' !== $name ? $name : '下载文件';
		if ( $info ) {
			$label .= ' · ' . implode( ' · ', $info );
		}
		return $label;
	}

	/* ---------------------------------------------------------------------
	 * Post / context resolution
	 * ------------------------------------------------------------------ */

	private static function supports_post( \WP_Post $post ): bool {
		$type = (string) $post->post_type;
		if ( in_array( $type, [ 'revision', 'attachment', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'wp_font_family', 'wp_font_face' ], true ) ) {
			return false;
		}
		return in_array( $type, [ 'post', 'page' ], true ) || is_post_type_viewable( $type );
	}

	private static function meta_enabled( int $post_id, string $key ): bool {
		return '1' === (string) get_post_meta( $post_id, $key, true );
	}

	private static function content_has_paywall_markup( string $content ): bool {
		if ( '' === $content ) {
			return false;
		}
		foreach ( [ 'wp:litheme/paid-content', 'wp:litheme/paid-download', 'wp:litheme/hidden-download', 'wp:litheme/paid-copy-info', '[lt_paid_content', '[lt_paid_download', '[lt_hidden_download' ] as $needle ) {
			if ( false !== strpos( $content, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	private static function is_rest_request(): bool {
		if ( function_exists( 'wp_is_serving_rest_request' ) && wp_is_serving_rest_request() ) {
			return true;
		}
		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}

	/**
	 * Identify the post a raw content string belongs to without guessing: only the forced render
	 * target, the global post, or the queried post are considered, and the content must match either
	 * the raw post_content or get_the_content() (which splices <!--more-->).
	 */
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
		if ( ! self::is_rest_request() ) {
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

	/**
	 * @return string front|rest|feed|admin|archive|fragment
	 */
	private static function context_mode( \WP_Post $post ): string {
		if ( '' !== self::$forced_mode ) {
			return self::$forced_mode;
		}
		if ( self::is_rest_request() ) {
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
		// CLI/unit contexts where the_content is applied to the current post without a query.
		$global = get_post();
		if ( $global instanceof \WP_Post && (int) $global->ID === (int) $post->ID
			&& ! is_archive() && ! is_search() && ! is_home() && ! is_category() && ! is_tag() && ! is_tax() && ! is_author() && ! is_date() ) {
			return 'front';
		}
		return 'archive';
	}

	/**
	 * Consume copy-protection markers previously appended by filter_content_early().
	 */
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
			// wpautop may wrap a standalone comment in its own paragraph.
			$content = str_replace( '<p>' . $m[0] . '</p>', '', $content );
			$content = str_replace( $m[0], '', $content );
		}
		return $post;
	}

	/**
	 * Render a post's content with the correct post context (used by REST normalisation).
	 */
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

	/**
	 * Format a trusted/visible fragment (the paid-read preview part or a shortcode body).
	 *
	 * Core formatting functions are called directly instead of recursively applying `the_content`.
	 * Recursively applying the filter from inside a shortcode callback triggers a core issue where
	 * `_restore_wpautop_hook()` moves `wpautop` to a lower priority; that would make later
	 * `the_content` calls run wpautop() on raw block markup and corrupt block attributes (REST).
	 * Nested paywall blocks/shortcodes are still protected by their own render callbacks.
	 */
	private static function format_fragment( string $html, \WP_Post $post ): string {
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
				// do_blocks() moves wpautop() on the_content while a filter is running. Undo that
				// bookkeeping so the surrounding the_content pass and subsequent renders are untouched.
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

	/* ---------------------------------------------------------------------
	 * Safe excerpt / plain text
	 * ------------------------------------------------------------------ */

	private static function protected_excerpt_html( \WP_Post $post, bool $read_locked ): string {
		$raw = (string) $post->post_content;
		if ( $read_locked ) {
			$pos = strpos( $raw, '<!--more' );
			if ( false !== $pos ) {
				$raw = substr( $raw, 0, $pos );
			}
		}
		$text = self::plain_text( self::strip_paywall_markup( $raw ), 55, 140 );
		return '' === $text ? '' : self::text_to_html( $text );
	}

	/**
	 * Remove paid-content blocks (with their InnerBlocks), paywall download blocks and shortcodes
	 * (with enclosing shortcode bodies) from a raw content string.
	 */
	private static function strip_paywall_markup( string $content ): string {
		if ( '' === $content ) {
			return '';
		}
		$content = self::strip_blocks_walk( parse_blocks( $content ) );
		// [lt_paid_content]...[/lt_paid_content] must lose its body entirely.
		$content = preg_replace( '/\[lt_paid_content\b[^\]]*\].*?\[\/lt_paid_content\]/is', '', $content );
		$content = preg_replace( '/\[\/?(?:lt_paid_content|lt_paid_download|lt_hidden_download)\b[^\]]*\]/is', '', $content );
		return is_string( $content ) ? $content : '';
	}

	private static function strip_blocks_walk( array $blocks ): string {
		$out = '';
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
			if ( in_array( $name, [ self::BLOCK_CONTENT, self::BLOCK_DOWNLOAD, self::BLOCK_HIDDEN, self::BLOCK_COPY_INFO ], true ) ) {
				continue;
			}
			$out .= isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$out .= self::strip_blocks_walk( $block['innerBlocks'] );
			}
		}
		return $out;
	}

	private static function plain_text( string $content, int $words, int $chars ): string {
		$text = strip_shortcodes( $content );
		$text = wp_strip_all_tags( $text );
		$text = preg_replace( '/\s+/u', ' ', $text );
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return '';
		}
		if ( preg_match( '/[\x{3040}-\x{30ff}\x{3400}-\x{4dbf}\x{4e00}-\x{9fff}\x{f900}-\x{faff}]/u', $text ) ) {
			// CJK text has no spaces, so wp_trim_words() would not truncate it; limit by characters.
			if ( mb_strlen( $text, 'UTF-8' ) > $chars ) {
				return rtrim( mb_substr( $text, 0, $chars, 'UTF-8' ) ) . '…';
			}
			return $text;
		}
		return wp_trim_words( $text, $words, '…' );
	}

	private static function text_to_html( string $text ): string {
		return '<p>' . esc_html( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '</p>';
	}

	private static function post_title( \WP_Post $post ): string {
		$title = wp_strip_all_tags( get_the_title( $post ) );
		$title = trim( wp_specialchars_decode( $title, ENT_QUOTES ) );
		return '' !== $title ? $title : '文章';
	}

	private static function clean_text( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return trim( sanitize_text_field( (string) $value ) );
	}

	/* ---------------------------------------------------------------------
	 * Shared small helpers
	 * ------------------------------------------------------------------ */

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

	private static function icon( string $name ): string {
		$class = '\Litheme\Support\Icons';
		if ( class_exists( $class ) && method_exists( $class, 'render' ) ) {
			try {
				$svg = (string) \Litheme\Support\Icons::render( $name );
				if ( '' !== $svg ) {
					return $svg;
				}
			} catch ( \Throwable $e ) {
				// Fall through to no icon.
			}
		}
		return '';
	}
}
