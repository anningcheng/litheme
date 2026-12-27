<?php
namespace Litheme\Modules\Marketing;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Media};

final class SliderModule extends AbstractModule {
	protected const ID = 'slider';
	protected const LABEL = '轮播横幅';
	protected const ICON = 'gallery-thumbnails';

	protected function content(): array {
		return ['items'=>self::repeat('轮播内容',[
			'image'=>self::field('图片','media',self::MEDIA),'title'=>self::field('标题'),
			'text'=>self::field('说明','textarea'),'button'=>self::field('主按钮文字'),'link'=>self::field('主链接','link',self::LINK),
			'secondaryButton'=>self::field('副按钮文字'),'secondaryLink'=>self::field('副链接','link',self::LINK)
		],[['title'=>'品牌故事'],['title'=>'产品与服务'],['title'=>'客户案例']]),
		'interval'=>self::number('自动播放间隔（0 关闭）',\Litheme\Core\Settings::get('slide_speed')/1000,0,60,'秒',0.5)];
	}

	protected function style(): array {
		return ['effect'=>self::choice('切换效果',['slide'=>'横向滑动','fade'=>'淡入淡出'],'slide'),'minHeight'=>self::number('横幅高度',self::devices(520,400,320),120,960,'px',1,'range')]+self::align();
	}

	public function render(array $s, array $c, Renderer $r): string {
		$out = '';
		foreach ($s['items'] as $row) {
			$img = Media::img($row['image'],$row['title']);
			$link = Html::link_attrs($row['link']);
			$title = esc_html($row['title']);
			$cta = $link && $row['button'] !== '' ? '<a class="lt-btn" '.$link.'>'.esc_html($row['button']).'</a>' : '';
			if (!$cta && $link) $title = '<a '.$link.'>'.$title.'</a>';
			$secondary = Html::link_attrs($row['secondaryLink']);
			if ($secondary && $row['secondaryButton'] !== '') {
				$cta .= '<a class="lt-btn lt-btn-outline" '.$secondary.'>'.esc_html($row['secondaryButton']).'</a>';
			}
			if ($cta) $cta = '<div class="lt-buttons lt-slide-actions">'.$cta.'</div>';
			$out .= '<article class="swiper-slide">'.$img.'<div><h3>'.$title.'</h3><p>'.esc_html($row['text']).'</p>'.$cta.'</div></article>';
		}
		return Html::swiper($out,'lt-slider',$s);
	}
}
