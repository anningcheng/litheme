<?php
namespace Litheme\Modules\Layout;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class SectionModule extends AbstractModule {
	protected const ID = 'section';
	protected const LABEL = '全宽区块';
	protected const ICON = 'panels-top-left';
	protected const SLOT = 'modules';

	protected function content(): array {
		return [
			'image'=>self::field('背景图片','media',self::MEDIA),
			'video'=>self::field('背景视频地址','upload'),
			'overlayHeader'=>self::field('首屏透明页头','toggle','0')
		];
	}

	protected function style(): array {
		return self::surface()+[
			'scene'=>self::choice('背景风格',['auto'=>'跟随主题','plain'=>'原有配色','mountain'=>'云海山景','blueprint'=>'蓝图网格'],'auto','select')+[
				'section'=>'背景与遮罩','description'=>'自选图片和视频优先。展陈版首个浅底区块含主标题时自动使用山景，选「原有配色」可关闭。'
			],
			'fit'=>self::choice('图片尺寸',['cover'=>'铺满裁切','contain'=>'完整显示','none'=>'原始尺寸'],'cover')+['section'=>'背景与遮罩'],
			'overlay'=>self::number('遮罩浓度',0,0,100,'%',1,'range')+['section'=>'背景与遮罩'],
			'width'=>self::choice('内容宽度',['wrap'=>'主题宽度','wide'=>'全宽','custom'=>'指定宽度'],'wrap')+['section'=>'尺寸与对齐'],
			'maxWidth'=>self::number('最大宽度',1200,320,2400,'px')+['section'=>'尺寸与对齐','condition'=>['field'=>'width','op'=>'eq','value'=>'custom']],
			'minHeight'=>self::number('最小高度',self::devices(0,0,0),0,1200,'px')+['section'=>'尺寸与对齐']
		];
	}

	public function render(array $s, array $c, Renderer $r): string {
		$bg = Media::img($s['image'],'',['class'=>'lt-bg-img']);
		if ($s['video']) $bg .= '<video class="lt-bg-img" autoplay muted loop playsinline src="'.esc_url($s['video']).'"></video>';
		$width = match($s['width']) { 'wrap'=>'min(var(--lt-container),100% - 2 * var(--lt-edge))','wide'=>'100%',default=>$s['maxWidth'].'px' };
		$scene = $bg === '' ? ( $s['scene'] ?? 'auto' ) : 'plain';
		return '<div class="lt-section lt-scene-'.esc_attr($scene).' lt-fit-'.$s['fit'].'" style="--lt-width:'.$width.'">'.$bg.'<span class="lt-mask" style="opacity:'.($s['overlay']/100).'"></span>'.
			$r->render_slot($s['modules'],$c['depth']+1,$c['id'],'modules','','div',$c['preview']).'</div>';
	}
}
