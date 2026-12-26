<?php
namespace Litheme\Modules\Dynamic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class ProductShowcaseModule extends AbstractModule {
	protected const ID = 'product-showcase';
	protected const LABEL = '产品展示';
	protected const ICON = 'package';
	use PostQuery;

	protected function content(): array {
		return self::source_fields()+['label'=>self::field('咨询标签','text','咨询价格'),'price'=>self::field('显示价格','toggle','1',['description'=>'从文章自定义字段 price 读取价格。'])];
	}

	protected function style(): array {
		return ['layout'=>self::choice('展示方式',['cards'=>'产品网格','carousel'=>'热门轮播'],'cards','visual-radio'),'ratio'=>self::field('卡片比例','ratio','1:1')]+self::columns()+self::align();
	}

	public function render(array $s, array $c, Renderer $r): string {
		[$posts,$pages] = self::posts($s,$c['id']);
		$out = '';
		foreach ($posts as $post) {
			$price = $s['price'] ? get_post_meta($post->ID,'price',true) : '';
			$text = is_numeric($price) ? '¥'.$price : $s['label'];
			$out .= '<article class="swiper-slide"><a href="'.esc_url(get_permalink($post)).'"'.litheme_link_target().'><figure style="aspect-ratio:'.str_replace(':','/',$s['ratio']).'">'.litheme_post_thumb($post->ID).'</figure><h3>'.esc_html(get_the_title($post)).'</h3><b>'.esc_html($text).'</b></a></article>';
		}
		if (!$out) return litheme_section_header($s).'<p>暂无产品</p>';
		$list = $s['layout']==='carousel' ? Html::swiper($out,'lt-products',$s) : '<div class="lt-products lt-grid">'.$out.'</div>';
		return litheme_section_header($s).$list.$pages;
	}
}
