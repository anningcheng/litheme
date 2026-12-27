<?php
/**
 * Tenant-isolated Media Vault.
 *
 * Replaces WordPress's shared wp_enqueue_media() library for SaaS tenants:
 *  - Files stored under uploads/lt-tenants/ws-{id}/{ym}/{uuid}.{ext}
 *  - Strict raster MIME allowlist (JPEG/PNG/WebP/GIF; rejects SVG/HTML/PHP)
 *  - Image decode + re-encode via WP_Image_Editor (strips EXIF & polyglots)
 *  - Enforces per-workspace storage quota
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class MediaVault {

	public const MAX_FILE_BYTES = 5242880; // 5 MB
	public const MAX_DIMENSION  = 2400;

	private const ALLOWED_MIMES = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/webp' => 'webp',
		'image/gif'  => 'gif',
	);

	public static function boot(): void {
		// Ready for REST calls.
	}

	/**
	 * List media files owned by one workspace.
	 *
	 * @return array{items:array<int,array>,total:int}
	 */
	public static function list_for_workspace( int $workspace_id, int $limit = 40, int $offset = 0, string $search = '' ): array {
		global $wpdb;
		$table  = Config::table( 'media' );
		$limit  = max( 1, min( 100, $limit ) );
		$offset = max( 0, $offset );
		$where  = array( 'workspace_id = %d' );
		$params = array( $workspace_id );

		$search = trim( $search );
		if ( '' !== $search ) {
			$where[]  = 'filename LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $search ) . '%';
		}

		$where_sql = implode( ' AND ', $where );
		$total     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $params ) );
		$rows      = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d",
				array_merge( $params, array( $limit, $offset ) )
			)
		);

		$items = array();
		foreach ( $rows ?: array() as $row ) {
			$items[] = self::format( $row );
		}
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Validate, re-encode, store and record an uploaded image for a workspace.
	 *
	 * @param int   $workspace_id Workspace ID.
	 * @param int   $user_id      Uploader user ID.
	 * @param array $file         Entry from $_FILES.
	 * @return array|WP_Error
	 */
	public static function upload( int $workspace_id, int $user_id, array $file ): array|WP_Error {
		global $wpdb;
		$ws = Workspaces::get( $workspace_id );
		if ( ! $ws ) {
			return new WP_Error( 'lt_workspace_not_found', '工作空间不存在。', array( 'status' => 404 ) );
		}

		$err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
		$tmp = is_string( $file['tmp_name'] ?? null ) ? $file['tmp_name'] : '';
		if ( UPLOAD_ERR_OK !== $err || '' === $tmp || ! is_file( $tmp ) ) {
			return new WP_Error( 'lt_upload_failed', '文件上传失败，请重新选择图片。', array( 'status' => 400 ) );
		}

		$raw_size = (int) filesize( $tmp );
		if ( $raw_size <= 0 || $raw_size > self::MAX_FILE_BYTES ) {
			return new WP_Error( 'lt_file_too_large', '单张图片大小不能超过 5 MB。', array( 'status' => 400 ) );
		}

		if ( $ws['storageUsedBytes'] + $raw_size > $ws['storageLimitBytes'] ) {
			return new WP_Error( 'lt_storage_quota_exceeded', '工作空间存储空间不足，请清理无用图片或升级套餐。', array( 'status' => 403 ) );
		}

		$info = @getimagesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $info ) || empty( $info['mime'] ) || ! isset( self::ALLOWED_MIMES[ $info['mime'] ] ) ) {
			return new WP_Error( 'lt_invalid_mime', '仅支持 JPG、PNG、WebP 或 GIF 图片格式。', array( 'status' => 400 ) );
		}

		$mime      = (string) $info['mime'];
		$ext       = self::ALLOWED_MIMES[ $mime ];
		$width     = (int) ( $info[0] ?? 0 );
		$height    = (int) ( $info[1] ?? 0 );
		if ( $width < 1 || $height < 1 || $width > 12000 || $height > 12000 ) {
			return new WP_Error( 'lt_invalid_dimensions', '图片尺寸异常，请更换其他图片。', array( 'status' => 400 ) );
		}

		$uploads = wp_get_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return new WP_Error( 'lt_upload_dir_error', '服务器上传目录不可用。', array( 'status' => 500 ) );
		}

		$ym          = gmdate( 'Ym' );
		$rel_dir     = 'lt-tenants/ws-' . $workspace_id . '/' . $ym;
		$target_dir  = rtrim( $uploads['basedir'], '/\\' ) . '/' . $rel_dir;
		$storage_fn  = bin2hex( random_bytes( 16 ) ) . '.' . $ext;
		$storage_key = $rel_dir . '/' . $storage_fn;
		$target_path = $target_dir . '/' . $storage_fn;

		if ( ! wp_mkdir_p( $target_dir ) ) {
			return new WP_Error( 'lt_mkdir_failed', '无法创建工作空间媒体目录。', array( 'status' => 500 ) );
		}
		self::harden_directory( rtrim( $uploads['basedir'], '/\\' ) . '/lt-tenants' );

		// Re-encode non-animated raster images via WP_Image_Editor to strip EXIF/payloads.
		if ( 'image/gif' !== $mime ) {
			$editor = wp_get_image_editor( $tmp, array( 'mime_type' => $mime ) );
			if ( is_wp_error( $editor ) ) {
				return new WP_Error( 'lt_image_decode_failed', '无法解析该图片文件，请换一张重试。', array( 'status' => 400 ) );
			}
			if ( $width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION ) {
				$editor->resize( self::MAX_DIMENSION, self::MAX_DIMENSION, false );
			}
			$saved = $editor->save( $target_path, $mime );
			if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! is_file( $saved['path'] ) ) {
				return new WP_Error( 'lt_image_save_failed', '保存处理后的图片失败。', array( 'status' => 500 ) );
			}
			$target_path = (string) $saved['path'];
			$storage_fn  = basename( $target_path );
			$storage_key = $rel_dir . '/' . $storage_fn;
			$width       = (int) ( $saved['width'] ?? $width );
			$height      = (int) ( $saved['height'] ?? $height );
			$mime        = (string) ( $saved['mime-type'] ?? $mime );
		} else {
			$raw_gif = @file_get_contents( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! is_string( $raw_gif ) || ! str_starts_with( $raw_gif, 'GIF8' ) || preg_match( '/<\?(?:php|=)/i', $raw_gif ) ) {
				return new WP_Error( 'lt_unsafe_gif', 'GIF 文件格式异常或包含不安全脚本标签，已拦截。', array( 'status' => 400 ) );
			}
			if ( ! @copy( $tmp, $target_path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return new WP_Error( 'lt_image_save_failed', '保存 GIF 文件失败。', array( 'status' => 500 ) );
			}
		}

		$final_size = (int) filesize( $target_path );
		$sha256     = (string) hash_file( 'sha256', $target_path );
		$public_url = rtrim( $uploads['baseurl'], '/' ) . '/' . $storage_key;
		$orig_name  = sanitize_file_name( (string) ( $file['name'] ?? $storage_fn ) );
		if ( '' === $orig_name ) {
			$orig_name = $storage_fn;
		}
		$orig_name = mb_substr( $orig_name, 0, 190 );

		$table    = Config::table( 'media' );
		$inserted = $wpdb->insert(
			$table,
			array(
				'workspace_id'   => $workspace_id,
				'uploader_id'    => $user_id,
				'storage_driver' => 'local',
				'storage_key'    => $storage_key,
				'public_url'     => $public_url,
				'filename'       => $orig_name,
				'mime_type'      => $mime,
				'size_bytes'     => $final_size,
				'width'          => $width,
				'height'         => $height,
				'sha256'         => $sha256,
				'created_at'     => Config::now(),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s' )
		);

		if ( false === $inserted ) {
			@unlink( $target_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return new WP_Error( 'lt_db_error', '记录媒体信息失败。', array( 'status' => 500 ) );
		}

		Workspaces::adjust_storage( $workspace_id, $final_size );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $wpdb->insert_id ) );
		return $row ? self::format( $row ) : new WP_Error( 'lt_not_found', '读取媒体记录失败。', array( 'status' => 500 ) );
	}

	/**
	 * Delete a media file strictly scoped to the given workspace.
	 *
	 * @return true|WP_Error
	 */
	public static function delete( int $workspace_id, int $media_id ): true|WP_Error {
		global $wpdb;
		$table = Config::table( 'media' );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d AND workspace_id = %d LIMIT 1",
				$media_id,
				$workspace_id
			)
		);
		if ( ! $row ) {
			return new WP_Error( 'lt_media_not_found', '媒体文件不存在。', array( 'status' => 404 ) );
		}

		$uploads  = wp_get_upload_dir();
		$base     = realpath( rtrim( $uploads['basedir'], '/\\' ) . '/lt-tenants/ws-' . $workspace_id );
		$key      = ltrim( str_replace( '\\', '/', (string) $row->storage_key ), '/' );
		$expected = 'lt-tenants/ws-' . $workspace_id . '/';
		if ( $base && str_starts_with( $key, $expected ) ) {
			$full = realpath( rtrim( $uploads['basedir'], '/\\' ) . '/' . $key );
			if ( $full && str_starts_with( $full, $base . DIRECTORY_SEPARATOR ) && is_file( $full ) ) {
				@unlink( $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}

		$wpdb->delete( $table, array( 'id' => $media_id, 'workspace_id' => $workspace_id ), array( '%d', '%d' ) );
		Workspaces::adjust_storage( $workspace_id, -(int) $row->size_bytes );
		return true;
	}

	/**
	 * Ensure tenant upload / release directories cannot execute uploaded scripts or list directory contents.
	 */
	public static function harden_directory( string $base_dir ): void {
		if ( ! is_dir( $base_dir ) ) {
			return;
		}
		$htaccess = $base_dir . '/.htaccess';
		if ( ! is_file( $htaccess ) ) {
			@file_put_contents( // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$htaccess,
				"Options -Indexes\n<FilesMatch \"\\.(?:php[0-9]?|phtml|phar|shtml|cgi|pl|py|jsp|asp|sh)$\">\n\t<IfModule mod_authz_core.c>\n\t\tRequire all denied\n\t</IfModule>\n\t<IfModule !mod_authz_core.c>\n\t\tOrder allow,deny\n\t\tDeny from all\n\t</IfModule>\n</FilesMatch>\n"
			);
		}
		$index = $base_dir . '/index.html';
		if ( ! is_file( $index ) ) {
			@file_put_contents( $index, '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}

	private static function format( object $row ): array {
		return array(
			'id'        => (int) $row->id,
			'url'       => (string) $row->public_url,
			'filename'  => (string) $row->filename,
			'mimeType'  => (string) $row->mime_type,
			'sizeBytes' => (int) $row->size_bytes,
			'width'     => (int) $row->width,
			'height'    => (int) $row->height,
			'createdAt' => (string) $row->created_at,
		);
	}
}
