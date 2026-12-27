<?php
namespace Litheme\Support;
use Litheme\Core\{Docs,Products};

final class Html {
	public static function link_attrs(array|string $link): string {
		$url = Sanitizer::url(is_array($link) ? ($link['url'] ?? '') : $link);
		if (!$url) return '';
		$target = !empty($link['newTab']);
		$rel = trim(($target ? 'noopener ' : '').(!empty($link['nofollow']) ? 'nofollow' : ''));
		return 'href="'.esc_url($url).'"'.($target ? ' target="_blank"' : '').($rel ? ' rel="'.$rel.'"' : '');
	}

	public static function json_ld(string $type, array $data): string {
		return '<script type="application/ld+json">'.wp_json_encode(['@context'=>'https://schema.org','@type'=>$type]+$data, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).'</script>';
	}

	public static function breadcrumb(string $home = '首页'): string {
		$trail = [[$home,home_url('/')]];
		if (is_singular(Docs::TYPE)) {
			$trail[] = ['文档中心',get_post_type_archive_link(Docs::TYPE)];
			$docs = Docs::directory();
			foreach (array_reverse(get_post_ancestors(get_queried_object_id())) as $id) {
				if (isset($docs[$id])) $trail[] = [get_the_title($id),get_permalink($id)];
			}
		} elseif (is_singular(Products::TYPE) || is_tax(Products::TAXONOMY)) {
			$trail[] = ['产品中心',get_post_type_archive_link(Products::TYPE)];
		} elseif (is_category() || is_single()) {
			$cat = is_category() ? get_queried_object() : (get_the_category()[0] ?? null);
			if ($cat) {
				$parents = array_reverse(get_ancestors($cat->term_id,'category'));
				if (is_single()) $parents[] = $cat->term_id;
				foreach ($parents as $id) $trail[] = [get_cat_name($id),get_category_link($id)];
			}
		} elseif (is_page()) {
			foreach (array_reverse(get_post_ancestors(get_queried_object_id())) as $id) $trail[] = [get_the_title($id),get_permalink($id)];
		}
		$title = match(true) {
			is_404() => '页面不存在', is_search() => '搜索 “'.get_search_query(false).'”',
			is_category() || is_tag() || is_tax() => single_term_title('',false),
			is_post_type_archive(Docs::TYPE) => '文档中心', is_post_type_archive(Products::TYPE) => '产品中心',
			is_archive() => wp_strip_all_tags(get_the_archive_title()), is_singular() => get_the_title(get_queried_object_id()),
			default => '文章动态'
		};
		$trail[] = [$title,''];
		$html = '<nav aria-label="面包屑" class="lt-breadcrumb">';
		$items = [];
		foreach ($trail as $i=>[$name,$url]) {
			$html .= $url ? '<a href="'.esc_url($url).'">'.esc_html($name).'</a>' : '<span aria-current="page">'.esc_html($name).'</span>';
			$items[] = ['@type'=>'ListItem','position'=>$i+1,'name'=>$name]+($url ? ['item'=>$url] : []);
		}
		return $html.'</nav>'.self::json_ld('BreadcrumbList',['itemListElement'=>$items]);
	}

	public static function swiper(string $slides,string $class,array $s): string {
		$delay = (float)($s['interval'] ?? \Litheme\Core\Settings::get('slide_speed')/1000);
		$multi = isset($s['columns']) ? '1':'0';
		$effect = $s['effect'] ?? 'slide';
		$play = $delay > 0 ? '<button type="button" class="lt-swiper-play" aria-label="暂停自动播放">'.Icons::render('pause').Icons::render('play').'</button>' : '';
		return '<div class="lt-swiper swiper '.$class.'" data-effect="'.$effect.'" data-delay="'.$delay.'" data-multi="'.$multi.'">'.
			'<div class="swiper-wrapper">'.$slides.'</div>'.
			'<button type="button" class="lt-prev" aria-label="上一张">'.Icons::render('chevron-left').'</button>'.
			'<button type="button" class="lt-next" aria-label="下一张">'.Icons::render('chevron-right').'</button>'.
			'<div class="lt-swiper-controls" hidden><div class="lt-swiper-pages"></div>'.$play.'</div></div>';
	}
}
