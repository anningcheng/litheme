<?php
namespace Litheme\Modules\Marketing;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class TimelineModule extends AbstractModule {
	protected const ID = 'timeline';
	protected const LABEL = '发展历程';
	protected const ICON = 'history';

	protected function content(): array {
		return ['items'=>self::repeat('里程碑',[
			'date'=>self::field('日期','date'),'title'=>self::field('标题'),'text'=>self::field('详细说明','textarea')
		],[['title'=>'公司成立','date'=>'2020-01-01'],['title'=>'产品发布','date'=>'2021-06-01']])];
	}

	protected function style(): array {
		return ['layout'=>self::choice('时间轴',['alternating'=>'纵向交替','steps'=>'横向里程碑'],'alternating','visual-radio')];
	}

	public function render(array $s, array $c, Renderer $r): string {
		$out = '';
		foreach ($s['items'] as $row) $out .= '<li><time>'.$row['date'].'</time><h3>'.esc_html($row['title']).'</h3>'.esc_html($row['text']).'</li>';
		return '<ol class="lt-timeline lt-timeline-'.$s['layout'].'">'.$out.'</ol>';
	}
}
