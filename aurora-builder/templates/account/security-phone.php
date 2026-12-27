<?php
defined( 'ABSPATH' ) || exit;
if ( empty( $view['phoneEnabled'] ) ) return;
$current = (string) ( $view['phone'] ?? '' );
$masked = (string) ( $view['phoneMasked'] ?? '' );
$draft = (string) ( $view['phoneDraft'] ?? '' );
?>
<section class="lt-security-phone">
	<h2>手机号绑定</h2>
	<p class="lt-account-help">
		<?php if ( $current !== '' ) : ?>
			当前绑定：<strong><?php echo esc_html( $masked !== '' ? $masked : $current ); ?></strong>（<?php echo esc_html( $current ); ?>）
		<?php else : ?>
			当前尚未绑定手机号。
		<?php endif; ?>
	</p>
	<form class="lt-account-form" method="post" action="<?php echo esc_url( $view['action'] ); ?>" data-lt-phone-form>
		<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( $view['nonce'] ); ?>">
		<label>手机号<input type="tel" name="phone" value="<?php echo esc_attr( $draft ); ?>" autocomplete="tel" inputmode="tel" maxlength="20" placeholder="例如 13800138000" required></label>
		<div class="lt-field">
			<label for="lt-bind-code">验证码</label>
			<div class="lt-code-row">
				<input id="lt-bind-code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="6 位数字">
				<button type="submit" name="lt_action" value="send_phone_code" class="lt-btn lt-btn-ghost" formnovalidate data-lt-send-code>获取验证码</button>
			</div>
			<small>绑定后可使用手机号登录；验证码 5 分钟内有效。</small>
		</div>
		<p class="lt-account-help lt-code-status" data-lt-code-status role="status" aria-live="polite"></p>
		<button class="lt-btn" type="submit" name="lt_action" value="bind_phone">绑定手机号</button>
	</form>
</section>
<?php require __DIR__ . '/phone-script.php'; ?>
