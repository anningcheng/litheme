<?php
namespace Litheme\Core;

use Litheme\Support\{Color,Icons,Sanitizer};

final class FieldValidator {
	public static function normalize(array $fields, array $input, string $context, ?bool $allow_unfiltered = null): array {
		$landing = class_exists(\Litheme\Saas\Context::class) && \Litheme\Saas\Context::is_landing_mode();
		$allow = $landing ? false : ($allow_unfiltered ?? (function_exists('current_user_can') && current_user_can('unfiltered_html')));
		$out = [];
		foreach ($fields as $key=>$field) {
			$d = Schema::default_for_field($field);
			$value = $input[$key] ?? $d;
			if (!empty($field['responsive'])) {
				foreach ($d as $device=>$default) {
					$raw = is_array($value) && isset($value['pc']) ? ($value[$device] ?? $default) : $value;
					$out[$key][$device] = self::clean($field,$raw,$default,$context,$allow);
				}
			} else {
				$out[$key] = self::clean($field,$value,$d,$context,$allow);
			}
		}
		return $out;
	}

	private static function number(mixed $value, float $min, float $max, float $step = 1): int|float {
		$n = is_numeric($value) && is_finite((float)$value) ? (float)$value : 0;
		$n = max($min,min($max,round(($n-$min)/$step)*$step+$min));
		return $step >= 1 ? (int)$n : round($n,4);
	}

	private static function clean(array $f, mixed $v, mixed $d, string $context, bool $allow_unfiltered = false): mixed {
		$s = is_scalar($v) ? (string)$v : '';
		$a = is_array($v) ? $v : [];
		switch ($f['type']) {
			case 'toggle': return Sanitizer::bool($v) ? '1' : '0';
			case 'visual-radio': case 'radio': case 'select':
				return isset($f['options'][$s]) ? $s : (string)$d;
			case 'select-multi':
				return array_values(array_unique(array_map('strval',array_filter($a,fn($x)=>is_scalar($x) && isset($f['options'][(string)$x])))));
			case 'number': case 'range':
				return self::number(is_numeric($v) ? $v : $d,$f['min'] ?? 0,$f['max'] ?? 100,$f['step'] ?? 1);
			case 'length': return Sanitizer::length($s,$d);
			case 'color':
				if (isset($f['alpha']) && !$f['alpha']) return Sanitizer::color($v,$d);
				$fallback = is_string($d) ? $d : '';
				return empty($f['gradient']) ? Color::solid($v,$fallback) : Color::normalize($v,$fallback);
			case 'link':
				return ['url'=>Sanitizer::url($a['url'] ?? ''),'newTab'=>Sanitizer::bool($a['newTab'] ?? false),'nofollow'=>Sanitizer::bool($a['nofollow'] ?? false)];
			case 'url': return Sanitizer::url($s);
			case 'upload': return Sanitizer::image_url($s);
			case 'media':
				$landing = class_exists(\Litheme\Saas\Context::class) && \Litheme\Saas\Context::is_landing_mode();
				return ['id'=>!$landing && is_numeric($a['id'] ?? null) ? absint($a['id']) : 0,'url'=>Sanitizer::image_url($a['url'] ?? $s)];
			case 'icon': return isset(Icons::all()[$s]) ? $s : '';
			case 'saved': return ctype_digit($s) ? $s : '';
			case 'anchor': return Sanitizer::anchor($s);
			case 'classes': return implode(' ',array_filter(array_map('sanitize_html_class',preg_split('/\s+/',$s))));
			case 'visibility':
				$out = [];
				foreach (['pc','tablet','mobile'] as $device) $out[$device] = Sanitizer::bool($a[$device] ?? false);
				return $out;
			case 'spacing':
				$out = ['unit'=>($a['unit'] ?? '') === '%' ? '%' : 'px','linked'=>Sanitizer::bool($a['linked'] ?? false)];
				foreach (['top','right','bottom','left'] as $side) {
					$out[$side] = self::number($a[$out['linked'] ? 'top' : $side] ?? 0, $f['name'] === 'margin' ? -500 : 0,1000);
				}
				return $out;
			case 'border':
				$style = $a['style'] ?? 'none';
				return ['style'=>in_array($style,['solid','dashed','dotted'],true) ? $style : 'none',
					'width'=>self::number($a['width'] ?? 1,1,8),'color'=>Color::solid($a['color'] ?? '', '#e3eaf3')];
			case 'shadow':
				$preset = $a['preset'] ?? 'none';
				return ['preset'=>in_array($preset,['soft','lift','glow','custom'],true) ? $preset : 'none',
					'x'=>self::number($a['x'] ?? 0,-80,80),'y'=>self::number($a['y'] ?? 8,-80,80),
					'blur'=>self::number($a['blur'] ?? 24,0,120),'color'=>Color::solid($a['color'] ?? '', '#12284926')];
			case 'columns':
				return $a ? array_map(fn($n)=>self::number($n,1,24),array_slice(array_values($a),0,6)) : $d;
			case 'ratio': return preg_match('/^[1-9]\d{0,3}:[1-9]\d{0,3}$/D',$s) ? $s : 'auto';
			case 'repeat':
				$rows = [];
				if (count($a) > ($f['max'] ?? Tree::MAX_REPEAT)) throw new \InvalidArgumentException($f['label'].'超出数量上限');
				foreach ($a as $row) if (is_array($row)) $rows[] = self::normalize($f['itemFields'],$row,$context,$allow_unfiltered);
				if (count($rows) < ($f['min'] ?? 0)) throw new \InvalidArgumentException($f['label'].'至少保留一项');
				return $rows;
			case 'list-lines':
				$lines = [];
				foreach (array_slice($a,0,100) as $row) {
					if (!is_array($row)) continue;
					$lines[] = ['text'=>sanitize_text_field($row['text'] ?? ''),'checked'=>Sanitizer::bool($row['checked'] ?? true)];
				}
				return $lines;
			case 'datetime': case 'date':
				$format = $f['type']==='date' ? 'Y-m-d' : 'Y-m-d\TH:i';
				if (str_contains($s,chr(0))) return '';
				$date = date_create_immutable_from_format('!'.$format,$s,wp_timezone());
				return $date && $date->format($format)===$s ? $s : '';
			case 'textarea':
				if (($f['sanitize'] ?? '') === 'css') return Sanitizer::css($s);
				if (($f['sanitize'] ?? '') === 'raw_html') return $allow_unfiltered ? trim($s) : wp_kses_post($s);
				return sanitize_textarea_field($s);
			case 'editor': return wp_kses_post($s);
			case 'code': return $allow_unfiltered ? trim($s) : wp_kses_post($s);
			case 'text': return sanitize_text_field($s);
			default: throw new \InvalidArgumentException($context.' 未注册的字段类型 '.$f['type']);
		}
	}
}
