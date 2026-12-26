<?php
namespace Litheme\Modules\Basic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class DividerModule extends AbstractModule {
	protected const ID = 'divider';
	protected const LABEL = '分隔线';
	protected const ICON = 'minus';

	protected function content(): array {
		return ['title'=>self::field('居中文字'),'icon'=>self::field('图标','icon')];
	}

	protected function style(): array {
		return ['line'=>self::choice('线条',['solid'=>'实线','dashed'=>'虚线','dotted'=>'点线','fade'=>'渐隐'],'solid'),'color'=>self::field('颜色','color','#c7d4e7')];
	}

	public function render(array $s, array $c, Renderer $r): string {
		return '<div class="lt-divider lt-line-'.$s['line'].'" style="color:'.$s['color'].'">'.Icons::render($s['icon']).esc_html($s['title']).'</div>';
	}
}
