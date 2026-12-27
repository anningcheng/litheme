<?php
use Litheme\Core\Settings;
use Litheme\Support\{Media,Html,Icons};

function litheme_link_target(): string {
	return Settings::get('post_target') === '1' ? ' target="_blank" rel="noopener"' : '';
}
function litheme_image($src, string $alt = '', array $attrs = []): string {
	return Media::img($src,$alt,$attrs);
}
function litheme_post_thumb(int $id, string $size = 'large'): string {
	return litheme_image(get_post_thumbnail_id($id), get_the_title($id), ['size'=>$size])
		?: '<span class="lt-no-image">'.Icons::render('image').'</span>';
}
function litheme_more_link(array $link, string $label = '查看更多'): string {
	return empty($link['url']) ? '' : '<a class="lt-more-link" '.Html::link_attrs($link).'>'.esc_html($label).Icons::render('arrow-right').'</a>';
}
function litheme_section_header(array $args): string {
	if (empty($args['title']) && empty($args['subtitle']) && empty($args['more']['url'])) return '';
	$style = Settings::get('sec_title_style');
	$out = '<header class="lt-section-header lt-title-'.esc_attr($style).'">';
	if (!empty($args['eyebrow'])) $out .= '<small>'.esc_html($args['eyebrow']).'</small>';
	if (!empty($args['title'])) {
		$title = esc_html($args['title']);
		if ($style === '7' && preg_match('/^(.+?)(\p{Han}{2}|[a-zA-Z]+)$/u', $args['title'], $parts)) {
			$title = esc_html($parts[1]).'<span>'.esc_html($parts[2]).'</span>';
		}
		$out .= '<h2>'.$title.'</h2>';
	}
	if (!empty($args['subtitle'])) $out .= '<p>'.esc_html($args['subtitle']).'</p>';
	return apply_filters('litheme_module_title',$out.litheme_more_link($args['more'] ?? []).'</header>', $args);
}
function litheme_current_view(): string {
	$view = $_GET['lt_view'] ?? '';
	if ($view === 'list') return 'list';
	return $view === 'grid' && !is_post_type_archive('lt_product') && !is_tax('lt_product_cat') ? 'grid' : '';
}
/** Preserve the current search, category and page when changing only the layout. */
function litheme_view_switch(array $options, string $active): void {
	echo '<nav class="lt-view-switch" aria-label="切换列表布局">';
	foreach ($options as $key => [$icon, $label]) {
		$url = add_query_arg('lt_view', $key === '' ? false : $key);
		echo '<a href="'.esc_url($url).'" aria-label="'.esc_attr($label).'" title="'.esc_attr($label).'"'.
			($key === $active ? ' aria-current="true"' : '').'>'.Icons::render($icon).'</a>';
	}
	echo '</nav>';
}
/** Print the site header or footer; the builder gets a wrapper it can refresh. */
function litheme_chrome(string $part): void {
	$preview = \Litheme\Core\Preview::is_active();
	if ($preview) echo '<div data-lt-chrome="'.$part.'" style="display:contents">';
	get_template_part('templates/site-'.$part);
	if ($preview) echo '</div>';
}
/** Linked logo, or the site name with a letter mark when no logo is set. */
function litheme_brand(bool $footer = false): string {
	$name = get_bloginfo('name');
	$logo = Settings::get('logo');
	$light = Settings::get('logo_light');
	if ($light && $light === $logo) $light = '';
	$inverse = $footer && $light && Settings::get('footer_color') === '0';
	if ($inverse) [$logo,$light] = [$light,''];
	if ($logo) {
		$html = litheme_image($logo,$name,['class'=>$inverse ? 'lt-site-logo lt-inverse' : 'lt-site-logo','loading'=>$footer ? 'lazy' : 'eager']);
		if ($light) $html .= litheme_image($light,$name,['class'=>'lt-light-logo','loading'=>$footer ? 'lazy' : 'eager']);
	} elseif (has_custom_logo()) {
		return get_custom_logo();
	} else {
		$html = '<svg width="34" height="34" viewBox="0 0 36 36" fill="none" aria-hidden="true"><rect width="36" height="36" rx="9" fill="currentColor"/><path d="M11 8h5v15h10v5H11z" fill="#fff"/></svg><span>'.esc_html($name).'</span>';
	}
	return '<a class="lt-module-brand" href="'.esc_url(home_url('/')).'" rel="home">'.$html.'</a>';
}
function litheme_banner(): void {
	if (Settings::get('enable_banner') === '1') get_template_part('templates/banner');
}
function litheme_banner_title(): bool {
	return Settings::get('enable_banner') === '1' && Settings::get('banner_style') !== '0';
}
function litheme_breadcrumb(): void { echo Html::breadcrumb(); }
function litheme_sidebar(string $id = 'primary'): void {
	if (is_active_sidebar($id)) dynamic_sidebar($id);
}
function litheme_layout_classes(): string {
	$side = is_active_sidebar('primary') ? (Settings::get('sidebar_left') === '1' ? 'left' : 'right') : 'none';
	return 'lt-layout lt-layout--sidebar-'.$side.(Settings::get('sidebar_fixed') === '1' ? ' lt-sticky-side' : '');
}
function litheme_pagination(): void {
	if (is_singular()) wp_link_pages(['before'=>'<nav class="lt-pagination">','after'=>'</nav>']);
	else the_posts_pagination(['class'=>'lt-pagination','prev_text'=>'上一页','next_text'=>'下一页']);
}
function litheme_comments_pagination(): void { the_comments_pagination(['class'=>'lt-pagination','prev_text'=>'上一页','next_text'=>'下一页']); }
function litheme_related_posts(int $id, int $count): void {
	$tax = Settings::get('related_by') === '1' ? 'post_tag' : 'category';
	$terms = wp_get_post_terms($id,$tax,['fields'=>'ids']);
	if (!$terms && $tax==='post_tag') {
		$tax = 'category';
		$terms = wp_get_post_terms($id,$tax,['fields'=>'ids']);
	}
	if (!$terms || is_wp_error($terms)) return;
	$query = new WP_Query(['post__not_in'=>[$id],'posts_per_page'=>min(24,max(1,$count)), 'no_found_rows'=>true,
		'ignore_sticky_posts'=>true,'orderby'=>Settings::get('related_order') === '0' ? 'modified' : 'date',
		'tax_query'=>[['taxonomy'=>$tax,'terms'=>$terms]]]);
	if (!$query->posts) return;
	// Cards only when there is a picture to show; otherwise a plain dated list.
	$cards = (bool) array_filter($query->posts,'has_post_thumbnail');
	echo '<section class="lt-related'.($cards ? '' : ' lt-related--text').'"><h2>相关文章</h2><ul>';
	foreach ($query->posts as $post) {
		echo '<li><a href="'.esc_url(get_permalink($post)).'"'.litheme_link_target().'>'.
			($cards ? '<figure>'.litheme_post_thumb($post->ID,'default').'</figure>' : '').
			'<span>'.esc_html(get_the_title($post)).'</span><time datetime="'.esc_attr(get_the_date('c',$post)).'">'.esc_html(get_the_date('Y-m-d',$post)).'</time></a></li>';
	}
	echo '</ul></section>';
}
