<?php
/**
 * Editor preview mode: same front-end page, plus preview assets and flags.
 *
 * Preview URLs use a dedicated nonce and require edit_post capability. The
 * page is rendered by the normal template and module renderer.
 *
 * @package Litheme
 */

namespace Litheme\Core;

defined( 'ABSPATH' ) || exit;

final class Preview {

	private static bool $active = false;

	/**
	 * Register preview hooks.
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'template_redirect', array( self::class, 'setup' ), -1 ); // Before core decides on the admin bar at 0.
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ), 30 );
		add_action( 'wp_head', array( self::class, 'print_page_css' ), 90 );
	}

	/**
	 * Build a signed preview URL for a builder page.
	 *
	 * @param int $post_id Page ID.
	 * @return string
	 */
	public static function url( int $post_id ): string {
		return add_query_arg(
			array(
				'lt_preview' => '1',
				'_lt_nonce'  => wp_create_nonce( 'lt_preview_' . $post_id ),
			),
			get_permalink( $post_id )
		);
	}

	/**
	 * Validate preview query args and mark the request as a preview.
	 *
	 * @return void
	 */
	public static function setup(): void {
		if ( empty( $_GET['lt_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified below.
			return;
		}

		$post_id = (int) get_queried_object_id();
		$nonce   = isset( $_GET['_lt_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_lt_nonce'] ) ) : '';

		if (
			! $post_id
			|| ! wp_verify_nonce( $nonce, 'lt_preview_' . $post_id )
			|| ! current_user_can( 'edit_post', $post_id )
			|| 'page-builder.php' !== get_page_template_slug( $post_id )
		) {
			wp_die( '无权访问此预览页面。', '预览不可用', array( 'response' => 403 ) );
		}

		self::$active = true;
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		add_filter( 'show_admin_bar', '__return_false' );
	}

	/**
	 * Whether the current request is an authorized editor preview.
	 *
	 * @return bool
	 */
	public static function is_active(): bool {
		return self::$active;
	}

	/**
	 * Explicitly toggle preview mode (used by standalone SaaS landing preview).
	 *
	 * @param bool $active Active flag.
	 * @return void
	 */
	public static function force_active( bool $active ): void {
		self::$active = $active;
	}

	/**
	 * Enqueue preview-only CSS and JS (preview controller).
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		if ( ! self::$active ) {
			return;
		}
		$css_ver = file_exists( LITHEME_DIR . '/assets/css/preview.css' ) ? (string) filemtime( LITHEME_DIR . '/assets/css/preview.css' ) : LITHEME_VERSION;
		wp_enqueue_style( 'lt-preview', LITHEME_URI . 'assets/css/preview.css', array( 'lt-base' ), $css_ver );
		wp_enqueue_script( 'lt-preview' );
	}

	/**
	 * Output the initial preview #lt-page-css inside <head> so per-node live
	 * override <style> tags appended to <head> win the CSS cascade.
	 *
	 * @return void
	 */
	public static function print_page_css(): void {
		if ( ! self::$active ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id > 0 ) {
			Renderer::print_preview_css( $post_id );
		}
	}
}
