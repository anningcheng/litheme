<?php
namespace Litheme\Modules\Marketing;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class ProcessStepsModule extends AbstractModule {
	protected const ID = 'process-steps';
	protected const LABEL = '步骤流程';
	protected const ICON = 'workflow';

	protected function content(): array {
		return self::heading()+['items'=>self::repeat('步骤',[
			'title'=>self::field('步骤名称'),'text'=>self::field('说明','textarea'),'icon'=>self::field('图标','icon')
		],[['title'=>'需求沟通'],['title'=>'设计与开发'],['title'=>'验收上线']])];
	}

	protected function style(): array {
		return ['layout'=>self::choice('步骤样式',['steps'=>'水平步骤条','cards'=>'卡片步骤'],'steps','visual-radio'),'iconColor'=>self::field('图标颜色','color','#197dff'),'textColor'=>self::field('正文颜色','color','#52647a')]+self::columns();
	}

	public function render(array $s, array $c, Renderer $r): string {
		$out = '';
		foreach ($s['items'] as $i=>$row) {
			$out .= '<li><span>'.(Icons::render($row['icon']) ?: ($i+1)).'</span><h3>'.esc_html($row['title']).'</h3><p>'.esc_html($row['text']).'</p></li>';
		}
		return litheme_section_header($s).'<ol class="lt-grid lt-process lt-process-'.$s['layout'].'" style="--lt-mark:'.$s['iconColor'].';--lt-copy:'.$s['textColor'].'">'.$out.'</ol>';
	}
}
