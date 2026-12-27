<?php
namespace Litheme\Modules\Dynamic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class CountdownModule extends AbstractModule {
	protected const ID = 'countdown';
	protected const LABEL = '活动倒计时';
	protected const ICON = 'timer';

	protected function content(): array {
		return [
			'end'=>self::field('结束时间','datetime',wp_date('Y-m-d\TH:i',time()+WEEK_IN_SECONDS),['description'=>'使用站点时区 '.wp_timezone_string()]),
			'hide'=>self::field('到期隐藏','toggle','0'),'message'=>self::field('结束文案','text','活动已结束')
		];
	}

	protected function style(): array {
		return self::align()+['textColor'=>self::field('数字颜色','color','#1255b3')];
	}

	public function render(array $s, array $c, Renderer $r): string {
		if (!$s['end']) return '';
		$time = (new \DateTimeImmutable($s['end'],wp_timezone()))->getTimestamp();
		$color = $s['textColor'] === '#1255b3' ? 'var(--lt-heading-on-dark,#1255b3)' : $s['textColor'];
		return '<div role="timer" class="lt-countdown" style="color:'.$color.'" data-end="'.$time.'" data-hide="'.$s['hide'].'" data-done="'.esc_attr($s['message']).'">'.esc_html($s['end']).'</div>';
	}
}
