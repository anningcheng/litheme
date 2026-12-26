<?php
namespace Litheme\Modules\Basic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class CodeEmbedModule extends AbstractModule {
	protected const ID = 'code-embed';
	protected const LABEL = '代码 / 简码';
	protected const ICON = 'square-code';

	protected function content(): array {
		return ['mode'=>self::choice('内容类型',['html'=>'HTML','shortcode'=>'WordPress 简码'],'html'),'code'=>self::field('嵌入内容','code','<p>嵌入内容</p>')];
	}

	protected function style(): array {
		return self::align();
	}

	public function render(array $s, array $c, Renderer $r): string {
		$html = $s['mode'] === 'shortcode' ? do_shortcode($s['code']) : $s['code'];
		return '<div class="lt-embed">'.wp_kses_post($html).'</div>';
	}
}
