<?php
namespace Litheme\Modules\Dynamic;

use Litheme\Core\{AbstractModule,Renderer,Settings};
use Litheme\Support\Html;

final class PostCollectionModule extends AbstractModule {
	protected const ID = 'post-collection';
	protected const LABEL = '文章 / 资讯列表';
	protected const ICON = 'newspaper';
	use PostQuery;

	protected function content(): array {
		return self::source_fields();
	}

	protected function style(): array {
		$columns = self::columns();
		$columns['columns']['condition'] = ['field'=>'layout','op'=>'neq','value'=>'magazine'];
		return ['layout'=>self::choice('列表外观',[
			'cards'=>'图文卡片','list'=>'左右列表','news'=>'极简新闻','lead'=>'首篇头条','carousel'=>'横向轮播',
			'cover'=>'封面画廊','magazine'=>'杂志精选',
		],'cards','visual-radio')]+$columns+self::align();
	}

	public function render(array $s, array $c, Renderer $r): string {
		[$posts,$pages,$header,$active] = self::posts($s,$c['id']);
		if (!$posts) return $header.'<p class="lt-feed-empty">暂无文章</p>';
		$layout = $s['layout'];
		$editorial = in_array($layout,['cover','magazine'],true);
		$summary = in_array($layout,['cards','list','carousel'],true) && Settings::get('visual_style') === 'showcase';
		$out = '';
		foreach ($posts as $i=>$post) {
			$thumb = ($layout==='news' || ($i && $layout==='lead')) ? '' : litheme_post_thumb($post->ID, $layout==='magazine' && $i ? 'default' : 'large');
			$date = get_the_date('Y-m-d',$post);
			$meta = '<time datetime="'.esc_attr($date).'">'.esc_html($date).'</time>';
			$title = '<h3>'.esc_html(get_the_title($post) ?: '无标题文章').'</h3>';
			if ($editorial || $summary) {
				$thumb = '<figure aria-hidden="true">'.$thumb.'</figure>';
				$category = self::category_name($post->ID,'category',$active);
				$meta = '<div class="lt-story-meta">'.($category !== '' ? '<span>'.esc_html($category).'</span>' : '').$meta.'</div>';
			}
			$body = $editorial ? $title.$meta : $meta.$title;
			if ($summary) {
				$excerpt = wp_trim_words(wp_strip_all_tags(get_the_excerpt($post)),72,'…');
				if ($excerpt !== '') $body .= '<p>'.esc_html($excerpt).'</p>';
			}
			$out .= '<article class="swiper-slide"><a href="'.esc_url(get_permalink($post)).'"'.litheme_link_target().'>'.$thumb.'<div>'.$body.'</div></a></article>';
		}
		// Limit the lead's height on long feeds. Additional stories flow into both columns.
		$span = $layout === 'magazine' ? ' style="--lt-lead-rows:'.max(1,min(4,count($posts)-1)).'"' : '';
		$list = $layout==='carousel' ? Html::swiper($out,'lt-posts',$s) : '<div class="lt-posts lt-grid lt-posts-'.$layout.'"'.$span.'>'.$out.'</div>';
		return $header.$list.$pages;
	}
}
