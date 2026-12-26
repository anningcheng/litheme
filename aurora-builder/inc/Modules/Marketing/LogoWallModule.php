<?php
namespace Litheme\Modules\Marketing;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class LogoWallModule extends AbstractModule {
	protected const ID = 'logo-wall';
	protected const LABEL = '品牌合作墙';
	protected const ICON = 'building';

	protected function content(): array {
		return ['items'=>self::repeat('合作品牌',['title'=>self::field('品牌名'),'image'=>self::field('标志','media',self::MEDIA),'link'=>self::field('链接','link',self::LINK)],[['title'=>'Litheme']])];
	}

	protected function style(): array {
		return self::columns()+['scroll'=>self::field('无缝滚动','toggle','0'),'grayscale'=>self::field('悬停恢复彩色','toggle','1')];
	}

	public function render(array $s, array $c, Renderer $r): string {
		$out = '';
		foreach ($s['items'] as $row) $out .= '<a '.Html::link_attrs($row['link']).'>'.(Media::img($row['image'],$row['title'],['size'=>'medium']) ?: esc_html($row['title'])).'</a>';
		return '<div class="lt-logos'.($s['grayscale']?' lt-gray':'').($s['scroll']?' lt-marquee':'').'"><div class="lt-grid">'.$out.'</div>'.($s['scroll']?'<div class="lt-grid" aria-hidden="true" inert>'.$out.'</div>':'').'</div>';
	}
}
