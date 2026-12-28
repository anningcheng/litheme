<?php
/**
 * 模块字段与主题设置共用的标量清理方法。
 *
 * 所有可能进入 HTML、CSS 或 URL 的值都会经过这些
 * 方法之一。控制器从不直接信任来自编辑器的 JSON。
 *
 * @package Litheme
 */

namespace Litheme\Support;

defined( 'ABSPATH' ) || exit;

final class Sanitizer {

	/**
	 * 规范化十六进制颜色。三位十六进制会展开为六位。
	 *
	 * @param mixed  $value   原始值。
	 * @param string $default 回退颜色。
	 * @return string
	 */
	public static function color( $value, string $default = '#000000' ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';

		if ( preg_match( '/^#([0-9a-fA-F]{3})$/', $value, $matches ) ) {
			$hex   = $matches[1];
			$value = '#' . $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( preg_match( '/^#[0-9a-fA-F]{6}$/', $value ) ) {
			return strtolower( $value );
		}

		return $default;
	}

	/**
	 * 校验 CSS 长度值。除零以外，不接受无单位的值。
	 *
	 * @param mixed  $value   原始值。
	 * @param string $default 回退长度。
	 * @return string
	 */
	public static function length( $value, string $default = '0px' ): string {
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		$value = preg_replace( '/\s+/', '', $value );

		if ( '0' === $value ) {
			return '0px';
		}

		if ( 'auto' === $value ) {
			return 'auto';
		}

		if ( preg_match( '/^-?(?:\d+|\d*\.\d+)(?:px|rem|em|%|vh|vw|ch|pt|pc|cm|mm|in|ex|vmin|vmax|svh|lvh|dvh|svw|lvw|dvw|s|ms)$/', $value ) ) {
			return $value;
		}

		return $default;
	}

	/**
	 * 允许 http(s)/mailto/tel URL、根相对路径和页内锚点。
	 *
	 * @param mixed $value 原始 URL。
	 * @return string
	 */
	public static function url( $value ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' === $value ) {
			return '';
		}

		if ( preg_match( '/[\x00-\x20\x7f]/', $value ) ) {
			return '';
		}

		if ( '#' === $value[0] ) {
			return preg_match( '/^#[A-Za-z0-9_\-:.]+$/', $value ) ? $value : '';
		}

		// 根相对路径；拒绝协议相对地址 "//host"。
		if ( '/' === $value[0] ) {
			return preg_match( '~^/(?!/)[A-Za-z0-9_\-./?=&%#]*$~', $value ) ? $value : '';
		}

		if (!preg_match('~^(?:https?://|mailto:|tel:)~i',$value)) return '';
		$clean = esc_url_raw( $value, array( 'http', 'https', 'mailto', 'tel' ) );
		return is_string( $clean ) ? $clean : '';
	}

	/**
	 * 剥离后台提供的 CSS 中的可执行内容。仅用于主题自定义 CSS。
	 *
	 * @param mixed $value 原始 CSS。
	 * @return string
	 */
	public static function css( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		$value = wp_strip_all_tags( $value );
		$value = preg_replace( '/expression\s*\(/i', '', $value );
		$value = preg_replace( '/javascript\s*:/i', '', $value );
		$value = preg_replace( '/@import\b[^;]*;?/i', '', $value );
		$value = str_ireplace( '</style', '', $value );
		return trim( $value );
	}

	/**
	 * 为区块元素 ID 清理锚点/ID 标识（slug）。
	 *
	 * @param mixed $value 原始锚点。
	 * @return string
	 */
	public static function anchor( $value ): string {
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		return preg_replace( '/[^a-z0-9_\-]/', '', $value );
	}

	/**
	 * 将常见的真值表示转换为布尔值。
	 *
	 * @param mixed $value 原始值。
	 * @return bool
	 */
	public static function bool( $value ): bool {
		return in_array( $value, array( true, 1, '1', 'true', 'yes', 'on' ), true );
	}

	public static function image_url(mixed $src): string {
		$url = self::url($src);
		return preg_match('~^(?:https?://|/(?!/))~i', $url) ? $url : '';
	}
}
