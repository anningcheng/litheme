<?php
namespace Litheme\Modules\Basic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class ButtonGroupModule extends AbstractModule {
	protected const ID = 'button-group';
	protected const LABEL = '按钮组';
	protected const ICON = 'mouse-pointer-click';

	protected function content(): array {
		return ['items'=>self::repeat('按钮',[
			'title'=>self::field('按钮文字','text','了解更多'),
			'link'=>self::field('跳转链接','link',self::LINK),
			'icon'=>self::field('图标','icon'),
			'variant'=>self::choice('外观',['fill'=>'填充','outline'=>'描边','ghost'=>'幽灵','text'=>'文字链'],'fill'),
			'background'=>self::field('默认背景','color','',['half'=>true]),
			'textColor'=>self::field('默认文字','color','',['half'=>true]),
			'hoverBackground'=>self::field('悬停背景','color','',['half'=>true]),
			'hoverColor'=>self::field('悬停文字','color','',['half'=>true])
		],[['title'=>'了解更多']])];
	}

	protected function style(): array {
		return self::align()+['gap'=>self::number('按钮间距',self::devices(14,12,8),0,64,'px',1,'range')];
	}

	public function render(array $s, array $c, Renderer $r): string {
		$html = '';
		foreach ($s['items'] as $item) {
			$style = '';
			foreach (['background','textColor','hoverBackground','hoverColor'] as $key) {
				if ($item[$key]) $style .= '--lt-'.$key.':'.$item[$key].';';
			}
			$html .= '<a class="lt-btn lt-btn-'.$item['variant'].'" style="'.$style.'" '.Html::link_attrs($item['link']).'>'.Icons::render($item['icon']).esc_html($item['title']).'</a>';
		}
		return '<div class="lt-buttons">'.$html.'</div>';
	}
}
