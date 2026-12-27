<?php
/**
 * Standalone `?lt_qr=TOKEN` login confirmation page (rendered for logged-in users).
 *
 * @package Litheme
 */

use Litheme\Core\Account;

defined( 'ABSPATH' ) || exit;

$lt_token  = isset( $GLOBALS['lt_qr_token'] ) && is_string( $GLOBALS['lt_qr_token'] ) ? $GLOBALS['lt_qr_token'] : '';
$lt_result = isset( $GLOBALS['lt_qr_result'] ) && is_array( $GLOBALS['lt_qr_result'] ) ? $GLOBALS['lt_qr_result'] : null;
$lt_user   = wp_get_current_user();
$lt_has_user = $lt_user instanceof WP_User && $lt_user->exists();
$lt_name   = $lt_has_user ? wp_specialchars_decode( $lt_user->display_name, ENT_QUOTES ) : '';
$lt_avatar = $lt_has_user && get_option( 'show_avatars' ) ? (string) get_avatar_url( $lt_user->ID, [ 'size' => 96 ] ) : '';

$lt_state = 'invalid';
if ( preg_match( '/^[a-f0-9]{32}$/D', $lt_token ) ) {
	$lt_qr = get_transient( 'lt_qr_' . sha1( $lt_token ) );
	if ( is_array( $lt_qr ) ) {
		if ( ( $lt_qr['status'] ?? '' ) === 'pending' ) {
			$lt_state = 'pending';
		} elseif ( ( $lt_qr['status'] ?? '' ) === 'confirmed' ) {
			$lt_state = 'confirmed';
		}
	}
}
$lt_ok    = is_array( $lt_result ) && ! empty( $lt_result['ok'] );
$lt_error = is_array( $lt_result ) && empty( $lt_result['ok'] ) ? (string) ( $lt_result['message'] ?? '操作失败，请稍后重试。' ) : '';
$lt_post  = add_query_arg( 'lt_qr', $lt_token, home_url( '/' ) );
$lt_home  = Account::url();
$lt_qr_url = Account::url( 'qr' );

get_header();
?>
<div class="container wrap lt-qr-confirm-wrap">
	<section class="lt-qr-confirm" aria-labelledby="lt-qr-confirm-title">
		<?php if ( $lt_ok ) : ?>
			<div class="lt-qr-confirm-icon is-ok" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
			</div>
			<h1 id="lt-qr-confirm-title">登录已确认</h1>
			<p class="lt-qr-confirm-lead"><?php echo esc_html( (string) ( $lt_result['message'] ?? '登录已确认，请回到原设备继续操作。' ) ); ?></p>
			<p class="lt-qr-confirm-note">原设备上的网页会自动完成登录并跳转，你可以关闭此页面。</p>
			<div class="lt-qr-confirm-actions">
				<a class="lt-btn" href="<?php echo esc_url( $lt_home ); ?>">进入用户中心</a>
				<a class="lt-qr-alt" href="<?php echo esc_url( home_url( '/' ) ); ?>">返回首页</a>
			</div>
		<?php elseif ( $lt_state === 'pending' ) : ?>
			<div class="lt-qr-confirm-icon" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="4" width="6" height="6" rx="1"/><rect x="14" y="4" width="6" height="6" rx="1"/><rect x="4" y="14" width="6" height="6" rx="1"/><path d="M14 14h3v3h-3zM17 17h3v3h-3z"/></svg>
			</div>
			<h1 id="lt-qr-confirm-title">确认登录</h1>
			<p class="lt-qr-confirm-lead">请确认这是你本人的操作。确认后，扫描二维码的设备将自动登录你的账号。</p>
			<?php if ( $lt_error !== '' ) : ?>
				<p class="lt-qr-confirm-alert" role="alert"><?php echo esc_html( $lt_error ); ?></p>
			<?php endif; ?>
			<?php if ( $lt_has_user ) : ?>
				<div class="lt-qr-confirm-user">
					<?php if ( $lt_avatar !== '' ) : ?>
						<img src="<?php echo esc_url( $lt_avatar ); ?>" width="48" height="48" alt="">
					<?php endif; ?>
					<div>
						<small>当前登录账号</small>
						<strong><?php echo esc_html( $lt_name ); ?></strong>
					</div>
				</div>
			<?php endif; ?>
			<form class="lt-qr-confirm-form" method="post" action="<?php echo esc_url( $lt_post ); ?>">
				<?php wp_nonce_field( 'lt_qr_confirm_' . $lt_token ); ?>
				<button class="lt-btn" type="submit" name="lt_confirm" value="1">确认登录</button>
				<a class="lt-qr-alt" href="<?php echo esc_url( $lt_home ); ?>">取消，进入用户中心</a>
			</form>
			<p class="lt-qr-confirm-note">如果这不是你本人的操作，请直接关闭此页面，不要点击确认。</p>
		<?php elseif ( $lt_error !== '' ) : ?>
			<div class="lt-qr-confirm-icon is-error" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 8v5M12 16.5v.01"/><circle cx="12" cy="12" r="9"/></svg>
			</div>
			<h1 id="lt-qr-confirm-title">无法确认登录</h1>
			<p class="lt-qr-confirm-alert" role="alert"><?php echo esc_html( $lt_error ); ?></p>
			<div class="lt-qr-confirm-actions">
				<a class="lt-btn" href="<?php echo esc_url( $lt_qr_url ); ?>">重新获取二维码</a>
				<a class="lt-qr-alt" href="<?php echo esc_url( $lt_home ); ?>">进入用户中心</a>
			</div>
		<?php elseif ( $lt_state === 'confirmed' ) : ?>
			<div class="lt-qr-confirm-icon is-ok" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
			</div>
			<h1 id="lt-qr-confirm-title">二维码已确认</h1>
			<p class="lt-qr-confirm-lead">该登录请求已经确认过了，请回到原设备查看登录状态。</p>
			<div class="lt-qr-confirm-actions">
				<a class="lt-btn" href="<?php echo esc_url( $lt_home ); ?>">进入用户中心</a>
				<a class="lt-qr-alt" href="<?php echo esc_url( $lt_qr_url ); ?>">重新获取二维码</a>
			</div>
		<?php elseif ( ! is_user_logged_in() ) : ?>
			<h1 id="lt-qr-confirm-title">请先登录</h1>
			<p class="lt-qr-confirm-lead">确认扫码登录前，需要先在本站登录你的账号。</p>
			<div class="lt-qr-confirm-actions">
				<a class="lt-btn" href="<?php echo esc_url( Account::entry_url( $lt_post ) ); ?>">去登录</a>
			</div>
		<?php else : ?>
			<div class="lt-qr-confirm-icon is-error" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
			</div>
			<h1 id="lt-qr-confirm-title">二维码已失效</h1>
			<p class="lt-qr-confirm-lead">这个登录二维码不存在、已被使用或已过期，请回到登录页重新获取。</p>
			<div class="lt-qr-confirm-actions">
				<a class="lt-btn" href="<?php echo esc_url( $lt_qr_url ); ?>">重新获取二维码</a>
				<a class="lt-qr-alt" href="<?php echo esc_url( $lt_home ); ?>">进入用户中心</a>
			</div>
		<?php endif; ?>
	</section>
</div>
<?php
get_footer();
