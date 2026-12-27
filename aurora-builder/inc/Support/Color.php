<?php
namespace Litheme\Support;

final class Color {
	/** Only adapt near-white, opaque surfaces. Leave branded fills and overlays alone. */
	public static function pale( mixed $value ): bool {
		$color = self::normalize( $value );
		$stops = is_string( $color ) ? [ $color ] : ( $color['mode'] === 'gradient' ? [ $color['from'], $color['to'] ] : [ $color['color'] ] );
		foreach ( $stops as $hex ) {
			if ( ! preg_match( '/^#(?:[def]{3}f?|[def][0-9a-f][def][0-9a-f][def][0-9a-f](?:ff)?)$/iD', $hex ) ) return false;
		}
		return true;
	}

	public static function solid( mixed $value, string $fallback = '' ): string {
		return is_string($value) && preg_match('/^#(?:[\da-f]{3,4}|[\da-f]{6}|[\da-f]{8})$/iD', $value) ? $value : $fallback;
	}

	public static function normalize( mixed $value, string $fallback = '' ): array|string {
		if (!is_array($value)) return self::solid($value, $fallback);
		return [
			'mode' => ($value['mode'] ?? '') === 'gradient' ? 'gradient' : 'solid',
			'color' => self::solid($value['color'] ?? '', $fallback),
			'from' => self::solid($value['from'] ?? '', '#1d4ed8'),
			'to' => self::solid($value['to'] ?? '', '#3b82f6'),
			'angle' => max(0, min(360, (int)($value['angle'] ?? 135))),
		];
	}

	public static function css_background( mixed $value ): string {
		$c = self::normalize($value);
		if (is_string($c)) return $c;
		return $c['mode'] === 'gradient' ? "linear-gradient({$c['angle']}deg,{$c['from']},{$c['to']})" : $c['color'];
	}
}
