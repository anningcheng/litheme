<?php
namespace Litheme\Modules\Basic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class ImageModule extends AbstractModule {
	protected const ID = 'image';
	protected const LABEL = '图片';
	protected const ICON = 'image';
	public function assets(array $s): array {
		$a = parent::assets($s);
		if ($s['lightbox']) $a['js'][] = 'lt-lightbox';
		return $a;
	}

	protected function content(): array {
		return [
			'image'=>self::field('选择图片','media',self::MEDIA),
			'alt'=>self::field('替代文字'),
			'lightbox'=>self::field('点击放大','toggle','0'),
			'link'=>self::field('图片链接','link',self::LINK,['condition'=>['field'=>'lightbox','op'=>'eq','value'=>'0']])
		];
	}

	protected function style(): array {
		return ['ratio'=>self::field('宽高比','ratio','auto'),'zoom'=>self::field('悬停缩放','toggle','0')]+self::surface();
	}

	public function render(array $s, array $c, Renderer $r): string {
		$image = Media::img($s['image'],$s['alt']);
		if (!$image) return '';
		$attrs = $s['lightbox'] ? 'data-lt-lightbox href="'.esc_url(Media::url($s['image'])).'"' : Html::link_attrs($s['link']);
		$tag = $attrs ? 'a' : 'div';
		return '<'.$tag.' class="lt-image'.($s['zoom']?' lt-zoom':'').'" style="aspect-ratio:'.str_replace(':','/',$s['ratio']).'" '.$attrs.'>'.$image.'</'.$tag.'>';
	}
}
