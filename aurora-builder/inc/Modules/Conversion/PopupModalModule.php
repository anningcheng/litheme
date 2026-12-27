<?php
namespace Litheme\Modules\Conversion;

use Litheme\Core\{AbstractModule, Renderer};
use Litheme\Support\{Html, Icons, Media};

defined( 'ABSPATH' ) || exit;

final class PopupModalModule extends AbstractModule {
	protected const ID    = 'popup-modal';
	protected const LABEL = '转化弹窗';
	protected const ICON  = 'sparkles';

	protected function content(): array {
		return array(
			'trigger'       => self::choice(
				'触发方式',
				array(
					'button' => '点击按钮',
					'delay'  => '停留延时',
					'scroll' => '滚动比例',
					'exit'   => '离开意图',
				),
				'button'
			),
			'buttonLabel'   => self::field( '触发按钮文字', 'text', '获取限时方案' ),
			'delaySeconds'  => self::number( '停留秒数', 5, 1, 120, 's' ),
			'scrollPercent' => self::number( '滚动触发百分比', 45, 10, 95, '%' ),
			'oncePerDay'    => self::field( '24 小时内每访客仅自动弹出一次', 'toggle', '1' ),
			'badge'         => self::field( '顶部徽章', 'text', '限时福利' ),
			'title'         => self::field( '弹窗标题', 'text', '免费领取行业高转化实战手册' ),
			'description'   => self::field( '弹窗说明', 'textarea', '汇总 50+ 头部团队落地页转化拆解与可直接套用的结构模板，立即获取。' ),
			'image'         => self::field( '配图（可选）', 'media', self::MEDIA ),
			'ctaLabel'      => self::field( '主行动按钮', 'text', '立即领取' ),
			'ctaLink'       => self::field( '主按钮链接', 'link', self::LINK ),
			'note'          => self::field( '底部补充说明', 'text', '无需绑定信用卡 · 随时可退订' ),
		);
	}

	protected function style(): array {
		return self::align() + self::surface();
	}

	public function render( array $s, array $c, Renderer $r ): string {
		$id      = esc_attr( 'lt-popup-' . $c['id'] );
		$trigger = in_array( $s['trigger'], array( 'button', 'delay', 'scroll', 'exit' ), true ) ? $s['trigger'] : 'button';
		$img     = Media::img( $s['image'], (string) $s['title'], array( 'class' => 'lt-popup-dialog__img' ) );

		$trigger_labels = array(
			'button' => '点击按钮触发',
			'delay'  => '停留 ' . (int) $s['delaySeconds'] . ' 秒自动弹出',
			'scroll' => '滚动至 ' . (int) $s['scrollPercent'] . '% 自动弹出',
			'exit'   => '访客准备离开页面时弹出',
		);

		$html = '<div class="lt-popup-wrap lt-align-' . esc_attr( $s['align']['pc'] ?? 'center' ) . '"'
			. ' data-lt-popup="' . $id . '"'
			. ' data-trigger="' . esc_attr( $trigger ) . '"'
			. ' data-delay="' . (int) $s['delaySeconds'] . '"'
			. ' data-scroll="' . (int) $s['scrollPercent'] . '"'
			. ' data-once="' . ( '1' === (string) $s['oncePerDay'] ? '1' : '0' ) . '">';

		if ( 'button' === $trigger || ! empty( $c['preview'] ) ) {
			$btn_label = trim( (string) $s['buttonLabel'] ) ?: '打开转化弹窗';
			$html     .= '<button type="button" class="lt-btn lt-btn--primary lt-popup-trigger" data-lt-popup-open="' . $id . '">'
				. Icons::render( 'sparkles', 'lt-popup-trigger__icon' )
				. '<span>' . esc_html( $btn_label ) . '</span></button>';
			if ( ! empty( $c['preview'] ) && 'button' !== $trigger ) {
				$html .= '<span class="lt-popup-preview-hint">' . esc_html( $trigger_labels[ $trigger ] ) . '（编辑态显示预览按钮）</span>';
			}
		}

		$html .= '<dialog id="' . $id . '" class="lt-popup-dialog" aria-labelledby="' . $id . '-title">';
		$html .= '<div class="lt-popup-dialog__card">';
		$html .= '<button type="button" class="lt-popup-dialog__close" data-lt-popup-close aria-label="关闭弹窗">' . Icons::render( 'x' ) . '</button>';
		if ( '' !== $img ) {
			$html .= '<div class="lt-popup-dialog__media">' . $img . '</div>';
		}
		$html .= '<div class="lt-popup-dialog__body">';
		if ( '' !== trim( (string) $s['badge'] ) ) {
			$html .= '<span class="lt-popup-dialog__badge">' . esc_html( (string) $s['badge'] ) . '</span>';
		}
		$html .= '<h3 id="' . $id . '-title" class="lt-popup-dialog__title">' . esc_html( (string) $s['title'] ) . '</h3>';
		if ( '' !== trim( (string) $s['description'] ) ) {
			$html .= '<p class="lt-popup-dialog__desc">' . nl2br( esc_html( (string) $s['description'] ) ) . '</p>';
		}
		if ( '' !== trim( (string) $s['ctaLabel'] ) ) {
			$link  = is_array( $s['ctaLink'] ) ? $s['ctaLink'] : self::LINK;
			$attrs = ! empty( $link['url'] ) ? Html::link_attrs( $link ) : 'href="#contact"';
			$html .= '<a class="lt-btn lt-btn--primary lt-popup-dialog__cta" data-lt-track="popup-cta" ' . $attrs . '>' . esc_html( (string) $s['ctaLabel'] ) . '</a>';
		}
		if ( '' !== trim( (string) $s['note'] ) ) {
			$html .= '<p class="lt-popup-dialog__note">' . esc_html( (string) $s['note'] ) . '</p>';
		}
		$html .= '</div></div></dialog></div>';

		return $html;
	}
}
