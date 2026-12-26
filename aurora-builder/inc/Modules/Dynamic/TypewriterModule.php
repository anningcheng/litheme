<?php
namespace Litheme\Modules\Dynamic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class TypewriterModule extends AbstractModule {
	protected const ID = 'typewriter';
	protected const LABEL = '打字机动效';
	protected const ICON = 'type';
	protected const JS = ['lt-typewriter'];

	protected function content(): array {
		return [
			'prefix'=>self::field('固定前缀','text','一起'),
			'items'=>self::field('轮播文案','list-lines',[['text'=>'设计网页','checked'=>true],['text'=>'发布作品','checked'=>true]]),
			'speed'=>self::number('每字耗时',120,30,600,'毫秒'),'pause'=>self::number('句间停顿',2,1,30,'秒'),
			'loop'=>self::field('循环播放','toggle','1')
		];
	}

	protected function style(): array {
		return ['textColor'=>self::field('动效文字颜色','color','#197dff')];
	}

	public function render(array $s, array $c, Renderer $r): string {
		$lines = array_values(array_filter(array_column($s['items'],'text'),'strlen'));
		return '<div class="lt-typewriter">'.esc_html($s['prefix']).'<span style="color:'.$s['textColor'].'" data-words="'.esc_attr(wp_json_encode($lines)).'" data-speed="'.$s['speed'].'" data-pause="'.$s['pause'].'" data-loop="'.$s['loop'].'">'.esc_html($lines[0] ?? '').'</span></div>';
	}
}
