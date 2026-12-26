<?php
namespace Litheme\Modules\Basic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class GalleryModule extends AbstractModule {
	protected const ID = 'gallery';
	protected const LABEL = '图集相册';
	protected const ICON = 'images';
	public function assets(array $s): array {
		$a = parent::assets($s);
		if ($s['lightbox']) $a['js'][] = 'lt-lightbox';
		return $a;
	}

	protected function content(): array {
		return ['items'=>self::repeat('图片列表',['image'=>self::field('图片','media',self::MEDIA),'title'=>self::field('说明')],[[]]),'lightbox'=>self::field('点击放大','toggle','1')];
	}

	protected function style(): array {
		return ['layout'=>self::choice('展示方式',['cards'=>'等比网格','masonry'=>'瀑布流','mosaic'=>'拼图'],'cards','visual-radio')]+self::columns();
	}

	public function render(array $s, array $c, Renderer $r): string {
		$html = '';
		foreach ($s['items'] as $item) {
			$img = Media::img($item['image'],$item['title'],['size'=>'large']);
			if (!$img) continue;
			if ($s['lightbox']) $img = '<a data-lt-lightbox href="'.esc_url(Media::url($item['image'])).'">'.$img.'</a>';
			$html .= '<figure>'.$img.'</figure>';
		}
		return '<div class="lt-gallery lt-grid lt-gallery-'.$s['layout'].'">'.$html.'</div>';
	}
}
