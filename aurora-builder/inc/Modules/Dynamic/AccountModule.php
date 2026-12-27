<?php
namespace Litheme\Modules\Dynamic;

use Litheme\Core\{AbstractModule,Account,Renderer};
use Litheme\Support\Icons;

final class AccountModule extends AbstractModule {
	protected const ID = 'account';
	protected const LABEL = '用户中心';
	protected const ICON = 'user';

	protected function content(): array {
		return [
			'guest' => self::field( '未登录按钮文字', 'text', '登录' ),
			'member' => self::field( '已登录按钮文字', 'text', '我的个人中心' ),
			'icon' => self::field( '图标', 'icon', 'user' ),
		];
	}

	protected function style(): array {
		return self::align();
	}

	public function render( array $s, array $c, Renderer $r ): string {
		$text = is_user_logged_in() ? ( $s['member'] ?: '我的个人中心' ) : ( $s['guest'] ?: '登录' );
		return '<a class="lt-btn" href="' . esc_url( Account::entry_url() ) . '">' . Icons::render( $s['icon'] ) . esc_html( $text ) . '</a>';
	}
}
