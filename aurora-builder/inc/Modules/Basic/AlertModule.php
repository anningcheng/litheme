<?php
namespace Litheme\Modules\Basic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class AlertModule extends AbstractModule {
	protected const ID = 'alert';
	protected const LABEL = '提示横幅';
	protected const ICON = 'info';
	public function assets(array $s): array {
		$a = parent::assets($s);
		if ($s['dismiss']) $a['js'][] = 'lt-interactions';
		return $a;
	}

	protected function content(): array {
		return ['title'=>self::field('提示文字','textarea','请留意最新通知。'),'dismiss'=>self::field('允许关闭','toggle','1')];
	}

	protected function style(): array {
		return ['tone'=>self::choice('提示类型',['info'=>'信息','success'=>'成功','warning'=>'警告','error'=>'错误'],'info')];
	}

	public function render(array $s, array $c, Renderer $r): string {
		$icon = ['info'=>'info','success'=>'circle-check','warning'=>'triangle-alert','error'=>'circle-x'][$s['tone']];
		return '<div role="status" class="lt-alert lt-alert-'.$s['tone'].'">'.Icons::render($icon).esc_html($s['title']).($s['dismiss']?'<button type="button" aria-label="关闭提示" data-lt-dismiss>'.Icons::render('x').'</button>':'').'</div>';
	}
}
