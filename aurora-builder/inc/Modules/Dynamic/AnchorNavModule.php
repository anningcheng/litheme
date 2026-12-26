<?php
namespace Litheme\Modules\Dynamic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class AnchorNavModule extends AbstractModule {
	protected const ID = 'anchor-nav';
	protected const LABEL = '锚点导航';
	protected const ICON = 'anchor';
	protected const JS = ['lt-anchor'];

	protected function content(): array {
		return ['items'=>self::repeat('导航项',['title'=>self::field('名称'),'anchor'=>self::field('目标锚点 ID','anchor')],[['title'=>'产品优势','anchor'=>'features'],['title'=>'常见问题','anchor'=>'faq']])];
	}

	protected function style(): array {
		return ['layout'=>self::choice('导航样式',['line'=>'下划线','pill'=>'胶囊','vertical'=>'竖向列表'],'line','visual-radio'),'sticky'=>self::field('吸顶','toggle','1')];
	}

	public function render(array $s, array $c, Renderer $r): string {
		$out = '';
		foreach ($s['items'] as $row) $out .= '<a href="#'.esc_attr($row['anchor']).'">'.esc_html($row['title']).'</a>';
		return '<nav aria-label="区块导航" class="lt-anchors lt-anchors-'.$s['layout'].($s['sticky']?' lt-stick':'').'">'.$out.'</nav>';
	}
}
