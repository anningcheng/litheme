<?php
namespace Litheme\Modules\Layout;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class ContainerModule extends AbstractModule {
	protected const ID = 'container';
	protected const LABEL = '卡片容器';
	protected const ICON = 'box';
	protected const SLOT = 'modules';

	protected function content(): array {
		return ['image'=>self::field('背景图片','media',self::MEDIA)];
	}

	protected function style(): array {
		return self::surface()+[
			'fit'=>self::choice('图片尺寸',['cover'=>'铺满裁切','contain'=>'完整显示','none'=>'原始尺寸'],'cover')+['section'=>'背景与遮罩'],
			'overlay'=>self::number('遮罩浓度',0,0,100,'%',1,'range')+['section'=>'背景与遮罩'],
			'vertical'=>self::choice('垂直对齐',['start'=>'顶部','center'=>'居中','end'=>'底部'],'center')+['section'=>'尺寸与对齐'],
			'minHeight'=>self::number('最小高度',self::devices(0,0,0),0,1200,'px')+['section'=>'尺寸与对齐']
		];
	}

	public function render(array $s, array $c, Renderer $r): string {
		$image = Media::img($s['image'],'',['class'=>'lt-bg-img']);
		return '<div class="lt-container" style="justify-content:'.$s['vertical'].';--lt-fit:'.$s['fit'].';--lt-overlay:'.($s['overlay']/100).'">'.$image.
			$r->render_slot($s['modules'],$c['depth']+1,$c['id'],'modules','','div',$c['preview']).'</div>';
	}
}
