<?php
defined( 'ABSPATH' ) || exit;
$panel = LITHEME_DIR . '/templates/qr-login-panel.php';
$qr_ready = class_exists( '\Litheme\Commerce\QrLogin' ) && \Litheme\Commerce\QrLogin::enabled() && is_readable( $panel );
?>
<?php if ( $qr_ready ) : ?>
	<?php require $panel; ?>
	<div class="lt-auth-alt lt-qr-back">
		<a href="<?php echo esc_url( $view['login'] ); ?>">账号密码登录</a>
		<?php if ( ! empty( $view['phoneLoginUrl'] ) ) : ?><a href="<?php echo esc_url( $view['phoneLoginUrl'] ); ?>">手机号登录</a><?php endif; ?>
	</div>
<?php else : ?>
	<section class="lt-account-auth lt-qr-auth">
		<h1>扫码登录</h1>
		<p class="lt-account-help">使用已登录本站的手机扫描二维码，并在手机上确认登录。</p>
		<div class="lt-account-empty lt-account-empty-sm">
			<?php echo \Litheme\Support\Icons::render( 'qr-code' ); ?>
			<p><?php echo class_exists( '\Litheme\Commerce\QrLogin' ) ? '扫码登录组件暂时不可用，请使用账号密码或手机号登录。' : '扫码登录服务尚未启用，请使用账号密码登录。'; ?></p>
		</div>
		<div class="lt-auth-alt">
			<a href="<?php echo esc_url( $view['login'] ); ?>">账号密码登录</a>
			<?php if ( ! empty( $view['phoneLoginUrl'] ) ) : ?><a href="<?php echo esc_url( $view['phoneLoginUrl'] ); ?>">手机号登录</a><?php endif; ?>
		</div>
	</section>
<?php endif; ?>
