<?php
namespace Litheme\Modules\Marketing;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class ColorCardsModule extends AbstractModule {
	protected const ID = 'color-cards';
	protected const LABEL = '色彩网格';
	protected const ICON = 'palette';

	protected function content(): array {
		return ['items'=>self::repeat('色块',[
			'title'=>self::field('标题'),'text'=>self::field('说明','textarea'),
			'background'=>self::field('背景','color','#197dff',['gradient'=>true]),'textColor'=>self::field('文字颜色','color','#ffffff'),
			'link'=>self::field('链接','link',self::LINK)
		],[['title'=>'设计'],['title'=>'开发','background'=>'#1255b3'],['title'=>'交付','background'=>'#08376d']])];
	}

	protected function style(): array {
		return ['layout'=>self::choice('排列方式',['cards'=>'等宽网格','mosaic'=>'拼图','lead'=>'左侧大卡','list'=>'纵向列表','steps'=>'阶梯错落'],'cards','visual-radio')]+self::columns();
	}

	public function render(array $s, array $c, Renderer $r): string {
		$out = '';
		foreach ($s['items'] as $row) {
			$out .= '<a '.Html::link_attrs($row['link']).' style="color:'.$row['textColor'].';background:'.Color::css_background($row['background']).'"><h3>'.esc_html($row['title']).'</h3>'.esc_html($row['text']).'</a>';
		}
		return '<div class="lt-grid lt-colors lt-colors-'.$s['layout'].'">'.$out.'</div>';
	}
}
