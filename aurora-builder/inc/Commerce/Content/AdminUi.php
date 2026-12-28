<?php
namespace Litheme\Commerce\Content;

use Litheme\Commerce\Content as ContentService;
use Litheme\Commerce\Groups;
use Litheme\Commerce\Money;

defined( 'ABSPATH' ) || exit;

/** 付费内容后台资源、区块/短代码注册与文章元数据框。 */
final class AdminUi {
	public static function theme_dir(): string {
		return defined( 'LITHEME_DIR' ) ? LITHEME_DIR : dirname( __DIR__, 2 );
	}

	public static function theme_uri(): string {
		return defined( 'LITHEME_URI' ) ? LITHEME_URI : trailingslashit( get_template_directory_uri() );
	}

	public static function asset_version( string $relative ): string {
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
			ContentService::SCRIPT_BLOCKS,
			self::theme_uri() . $script,
			[ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ],
			self::asset_version( $script ),
			true
		);

		$registry = \WP_Block_Type_Registry::get_instance();
		$blocks   = [
			ContentService::BLOCK_CONTENT   => [
				'render_callback' => [ ContentService::class, 'render_paid_content_block' ],
				'attributes'      => [
					'key'    => [ 'type' => 'string', 'default' => '' ],
					'title'  => [ 'type' => 'string', 'default' => '' ],
					'price'  => [ 'type' => 'string', 'default' => '' ],
					'teaser' => [ 'type' => 'string', 'default' => '' ],
				],
			],
			ContentService::BLOCK_DOWNLOAD  => [
				'render_callback' => [ ContentService::class, 'render_paid_download_block' ],
				'attributes'      => [
					'key'           => [ 'type' => 'string', 'default' => '' ],
					'title'         => [ 'type' => 'string', 'default' => '' ],
					'file'          => [ 'type' => 'string', 'default' => '' ],
					'attachment_id' => [ 'type' => 'number', 'default' => 0 ],
					'price'         => [ 'type' => 'string', 'default' => '' ],
					'note'          => [ 'type' => 'string', 'default' => '' ],
				],
			],
			ContentService::BLOCK_HIDDEN    => [
				'render_callback' => [ ContentService::class, 'render_hidden_download_block' ],
				'attributes'      => [
					'title'         => [ 'type' => 'string', 'default' => '' ],
					'file'          => [ 'type' => 'string', 'default' => '' ],
					'attachment_id' => [ 'type' => 'number', 'default' => 0 ],
					'access'        => [ 'type' => 'string', 'default' => 'all' ],
					'group_id'      => [ 'type' => 'number', 'default' => 0 ],
					'button_label'  => [ 'type' => 'string', 'default' => '' ],
				],
			],
			ContentService::BLOCK_COPY_INFO => [
				'render_callback' => [ ContentService::class, 'render_paid_copy_info_block' ],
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
						'editor_script' => ContentService::SCRIPT_BLOCKS,
					],
					$args
				)
			);
		}

		add_shortcode( 'lt_paid_download', [ ContentService::class, 'shortcode_paid_download' ] );
		add_shortcode( 'lt_hidden_download', [ ContentService::class, 'shortcode_hidden_download' ] );
		add_shortcode( 'lt_paid_content', [ ContentService::class, 'shortcode_paid_content' ] );
	}

	public static function enqueue_editor_assets(): void {
		if ( ! wp_script_is( ContentService::SCRIPT_BLOCKS, 'registered' ) ) {
			self::register_assets_and_blocks();
		}
		wp_enqueue_script( ContentService::SCRIPT_BLOCKS );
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
		wp_enqueue_style( ContentService::STYLE_PAYWALL, self::theme_uri() . $css, $deps, self::asset_version( $css ) );

		// 仅当单篇文章开启付费复制时，才需要复制防护与解锁后的复制按钮。
		if ( is_singular( 'post' ) ) {
			$post_id = (int) get_queried_object_id();
			if ( $post_id <= 0 ) {
				$post_id = (int) get_the_ID();
			}
			if ( $post_id > 0 && Parser::meta_enabled( $post_id, ContentService::META_COPY ) ) {
				$js = 'assets/js/content-guard.js';
				wp_enqueue_script( ContentService::SCRIPT_GUARD, self::theme_uri() . $js, [], self::asset_version( $js ), true );
				wp_localize_script(
					ContentService::SCRIPT_GUARD,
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

	public static function add_meta_boxes( $post_type = '', $post = null ): void {
		if ( 'post' !== $post_type ) {
			return;
		}
		add_meta_box( 'lt-paywall', '付费与下载', [ ContentService::class, 'render_meta_box' ], 'post', 'normal', 'high' );
	}

	public static function render_meta_box( $post ): void {
		if ( ! $post instanceof \WP_Post ) {
			return;
		}
		$id         = (int) $post->ID;
		$read       = Parser::meta_enabled( $id, ContentService::META_READ );
		$read_price = (int) get_post_meta( $id, ContentService::META_READ_PRICE, true );
		$copy       = Parser::meta_enabled( $id, ContentService::META_COPY );
		$copy_price = (int) get_post_meta( $id, ContentService::META_COPY_PRICE, true );

		$groups = [];
		if ( class_exists( __NAMESPACE__ . '\\Groups' ) && method_exists( __NAMESPACE__ . '\\Groups', 'all' ) ) {
			try {
				$groups = (array) Groups::all();
			} catch ( \Throwable $e ) {
				$groups = [];
			}
		}

		wp_nonce_field( ContentService::NONCE_META, '_lt_paywall_nonce' );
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
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, ContentService::NONCE_META ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type ) {
			return;
		}

		foreach ( [ ContentService::META_READ, ContentService::META_COPY ] as $field ) {
			$value = isset( $_POST[ $field ] ) && is_scalar( $_POST[ $field ] ) ? (string) wp_unslash( $_POST[ $field ] ) : '';
			update_post_meta( $post_id, $field, '1' === $value ? '1' : '0' );
		}

		foreach ( [ ContentService::META_READ_PRICE, ContentService::META_COPY_PRICE ] as $field ) {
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
				// 以表示“分”的整数字符串存储。
				update_post_meta( $post_id, $field, (string) $cents );
			}
		}
	}
}
