<?php
namespace Litheme\Modules\Dynamic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\Icons;

final class AnchorNavModule extends AbstractModule {
	protected const ID = 'anchor-nav';
	protected const LABEL = '锚点导航';
	protected const ICON = 'anchor';

	protected function content(): array {
		return ['items'=>self::repeat('导航项',['title'=>self::field('名称'),'anchor'=>self::field('目标锚点 ID','anchor')],[['title'=>'产品优势','anchor'=>'features'],['title'=>'常见问题','anchor'=>'faq']])];
	}

	protected function style(): array {
		return [
			'layout'=>self::choice('导航样式',['line'=>'下划线','pill'=>'胶囊','vertical'=>'竖向列表','dots'=>'侧边圆点'],'line','visual-radio')+[
				'description'=>'侧边圆点在桌面端悬浮显示，平板、手机和编辑画布显示横排文字。'
			],
			'sticky'=>self::field('吸顶','toggle','1',['condition'=>['field'=>'layout','op'=>'neq','value'=>'dots']]),
		];
	}

	public function render(array $s, array $c, Renderer $r): string {
		$out = '';
		$dots = $s['layout'] === 'dots';
		foreach ($s['items'] as $row) {
			if ($row['anchor'] === '' || $row['title'] === '') continue;
			$title = esc_html($row['title']);
			if ($dots) $title = '<span>'.$title.'</span>';
			$out .= '<a href="#'.esc_attr($row['anchor']).'">'.$title.'</a>';
		}
		if (!$out) return '';
		if ($dots && !$c['preview']) {
			$out = '<button type="button" class="lt-anchor-toggle" aria-expanded="false" aria-label="展开导航文字">'.Icons::render('list').'</button>'.$out;
		}
		return '<nav aria-label="区块导航" class="lt-anchors lt-anchors-'.$s['layout'].(!$dots && $s['sticky']?' lt-stick':'').'">'.$out.'</nav>';
	}
}
