<?php
namespace Litheme\Commerce;

defined( 'ABSPATH' ) || exit;

/** 以整数分为单位的金额辅助函数。切勿以浮点数存储金额。 */
final class Money {
	/** 将最多两位小数的非负元金额解析为分。 */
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

	/** 解析带符号的元金额（用于后台调整和导入）。 */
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

	/** 将分格式化为普通十进制字符串，例如 12.00。 */
	public static function plain( int $cents ): string {
		$sign = $cents < 0 ? '-' : '';
		$abs  = abs( $cents );
		return $sign . intdiv( $abs, 100 ) . '.' . str_pad( (string) ( $abs % 100 ), 2, '0', STR_PAD_LEFT );
	}

	/** 将分格式化为用于展示的金额。 */
	public static function format( int $cents, string $symbol = '¥' ): string {
		$sign = $cents < 0 ? '-' : '';
		$abs  = abs( $cents );
		return $sign . $symbol . number_format( intdiv( $abs, 100 ) ) . '.' . str_pad( (string) ( $abs % 100 ), 2, '0', STR_PAD_LEFT );
	}

	/** 为日志输出遮蔽金额。 */
	public static function debug( int $cents ): string {
		return self::plain( $cents );
	}
}
