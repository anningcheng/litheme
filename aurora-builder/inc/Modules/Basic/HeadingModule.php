<?php
namespace Litheme\Modules\Basic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class HeadingModule extends AbstractModule {
	protected const ID = 'heading';
	protected const LABEL = '标题文本';
	protected const ICON = 'heading';

	protected function content(): array {
		return [
			'title'=>self::field('标题文本','textarea','在这里输入标题'),
			'subtitle'=>self::field('副标题','textarea'),
			'tag'=>self::choice('文本标签',array_combine(['h1','h2','h3','h4','h5','h6','p'],['H1','H2','H3','H4','H5','H6','段落']),'h2'),
			'showEyebrow'=>self::field('显示眉标','toggle','0'),
			'eyebrow'=>self::field('眉标')+['condition'=>['field'=>'showEyebrow','op'=>'eq','value'=>'1']]
		];
	}

	protected function style(): array {
		return self::align()+[
			'fontSize'=>self::number('字号',self::devices(36,30,24),10,128,'px',1,'range'),
			'weight'=>self::number('字重',600,100,900,'',100,'range'),
			'lineHeight'=>self::number('行高',self::devices(1.35,1.35,1.35),1,3,'',0.05,'range'),
			'letterSpacing'=>self::number('字间距',self::devices(0,0,0),-6,20,'px',0.5,'range'),
			'textColor'=>self::field('文字颜色','color','',['gradient'=>true,'section'=>'配色']),
			'subtitleColor'=>self::field('副标题颜色','color','',['section'=>'配色'])
		];
	}

	public function render(array $s, array $c, Renderer $r): string {
		$tag = $s['tag'];
		$color = Color::css_background($s['textColor']);
		$style = str_starts_with($color,'linear-') ? "background:$color;background-clip:text;color:transparent" : self::text_color($color);
		$out = $s['showEyebrow'] ? '<small>'.esc_html($s['eyebrow']).'</small>' : '';
		$out .= '<'.$tag.' style="'.esc_attr($style).';font-weight:'.$s['weight'].'">'.nl2br(esc_html($s['title'])).'</'.$tag.'>';
		if ($s['subtitle']) $out .= '<div'.($s['subtitleColor'] ? ' style="'.esc_attr(self::text_color($s['subtitleColor'])).'"' : '').'>'.nl2br(esc_html($s['subtitle'])).'</div>';
		return '<div class="lt-heading">'.$out.'</div>';
	}

	private static function text_color(string $color): string {
		if (!$color) return '';
		return preg_match('/^#(?:[0-7]{3}|[0-7][\da-f][0-7][\da-f][0-7][\da-f])$/iD', $color)
			? "color:var(--lt-heading-on-dark,$color)" : "color:$color";
	}
}
