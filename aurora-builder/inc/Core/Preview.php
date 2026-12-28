<?php
/**
 * 编辑器预览模式：使用同一个前台页面，并附加预览资源和标记。
 *
 * 预览 URL 使用专用 nonce，并要求具备 edit_post 权限。
 * 页面由常规模板和模块渲染器渲染。
 *
 * @package Litheme
 */

namespace Litheme\Core;

defined( 'ABSPATH' ) || exit;

final class Preview {

	private static bool $active = false;

	/**
	 * 注册预览钩子。
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'template_redirect', array( self::class, 'setup' ), -1 ); // 在核心于优先级 0 决定是否显示管理栏之前执行。
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ), 30 );
		add_action( 'wp_head', array( self::class, 'print_page_css' ), 90 );
	}

	/**
	 * 为搭建器页面生成带签名的预览 URL。
	 *
	 * @param int $post_id 页面 ID。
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
	 * 校验预览查询参数，并将当前请求标记为预览。
	 *
	 * @return void
	 */
	public static function setup(): void {
		if ( empty( $_GET['lt_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce 在下方校验。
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
	 * 当前请求是否为已授权的编辑器预览。
	 *
	 * @return bool
	 */
	public static function is_active(): bool {
		return self::$active;
	}

	/**
	 * 显式切换预览模式（供独立的 SaaS 落地页预览使用）。
	 *
	 * @param bool $active 激活标记。
	 * @return void
	 */
	public static function force_active( bool $active ): void {
		self::$active = $active;
	}

	/**
	 * 加载仅用于预览的 CSS 和 JS（预览控制器）。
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
	 * 在 <head> 内输出初始预览 #lt-page-css，使后续追加到 <head> 的
	 * 按节点实时覆写的 <style> 标签在 CSS 层叠中胜出。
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
