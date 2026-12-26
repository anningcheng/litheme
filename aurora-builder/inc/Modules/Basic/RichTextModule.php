<?php
namespace Litheme\Modules\Basic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class RichTextModule extends AbstractModule {
	protected const ID = 'rich-text';
	protected const LABEL = '富文本内容';
	protected const ICON = 'file-text';

	protected function content(): array {
		return ['content'=>self::field('正文','editor','<p>在这里添加正文、列表或链接。</p>')];
	}

	protected function style(): array {
		return self::align()+[
			'maxWidth'=>self::number('最大行宽',800,160,2000,'px'),
			'lineHeight'=>self::number('行高',self::devices(1.8,1.8,1.7),1,3,'',0.1,'range'),
			'gap'=>self::number('段落间距',self::devices(16,14,12),0,60,'px',1,'range')
		];
	}

	public function render(array $s, array $c, Renderer $r): string {
		return '<div class="lt-rich" style="max-width:'.$s['maxWidth'].'px">'.wpautop($s['content']).'</div>';
	}
}
