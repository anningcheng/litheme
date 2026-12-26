<?php
namespace Litheme\Modules\Basic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class ChecklistModule extends AbstractModule {
	protected const ID = 'checklist';
	protected const LABEL = '清单列表';
	protected const ICON = 'list-checks';

	protected function content(): array {
		return ['items'=>self::field('清单内容','list-lines',[['text'=>'添加清单项','checked'=>true]]),'icon'=>self::field('标记图标','icon','check')];
	}

	protected function style(): array {
		return ['iconColor'=>self::field('图标颜色','color','#197dff'),'double'=>self::field('双列展示','toggle','0')];
	}

	public function render(array $s, array $c, Renderer $r): string {
		$out = '';
		foreach ($s['items'] as $row) $out .= '<li>'.Icons::render($s['icon']).esc_html($row['text']).'</li>';
		return '<ul class="lt-checklist" style="--lt-mark:'.$s['iconColor'].';--lt-count:'.($s['double']?2:1).'">'.$out.'</ul>';
	}
}
