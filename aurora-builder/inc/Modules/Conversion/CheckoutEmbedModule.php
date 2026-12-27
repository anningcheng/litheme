<?php
namespace Litheme\Modules\Conversion;

use Litheme\Commerce\Money;
use Litheme\Core\{AbstractModule, Renderer};
use Litheme\Support\{Html, Icons};

defined( 'ABSPATH' ) || exit;

final class CheckoutEmbedModule extends AbstractModule {
	protected const ID    = 'checkout-embed';
	protected const LABEL = '页内收款卡片';
	protected const ICON  = 'credit-card';

	protected function content(): array {
		$platform = array( 'condition' => array( 'field' => 'payMode', 'op' => 'eq', 'value' => 'platform' ) );
		return array(
			'payMode'         => self::choice(
				'收款模式',
				array(
					'platform' => '站内统一收银台（自动使用本站已开通支付方式，自动结算至钱包）',
					'external' => '外部自定义收款链接（Stripe Payment Link / 第三方链接）',
				),
				'platform'
			),
			'badge'           => self::field( '优惠徽章', 'text', '限时早鸟价' ),
			'title'           => self::field( '商品 / 套餐名称', 'text', 'Pro 专业版 · 年度授权' ),
			'subtitle'        => self::field( '价值说明', 'textarea', '下单后自动交付资料或服务凭证，自动支持本站已开通的微信、支付宝、PayPal、Stripe 与钱包支付。' ),
			'currency'        => self::choice( '标价币种', array( 'CNY' => '¥ 人民币 (国内)', 'USD' => '$ 美元 (外贸)' ), 'CNY' ),
			'price'           => self::field( '现价（未配置套餐时生效）', 'text', '299' ),
			'origPrice'       => self::field( '划线原价（可选）', 'text', '599' ),
			'skus'            => self::repeat( '站内收款套餐', array(
				'title'    => self::field( '套餐名称', 'text', '标准版' ),
				'price'    => self::field( '单价', 'text', '299' ),
				'stock'    => self::number( '限售总量（-1 不限，0 停售）', -1, -1, 999999 ),
				'deadline' => self::field( '停售时间（站点时区，可选）', 'datetime' ),
			), array() ) + $platform + array(
				'max'         => 3,
				'description' => '添加 1–3 档后使用套餐价格。已售和待支付数量按档位序号累计，开售后请勿调换顺序。',
			),
			'couponCode'      => self::field( '优惠码（选填，最多 32 个字母、数字、短横线或下划线）' ) + $platform,
			'couponPercent'   => self::number( '持码减免比例', 10, 1, 99, '%' ) + $platform,
			'cardProductId'   => self::number( '绑定卡密商品 ID（0 不绑定）', 0, 0, 2147483647 ) + $platform + array(
				'description' => '站点管理员在自己的工作空间发布后生效。每份预留一张卡，支付成功后在订单详情发放。',
			),
			'period'          => self::field( '计费周期说明', 'text', '/ 年' ),
			'features'        => self::field( '包含权益（每行一条）', 'list-lines', array(
				array( 'text' => '支持国内与外贸多币种展示', 'checked' => true ),
				array( 'text' => '自动调起本站已开通的安全支付通道', 'checked' => true ),
				array( 'text' => '支付成功后即时在订单页展示交付内容', 'checked' => true ),
			) ),
			'deliveryContent' => self::field( '付款后交付内容（站内收款模式生效，如网盘链接/提取码/联系微信）', 'textarea', '' ),
			'deliveryUrl'     => self::field( '付款后跳转/下载链接（可选）', 'text', '' ),
			'checkoutUrl'     => self::field( '外部收款链接（仅外部链接模式生效）', 'link', self::LINK ),
			'buttonLabel'     => self::field( '购买按钮文字', 'text', '立即下单支付' ),
			'guarantee'       => self::field( '底部保障说明', 'text', '由平台统一安全收银 · 支付后即时交付' ),
		);
	}

	protected function style(): array {
		return self::surface();
	}

	public function prepare_container_settings( array $s, array $raw ): array {
		if ( 'platform' === $s['payMode'] ) {
			foreach ( $s['skus'] as $i => $sku ) {
				if ( '' === trim( $sku['title'] ) || Money::parse( $sku['price'] ) <= 0 ) {
					throw new \InvalidArgumentException( sprintf( '请填写第 %d 档套餐名称和有效单价（最多两位小数）。', $i + 1 ) );
				}
			}
			if ( '' !== $s['couponCode'] && ! preg_match( '/^[A-Za-z0-9_-]{1,32}$/D', $s['couponCode'] ) ) {
				throw new \InvalidArgumentException( '优惠码仅支持 1–32 个字母、数字、短横线或下划线。' );
			}
		}
		return $s;
	}

	/** A local datetime from FieldValidator becomes a single instant for both checkout and countdown. */
	public static function deadline( array $sku ): int {
		if ( empty( $sku['deadline'] ) ) {
			return 0;
		}
		$date = date_create_immutable_from_format( '!Y-m-d\TH:i', $sku['deadline'], wp_timezone() );
		return $date ? $date->getTimestamp() : -1;
	}

	public function render( array $s, array $c, Renderer $r ): string {
		$mode  = 'external' === ( $s['payMode'] ?? 'platform' ) ? 'external' : 'platform';
		$curr  = 'USD' === strtoupper( (string) ( $s['currency'] ?? 'CNY' ) ) ? 'USD' : 'CNY';
		$sym   = 'USD' === $curr ? '$' : '¥';
		$items = is_array( $s['features'] ?? null ) ? $s['features'] : array();
		$link  = is_array( $s['checkoutUrl'] ?? null ) ? $s['checkoutUrl'] : self::LINK;
		$attrs = ! empty( $link['url'] ) ? Html::link_attrs( $link ) : 'href="#pricing"';
		$skus  = 'platform' === $mode ? ( $s['skus'] ?? array() ) : array();
		$price = (string) ( $skus[0]['price'] ?? $s['price'] );

		$html  = '<div class="lt-checkout-card" data-lt-checkout-card="' . esc_attr( (string) $c['id'] ) . '"'
			. ' data-pay-mode="' . esc_attr( $mode ) . '"'
			. ' data-title="' . esc_attr( (string) $s['title'] ) . '"'
			. ' data-currency="' . esc_attr( $curr ) . '"'
			. ' data-price="' . esc_attr( $price ) . '">';
		if ( '' !== trim( (string) $s['badge'] ) ) {
			$html .= '<span class="lt-checkout-card__badge">' . esc_html( (string) $s['badge'] ) . '</span>';
		}
		$html .= '<h3 class="lt-checkout-card__title">' . esc_html( (string) $s['title'] ) . '</h3>';
		if ( '' !== trim( (string) $s['subtitle'] ) ) {
			$html .= '<p class="lt-checkout-card__desc">' . nl2br( esc_html( (string) $s['subtitle'] ) ) . '</p>';
		}
		if ( $skus ) {
			$html .= '<select class="lt-lead-field__input lt-checkout-card__sku" data-lt-sku aria-label="选择套餐">';
			foreach ( $skus as $i => $sku ) {
				$html .= '<option value="' . (int) $i . '" data-price="' . esc_attr( $sku['price'] ) . '" data-deadline="' . self::deadline( $sku ) . '"'
					. ( 0 === (int) $sku['stock'] ? ' disabled' : '' ) . '>'
					. esc_html( $sku['title'] . ' · ' . $sym . $sku['price'] ) . '</option>';
			}
			$html .= '</select><p class="lt-checkout-card__countdown" data-lt-countdown hidden></p>';
		}
		$html .= '<div class="lt-checkout-card__price">'
			. '<span class="lt-checkout-card__sym">' . esc_html( $sym ) . '</span>'
			. '<strong data-lt-price>' . esc_html( $price ) . '</strong>'
			. ( '' !== trim( (string) $s['period'] ) ? '<span class="lt-checkout-card__period">' . esc_html( (string) $s['period'] ) . '</span>' : '' )
			. ( ! $skus && '' !== trim( (string) $s['origPrice'] ) ? '<del>' . esc_html( $sym . (string) $s['origPrice'] ) . '</del>' : '' )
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

		if ( 'platform' === $mode ) {
			if ( isset( $s['couponCode'] ) && '' !== $s['couponCode'] ) {
				$html .= '<input class="lt-lead-field__input lt-checkout-card__coupon" type="text" name="couponCode" maxlength="32" placeholder="优惠码（选填）" aria-label="优惠码" autocomplete="off">';
			}
			$html .= '<div class="lt-checkout-card__inline" data-lt-checkout-inline hidden>'
				. '<input class="lt-lead-field__input" type="email" name="buyerEmail" placeholder="接收订单与交付内容的邮箱 (Email)" autocomplete="email">'
				. '<input class="lt-lead-field__input" type="text" name="buyerName" placeholder="您的称呼（选填）" autocomplete="name">'
				. '</div>'
				. '<button type="button" class="lt-btn lt-btn--primary lt-checkout-card__btn" data-lt-checkout-btn data-lt-track="checkout-embed">'
				. Icons::render( 'credit-card' ) . '<span>' . esc_html( (string) ( $s['buttonLabel'] ?: '立即下单支付' ) ) . '</span></button>'
				. '<div class="lt-lead-form__msg" data-lt-checkout-msg role="status" hidden style="margin-top:10px"></div>';
		} else {
			$html .= '<a class="lt-btn lt-btn--primary lt-checkout-card__btn" data-lt-track="checkout-embed" ' . $attrs . '>'
				. Icons::render( 'credit-card' ) . '<span>' . esc_html( (string) ( $s['buttonLabel'] ?: '立即购买' ) ) . '</span></a>';
		}
		if ( '' !== trim( (string) $s['guarantee'] ) ) {
			$html .= '<p class="lt-checkout-card__note">' . Icons::render( 'shield-check' ) . '<span>' . esc_html( (string) $s['guarantee'] ) . '</span></p>';
		}
		$html .= '</div>';

		return $html;
	}
}
