<?php
/**
 * QR login panel partial (included by the account page when section=qr).
 *
 * @package Litheme
 */

use Litheme\Commerce\QrLogin;
use Litheme\Core\Account;

defined( 'ABSPATH' ) || exit;

$lt_wechat_tab = class_exists( QrLogin::class ) && QrLogin::wechat_available();
$lt_login_url  = class_exists( Account::class ) ? Account::url( 'login' ) : wp_login_url();
?>
<section class="lt-qr-auth" aria-labelledby="lt-qr-title">
	<header class="lt-qr-intro">
		<h1 id="lt-qr-title">扫码登录</h1>
		<p>使用已登录本站的手机扫描二维码，在手机上确认后即可登录。</p>
	</header>
	<div id="lt-qr-login" class="lt-qr"
		data-generic="1"
		data-wechat="<?php echo $lt_wechat_tab ? '1' : '0'; ?>"
		data-rest="<?php echo esc_url( rest_url( 'litheme/v1/auth/qr' ) ); ?>"
		data-status-url="<?php echo esc_url( rest_url( 'litheme/v1/auth/qr/status' ) ); ?>"
		data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"
		data-login-url="<?php echo esc_url( $lt_login_url ); ?>">
		<div class="lt-qr-head">
			<div class="lt-qr-tabs" role="tablist" aria-label="扫码登录方式">
				<button type="button" class="lt-qr-tab is-active" id="lt-qr-tab-generic" role="tab" aria-selected="true" aria-controls="lt-qr-panel" data-lt-qr-mode="generic">通用扫码</button>
				<?php if ( $lt_wechat_tab ) : ?>
					<button type="button" class="lt-qr-tab" id="lt-qr-tab-wechat" role="tab" aria-selected="false" aria-controls="lt-qr-panel" data-lt-qr-mode="wechat">微信公众号</button>
				<?php endif; ?>
			</div>
			<p class="lt-qr-desc" data-lt-qr-desc>用手机相机或扫码应用扫描二维码，在已登录本站的手机上确认登录。</p>
		</div>
		<div class="lt-qr-stage" id="lt-qr-panel" role="tabpanel" aria-labelledby="lt-qr-tab-generic">
			<div class="lt-qr-code" data-lt-qr-code>
				<span class="lt-qr-code-placeholder" data-lt-qr-placeholder>正在生成二维码…</span>
			</div>
			<div class="lt-qr-side">
				<p class="lt-qr-status" data-lt-qr-status role="status" aria-live="polite">正在准备登录二维码…</p>
				<ol class="lt-qr-steps" data-lt-qr-steps>
					<li>使用手机扫描二维码</li>
					<li>在已登录本站的手机上确认登录</li>
					<li>当前页面将自动登录并跳转</li>
				</ol>
				<div class="lt-qr-actions">
					<button type="button" class="lt-btn lt-qr-refresh" data-lt-qr-refresh disabled>刷新二维码</button>
					<a class="lt-qr-alt" data-lt-qr-login-link href="<?php echo esc_url( $lt_login_url ); ?>">使用账号密码登录</a>
				</div>
				<div class="lt-qr-fallback" data-lt-qr-fallback hidden></div>
			</div>
		</div>
		<noscript>
			<p class="lt-qr-noscript">扫码登录需要启用 JavaScript。<a href="<?php echo esc_url( $lt_login_url ); ?>">使用账号密码登录</a></p>
		</noscript>
	</div>
</section>
