<?php
/**
 * 落地页 slug 校验与唯一化辅助。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Landings;

use Litheme\Saas\Config;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * 落地页访问路径的格式校验与唯一化。
 */
final class Slug {

	public static function check_slug( string $value, int $except = 0 ): string|WP_Error {
		global $wpdb;
		$slug = strtolower( trim( $value ) );
		if ( ! preg_match( '/^[a-z0-9][a-z0-9-]{0,78}[a-z0-9]$/D', $slug ) ) {
			return new WP_Error( 'lt_invalid_slug', '路径需为 2 至 80 位英文字母、数字或短横线，首尾不能是短横线。', array( 'status' => 400 ) );
		}
		$slug  = sanitize_title( $slug );
		$table = Config::table( 'landings' );
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s AND id != %d LIMIT 1", $slug, $except ) ) ) {
			return new WP_Error( 'lt_slug_taken', '该访问路径已被占用，请更换一个。', array( 'status' => 409 ) );
		}
		return $slug;
	}

	public static function unique_slug( string $source ): string {
		global $wpdb;
		// 去除百分号编码的 UTF-8 序列和非 ASCII 字符，使 URL 保持简洁且可移植。
		$ascii = strtolower( trim( preg_replace( '/[^a-zA-Z0-9]+/', '-', remove_accents( $source ) ) ?? '' ) );
		$base  = trim( preg_replace( '/-+/', '-', $ascii ) ?? '', '-' );
		if ( '' === $base || strlen( $base ) < 3 ) {
			$base = 'lp-' . substr( bin2hex( random_bytes( 4 ) ), 0, 6 );
		}
		$base = substr( $base, 0, 56 );
		$tbl  = Config::table( 'landings' );
		$slug = $base;
		$i    = 0;
		while ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tbl} WHERE slug = %s LIMIT 1", $slug ) ) ) {
			$i++;
			$slug = substr( $base, 0, 48 ) . '-' . substr( bin2hex( random_bytes( 3 ) ), 0, 6 );
			if ( $i > 10 ) {
				$slug = 'lp-' . bin2hex( random_bytes( 6 ) );
				break;
			}
		}
		return $slug;
	}
}
