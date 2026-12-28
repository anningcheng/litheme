<?php
namespace Litheme\Support;

final class Icons {
	private static array $used = [];
	private static bool $force_sprite = false;

	public static function all(): array {
		static $paths;
		return $paths ??= json_decode(file_get_contents(__DIR__.'/icons.json'), true, 512, JSON_THROW_ON_ERROR);
	}

	/** 重置已收集的符号使用记录（供 StaticCompiler 在各变体间使用）。 */
	public static function reset(): void {
		self::$used = [];
	}

	/** 即使在 REST_REQUEST 发布流程中，也强制使用 <use> sprite 引用。 */
	public static function force_sprite(bool $force): void {
		self::$force_sprite = $force;
	}

	public static function render(string $name, string $class = ''): string {
		$paths = self::all()[$name] ?? '';
		if (!$paths) return '';
		self::$used[$name] = $paths;
		$inline = !self::$force_sprite && ((defined('REST_REQUEST') && REST_REQUEST) || \Litheme\Core\Preview::is_active());
		$body = $inline ? $paths : '<use href="#lt-svg-'.$name.'"/>';
		return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lt-icon '.esc_attr($class).'">'.$body.'</svg>';
	}

	/** 返回自上次重置以来所有已渲染图标的 SVG symbol sprite。 */
	public static function sprite_html(): string {
		if (!self::$used) return '';
		$out = '<svg aria-hidden="true" width="0" height="0" style="position:absolute">';
		foreach (self::$used as $name=>$paths) $out .= '<symbol viewBox="0 0 24 24" id="lt-svg-'.$name.'">'.$paths.'</symbol>';
		return $out . '</svg>';
	}

	public static function sprite(): void {
		if (!self::$used || \Litheme\Core\Preview::is_active()) return;
		echo self::sprite_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 来自内置 icons.json 的静态 SVG 路径。
	}
}
