<?php
namespace Litheme\Modules\Marketing;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class StatsCounterModule extends AbstractModule {
	protected const ID = 'stats-counter';
	protected const LABEL = '数据指标';
	protected const ICON = 'chart-column';

	protected function content(): array {
		return ['items'=>self::repeat('指标',[
			'title'=>self::field('指标名称'),'value'=>self::number('目标数值',100,-1e9,1e9,'',0.01),
			'prefix'=>self::field('前缀'),'suffix'=>self::field('后缀')
		],[['title'=>'服务客户','suffix'=>'+'],['title'=>'覆盖城市','value'=>28],['title'=>'满意度','value'=>98,'suffix'=>'%']])];
	}

	protected function style(): array {
		return self::columns()+['cardColor'=>self::field('卡片底色','color','#edf5ff'),'textColor'=>self::field('数字颜色','color','#1255b3')];
	}

	public function render(array $s, array $c, Renderer $r): string {
		$out = '';
		foreach ($s['items'] as $row) {
			$out .= '<div><strong>'.esc_html($row['prefix']).'<span data-lt-count="'.$row['value'].'">'.$row['value'].'</span>'.esc_html($row['suffix']).'</strong>'.esc_html($row['title']).'</div>';
		}
		$pale = Color::pale($s['cardColor']) ? ' lt-stats-pale' : '';
		return '<div class="lt-grid lt-stats'.$pale.'" style="--lt-stat:'.$s['textColor'].';--lt-card:'.$s['cardColor'].'">'.$out.'</div>';
	}
}
