<?php
defined( 'ABSPATH' ) || exit;
$titles = [ 'login' => '登录', 'register' => '注册账号', 'recover' => '找回密码', 'registered' => '请查收邮件', 'sent' => '请查收邮件' ];
$invite = (string) ( $view['invite'] ?? '' );
$invite_required = ! empty( $view['inviteRequired'] );
?>
<section class="lt-account-auth">
	<h1><?php echo esc_html( $titles[ $section ] ); ?></h1>
	<?php if ( $view['action'] ) : ?>
		<form class="lt-account-form" method="post" action="<?php echo esc_url( $view['action'] ); ?>">
			<input type="hidden" name="redirect_to" value="<?php echo esc_url( $view['redirect'] ); ?>">
			<?php if ( $section === 'login' ) : ?>
				<label>用户名或邮箱<input type="text" name="log" autocomplete="username" required></label>
				<label>密码<input type="password" name="pwd" autocomplete="current-password" required></label>
				<div class="lt-account-actions">
					<label><input type="checkbox" name="rememberme" value="forever"> 记住我</label>
					<a href="<?php echo esc_url( $view['recover'] ); ?>">忘记密码？</a>
				</div>
			<?php elseif ( $section === 'register' ) : ?>
				<p>请使用能接收设置密码邮件的邮箱。</p>
				<label>用户名<input type="text" name="user_login" autocomplete="username" maxlength="60" required></label>
				<label>邮箱<input type="email" name="user_email" autocomplete="email" required></label>
				<label>邀请码<?php echo $invite_required ? '' : '（选填）'; ?><input type="text" name="lt_invite" value="<?php echo esc_attr( $invite ); ?>" autocomplete="off" maxlength="32"<?php echo $invite_required ? ' required' : ''; ?>></label>
				<?php if ( $invite_required ) : ?><p class="lt-account-help">本站需要有效的邀请码才能注册。</p><?php endif; ?>
			<?php else : ?>
				<p>重置密码的链接会发送到账号绑定的邮箱。</p>
				<label>用户名或邮箱<input type="text" name="user_login" autocomplete="username" required></label>
			<?php endif; ?>
			<button class="lt-btn" type="submit"><?php echo $section === 'recover' ? '发送重置链接' : esc_html( $titles[ $section ] ); ?></button>
		</form>
	<?php else : ?>
		<p role="status"><?php echo $section === 'registered' ? '打开注册邮件中的链接设置密码，再回来登录。' : '打开邮件中的链接设置新密码。如果没有收到邮件，请检查垃圾邮件或联系管理员。'; ?></p>
	<?php endif; ?>
	<?php if ( $section === 'login' && ( ! empty( $view['phoneLoginUrl'] ) || ! empty( $view['qrLoginUrl'] ) ) ) : ?>
		<div class="lt-auth-alt">
			<?php if ( ! empty( $view['phoneLoginUrl'] ) ) : ?><a href="<?php echo esc_url( $view['phoneLoginUrl'] ); ?>">手机号登录</a><?php endif; ?>
			<?php if ( ! empty( $view['qrLoginUrl'] ) ) : ?><a href="<?php echo esc_url( $view['qrLoginUrl'] ); ?>">扫码登录</a><?php endif; ?>
		</div>
	<?php endif; ?>
	<?php if ( $section === 'register' && ! empty( $view['phoneRegisterUrl'] ) ) : ?>
		<div class="lt-auth-alt"><a href="<?php echo esc_url( $view['phoneRegisterUrl'] ); ?>">手机号注册</a></div>
	<?php endif; ?>
	<?php if ( $section !== 'login' ) : ?>
		<a class="lt-auth-more" href="<?php echo esc_url( $view['login'] ); ?>">返回登录</a>
	<?php elseif ( $view['register'] ) : ?>
		<a class="lt-auth-more" href="<?php echo esc_url( $view['register'] ); ?>">注册账号</a>
	<?php endif; ?>
</section>
