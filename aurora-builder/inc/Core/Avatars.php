<?php
namespace Litheme\Core;

defined( 'ABSPATH' ) || exit;

final class Avatars {
	private const META = '_lt_avatar';

	public static function boot(): void {
		add_filter( 'pre_get_avatar_data', [ self::class, 'avatar' ], 10, 2 );
		add_action( 'wp_ajax_lt_avatar', [ self::class, 'upload' ] );
		add_action( 'delete_user', [ self::class, 'remove' ] );
		add_action( 'remove_user_from_blog', [ self::class, 'remove_member' ], 10, 2 );
	}

	public static function enabled(): bool {
		return Account::enabled() && Settings::get( 'account_avatar' ) === '1' && get_option( 'show_avatars' );
	}

	private static function filename( int $id ): string {
		$file = (string) get_user_option( self::META, $id );
		return preg_match( '/^' . $id . '-[a-f0-9-]{36}\.(jpg|webp|avif)$/D', $file ) ? $file : '';
	}

	public static function avatar( array $args, $subject ): array {
		if ( ! empty( $args['force_default'] ) || isset( $args['url'] ) || ! Account::enabled() ) return $args;
		$id = match ( true ) {
			is_numeric( $subject ) => (int) $subject,
			$subject instanceof \WP_User => $subject->ID,
			$subject instanceof \WP_Comment => (int) $subject->user_id,
			$subject instanceof \WP_Post => (int) $subject->post_author,
			default => 0,
		};
		if ( ! $id ) return $args;
		$file = self::filename( $id );
		if ( $file ) {
			$args['url'] = wp_get_upload_dir()['baseurl'] . '/litheme-avatars/' . $file;
			$args['found_avatar'] = true;
		}
		return $args;
	}

	public static function upload(): void {
		$id = get_current_user_id();
		if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || ! $id || ! self::enabled() || ! current_user_can( 'edit_user', $id ) || ! check_ajax_referer( 'lt_avatar', 'nonce', false ) ) {
			wp_send_json_error( '无法更换头像，请刷新页面后重试。', 403 );
		}
		$file = $_FILES['avatar'] ?? [];
		if ( ( $file['error'] ?? null ) !== UPLOAD_ERR_OK || ! is_string( $file['tmp_name'] ?? null ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			wp_send_json_error( '头像上传失败，请重新选图。', 400 );
		}
		$path = $file['tmp_name'];
		$size = wp_getimagesize( $path );
		if ( filesize( $path ) > MB_IN_BYTES || ! $size || $size[2] !== IMAGETYPE_JPEG || $size[0] !== $size[1] || $size[0] < 96 || $size[0] > 1024 ) {
			wp_send_json_error( '请上传裁剪后的正方形头像。', 400 );
		}
		// Decode and re-encode the crop. Never publish the submitted file or its filename.
		$editor = wp_get_image_editor( $path, [ 'mime_type' => 'image/jpeg' ] );
		if ( is_wp_error( $editor ) || ( $size[0] > 400 && is_wp_error( $editor->resize( 400, 400 ) ) ) ) {
			wp_send_json_error( '无法处理图片，请换一张图片重试。', 400 );
		}
		$uploads = wp_get_upload_dir();
		$dir = $uploads['basedir'] . '/litheme-avatars/';
		if ( $uploads['error'] || ! wp_mkdir_p( $dir ) ) wp_send_json_error( '头像目录不可写，请联系管理员。', 500 );
		$old = self::filename( $id );
		$stem = $id . '-' . wp_generate_uuid4();
		$result = $editor->save( $dir . $stem . '.jpg', 'image/jpeg' );
		if ( is_wp_error( $result ) ) wp_send_json_error( '头像文件保存失败。', 500 );
		$name = wp_basename( $result['path'] );
		if ( ! in_array( $name, [ $stem . '.jpg', $stem . '.webp', $stem . '.avif' ], true ) || ! update_user_option( $id, self::META, $name ) ) {
			wp_delete_file_from_directory( $result['path'], $dir );
			wp_send_json_error( '头像未能保存，请稍后重试。', 500 );
		}
		if ( $old ) wp_delete_file_from_directory( $dir . $old, $dir );
		Notifications::send( $id, '头像已更新', '新的头像已应用到本站个人资料和评论。' );
		wp_send_json_success( [ 'url' => $uploads['baseurl'] . '/litheme-avatars/' . $name, 'unread' => Notifications::unread() ] );
	}

	public static function remove( int $id ): void {
		$file = self::filename( $id );
		if ( ! $file ) return;
		$dir = wp_get_upload_dir()['basedir'] . '/litheme-avatars/';
		wp_delete_file_from_directory( $dir . $file, $dir );
		delete_user_option( $id, self::META );
	}

	public static function remove_member( int $id, int $site ): void {
		if ( $site === get_current_blog_id() ) self::remove( $id );
	}
}
