<?php
namespace Litheme\Modules\Conversion;

use Litheme\Core\{AbstractModule, Renderer};
use Litheme\Support\Icons;

defined( 'ABSPATH' ) || exit;

final class LeadFormModule extends AbstractModule {
	protected const ID    = 'lead-form';
	protected const LABEL = '多步留资表单';
	protected const ICON  = 'inbox';

	protected function content(): array {
		return array(
			'title'          => self::field( '表单标题', 'text', '预约专属增长方案' ),
			'subtitle'       => self::field( '副标题', 'textarea', '留下联系方式，我们的顾问将在 30 分钟内为你提供定制报价与案例演示。' ),
			'multiStep'      => self::field( '启用两步分步表单（提高填写率）', 'toggle', '0' ),
			'fields'         => self::repeat(
				'表单字段',
				array(
					'label'       => self::field( '字段标签', 'text', '称呼' ),
					'name'        => self::field( '字段标识', 'text', 'name' ),
					'fieldType'   => self::choice( '类型', array( 'text' => '文本', 'email' => '邮箱', 'phone' => '手机号', 'textarea' => '多行说明', 'select' => '下拉选择' ), 'text', 'select' ),
					'placeholder' => self::field( '占位提示', 'text', '' ),
					'options'     => self::field( '下拉选项（逗号分隔）', 'text', '' ),
					'step'        => self::choice( '所属步骤', array( '1' => '第 1 步', '2' => '第 2 步' ), '1' ),
					'required'    => self::field( '必填', 'toggle', '1' ),
				),
				array(
					array( 'label' => '您的称呼', 'name' => 'name', 'fieldType' => 'text', 'placeholder' => '请输入姓名或称呼', 'step' => '1', 'required' => '1' ),
					array( 'label' => '工作邮箱', 'name' => 'email', 'fieldType' => 'email', 'placeholder' => 'name@company.com', 'step' => '1', 'required' => '1' ),
					array( 'label' => '联系电话 / 微信', 'name' => 'phone', 'fieldType' => 'phone', 'placeholder' => '选填，方便快速对接', 'step' => '2', 'required' => '0' ),
					array( 'label' => '需求说明', 'name' => 'message', 'fieldType' => 'textarea', 'placeholder' => '简述您的业务场景或目标', 'step' => '2', 'required' => '0' ),
				),
				1
			),
			'submitLabel'    => self::field( '提交按钮文字', 'text', '立即免费获取方案' ),
			'successMessage' => self::field( '提交成功提示', 'text', '已收到您的信息！我们将在 1 个工作日内与您联系。' ),
			'redirectUrl'    => self::field( '提交后跳转链接（可选）', 'url', '' ),
			'downloadUrl'    => self::field( '提交后解锁资料下载链接（可选）', 'url', '' ),
			'autoReply'      => self::field( '向访客自动发送确认邮件', 'toggle', '0', array(
				'description' => '请添加类型为「邮箱」的字段。发布后，确认邮件会附上上方的资料下载链接。',
			) ),
			'replyMessage'   => self::field( '邮件正文（可填写预约确认信息）', 'textarea', '', array(
				'condition'   => array( 'field' => 'autoReply', 'op' => 'eq', 'value' => '1' ),
				'description' => '留空使用提交成功提示，最多发送 1000 字。',
			) ),
			'privacyNote'    => self::field( '隐私承诺说明', 'text', '我们严格保护您的隐私，绝不向第三方泄露联系方式。' ),
		);
	}

	protected function style(): array {
		return self::surface();
	}

	public function render( array $s, array $c, Renderer $r ): string {
		$fields     = is_array( $s['fields'] ?? null ) ? $s['fields'] : array();
		$multi_step = '1' === (string) ( $s['multiStep'] ?? '0' );
		$step1      = array();
		$step2      = array();
		foreach ( $fields as $f ) {
			if ( $multi_step && '2' === (string) ( $f['step'] ?? '1' ) ) {
				$step2[] = $f;
			} else {
				$step1[] = $f;
			}
		}
		if ( ! $step2 ) {
			$multi_step = false;
		}

		$render_field = static function ( array $f, int $idx ) use ( $c ): string {
			$name = sanitize_key( (string) ( $f['name'] ?? '' ) );
			if ( '' === $name ) {
				$name = 'field_' . $idx;
			}
			$label = (string) ( $f['label'] ?? $name );
			$type  = (string) ( $f['fieldType'] ?? 'text' );
			$ph    = (string) ( $f['placeholder'] ?? '' );
			$req   = '1' === (string) ( $f['required'] ?? '0' ) ? ' required' : '';

			$id   = esc_attr( 'lt-field-' . $c['id'] . '-' . $idx );
			$out  = '<div class="lt-lead-field">';
			$out .= '<label for="' . $id . '" class="lt-lead-field__label">' . esc_html( $label ) . ( $req ? ' <em>*</em>' : '' ) . '</label>';
			$attrs = ' id="' . $id . '" class="lt-lead-field__input" name="' . esc_attr( $name ) . '"' . $req;
			if ( 'textarea' === $type ) {
				$out .= '<textarea' . $attrs . ' rows="3" maxlength="1000" placeholder="' . esc_attr( $ph ) . '"></textarea>';
			} elseif ( 'select' === $type ) {
				$opts = array_filter( array_map( 'trim', explode( ',', (string) ( $f['options'] ?? '' ) ) ) );
				$out .= '<select' . $attrs . '>';
				$out .= '<option value="">' . esc_html( $ph ?: '请选择' ) . '</option>';
				foreach ( $opts as $opt ) {
					$out .= '<option value="' . esc_attr( $opt ) . '">' . esc_html( $opt ) . '</option>';
				}
				$out .= '</select>';
			} else {
				$html_type = match ( $type ) {
					'email' => 'email',
					'phone' => 'tel',
					default => 'text',
				};
				$out .= '<input' . $attrs . ' type="' . $html_type . '" maxlength="1000" placeholder="' . esc_attr( $ph ) . '">';
			}
			return $out . '</div>';
		};

		$html  = '<div class="lt-lead-card" data-lt-lead-form="' . esc_attr( (string) $c['id'] ) . '"'
			. ' data-multi-step="' . ( $multi_step ? '1' : '0' ) . '"'
			. ' data-success="' . esc_attr( (string) $s['successMessage'] ) . '"'
			. ' data-redirect="' . esc_url( (string) $s['redirectUrl'] ) . '"'
			. ' data-download="' . esc_url( (string) $s['downloadUrl'] ) . '">';

		if ( '' !== trim( (string) $s['title'] ) ) {
			$html .= '<h3 class="lt-lead-card__title">' . esc_html( (string) $s['title'] ) . '</h3>';
		}
		if ( '' !== trim( (string) $s['subtitle'] ) ) {
			$html .= '<p class="lt-lead-card__desc">' . nl2br( esc_html( (string) $s['subtitle'] ) ) . '</p>';
		}
		if ( $multi_step ) {
			$html .= '<div class="lt-lead-progress" aria-hidden="true"><span class="is-active" data-step-dot="1">1. 基础信息</span><span data-step-dot="2">2. 完善需求</span></div>';
		}

		$html .= '<form class="lt-lead-form" method="post" novalidate>';
		$html .= '<input type="text" name="_lt_hp" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;opacity:0;height:0;width:0" aria-hidden="true">';

		$html .= '<div class="lt-lead-step" data-step-pane="1">';
		foreach ( $step1 as $i => $f ) {
			$html .= $render_field( $f, $i );
		}
		if ( $multi_step ) {
			$html .= '<button type="button" class="lt-btn lt-btn--primary lt-lead-form__btn" data-lt-step-next>下一步 →</button>';
		} else {
			$html .= '<button type="submit" class="lt-btn lt-btn--primary lt-lead-form__btn" data-lt-track="lead-submit">'
				. Icons::render( 'send' ) . '<span>' . esc_html( (string) ( $s['submitLabel'] ?: '立即提交' ) ) . '</span></button>';
		}
		$html .= '</div>';

		if ( $multi_step ) {
			$html .= '<div class="lt-lead-step" data-step-pane="2" hidden>';
			foreach ( $step2 as $i => $f ) {
				$html .= $render_field( $f, $i + 100 );
			}
			$html .= '<div class="lt-lead-step__actions">'
				. '<button type="button" class="lt-btn lt-btn--outline" data-lt-step-prev>← 上一步</button>'
				. '<button type="submit" class="lt-btn lt-btn--primary lt-lead-form__btn" data-lt-track="lead-submit">'
				. Icons::render( 'send' ) . '<span>' . esc_html( (string) ( $s['submitLabel'] ?: '立即提交' ) ) . '</span></button>'
				. '</div></div>';
		}

		$html .= '<div class="lt-lead-form__msg" data-lt-form-msg role="status" hidden></div>';
		if ( '' !== trim( (string) $s['privacyNote'] ) ) {
			$html .= '<p class="lt-lead-card__note">' . Icons::render( 'shield-check' ) . '<span>' . esc_html( (string) $s['privacyNote'] ) . '</span></p>';
		}
		$html .= '</form></div>';

		return $html;
	}
}
