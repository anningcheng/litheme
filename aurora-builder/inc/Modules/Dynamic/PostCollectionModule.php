<?php
namespace Litheme\Modules\Dynamic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class PostCollectionModule extends AbstractModule {
	protected const ID = 'post-collection';
	protected const LABEL = '文章 / 资讯列表';
	protected const ICON = 'newspaper';
	use PostQuery;

	protected function content(): array {
		return self::source_fields();
	}

	protected function style(): array {
		return ['layout'=>self::choice('列表外观',['cards'=>'图文卡片','list'=>'左右列表','news'=>'极简新闻','lead'=>'首篇头条','carousel'=>'横向轮播'],'cards','visual-radio')]+self::columns()+self::align();
	}

	public function render(array $s, array $c, Renderer $r): string {
		[$posts,$pages] = self::posts($s,$c['id']);
		$out = '';
		foreach ($posts as $i=>$post) {
			$thumb = ($s['layout']==='news' || ($i && $s['layout']==='lead')) ? '' : litheme_post_thumb($post->ID);
			$out .= '<article class="swiper-slide"><a href="'.esc_url(get_permalink($post)).'"'.litheme_link_target().'>'.$thumb.'<div><time>'.esc_html(get_the_date('Y-m-d',$post)).'</time><h3>'.esc_html(get_the_title($post)).'</h3></div></a></article>';
		}
		if (!$out) return litheme_section_header($s).'<p>暂无文章</p>';
		$list = $s['layout']==='carousel' ? Html::swiper($out,'lt-posts',$s) : '<div class="lt-posts lt-grid lt-posts-'.$s['layout'].'">'.$out.'</div>';
		return litheme_section_header($s).$list.$pages;
	}
}
