<?php
defined( 'ABSPATH' ) || exit;
$is_register = $section === 'register_phone';
$title = $is_register ? '手机号注册' : '手机号登录';
$invite = (string) ( $view['invite'] ?? '' );
$invite_required = ! empty( $view['inviteRequired'] );
$feedback = $view['feedback'] ?? null;
?>
<section class="lt-account-auth lt-phone-auth">
	<h1><?php echo esc_html( $title ); ?></h1>
	<p class="lt-account-help"><?php echo $is_register ? '使用手机号和短信验证码创建账号。' : '使用已注册的手机号和短信验证码登录。'; ?></p>
	<?php if ( $feedback ) : ?>
		<p class="lt-account-feedback" role="<?php echo $feedback['error'] ? 'alert' : 'status'; ?>"><?php echo esc_html( $feedback['text'] ); ?></p>
	<?php endif; ?>
	<form class="lt-account-form lt-phone-form" method="post" action="<?php echo esc_url( $view['action'] ); ?>" data-lt-phone-form>
		<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( $view['nonce'] ); ?>">
		<input type="hidden" name="return_to" value="<?php echo esc_attr( $view['return_to'] ); ?>">
		<?php if ( $is_register ) : ?>
			<label>用户名<input type="text" name="username" value="<?php echo esc_attr( $view['username'] ); ?>" autocomplete="username" maxlength="60" required></label>
			<label>邮箱（选填）<input type="email" name="email" value="<?php echo esc_attr( $view['email'] ); ?>" autocomplete="email"></label>
			<label>密码<input type="password" name="password" autocomplete="new-password" minlength="8" maxlength="128" required></label>
			<p class="lt-account-help">密码至少 8 个字符，建议混合使用字母和数字。</p>
		<?php endif; ?>
		<label>手机号<input type="tel" name="phone" value="<?php echo esc_attr( $view['phone'] ); ?>" autocomplete="tel" inputmode="tel" maxlength="20" placeholder="例如 13800138000" required></label>
		<div class="lt-field">
			<label for="lt-phone-code">验证码</label>
			<div class="lt-code-row">
				<input id="lt-phone-code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="6 位数字">
				<button type="submit" name="lt_action" value="send_code" class="lt-btn lt-btn-ghost" formnovalidate data-lt-send-code>获取验证码</button>
			</div>
			<small>验证码 5 分钟内有效；未收到可稍后重试。</small>
		</div>
		<p class="lt-account-help lt-code-status" data-lt-code-status role="status" aria-live="polite"></p>
		<?php if ( $is_register ) : ?>
			<label>邀请码<?php echo $invite_required ? '' : '（选填）'; ?><input type="text" name="lt_invite" value="<?php echo esc_attr( $invite ); ?>" autocomplete="off" maxlength="32"<?php echo $invite_required ? ' required' : ''; ?>></label>
			<?php if ( $invite_required ) : ?><p class="lt-account-help">本站需要有效的邀请码才能注册。</p><?php endif; ?>
		<?php endif; ?>
		<button class="lt-btn" type="submit" name="lt_action" value="<?php echo $is_register ? 'register' : 'login'; ?>"><?php echo $is_register ? '注册并登录' : '登录'; ?></button>
	</form>
	<div class="lt-auth-alt">
		<a href="<?php echo esc_url( $view['login'] ); ?>">账号密码登录</a>
		<?php if ( $is_register && ! empty( $view['register'] ) ) : ?><a href="<?php echo esc_url( $view['register'] ); ?>">邮箱注册</a><?php endif; ?>
		<?php if ( ! $is_register && ! empty( $view['phoneRegisterUrl'] ) ) : ?><a href="<?php echo esc_url( $view['phoneRegisterUrl'] ); ?>">手机号注册</a><?php endif; ?>
		<?php if ( ! empty( $view['qrLoginUrl'] ) ) : ?><a href="<?php echo esc_url( $view['qrLoginUrl'] ); ?>">扫码登录</a><?php endif; ?>
	</div>
</section>
<?php require __DIR__ . '/phone-script.php'; ?>
