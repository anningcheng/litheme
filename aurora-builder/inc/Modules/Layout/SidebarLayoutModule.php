<?php
namespace Litheme\Modules\Layout;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class SidebarLayoutModule extends AbstractModule {
	protected const ID = 'sidebar-layout';
	protected const LABEL = '侧栏布局';
	protected const ICON = 'panel-right';
	protected const SLOT = 'modules';

	protected function content(): array {
		return ['title'=>self::field('侧栏标题')];
	}

	protected function style(): array {
		return [
			'position'=>self::choice('侧栏位置',['left'=>'左侧','right'=>'右侧'],'right'),
			'width'=>self::choice('侧栏占比',[25=>'25%',30=>'30%',33=>'33%'],'30'),
			'sticky'=>self::field('侧栏吸顶','toggle','1')
		];
	}

	public function render(array $s, array $c, Renderer $r): string {
		ob_start();
		litheme_sidebar();
		$widgets = ob_get_clean();
		$side = '<aside>'.($s['title'] ? '<h3>'.esc_html($s['title']).'</h3>' : '').($widgets ?: ($c['preview']?'请在外观中添加侧栏小工具':'' )).'</aside>';
		return '<div class="lt-sidebar-layout lt-side-'.$s['position'].($s['sticky']?' lt-pinned':'').'" style="--lt-side:'.$s['width'].'%">'.
			$r->render_slot($s['modules'],$c['depth']+1,$c['id'],'modules','','div',$c['preview']).$side.'</div>';
	}
}
