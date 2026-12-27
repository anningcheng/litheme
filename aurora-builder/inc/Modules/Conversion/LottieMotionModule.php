<?php
namespace Litheme\Modules\Conversion;

use Litheme\Core\{AbstractModule, Renderer};
use Litheme\Support\{Html, Icons};

defined( 'ABSPATH' ) || exit;

final class LottieMotionModule extends AbstractModule {
	protected const ID    = 'lottie-motion';
	protected const LABEL = '矢量动效展卡';
	protected const ICON  = 'wand-sparkles';

	protected function content(): array {
		return array(
			'badge'     => self::field( '标签', 'text', 'INTERACTIVE MOTION' ),
			'title'     => self::field( '标题', 'text', '丝滑矢量动效，瞬间提升页面高级感' ),
			'subtitle'  => self::field( '副标题', 'textarea', '支持标准 Lottie JSON 动效地址；留空时展示内置流体光影矢量插画，并自动适配系统减少动态效果设置。' ),
			'lottieUrl' => self::field( 'Lottie JSON 地址（可选）', 'url', '' ),
			'loop'      => self::field( '循环播放', 'toggle', '1' ),
			'maxWidth'  => self::number( '动效区最大宽度', 480, 180, 960, 'px', 10, 'range' ),
			'ctaLabel'  => self::field( '按钮文字（可选）', 'text', '' ),
			'ctaLink'   => self::field( '按钮链接', 'link', self::LINK ),
		);
	}

	protected function style(): array {
		return self::align() + self::surface();
	}

	public function render( array $s, array $c, Renderer $r ): string {
		$url   = trim( (string) $s['lottieUrl'] );
		$width = max( 180, min( 960, (int) $s['maxWidth'] ) );
		$loop  = '1' === (string) $s['loop'] ? '1' : '0';

		$html  = '<div class="lt-motion-card lt-align-' . esc_attr( $s['align']['pc'] ?? 'center' ) . '">';
		$html .= '<div class="lt-motion-card__stage" style="max-width:' . $width . 'px" data-lt-lottie="' . esc_url( $url ) . '" data-loop="' . $loop . '">';
		$html .= '<div class="lt-motion-card__fallback" aria-hidden="true">'
			. '<div class="lt-motion-orb lt-motion-orb--1"></div>'
			. '<div class="lt-motion-orb lt-motion-orb--2"></div>'
			. '<div class="lt-motion-glass">'
			. Icons::render( 'sparkles', 'lt-motion-glass__icon' )
			. '<span>' . esc_html( '' !== $url ? 'Lottie 动效已绑定' : '流畅矢量动效展位' ) . '</span>'
			. '</div></div>';
		$html .= '</div>';

		if ( '' !== trim( (string) $s['badge'] ) ) {
			$html .= '<span class="lt-motion-card__badge">' . esc_html( (string) $s['badge'] ) . '</span>';
		}
		if ( '' !== trim( (string) $s['title'] ) ) {
			$html .= '<h3 class="lt-motion-card__title">' . esc_html( (string) $s['title'] ) . '</h3>';
		}
		if ( '' !== trim( (string) $s['subtitle'] ) ) {
			$html .= '<p class="lt-motion-card__desc">' . nl2br( esc_html( (string) $s['subtitle'] ) ) . '</p>';
		}
		if ( '' !== trim( (string) $s['ctaLabel'] ) ) {
			$link  = is_array( $s['ctaLink'] ) ? $s['ctaLink'] : self::LINK;
			$attrs = ! empty( $link['url'] ) ? Html::link_attrs( $link ) : 'href="#contact"';
			$html .= '<a class="lt-btn lt-btn--primary" ' . $attrs . '>' . esc_html( (string) $s['ctaLabel'] ) . '</a>';
		}
		$html .= '</div>';

		return $html;
	}
}
