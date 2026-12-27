<?php
namespace Litheme\Support;

final class Media {
	private static bool $priority = false;

	public static function first_section(bool $first): void {
		self::$priority = $first;
	}

	public static function url(mixed $src): string {
		$landing = class_exists(\Litheme\Saas\Context::class) && \Litheme\Saas\Context::is_landing_mode();
		if (is_array($src)) {
			$src = (!$landing && !empty($src['id'])) ? $src['id'] : ($src['url'] ?? '');
		}
		if (is_numeric($src)) {
			return $landing ? '' : (string) wp_get_attachment_image_url((int)$src, 'full');
		}
		return Sanitizer::image_url($src);
	}

	public static function img(mixed $src, string $alt = '', array $attrs = []): string {
		$landing = class_exists(\Litheme\Saas\Context::class) && \Litheme\Saas\Context::is_landing_mode();
		$id = $landing ? 0 : (is_array($src) ? (int)($src['id'] ?? 0) : (is_numeric($src) ? (int)$src : 0));
		$url = self::url($src);
		if (!$url) return '';
		$size = $attrs['size'] ?? 'full';
		$attrs = array_intersect_key($attrs, array_flip(['class','width','height','sizes','loading','fetchpriority']));
		if (self::$priority || ($attrs['fetchpriority'] ?? '') === 'high') {
			$attrs['fetchpriority'] = 'high';
			$attrs['loading'] = 'eager';
			self::$priority = false;
		}
		$attrs += ['loading'=>'lazy','decoding'=>'async','alt'=>$alt];
		if ($id) {
			if ($alt === '') $attrs['alt'] = get_post_meta($id, '_wp_attachment_image_alt', true);
			return wp_get_attachment_image($id, $size, false, $attrs);
		}
		if ($url === LITHEME_URI.'assets/images/showcase-dashboard.png') {
			$attrs += ['width'=>1440,'height'=>900];
		}
		$html = '<img src="' . esc_url($url) . '"';
		foreach ($attrs as $key=>$value) $html .= ' '.$key.'="'.esc_attr($value).'"';
		return $html.'>';
	}
}
