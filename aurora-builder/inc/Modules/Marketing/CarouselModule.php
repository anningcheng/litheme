<?php
namespace Litheme\Modules\Marketing;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class CarouselModule extends AbstractModule {
	protected const ID = 'carousel';
	protected const LABEL = '卡片轮播';
	protected const ICON = 'gallery-horizontal';
	protected const JS = ['lt-slider'];

	protected function content(): array {
		return ['items'=>self::repeat('轮播内容',[
			'image'=>self::field('图片','media',self::MEDIA),'title'=>self::field('标题'),
			'text'=>self::field('说明','textarea'),'button'=>self::field('按钮文字'),'link'=>self::field('链接','link',self::LINK)
		],[['title'=>'品牌故事'],['title'=>'产品与服务'],['title'=>'客户案例']]),
		'interval'=>self::number('自动播放间隔（0 关闭）',\Litheme\Core\Settings::get('slide_speed')/1000,0,60,'秒',0.5)];
	}

	protected function style(): array {
		return self::columns();
	}

	public function render(array $s, array $c, Renderer $r): string {
		$out = '';
		foreach ($s['items'] as $row) {
			$img = Media::img($row['image'],$row['title']);
			$link = Html::link_attrs($row['link']);
			$title = esc_html($row['title']);
			$cta = $row['button'] ? '<a class="lt-btn" '.$link.'>'.esc_html($row['button']).'</a>' : '';
			if (!$cta && $link) $title = '<a '.$link.'>'.$title.'</a>';
			$out .= '<article class="swiper-slide">'.$img.'<div><h3>'.$title.'</h3><p>'.esc_html($row['text']).'</p>'.$cta.'</div></article>';
		}
		return Html::swiper($out,'lt-carousel',$s);
	}
}
