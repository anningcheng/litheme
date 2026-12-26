<?php
namespace Litheme\Modules\Layout;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class TabsModule extends AbstractModule {
	protected const ID = 'tabs';
	protected const LABEL = '选项卡';
	protected const ICON = 'panels-top-left';
	protected const JS = ['lt-tabs'];
	protected const SLOT = 'tabs';

	protected function content(): array {
		return ['items'=>self::repeat('标签页',['title'=>self::field('标签名称','text','新标签'),'icon'=>self::field('图标','icon')],[['title'=>'产品介绍'],['title'=>'使用指南']],1)];
	}

	protected function style(): array {
		return self::align()+['layout'=>self::choice('标签外观',['line'=>'下划线','pill'=>'胶囊','boxed'=>'描边卡片','vertical'=>'垂直侧栏'],'line','visual-radio')];
	}

	public function render(array $s, array $c, Renderer $r): string {
		$buttons = $panels = '';
		foreach ($s['items'] as $i=>$row) {
			$id = 'lt-panel-'.$c['id'].'-'.$i;
			$buttons .= '<button type="button" role="tab" id="'.$id.'-tab" aria-controls="'.$id.'" aria-selected="'.($i?'false':'true').'">'.Icons::render($row['icon']).esc_html($row['title']).'</button>';
			$panel = $r->render_slot($s['tabs'][$i],$c['depth']+1,$c['id'],'tabs:'.$i,'','div',$c['preview']);
			$panels .= '<div role="tabpanel" id="'.$id.'" aria-labelledby="'.$id.'-tab"'.($i?' hidden':'').'>'.$panel.'</div>';
		}
		return '<div class="lt-tabs lt-tabs-'.$s['layout'].'"><div role="tablist">'.$buttons.'</div>'.$panels.'</div>';
	}
}
