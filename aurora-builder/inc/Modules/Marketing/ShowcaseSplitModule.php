<?php
namespace Litheme\Modules\Marketing;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class ShowcaseSplitModule extends AbstractModule {
	protected const ID = 'showcase-split';
	protected const LABEL = '图文混排';
	protected const ICON = 'columns-2';

	protected function content(): array {
		return ['items'=>self::repeat('图文段落',[
			'title'=>self::field('标题'),'text'=>self::field('说明','textarea'),'image'=>self::field('图片','media',self::MEDIA),
			'tags'=>self::field('数据标签','list-lines',[]),
			'buttons'=>self::repeat('按钮',['title'=>self::field('文字'),'link'=>self::field('链接','link',self::LINK)],[])
		],[['title'=>'关于我们','text'=>'介绍团队、产品和服务。']])];
	}

	protected function style(): array {
		return ['layout'=>self::choice('图片位置',['left'=>'左侧','right'=>'右侧','alternating'=>'左右交替'],'alternating')];
	}

	public function render(array $s, array $c, Renderer $r): string {
		$out = '';
		foreach ($s['items'] as $row) {
			$html = '<h2>'.esc_html($row['title']).'</h2><p>'.nl2br(esc_html($row['text'])).'</p>';
			foreach ($row['tags'] as $tag) $html .= '<strong>'.esc_html($tag['text']).'</strong>';
			$html .= '<div>';
			foreach ($row['buttons'] as $button) $html .= '<a class="lt-btn" '.Html::link_attrs($button['link']).'>'.esc_html($button['title']).'</a>';
			$out .= '<article><figure>'.(Media::img($row['image'],$row['title']) ?: Icons::render('image')).'</figure><div>'.$html.'</div></div></article>';
		}
		return '<div class="lt-split lt-split-'.$s['layout'].'">'.$out.'</div>';
	}
}
