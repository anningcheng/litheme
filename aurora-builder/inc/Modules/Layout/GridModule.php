<?php
namespace Litheme\Modules\Layout;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class GridModule extends AbstractModule {
	protected const ID = 'grid';
	protected const LABEL = '栅格布局';
	protected const ICON = 'columns-3';
	protected const SLOT = 'grids';

	protected function content(): array {
		return ['columns'=>self::field('24 栏分配','columns',[12,12])];
	}

	protected function style(): array {
		return [
			'tabletColumns'=>self::choice('平板列数',[1=>'1',2=>'2',3=>'3',4=>'4'],'2'),
			'mobileColumns'=>self::choice('手机列数',[1=>'1',2=>'2'],'1'),
			'gap'=>self::number('列间距',self::devices(24,18,14),0,96,'px',1,'range'),
			'vertical'=>self::choice('垂直对齐',['stretch'=>'拉伸','start'=>'顶部','center'=>'居中','end'=>'底部'],'stretch')
		];
	}

	public function render(array $s, array $c, Renderer $r): string {
		$out = '';
		foreach ($s['grids'] as $i=>$children) {
			$out .= $r->render_slot($children,$c['depth']+1,$c['id'],'grid:'.$i,'','div',$c['preview']);
		}
		$tracks = implode(' ',array_map(fn($n)=>'minmax(0,'.$n.'fr)',$s['columns']));
		return '<div class="lt-grid lt-tracks" style="align-items:'.$s['vertical'].';--lt-tracks:'.$tracks.';--lt-tablet:'.$s['tabletColumns'].';--lt-phone:'.$s['mobileColumns'].'">'.$out.'</div>';
	}
}
