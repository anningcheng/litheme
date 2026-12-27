<?php
namespace Litheme\Modules\Marketing;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media};

final class FeatureGridModule extends AbstractModule {
	protected const ID = 'feature-grid';
	protected const LABEL = '特色优势';
	protected const ICON = 'layout-grid';

	protected function content(): array {
		return self::heading()+['items'=>self::repeat('特色项目',[
			'title'=>self::field('名称'),'text'=>self::field('说明','textarea'),
			'icon'=>self::field('图标','icon','sparkles'),'image'=>self::field('配图','media',self::MEDIA),
			'link'=>self::field('链接','link',self::LINK)
		],[['title'=>'自由布局','text'=>'根据内容调整栏宽和排列。','icon'=>'columns-3'],['title'=>'实时预览','text'=>'在实际页面上查看每次变更。','icon'=>'monitor'],['title'=>'跨页复用','text'=>'将常用区块保存到模块库。','icon'=>'layers']])];
	}

	protected function style(): array {
		return [
			'layout'=>self::choice('图文布局',[
				'round'=>'居中圆图标','cards'=>'描边卡片','split'=>'左图右文','banner'=>'背景大图',
				'accordion'=>'手风琴展开','service'=>'服务卡片','inline'=>'横排图标','media'=>'图文服务',
			],'round','visual-radio'),
			'iconColor'=>self::field('图标颜色','color','')
		]+self::columns()+self::align();
	}

	public function render(array $s, array $c, Renderer $r): string {
		$out = '';
		foreach ($s['items'] as $row) {
			$title = esc_html($row['title']);
			$link = Html::link_attrs($row['link']);
			$text = '<p>'.esc_html($row['text']).'</p>';
			if ($s['layout']==='accordion') {
				$out .= '<details><summary>'.$title.'</summary>'.$text.litheme_more_link($row['link']).'</details>';
				continue;
			}
			if ($link) $title = '<a '.$link.'>'.($title !== '' ? $title : '了解更多').'</a>';
			$size = $s['layout'] === 'inline' ? 'thumbnail' : 'large';
			$visual = $s['layout']==='round' ? '' : Media::img($row['image'],$row['title'],['size'=>$size]);
			$icon = Icons::render($row['icon']);
			if ($s['layout'] === 'media' && $visual) {
				$visual = '<figure>'.$visual.($icon ? '<span>'.$icon.'</span>' : '').'</figure>';
			} elseif (!$visual) {
				$visual = '<span>'.$icon.'</span>';
			}
			$out .= '<article>'.$visual.'<div><h3>'.$title.'</h3>'.$text.'</div></article>';
		}
		return litheme_section_header($s).'<div class="lt-grid lt-features lt-features-'.$s['layout'].'" style="--lt-mark:'.($s['iconColor'] ?: 'var(--lt-primary)').'">'.$out.'</div>';
	}
}
