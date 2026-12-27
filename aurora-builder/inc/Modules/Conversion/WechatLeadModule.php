<?php
namespace Litheme\Modules\Conversion;

use Litheme\Core\{AbstractModule, Renderer};
use Litheme\Support\{Icons, Media};

defined( 'ABSPATH' ) || exit;

final class WechatLeadModule extends AbstractModule {
	protected const ID    = 'wechat-lead';
	protected const LABEL = '微信 / 企微获客卡';
	protected const ICON  = 'qr-code';

	protected function content(): array {
		return array(
			'badge'       => self::field( '顶部标签', 'text', '1 对 1 专属顾问' ),
			'title'       => self::field( '标题', 'text', '扫码添加企业微信，立领行业方案与报价' ),
			'description' => self::field( '说明文案', 'textarea', '长按识别或微信扫一扫二维码，备注「官网咨询」优先通过。' ),
			'qrImage'     => self::field( '微信 / 企微活码图片', 'media', self::MEDIA ),
			'wechatId'    => self::field( '微信号（支持一键复制）', 'text', 'litheme_service' ),
			'buttonLabel' => self::field( '复制按钮文字', 'text', '一键复制微信号' ),
		);
	}

	protected function style(): array {
		return self::surface();
	}

	public function render( array $s, array $c, Renderer $r ): string {
		$qr   = Media::img( $s['qrImage'], (string) $s['title'], array( 'class' => 'lt-wx-lead__img' ) );
		$wxid = trim( (string) $s['wechatId'] );

		$html  = '<div class="lt-wx-lead">';
		$html .= '<div class="lt-wx-lead__qr">' . ( '' !== $qr ? $qr : '<div class="lt-wx-lead__placeholder">' . Icons::render( 'qr-code' ) . '<span>上传企微/微信二维码</span></div>' ) . '</div>';
		$html .= '<div class="lt-wx-lead__body">';
		if ( '' !== trim( (string) $s['badge'] ) ) {
			$html .= '<span class="lt-wx-lead__badge">' . esc_html( (string) $s['badge'] ) . '</span>';
		}
		$html .= '<h3 class="lt-wx-lead__title">' . esc_html( (string) $s['title'] ) . '</h3>';
		if ( '' !== trim( (string) $s['description'] ) ) {
			$html .= '<p class="lt-wx-lead__desc">' . nl2br( esc_html( (string) $s['description'] ) ) . '</p>';
		}
		if ( '' !== $wxid ) {
			$html .= '<div class="lt-wx-lead__copy">'
				. '<code>' . esc_html( $wxid ) . '</code>'
				. '<button type="button" class="lt-btn lt-btn--primary" data-lt-copy-text="' . esc_attr( $wxid ) . '" data-lt-track="wechat-copy">'
				. Icons::render( 'copy' ) . '<span>' . esc_html( (string) ( $s['buttonLabel'] ?: '复制微信号' ) ) . '</span></button>'
				. '</div>';
		}
		$html .= '</div></div>';
		return $html;
	}
}
