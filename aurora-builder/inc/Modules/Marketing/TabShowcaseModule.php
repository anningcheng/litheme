<?php
namespace Litheme\Modules\Marketing;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class TabShowcaseModule extends AbstractModule {
	protected const ID = 'tab-showcase';
	protected const LABEL = '切换图文';
	protected const ICON = 'panel-left';
	protected const JS = ['lt-tabs'];

	protected function content(): array {
		return ['items'=>self::repeat('内容',[
			'title'=>self::field('标题'),'text'=>self::field('介绍','textarea'),'image'=>self::field('图片','media',self::MEDIA)
		],[['title'=>'设计工作台','text'=>'直接在画布中编辑内容。'],['title'=>'站点设置','text'=>'一次修改全站品牌色。']],1),
		'trigger'=>self::choice('切换方式',['click'=>'点击','hover'=>'悬停'],'click')];
	}

	protected function style(): array {
		return self::surface();
	}

	public function render(array $s, array $c, Renderer $r): string {
		$nav = $panels = '';
		foreach ($s['items'] as $i=>$row) {
			$id = 'lt-show-'.$c['id'].'-'.$i;
			$nav .= '<button role="tab" aria-controls="'.$id.'" aria-selected="'.($i?'false':'true').'"><b>'.esc_html($row['title']).'</b>'.esc_html($row['text']).'</button>';
			$panels .= '<figure role="tabpanel" id="'.$id.'"'.($i?' hidden':'').'>'.(Media::img($row['image'],$row['title']) ?: Icons::render('image')).'</figure>';
		}
		return '<div class="lt-tabs lt-showcase" data-trigger="'.$s['trigger'].'"><div role="tablist">'.$nav.'</div>'.$panels.'</div>';
	}
}
