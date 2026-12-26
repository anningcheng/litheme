<?php
namespace Litheme\Support;

final class Icons {
	private static array $used = [];

	public static function all(): array {
		static $paths;
		return $paths ??= json_decode(file_get_contents(__DIR__.'/icons.json'), true, 512, JSON_THROW_ON_ERROR);
	}

	public static function render(string $name, string $class = ''): string {
		$paths = self::all()[$name] ?? '';
		if (!$paths) return '';
		self::$used[$name] = $paths;
		$body = (defined('REST_REQUEST') && REST_REQUEST) || \Litheme\Core\Preview::is_active()
			? $paths : '<use href="#lt-svg-'.$name.'"/>';
		return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lt-icon '.esc_attr($class).'">'.$body.'</svg>';
	}

	public static function sprite(): void {
		if (!self::$used || \Litheme\Core\Preview::is_active()) return;
		echo '<svg aria-hidden="true" width="0" height="0" style="position:absolute">';
		foreach (self::$used as $name=>$paths) echo '<symbol viewBox="0 0 24 24" id="lt-svg-'.$name.'">'.$paths.'</symbol>';
		echo '</svg>';
	}
}
