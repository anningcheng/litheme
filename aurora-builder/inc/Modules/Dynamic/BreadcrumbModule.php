<?php
namespace Litheme\Modules\Dynamic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class BreadcrumbModule extends AbstractModule {
	protected const ID = 'breadcrumb';
	protected const LABEL = '面包屑导航';
	protected const ICON = 'chevron-right';

	protected function content(): array {
		return ['home'=>self::field('首页名称','text','首页')];
	}

	protected function style(): array {
		return ['textColor'=>self::field('文字颜色','color','#52647a')];
	}

	public function render(array $s, array $c, Renderer $r): string {
		$color = $s['textColor'] === '#52647a' ? 'var(--lt-muted)' : $s['textColor'];
		return '<div class="lt-crumb" style="color:'.$color.'">'.Html::breadcrumb($s['home']).'</div>';
	}
}
