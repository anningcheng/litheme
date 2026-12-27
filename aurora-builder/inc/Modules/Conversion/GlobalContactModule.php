<?php
namespace Litheme\Modules\Conversion;

use Litheme\Core\{AbstractModule, Renderer};
use Litheme\Support\Icons;

defined( 'ABSPATH' ) || exit;

final class GlobalContactModule extends AbstractModule {
	protected const ID    = 'global-contact';
	protected const LABEL = '海外获客 (WhatsApp/预约)';
	protected const ICON  = 'globe';

	protected function content(): array {
		return array(
			'title'           => self::field( '标题', 'text', 'Talk Directly With Our Global Team' ),
			'subtitle'        => self::field( '副标题', 'textarea', 'Instant WhatsApp reply or book a 15-minute live discovery call in your timezone.' ),
			'whatsappNumber'  => self::field( 'WhatsApp 号码（含国际区号，如 8613800138000）', 'text', '' ),
			'whatsappMessage' => self::field( 'WhatsApp 预填消息', 'text', 'Hi! I would like to learn more about your product.' ),
			'whatsappLabel'   => self::field( 'WhatsApp 按钮文字', 'text', 'Chat on WhatsApp' ),
			'bookingUrl'      => self::field( 'Calendly / Cal.com 预约链接', 'url', '' ),
			'bookingLabel'    => self::field( '预约按钮文字', 'text', 'Book a Live Demo' ),
			'email'           => self::field( '商务邮箱（可选）', 'text', '' ),
		);
	}

	protected function style(): array {
		return self::align() + self::surface();
	}

	public function render( array $s, array $c, Renderer $r ): string {
		$wa_num = preg_replace( '/\D+/', '', (string) $s['whatsappNumber'] );
		$wa_msg = rawurlencode( (string) $s['whatsappMessage'] );
		$wa_url = '' !== $wa_num ? 'https://wa.me/' . $wa_num . ( '' !== $wa_msg ? '?text=' . $wa_msg : '' ) : '';
		$book   = trim( (string) $s['bookingUrl'] );
		$email  = sanitize_email( trim( (string) $s['email'] ) );

		$html  = '<div class="lt-global-contact lt-align-' . esc_attr( $s['align']['pc'] ?? 'center' ) . '">';
		if ( '' !== trim( (string) $s['title'] ) ) {
			$html .= '<h3 class="lt-global-contact__title">' . esc_html( (string) $s['title'] ) . '</h3>';
		}
		if ( '' !== trim( (string) $s['subtitle'] ) ) {
			$html .= '<p class="lt-global-contact__desc">' . nl2br( esc_html( (string) $s['subtitle'] ) ) . '</p>';
		}
		$html .= '<div class="lt-global-contact__actions">';
		if ( '' !== $wa_url ) {
			$html .= '<a class="lt-btn lt-btn--wa" href="' . esc_url( $wa_url ) . '" target="_blank" rel="noopener noreferrer" data-lt-track="whatsapp-chat">'
				. Icons::render( 'message-circle' ) . '<span>' . esc_html( (string) ( $s['whatsappLabel'] ?: 'Chat on WhatsApp' ) ) . '</span></a>';
		}
		if ( '' !== $book ) {
			$html .= '<a class="lt-btn lt-btn--primary" href="' . esc_url( $book ) . '" target="_blank" rel="noopener noreferrer" data-lt-track="calendly-book">'
				. Icons::render( 'calendar' ) . '<span>' . esc_html( (string) ( $s['bookingLabel'] ?: 'Book a Demo' ) ) . '</span></a>';
		}
		if ( '' !== $email ) {
			$html .= '<a class="lt-btn lt-btn--outline" href="mailto:' . esc_attr( $email ) . '" data-lt-track="email-click">'
				. Icons::render( 'mail' ) . '<span>' . esc_html( $email ) . '</span></a>';
		}
		if ( '' === $wa_url && '' === $book && '' === $email ) {
			$html .= '<span style="font-size:13px;opacity:.65">请在右侧配置 WhatsApp 号码、Calendly 链接或邮箱</span>';
		}
		$html .= '</div></div>';
		return $html;
	}
}
