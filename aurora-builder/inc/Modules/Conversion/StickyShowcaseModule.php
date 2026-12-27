<?php
namespace Litheme\Modules\Conversion;

use Litheme\Core\{AbstractModule, Renderer};
use Litheme\Support\{Icons, Media};

defined( 'ABSPATH' ) || exit;

final class StickyShowcaseModule extends AbstractModule {
	protected const ID    = 'sticky-showcase';
	protected const LABEL = '粘性分屏讲解';
	protected const ICON  = 'panels-top-left';

	protected function content(): array {
		return self::heading() + array(
			'items' => self::repeat(
				'分屏步骤',
				array(
					'eyebrow'   => self::field( '步骤标签', 'text', 'STEP 01' ),
					'title'     => self::field( '标题' ),
					'text'      => self::field( '详细说明', 'textarea' ),
					'highlight' => self::field( '核心指标/亮点', 'text', '' ),
					'image'     => self::field( '展示图片', 'media', self::MEDIA ),
				),
				array(
					array(
						'eyebrow'   => '01 · 智能搭建',
						'title'     => '几分钟生成高质感转化结构',
						'text'      => '选择行业模板或输入一句话，自动生成首屏、卖点、背书与定价区块，彻底告别从零排版。',
						'highlight' => '搭建效率提升 10×',
					),
					array(
						'eyebrow'   => '02 · 品牌视觉',
						'title'     => 'Design Tokens 一键全页换肤',
						'text'      => '主色、字体、圆角与深浅模式全局联动，自动校对对比度，始终保持大厂官网级质感。',
						'highlight' => 'WCAG AA 自动对比度',
					),
					array(
						'eyebrow'   => '03 · 全球极速',
						'title'     => '静态编译发布，打开即成交',
						'text'      => '一键输出精简静态页面至全球边缘节点，移动端秒开不流失任何广告点击流量。',
						'highlight' => '首屏 < 300ms',
					),
				),
				1
			),
		);
	}

	protected function style(): array {
		return array(
			'mediaSide' => self::choice( '展示图位置', array( 'right' => '右侧吸顶', 'left' => '左侧吸顶' ), 'right' ),
		) + self::surface();
	}

	public function render( array $s, array $c, Renderer $r ): string {
		$items = is_array( $s['items'] ?? null ) ? $s['items'] : array();
		if ( ! $items ) {
			return '';
		}
		$side = 'left' === ( $s['mediaSide'] ?? 'right' ) ? 'left' : 'right';

		$head = '';
		if ( '' !== trim( (string) $s['title'] ) || '' !== trim( (string) $s['subtitle'] ) ) {
			$head .= '<div class="lt-sticky-show__head">';
			if ( '' !== trim( (string) $s['title'] ) ) {
				$head .= '<h2>' . esc_html( (string) $s['title'] ) . '</h2>';
			}
			if ( '' !== trim( (string) $s['subtitle'] ) ) {
				$head .= '<p>' . esc_html( (string) $s['subtitle'] ) . '</p>';
			}
			$head .= '</div>';
		}

		$steps  = '';
		$frames = '';
		foreach ( array_values( $items ) as $idx => $row ) {
			$active = 0 === $idx ? ' is-active' : '';
			$steps .= '<article class="lt-sticky-step' . $active . '" data-lt-sticky-step="' . $idx . '" tabindex="0">';
			if ( '' !== trim( (string) ( $row['eyebrow'] ?? '' ) ) ) {
				$steps .= '<span class="lt-sticky-step__eyebrow">' . esc_html( (string) $row['eyebrow'] ) . '</span>';
			}
			$steps .= '<h3 class="lt-sticky-step__title">' . esc_html( (string) ( $row['title'] ?? '' ) ) . '</h3>';
			if ( '' !== trim( (string) ( $row['text'] ?? '' ) ) ) {
				$steps .= '<p class="lt-sticky-step__text">' . nl2br( esc_html( (string) $row['text'] ) ) . '</p>';
			}
			if ( '' !== trim( (string) ( $row['highlight'] ?? '' ) ) ) {
				$steps .= '<div class="lt-sticky-step__pill">' . Icons::render( 'check' ) . '<span>' . esc_html( (string) $row['highlight'] ) . '</span></div>';
			}
			$steps .= '</article>';

			$img     = Media::img( $row['image'] ?? self::MEDIA, (string) ( $row['title'] ?? '' ) );
			$frames .= '<figure class="lt-sticky-frame' . $active . '" data-lt-sticky-frame="' . $idx . '">';
			if ( '' !== $img ) {
				$frames .= $img;
			} else {
				$frames .= '<div class="lt-sticky-frame__mock">'
					. '<div class="lt-sticky-frame__dots"><span></span><span></span><span></span></div>'
					. '<div class="lt-sticky-frame__body">'
					. '<span class="lt-sticky-frame__eyebrow">' . esc_html( (string) ( $row['eyebrow'] ?: '0' . ( $idx + 1 ) ) ) . '</span>'
					. '<strong>' . esc_html( (string) ( $row['title'] ?? '' ) ) . '</strong>'
					. ( ! empty( $row['highlight'] ) ? '<em>' . esc_html( (string) $row['highlight'] ) . '</em>' : '' )
					. '</div></div>';
			}
			$frames .= '</figure>';
		}

		return '<div class="lt-sticky-show lt-sticky-show--' . $side . '" data-lt-sticky-showcase>'
			. $head
			. '<div class="lt-sticky-show__grid">'
			. '<div class="lt-sticky-show__steps">' . $steps . '</div>'
			. '<div class="lt-sticky-show__stage"><div class="lt-sticky-show__pin">' . $frames . '</div></div>'
			. '</div></div>';
	}
}
