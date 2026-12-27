<?php
/**
 * One-time demo content installer.
 *
 * Creates a Module-style builder front page, an About page and the original
 * showcase media used by the page. Existing front-page configuration is never
 * overridden when a static page is already set.
 *
 * @package Litheme
 */

namespace Litheme\Core;

defined( 'ABSPATH' ) || exit;

final class Installer {

	private const SEEDED_OPTION   = 'lt_demo_seeded';
	private const DEMO_PAGE_OPTION = 'lt_demo_page_id';

	/**
	 * Register seeding hooks.
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'after_switch_theme', array( self::class, 'maybe_seed' ) );
		
	}

	/**
	 * Seed once for administrators after theme activation.
	 *
	 * @return void
	 */
	public static function maybe_seed(): void {
		if ( get_option( self::SEEDED_OPTION ) || get_option('page_on_front') || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		self::seed();
	}

	/**
	 * Create demo content.
	 *
	 * @return void
	 */
	private static function seed(): void {
		$dashboard_id = self::seed_attachment( 'showcase-dashboard.png', 'Litheme · 可视化编辑器' );
		self::seed_attachment( 'showcase-settings.png', 'Litheme · 主题设置' );

		$about_content = '<h2>关于 Litheme</h2>'
			. '<p>Litheme 是一个可视化 WordPress 主题：在真实页面上拖拽模块、调整内容与样式，完成后直接发布。</p>'
			. '<h3>可以做什么</h3>'
			. '<ul>'
			. '<li>' . ModuleRegistry::count() . ' 个原生模块，覆盖布局、内容、互动与营销场景</li>'
			. '<li>全页可视化编辑器：模块面板、拖拽添加、悬浮工具条与右侧设置抽屉</li>'
			. '<li>主题设置：调整颜色、内容宽度、字体与圆角</li>'
			. '<li>响应式预览、撤销与重做、发布前确认</li>'
			. '</ul>'
			. '<p>从「页面 → 页面搭建」开始编辑首页，从「主题设置」调整网站风格。</p>';

		$about = get_page_by_path( 'about-litheme' );
		if ( ! $about ) {
			wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => '关于 Litheme',
					'post_name'    => 'about-litheme',
					'post_content' => $about_content,
				)
			);
		}

		$existing = get_page_by_path( 'litheme-home' );
		if ($existing) return;
		$page_id = 0;
		if ( ! $page_id ) {
			$created = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => 'Litheme · 首页',
					'post_name'    => 'litheme-home',
					'post_content' => '',
				)
			);
			$page_id = is_wp_error( $created ) ? 0 : (int) $created;
		}

		if ( ! $page_id ) {
			return;
		}

		update_post_meta( $page_id, '_wp_page_template', 'page-builder.php' );
		update_post_meta( $page_id, Tree::REVISION_KEY, 1 );

		Tree::save($page_id,Tree::validate(DemoContent::tree($page_id,$dashboard_id)));

		update_option( self::DEMO_PAGE_OPTION, $page_id );

		// Only make this page the front page when the site has no static front page.
		$current_front = (int) get_option( 'page_on_front' );
		if ( ! $current_front ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $page_id );
		}

		update_option( self::SEEDED_OPTION, 1 );
	}

	/**
	 * Copy an image from the theme into uploads and create an attachment.
	 *
	 * @param string $filename File inside assets/images.
	 * @param string $title    Attachment title.
	 * @return int Attachment ID or 0 on failure.
	 */
	private static function seed_attachment( string $filename, string $title ): int {
		$source = LITHEME_DIR . '/assets/images/' . $filename;
		if ( ! is_readable( $source ) ) {
			return 0;
		}

		$contents = file_get_contents( $source ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme image.
		if ( false === $contents ) {
			return 0;
		}

		$upload = wp_upload_bits( $filename, null, $contents );
		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			return 0;
		}

		$filetype   = wp_check_filetype( $upload['file'] );
		$attachment = array(
			'post_mime_type' => $filetype['type'] ? $filetype['type'] : 'image/png',
			'post_title'     => $title,
			'post_content'   => '',
			'post_status'    => 'inherit',
		);
		$id = wp_insert_attachment( $attachment, $upload['file'] );
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		$metadata = wp_generate_attachment_metadata( $id, $upload['file'] );
		if ( is_array( $metadata ) ) {
			wp_update_attachment_metadata( $id, $metadata );
		}
		update_post_meta( $id, '_wp_attachment_image_alt', $title );
		return (int) $id;
	}
}
