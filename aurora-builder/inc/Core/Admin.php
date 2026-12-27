<?php
/**
 * WordPress admin integration for the Vue apps.
 *
 * - Top-level "主题设置" menu → SettingsApp
 * - "页面" submenu "页面搭建" → BuilderApp (with iframe)
 * - Row action + front-end admin bar shortcut to the builder
 * - Manifest-based Vite asset loading and `window.LithemeStudio` config injection
 *
 * @package Litheme
 */

namespace Litheme\Core;

defined( 'ABSPATH' ) || exit;

final class Admin {

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_admin' ) );
		add_filter( 'admin_body_class', array( self::class, 'admin_body_class' ) );
		add_filter( 'page_row_actions', array( self::class, 'row_actions' ), 10, 2 );
		foreach ( [ Products::TYPE, Docs::TYPE ] as $type ) {
			add_filter( 'views_edit-' . $type, static function ( array $views ) use ( $type ): array {
				$views['lt_archive'] = '<a href="' . esc_url( get_post_type_archive_link( $type ) ) . '" target="_blank" rel="noopener">' .
					esc_html( get_post_type_object( $type )->labels->view_items ) . ' ↗</a>';
				return $views;
			} );
		}
		add_action( 'admin_bar_menu', array( self::class, 'admin_bar' ), 80 );
	}

	/**
	 * Register the settings page and the hidden builder page under Pages.
	 *
	 * @return void
	 */
	public static function menu(): void {
		add_menu_page(
			'主题设置',
			'主题设置',
			'edit_theme_options',
			'lt-settings',
			array( self::class, 'render_settings' ),
			'dashicons-admin-customizer',
			59
		);

		add_submenu_page(
			'edit.php?post_type=page',
			'页面搭建',
			'页面搭建',
			'edit_pages',
			'lt-builder',
			array( self::class, 'render_builder' )
		);
	}

	/**
	 * Builder admin URL for a page.
	 *
	 * @param int $post_id Page ID.
	 * @return string
	 */
	public static function builder_url( int $post_id ): string {
		return admin_url( 'edit.php?post_type=page&page=lt-builder&post_id=' . $post_id );
	}

	/**
	 * Add the shell body class on our two app pages.
	 *
	 * @param string $classes Existing classes.
	 * @return string
	 */
	public static function admin_body_class( string $classes ): string {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( in_array( $page, array( 'lt-builder', 'lt-settings' ), true ) ) {
			$classes .= ' lt-admin-shell';
		}
		return $classes;
	}

	/**
	 * Enqueue the Vite-built Vue app and inline runtime config.
	 *
	 * @return void
	 */
	public static function enqueue_admin(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $page, array( 'lt-builder', 'lt-settings' ), true ) ) {
			return;
		}

		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'lt-builder' === $page ) {
			if ( ! $post_id ) {
				return; // The picker page is plain PHP and needs no app bundle.
			}
			$post = get_post( $post_id );
			if ( ! $post || 'page' !== $post->post_type || 'page-builder.php' !== get_page_template_slug( $post_id ) ) {
				return;
			}
			wp_enqueue_media();
			wp_enqueue_code_editor(['type'=>'text/html','codemirror'=>['lint'=>false]]);
			if ( function_exists( 'wp_enqueue_editor' ) ) {
				wp_enqueue_editor();
			}
		} else {
			// Theme settings also uses upload fields (logo, banner, QR images).
			wp_enqueue_media();
		}

		$entry = Assets::manifest_entry( 'src/main.ts' );
		if ( ! $entry || empty( $entry['file'] ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					echo '<div class="notice notice-error lt-build-notice"><p>Litheme 后台资源尚未构建。请在 <code>aurora-studio</code> 目录执行 <code>npm install && npm run build</code>。</p></div>';
				}
			);
			return;
		}

		wp_enqueue_script( 'lt-admin', LITHEME_URI . 'assets/build/' . $entry['file'], array(), LITHEME_VERSION, true );
		$css_files = isset( $entry['css'] ) && is_array( $entry['css'] ) ? $entry['css'] : array();
		$screen_key = 'lt-settings' === $page
			? 'src/views/settings/SettingsApp.vue'
			: 'src/views/builder/BuilderApp.vue';
		$screen_entry = Assets::manifest_entry( $screen_key );
		if ( $screen_entry && ! empty( $screen_entry['css'] ) && is_array( $screen_entry['css'] ) ) {
			$css_files = array_values( array_unique( array_merge( $css_files, $screen_entry['css'] ) ) );
		}
		foreach ( $css_files as $index => $css ) {
			wp_enqueue_style( 'lt-admin-' . $index, LITHEME_URI . 'assets/build/' . $css, array(), LITHEME_VERSION );
		}

		$config = array(
			'icons' => \Litheme\Support\Icons::all(),
			'palette' => Settings::palette(),
			'userId' => get_current_user_id(),
			'screen'      => 'lt-settings' === $page ? 'settings' : 'builder',
			'themeName'   => 'Litheme',
			'logoUrl'     => esc_url_raw( LITHEME_URI . 'assets/images/litheme-logo.png' ),
			'brandUrl'    => 'https://litheme.cn',
			'restUrl'     => esc_url_raw( rest_url( Rest::NS . '/' ) ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'pageId'      => $post_id,
			'previewUrl'  => $post_id ? esc_url_raw( Preview::url( $post_id ) ) : '',
			'siteUrl'     => esc_url_raw( home_url( '/' ) ),
			'settingsUrl' => esc_url_raw( admin_url( 'admin.php?page=lt-settings' ) ),
			'builderUrl'  => esc_url_raw( admin_url( 'edit.php?post_type=page&page=lt-builder' ) ),
			'pagesUrl'    => esc_url_raw( admin_url( 'edit.php?post_type=page' ) ),
			'editUrl'     => $post_id ? esc_url_raw( get_edit_post_link( $post_id, 'raw' ) ) : '',
			'canEditTheme' => current_user_can( 'edit_theme_options' ),
			'menusUrl'    => esc_url_raw( admin_url( 'nav-menus.php' ) ),
			'version'     => LITHEME_VERSION,
		);
		wp_add_inline_script(
			'lt-admin',
			'window.LithemeStudio = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);
	}

	/**
	 * Settings page mount point.
	 *
	 * @return void
	 */
	public static function render_settings(): void {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_die( '你没有权限访问主题设置。' );
		}
		echo '<div class="wrap lt-admin-root"><div id="lt-admin-app" data-screen="settings"></div></div>';
	}

	/**
	 * Builder page: either the Vue mount point or a PHP picker when no valid
	 * builder page was specified.
	 *
	 * @return void
	 */
	public static function render_builder(): void {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( '你没有权限访问页面搭建。' );
		}

		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( $post && 'page' === $post->post_type && 'page-builder.php' === get_page_template_slug( $post_id ) && current_user_can( 'edit_post', $post_id ) ) {
			echo '<div class="wrap lt-admin-root"><div id="lt-admin-app" data-screen="builder" data-page-id="' . esc_attr( (string) $post_id ) . '"></div></div>';
			return;
		}

		// Picker screen (plain PHP; no Vue bundle needed).
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
				'posts_per_page' => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'meta_key'       => '_wp_page_template', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => 'page-builder.php', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		?>
		<div class="wrap">
			<h1>页面搭建</h1>
			<p style="max-width:720px;color:#50575e">选择一个使用「可视化页面搭建」模板的页面进入编辑器，或先到「页面 → 新建页面」创建页面，并在右侧模板中选择「可视化页面搭建」。</p>
			<?php if ( $pages ) : ?>
				<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:16px;max-width:1000px;margin-top:24px">
					<?php foreach ( $pages as $item ) : ?>
						<?php if ( ! current_user_can( 'edit_post', $item->ID ) ) : ?>
							<?php continue; ?>
						<?php endif; ?>
						<div class="card" style="margin:0;padding:20px;max-width:none">
							<h2 style="margin:0 0 8px;font-size:16px"><?php echo esc_html( $item->post_title ); ?></h2>
							<p style="color:#646970;margin:0 0 16px"><?php echo esc_html( 'publish' === $item->post_status ? '已发布' : '草稿/待审' ); ?> · ID <?php echo (int) $item->ID; ?></p>
							<a class="button button-primary" href="<?php echo esc_url( self::builder_url( $item->ID ) ); ?>">进入页面搭建</a>
						</div>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<div class="card" style="max-width:640px;padding:24px;margin-top:24px">
					<h2 style="margin-top:0">还没有可视化页面</h2>
					<p>前往「页面 → 新建页面」，在模板中选择「可视化页面搭建」，发布后即可在这里进入页面搭建。</p>
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=page' ) ); ?>">新建页面</a>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Add a "页面搭建" row action to pages using the builder template.
	 *
	 * @param array   $actions Existing actions.
	 * @param WP_Post $post    Page object.
	 * @return array
	 */
	public static function row_actions( array $actions, $post ): array {
		if ( ! $post || 'page' !== $post->post_type || 'page-builder.php' !== get_page_template_slug( $post->ID ) ) {
			return $actions;
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) || ! current_user_can( 'edit_pages' ) ) {
			return $actions;
		}

		$link    = '<a href="' . esc_url( self::builder_url( $post->ID ) ) . '" style="font-weight:600">页面搭建</a>';
		$updated = array();
		foreach ( $actions as $key => $action ) {
			$updated[ $key ] = $action;
			if ( 'edit' === $key ) {
				$updated['lt_builder'] = $link;
			}
		}
		if ( ! isset( $updated['lt_builder'] ) ) {
			$updated['lt_builder'] = $link;
		}
		return $updated;
	}

	/**
	 * Front-end admin bar shortcut on builder pages.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar.
	 * @return void
	 */
	public static function admin_bar( $wp_admin_bar ): void {
		if ( is_admin() || ! is_singular( 'page' ) ) {
			return;
		}
		$post_id = get_queried_object_id();
		if ( ! $post_id || 'page-builder.php' !== get_page_template_slug( $post_id ) || ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( 'edit_pages' ) ) {
			return;
		}
		$wp_admin_bar->add_node(
			array(
				'id'    => 'lt-builder',
				'title' => '页面搭建',
				'href'  => self::builder_url( $post_id ),
			)
		);
	}
}
