<?php
namespace Litheme\Modules\Dynamic;

use Litheme\Core\{AbstractModule,Products,Renderer,Settings};
use Litheme\Support\Html;

final class ProductShowcaseModule extends AbstractModule {
	protected const ID = 'product-showcase';
	protected const LABEL = '产品展示';
	protected const ICON = 'package';
	use PostQuery;

	protected function content(): array {
		$categories = [];
		foreach (get_categories(['taxonomy'=>Products::TAXONOMY,'hide_empty'=>false]) as $term) {
			$categories[$term->term_id] = $term->name;
		}
		$fields = self::source_fields();
		$product = ['section'=>'数据来源','condition'=>['field'=>'source','op'=>'eq','value'=>'product']];
		$fields['categories']['condition'] = $fields['order']['condition'] = ['field'=>'source','op'=>'neq','value'=>'product'];
		$fields['number']['unit'] = '项';
		// Saved showcases predating independent products display ordinary posts.
		return self::heading()+[
			'source'=>self::choice('内容来源',['product'=>'独立产品','post'=>'普通文章'],'post')+['section'=>'数据来源'],
			'productCategories'=>self::field('产品分类','select-multi',[],['options'=>$categories]+$product),
			'productOrder'=>self::choice('排序',['menu_order'=>'手动排序','date'=>'最新发布','rand'=>'随机'],'menu_order')+$product,
		]+$fields+[
			'label'=>self::field('咨询标签','text','咨询价格'),
			'price'=>self::field('显示价格','toggle','1',['description'=>'读取产品价格或普通文章的 price 字段。缺少价格时显示咨询标签。']),
		];
	}

	protected function style(): array {
		return ['layout'=>self::choice('展示方式',['cards'=>'产品网格','carousel'=>'热门轮播'],'cards','visual-radio'),'ratio'=>self::field('卡片比例','ratio','1:1')]+self::columns()+self::align();
	}

	public function render(array $s, array $c, Renderer $r): string {
		$products = ($s['source'] ?? 'post') === 'product';
		[$posts,$pages,$header,$active] = self::posts($s,$c['id']);
		$showcase = Settings::get('visual_style') === 'showcase';
		$out = '';
		foreach ($posts as $post) {
			$data = $products && $showcase ? Products::data($post->ID) : [];
			$price = $s['price'] ? ($data['price'] ?? get_post_meta($post->ID,$products ? Products::PRICE : 'price',true)) : '';
			$text = is_numeric($price) ? '¥'.$price : $s['label'];
			$thumb = $products ? litheme_image(Products::thumbnail_id($post->ID),'',['size'=>'large']) : '';
			$info = '<h3>'.esc_html(get_the_title($post) ?: '未命名产品').'</h3><b>'.esc_html($text).'</b>';
			if ($showcase) {
				$category = self::category_name($post->ID,$products ? Products::TAXONOMY : 'category',$active);
				$sku = $data['sku'] ?? '';
				$meta = ($category !== '' ? '<span>'.esc_html($category).'</span>' : '').($sku !== '' ? '<span>'.esc_html($sku).'</span>' : '');
				if ($meta) $info = '<div class="lt-product-meta">'.$meta.'</div>'.$info;
			}
			$out .= '<article class="swiper-slide"><a href="'.esc_url(get_permalink($post)).'"'.litheme_link_target().'><figure style="aspect-ratio:'.str_replace(':','/',$s['ratio']).'">'.($thumb ?: litheme_post_thumb($post->ID)).'</figure>'.$info.'</a></article>';
		}
		if (!$out) return $header.'<p class="lt-feed-empty">暂无产品</p>';
		$list = $s['layout']==='carousel' ? Html::swiper($out,'lt-products',$s) : '<div class="lt-products lt-grid">'.$out.'</div>';
		return $header.$list.$pages;
	}
}
