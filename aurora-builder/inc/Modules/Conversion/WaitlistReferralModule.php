<?php
namespace Litheme\Modules\Conversion;

use Litheme\Core\{AbstractModule, Renderer};
use Litheme\Support\Icons;

defined( 'ABSPATH' ) || exit;

final class WaitlistReferralModule extends AbstractModule {
	protected const ID    = 'waitlist-referral';
	protected const LABEL = '裂变排队预约';
	protected const ICON  = 'gift';

	protected function content(): array {
		return array(
			'badge'       => self::field( '顶部徽章', 'text', 'LIMITED EARLY ACCESS' ),
			'title'       => self::field( '标题', 'text', '加入创始内测名单，邀请好友提前解锁' ),
			'subtitle'    => self::field( '说明文案', 'textarea', '留下邮箱或手机号即可锁定早鸟资格，每成功邀请 1 位好友排名提前 20 位。' ),
			'placeholder' => self::field( '输入框提示', 'text', '输入工作邮箱或手机号...' ),
			'buttonLabel' => self::field( '预约按钮文字', 'text', '抢占内测席位' ),
			'rewardText'  => self::field( '裂变激励规则说明', 'text', '邀请 3 位好友即可解锁 50% 永久创始折扣' ),
		);
	}

	protected function style(): array {
		return self::surface();
	}

	public function render( array $s, array $c, Renderer $r ): string {
		$html  = '<div class="lt-waitlist-card" data-lt-waitlist="' . esc_attr( (string) $c['id'] ) . '">';
		if ( '' !== trim( (string) $s['badge'] ) ) {
			$html .= '<span class="lt-waitlist-card__badge">' . esc_html( (string) $s['badge'] ) . '</span>';
		}
		$html .= '<h3 class="lt-waitlist-card__title">' . esc_html( (string) $s['title'] ) . '</h3>';
		if ( '' !== trim( (string) $s['subtitle'] ) ) {
			$html .= '<p class="lt-waitlist-card__desc">' . nl2br( esc_html( (string) $s['subtitle'] ) ) . '</p>';
		}
		$html .= '<form class="lt-waitlist-form" novalidate>'
			. '<input type="text" name="_lt_hp" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;opacity:0;height:0;width:0" aria-hidden="true">'
			. '<input class="lt-lead-field__input" type="text" name="contact" required placeholder="' . esc_attr( (string) $s['placeholder'] ) . '">'
			. '<button type="submit" class="lt-btn lt-btn--primary" data-lt-track="waitlist-join">'
			. Icons::render( 'rocket' ) . '<span>' . esc_html( (string) ( $s['buttonLabel'] ?: '立即预约' ) ) . '</span></button>'
			. '</form>';

		if ( '' !== trim( (string) $s['rewardText'] ) ) {
			$html .= '<div class="lt-waitlist-card__reward">' . Icons::render( 'gift' ) . '<span>' . esc_html( (string) $s['rewardText'] ) . '</span></div>';
		}

		$html .= '<div class="lt-waitlist-share" data-lt-waitlist-share hidden>'
			. '<strong>🎉 已成功锁定席位！分享下方专属链接加速排队：</strong>'
			. '<div class="lt-waitlist-share__row"><code data-lt-ref-link></code>'
			. '<button type="button" class="lt-btn lt-btn--primary" data-lt-ref-copy>复制专属链接</button></div>'
			. '</div>';

		$html .= '</div>';
		return $html;
	}
}
