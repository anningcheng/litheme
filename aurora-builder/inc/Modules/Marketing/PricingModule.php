<?php
namespace Litheme\Modules\Marketing;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class PricingModule extends AbstractModule {
	protected const ID = 'pricing';
	protected const LABEL = '价格方案';
	protected const ICON = 'badge-dollar-sign';
	public function assets(array $s): array {
		$a = parent::assets($s);
		if ($s['billing']) $a['js'][] = 'lt-interactions';
		return $a;
	}

	protected function content(): array {
		return self::heading()+[
			'billing'=>self::field('月付与年付切换','toggle','1'),
			'items'=>self::repeat('方案',[
				'title'=>self::field('方案名称'),'badge'=>self::field('推荐徽章'),
				'price'=>self::number('月付价格',99,0,10000000,'元',0.01),
				'annual'=>self::number('年付价格',990,0,100000000,'元',0.01),
				'benefits'=>self::field('权益','list-lines',[['text'=>'在线支持','checked'=>true],['text'=>'专属顾问','checked'=>false]],['checkable'=>true]),
				'button'=>self::field('按钮文字','text','选择方案'),'link'=>self::field('链接','link',self::LINK)
			],[['title'=>'基础版','price'=>39,'annual'=>390],['title'=>'专业版','badge'=>'推荐'],['title'=>'企业版','price'=>199,'annual'=>1990]])
		];
	}

	protected function style(): array {
		return ['layout'=>self::choice('方案样式',['cards'=>'顶部色条','dark'=>'深色表头','table'=>'极简对比表'],'cards','visual-radio')]+self::align();
	}

	public function render(array $s, array $c, Renderer $r): string {
		$switch = $s['billing'] ? '<div class="lt-period"><button aria-pressed="true" data-period="monthly">月付</button><button aria-pressed="false" data-period="annual">年付</button></div>' : '';
		$out = '';
		foreach ($s['items'] as $row) {
			$badge = $row['badge'] ? '<small>'.esc_html($row['badge']).'</small>' : '';
			$out .= '<article><h3>'.esc_html($row['title']).$badge.'</h3><strong data-cost="monthly">¥'.$row['price'].'</strong><strong hidden data-cost="annual">¥'.$row['annual'].'</strong>';
			foreach ($row['benefits'] as $line) {
				$text = esc_html($line['text']);
				$out .= '<p>'.($line['checked'] ? Icons::render('check').$text : '<del>'.$text.'</del>').'</p>';
			}
			$out .= '<a class="lt-btn" '.Html::link_attrs($row['link']).'>'.esc_html($row['button']).'</a></article>';
		}
		return litheme_section_header($s).'<div class="lt-pricing lt-price-'.$s['layout'].'">'.$switch.'<div>'.$out.'</div></div>';
	}
}
