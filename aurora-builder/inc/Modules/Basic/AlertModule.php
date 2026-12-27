<?php
namespace Litheme\Modules\Basic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons};

final class AlertModule extends AbstractModule {
	protected const ID = 'alert';
	protected const LABEL = '提示横幅';
	protected const ICON = 'info';

	protected function content(): array {
		$notice = ['condition'=>['field'=>'mode','op'=>'eq','value'=>'notice']];
		return [
			'mode'=>self::choice('显示方式',['single'=>'单条提示','notice'=>'网站公告'],'single'),
			'title'=>self::field('提示文字','textarea','请留意最新通知。',['condition'=>['field'=>'mode','op'=>'neq','value'=>'notice']]),
			'label'=>self::field('公告标签','text','网站公告',$notice),
			'items'=>self::repeat('公告列表',[
				'title'=>self::field('公告文字'),'link'=>self::field('链接','link',self::LINK),
			],[['title'=>'欢迎访问本站。'],['title'=>'如有疑问，请与我们联系。']])+$notice,
			'interval'=>self::number('自动轮换间隔（0 关闭）',6,0,60,'秒')+$notice,
			'dismiss'=>self::field('允许关闭','toggle','1'),
		];
	}

	protected function style(): array {
		return ['tone'=>self::choice('提示类型',['info'=>'信息','success'=>'成功','warning'=>'警告','error'=>'错误'],'info')];
	}

	public function render(array $s, array $c, Renderer $r): string {
		if (($s['mode'] ?? 'single') === 'notice') return self::notice($s);
		$icon = ['info'=>'info','success'=>'circle-check','warning'=>'triangle-alert','error'=>'circle-x'][$s['tone']];
		return '<div role="status" class="lt-alert lt-alert-'.$s['tone'].'">'.Icons::render($icon).esc_html($s['title']).($s['dismiss']?'<button type="button" aria-label="关闭提示" data-lt-dismiss>'.Icons::render('x').'</button>':'').'</div>';
	}

	private static function notice(array $s): string {
		$items = [];
		foreach ($s['items'] as $row) {
			if (trim($row['title']) === '') continue;
			$text = esc_html($row['title']);
			$link = Html::link_attrs($row['link']);
			$items[] = '<li>'.($link ? '<a '.$link.'>'.$text.'</a>' : $text).'</li>';
		}
		$count = count($items);
		if (!$count) return '';

		$tools = '';
		if ($count > 1) {
			$tools .= '<button type="button" aria-label="上一条公告" data-notice-step="-1">'.Icons::render('chevron-left').'</button>';
			$tools .= '<span><span data-notice-index>1</span> / '.$count.'</span>';
			$tools .= '<button type="button" aria-label="下一条公告" data-notice-step="1">'.Icons::render('chevron-right').'</button>';
			if ($s['interval']) {
				$tools .= '<button type="button" aria-label="暂停轮换" data-notice-pause>'.Icons::render('pause').Icons::render('play').'</button>';
			}
		}
		if ($s['dismiss']) $tools .= '<button type="button" aria-label="关闭公告" data-lt-dismiss>'.Icons::render('x').'</button>';
		return '<div class="lt-notice" role="region" aria-label="'.esc_attr($s['label'] !== '' ? $s['label'] : '网站公告').'" data-interval="'.$s['interval'].'">'.
			'<strong class="lt-alert lt-alert-'.$s['tone'].'">'.Icons::render('bell').esc_html($s['label']).'</strong>'.
			'<ul class="lt-notice-list">'.implode('',$items).'</ul>'.
			($tools ? '<div class="lt-notice-tools" hidden>'.$tools.'</div>' : '').'</div>';
	}
}
