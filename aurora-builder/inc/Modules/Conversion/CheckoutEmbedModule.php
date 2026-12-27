<?php
namespace Litheme\Modules\Conversion;

use Litheme\Core\{AbstractModule, Renderer};
use Litheme\Support\{Html, Icons};

defined( 'ABSPATH' ) || exit;

final class CheckoutEmbedModule extends AbstractModule {
	protected const ID    = 'checkout-embed';
	protected const LABEL = '页内收款卡片';
	protected const ICON  = 'credit-card';

	protected function content(): array {
		return array(
			'badge'       => self::field( '优惠徽章', 'text', '限时早鸟价' ),
			'title'       => self::field( '商品 / 套餐名称', 'text', 'Pro 专业版 · 年度授权' ),
			'subtitle'    => self::field( '价值说明', 'textarea', '下单后自动发货授权码与全套资料包，支持微信、支付宝、Stripe 与 PayPal。' ),
			'currency'    => self::choice( '币种', array( 'CNY' => '¥ 人民币', 'USD' => '$ 美元' ), 'CNY' ),
			'price'       => self::field( '现价', 'text', '299' ),
			'origPrice'   => self::field( '划线原价（可选）', 'text', '599' ),
			'period'      => self::field( '计费周期说明', 'text', '/ 年' ),
			'features'    => self::field( '包含权益（每行一条）', 'list-lines', array(
				array( 'text' => '解锁全部旗舰模板与高级转化模块', 'checked' => true ),
				array( 'text' => '支持绑定独立品牌域名与自动 HTTPS', 'checked' => true ),
				array( 'text' => '14 天无理由退款保障', 'checked' => true ),
			) ),
			'checkoutUrl' => self::field( '收款链接（支持 Stripe Payment Link / 商城商品页 / 自定义链接）', 'link', self::LINK ),
			'buttonLabel' => self::field( '购买按钮文字', 'text', '立即下单解锁' ),
			'guarantee'   => self::field( '底部保障说明', 'text', 'SSL 安全加密结账 · 自动即时交付' ),
		);
	}

	protected function style(): array {
		return self::surface();
	}

	public function render( array $s, array $c, Renderer $r ): string {
		$sym   = 'USD' === ( $s['currency'] ?? 'CNY' ) ? '$' : '¥';
		$items = is_array( $s['features'] ?? null ) ? $s['features'] : array();
		$link  = is_array( $s['checkoutUrl'] ?? null ) ? $s['checkoutUrl'] : self::LINK;
		$attrs = ! empty( $link['url'] ) ? Html::link_attrs( $link ) : 'href="#pricing"';

		$html  = '<div class="lt-checkout-card">';
		if ( '' !== trim( (string) $s['badge'] ) ) {
			$html .= '<span class="lt-checkout-card__badge">' . esc_html( (string) $s['badge'] ) . '</span>';
		}
		$html .= '<h3 class="lt-checkout-card__title">' . esc_html( (string) $s['title'] ) . '</h3>';
		if ( '' !== trim( (string) $s['subtitle'] ) ) {
			$html .= '<p class="lt-checkout-card__desc">' . nl2br( esc_html( (string) $s['subtitle'] ) ) . '</p>';
		}
		$html .= '<div class="lt-checkout-card__price">'
			. '<span class="lt-checkout-card__sym">' . esc_html( $sym ) . '</span>'
			. '<strong>' . esc_html( (string) $s['price'] ) . '</strong>'
			. ( '' !== trim( (string) $s['period'] ) ? '<span class="lt-checkout-card__period">' . esc_html( (string) $s['period'] ) . '</span>' : '' )
			. ( '' !== trim( (string) $s['origPrice'] ) ? '<del>' . esc_html( $sym . (string) $s['origPrice'] ) . '</del>' : '' )
			. '</div>';

		if ( $items ) {
			$html .= '<ul class="lt-checkout-card__list">';
			foreach ( $items as $row ) {
				if ( '' === trim( (string) ( $row['text'] ?? '' ) ) ) {
					continue;
				}
				$html .= '<li>' . Icons::render( 'check' ) . '<span>' . esc_html( (string) $row['text'] ) . '</span></li>';
			}
			$html .= '</ul>';
		}

		$html .= '<a class="lt-btn lt-btn--primary lt-checkout-card__btn" data-lt-track="checkout-embed" ' . $attrs . '>'
			. Icons::render( 'credit-card' ) . '<span>' . esc_html( (string) ( $s['buttonLabel'] ?: '立即购买' ) ) . '</span></a>';
		if ( '' !== trim( (string) $s['guarantee'] ) ) {
			$html .= '<p class="lt-checkout-card__note">' . Icons::render( 'shield-check' ) . '<span>' . esc_html( (string) $s['guarantee'] ) . '</span></p>';
		}
		$html .= '</div>';

		return $html;
	}
}
