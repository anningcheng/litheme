<?php
namespace Litheme\Modules\Dynamic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class AccordionModule extends AbstractModule {
	protected const ID = 'accordion';
	protected const LABEL = '折叠问答';
	protected const ICON = 'list-collapse';

	protected function content(): array {
		return self::heading()+['items'=>self::repeat('问答',[
			'title'=>self::field('问题'),'text'=>self::field('回答','textarea')
		],[['title'=>'如何添加新模块？','text'=>'打开模块面板，拖动模块到画布中的目标位置。']]),'openFirst'=>self::field('默认展开第一项','toggle','1')];
	}

	protected function style(): array {
		return self::align();
	}

	public function render(array $s, array $c, Renderer $r): string {
		$faq = [];
		$html = '';
		foreach ($s['items'] as $i=>$row) {
			$html .= '<details'.(!$i && $s['openFirst'] ? ' open':'').'><summary>'.esc_html($row['title']).'</summary><div><p>'.nl2br(esc_html($row['text'])).'</p></div></details>';
			if ($row['title'] && $row['text']) $faq[] = ['@type'=>'Question','name'=>$row['title'],'acceptedAnswer'=>['@type'=>'Answer','text'=>$row['text']]];
		}
		return litheme_section_header($s).'<div class="lt-faq">'.$html.'</div>'.($faq ? Html::json_ld('FAQPage',['mainEntity'=>$faq]) : '');
	}
}
