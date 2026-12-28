<?php
namespace Litheme\Core;

defined( 'ABSPATH' ) || exit;

final class Assets {

	public static function boot(): void {
		add_action( 'wp_enqueue_scripts', [ self::class, 'enqueue_frontend' ], 20 );
		add_filter( 'script_loader_tag', [ self::class, 'script_loader_tag' ], 10, 2 );
	}

	/** 随文件变化而更新，浏览器不会保留过期的副本。 */
	private static function version( string $file ): string {
		return (string) filemtime( LITHEME_DIR . '/' . $file );
	}

	public static function enqueue_frontend(): void {
		wp_enqueue_style( 'lt-base', LITHEME_URI . 'assets/css/main.css', [], self::version( 'assets/css/main.css' ) );
		wp_add_inline_style( 'lt-base', Settings::css() );
		if ( Account::active() ) {
			wp_enqueue_style( 'lt-account', LITHEME_URI . 'assets/css/account.css', [ 'lt-base' ], self::version( 'assets/css/account.css' ) );
		}
		$id = get_queried_object_id();
		$builder = ! Account::active() && is_page() && get_page_template_slug( $id ) === 'page-builder.php';
		if ( $builder && Settings::get( 'disable_block_css' ) === '1' ) {
			foreach ( [ 'wp-block-library', 'wp-block-library-theme', 'classic-theme-styles', 'global-styles' ] as $handle ) {
				wp_dequeue_style( $handle );
			}
		}
		// 预览会在 iframe 内自行渲染可替换的 #lt-page-css。
		if ( $builder && ! Preview::is_active() ) {
			$assets = get_post_meta( $id, '_lt_used_assets', true );
			if ( ! is_array( $assets ) || ( $assets['version'] ?? '' ) !== LITHEME_CACHE_VERSION ) {
				Tree::load( $id );
				$assets = get_post_meta( $id, '_lt_used_assets', true );
			}
			$css = is_array( $assets ) && ( $assets['version'] ?? '' ) === LITHEME_CACHE_VERSION
				? (string) get_post_meta( $id, '_lt_compiled_css', true )
				: Renderer::compile( Tree::load( $id ) )['css'];
			if ( $css ) wp_add_inline_style( 'lt-base', $css );
		}

		$singular = ! Account::active() && is_singular();
		wp_enqueue_script( 'lt-core', LITHEME_URI . 'assets/js/main.js', [], self::version( 'assets/js/main.js' ), true );
		wp_localize_script( 'lt-core', 'LithemeFront', [
			'assets' => LITHEME_URI . 'assets/',
			'postLightbox' => $singular && ! $builder && Settings::get( 'post_img_lightbox' ) === '1' ? '1' : '0',
			'restUrl' => esc_url_raw( rest_url( Rest::NS . '/' ) ),
			'restNonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'homeUrl' => esc_url_raw( home_url( '/' ) ),
		] );
		if ( Preview::is_active() ) {
			// 主脚本在预览触发 lt:mount 和 lt:ready 之前注册模块监听器。
			wp_register_script( 'lt-preview', LITHEME_URI . 'assets/js/preview.js', [ 'lt-core' ], self::version( 'assets/js/preview.js' ), true );
		}
		if ( $singular && comments_open() && get_option( 'thread_comments' ) && Settings::get( 'comments_open' ) === '1' ) {
			wp_enqueue_script( 'comment-reply' );
		}
	}

	public static function script_loader_tag( string $tag, string $handle ): string {
		if ( in_array( $handle, [ 'lt-admin', 'lt-core', 'lt-preview' ], true ) ) {
			$updated = preg_replace(
				'/<script(?![^>]*\btype=)(?=[^>]*\bid=["\']' . preg_quote( $handle, '/' ) . '-js["\'])/i',
				'<script type="module"',
				$tag,
				1
			);
			if ( is_string( $updated ) ) {
				$tag = $updated;
			}
			return $tag;
		}

		return is_string( $tag ) ? $tag : '';
	}

	/**
	 * 读取一条 Vite 清单条目。
	 *
	 * @param string $key 清单中的源文件键，例如 src/main.ts。
	 * @return array|null
	 */
	public static function manifest_entry( string $key ): ?array {
		$file = LITHEME_DIR . '/assets/build/.vite/manifest.json';
		if ( ! is_readable( $file ) ) {
			return null;
		}
		$manifest = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- 本地构建文件。
		if ( ! is_array( $manifest ) || empty( $manifest[ $key ] ) || ! is_array( $manifest[ $key ] ) ) {
			return null;
		}
		return $manifest[ $key ];
	}
}
