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
	$out = '<header class="lt-section-header lt-title-'.esc_attr(Settings::get('sec_title_style')).'">';
	if (!empty($args['eyebrow'])) $out .= '<small>'.esc_html($args['eyebrow']).'</small>';
	if (!empty($args['title'])) $out .= '<h2>'.esc_html($args['title']).'</h2>';
	if (!empty($args['subtitle'])) $out .= '<p>'.esc_html($args['subtitle']).'</p>';
	return apply_filters('litheme_module_title',$out.litheme_more_link($args['more'] ?? []).'</header>', $args);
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
	if ($footer && $light && Settings::get('footer_color') === '0') [$logo,$light] = [$light,''];
	if ($logo) {
		$html = litheme_image($logo,$name,['class'=>'lt-site-logo','loading'=>$footer ? 'lazy' : 'eager']);
		if ($light && !$footer) $html .= litheme_image($light,$name,['class'=>'lt-light-logo','loading'=>'eager']);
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
function litheme_comments_pagination(array $args): void { the_comments_pagination($args+['class'=>'lt-pagination']); }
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
	echo '<section class="lt-related"><h2>相关文章</h2>';
	foreach ($query->posts as $post) echo '<a href="'.esc_url(get_permalink($post)).'"'.litheme_link_target().'>'.esc_html(get_the_title($post)).'</a>';
	echo '</section>';
}
