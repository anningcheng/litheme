<?php
namespace Litheme\Commerce;

defined( 'ABSPATH' ) || exit;

/** Integer-cent money helpers. Never store money as a float. */
final class Money {
	/** Parse a non-negative yuan amount with at most two decimals into cents. */
	public static function parse( mixed $value ): ?int {
		if ( is_int( $value ) || is_float( $value ) ) {
			$value = (string) $value;
		}
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = trim( str_replace( [ ',', '，', '¥', '￥', ' ' ], '', $value ) );
		if ( ! preg_match( '/^\d{1,9}(?:\.\d{1,2})?$/D', $value ) ) {
			return null;
		}
		[ $yuan, $fraction ] = array_pad( explode( '.', $value, 2 ), 2, '' );
		$cents = (int) $yuan * 100 + (int) str_pad( $fraction, 2, '0' );
		return $cents >= 0 && $cents <= 99999999900 ? $cents : null;
	}

	/** Parse a signed yuan amount (used by admin adjustments and imports). */
	public static function parse_signed( mixed $value ): ?int {
		if ( is_int( $value ) || is_float( $value ) ) {
			$value = (string) $value;
		}
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = trim( str_replace( [ ',', '，', '¥', '￥', ' ' ], '', $value ) );
		if ( ! preg_match( '/^[+-]?\d{1,9}(?:\.\d{1,2})?$/D', $value ) ) {
			return null;
		}
		$negative = str_starts_with( $value, '-' );
		$abs      = self::parse( ltrim( $value, '+-' ) );
		return null === $abs ? null : ( $negative ? -$abs : $abs );
	}

	/** Format cents as a plain decimal string, e.g. 12.00. */
	public static function plain( int $cents ): string {
		$sign = $cents < 0 ? '-' : '';
		$abs  = abs( $cents );
		return $sign . intdiv( $abs, 100 ) . '.' . str_pad( (string) ( $abs % 100 ), 2, '0', STR_PAD_LEFT );
	}

	/** Format cents for display. */
	public static function format( int $cents, string $symbol = '¥' ): string {
		$sign = $cents < 0 ? '-' : '';
		$abs  = abs( $cents );
		return $sign . $symbol . number_format( intdiv( $abs, 100 ) ) . '.' . str_pad( (string) ( $abs % 100 ), 2, '0', STR_PAD_LEFT );
	}

	/** Mask an amount for logs. */
	public static function debug( int $cents ): string {
		return self::plain( $cents );
	}
}
