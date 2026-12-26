<?php
/**
 * Scalar sanitizers shared by module fields and theme settings.
 *
 * Every value that can reach HTML, CSS or a URL goes through one of these
 * methods. Controllers never trust JSON from the editor directly.
 *
 * @package Litheme
 */

namespace Litheme\Support;

defined( 'ABSPATH' ) || exit;

final class Sanitizer {

	/**
	 * Normalise a hex colour. Three-digit hex is expanded to six digits.
	 *
	 * @param mixed  $value   Raw value.
	 * @param string $default Fallback colour.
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
	 * Validate a CSS length token. Unitless values other than zero are rejected.
	 *
	 * @param mixed  $value   Raw value.
	 * @param string $default Fallback length.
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
	 * Allow http(s)/mailto/tel URLs, root-relative paths and in-page anchors.
	 *
	 * @param mixed $value Raw URL.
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

		// Root-relative path; reject protocol-relative "//host".
		if ( '/' === $value[0] ) {
			return preg_match( '~^/(?!/)[A-Za-z0-9_\-./?=&%#]*$~', $value ) ? $value : '';
		}

		if (!preg_match('~^(?:https?://|mailto:|tel:)~i',$value)) return '';
		$clean = esc_url_raw( $value, array( 'http', 'https', 'mailto', 'tel' ) );
		return is_string( $clean ) ? $clean : '';
	}

	/**
	 * Strip active content from admin-provided CSS. Used only for theme custom CSS.
	 *
	 * @param mixed $value Raw CSS.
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
	 * Sanitize an anchor/ID slug for section element IDs.
	 *
	 * @param mixed $value Raw anchor.
	 * @return string
	 */
	public static function anchor( $value ): string {
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		return preg_replace( '/[^a-z0-9_\-]/', '', $value );
	}

	/**
	 * Convert common truthy representations to a boolean.
	 *
	 * @param mixed $value Raw value.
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
