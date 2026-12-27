<?php
/**
 * Account shell. Legacy profile/security/notifications/favorites/comments (and
 * the password login/register screens) are enhanced by Vue; the commerce and
 * social pages are rendered on the server and intentionally never receive the
 * Vue mount ids, so the existing client bundle leaves them alone.
 *
 * @package Litheme
 */
use Litheme\Core\Account;
use Litheme\Support\Icons;

defined( 'ABSPATH' ) || exit;
$view = Account::view();
$section = $view['section'];
$vue_guest = [ 'login', 'register', 'recover', 'registered', 'sent' ];
$vue_member = [ 'profile', 'security', 'notifications', 'favorites', 'comments' ];
$is_vue = $view['member'] ? in_array( $section, $vue_member, true ) : in_array( $section, $vue_guest, true );
get_header();
?>
<?php if ( $is_vue ) : ?>
<script type="application/json" id="lt-account-view"><?php echo wp_json_encode( $view, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
<div id="lt-account-root" class="lt-account-page">
<?php else : ?>
<div class="lt-account-page lt-account-static">
<?php endif; ?>
<?php if ( ! $view['member'] ) : ?>
	<?php if ( in_array( $section, [ 'phone', 'register_phone' ], true ) ) : ?>
		<?php require __DIR__ . '/account/phone.php'; ?>
	<?php elseif ( 'qr' === $section ) : ?>
		<?php require __DIR__ . '/account/qr.php'; ?>
	<?php else : ?>
		<?php require __DIR__ . '/account-auth.php'; ?>
	<?php endif; ?>
<?php else : ?>
	<?php
	// Register icons used by the Vue views, including sections opened after the first render.
	foreach ( [ 'camera', 'inbox', 'arrow-up-right', 'arrow-left' ] as $icon_name ) Icons::render( $icon_name );
	$groups = [];
	foreach ( $view['menu'] as $key => $link ) {
		$groups[ $link['group'] ?? '账户' ][ $key ] = $link;
	}
	?>
	<div class="lt-member container<?php echo $is_vue ? '' : ' lt-member-wide'; ?>">
		<aside class="lt-member-side">
			<div class="lt-member-id">
				<?php if ( $view['avatar'] ) : ?><img src="<?php echo esc_url( $view['avatar'] ); ?>" width="54" height="54" alt=""><?php endif; ?>
				<div><strong><?php echo esc_html( $view['name'] ); ?></strong><small><?php echo esc_html( $view['joined'] ); ?>加入</small></div>
			</div>
			<nav class="lt-member-nav" aria-label="用户中心">
				<?php foreach ( $groups as $group => $links ) : ?>
					<div class="lt-member-group">
						<p class="lt-member-group-title"><?php echo esc_html( $group ); ?></p>
						<?php foreach ( $links as $key => $link ) : ?>
							<a href="<?php echo esc_url( $link['url'] ); ?>"<?php echo $section === $key ? ' aria-current="page"' : ''; ?><?php echo ! empty( $link['full'] ) ? ' data-full="1"' : ''; ?>>
								<?php echo Icons::render( $link['icon'] ); ?><span><?php echo esc_html( $link['label'] ); ?></span>
								<?php if ( ! empty( $link['badge'] ) ) : ?><b aria-label="<?php echo esc_attr( (int) $link['badge'] . ' 条未读' ); ?>"><?php echo (int) $link['badge']; ?></b><?php endif; ?>
							</a>
						<?php endforeach; ?>
					</div>
				<?php endforeach; ?>
			</nav>
			<a class="lt-member-logout" href="<?php echo esc_url( $view['logout'] ); ?>"><?php echo Icons::render( 'arrow-left' ); ?>退出登录</a>
		</aside>
		<section class="lt-member-main<?php echo $is_vue ? '' : ' lt-member-static'; ?>">
			<h1><?php echo esc_html( $view['menu'][ $section ]['label'] ?? '用户中心' ); ?></h1>
			<?php if ( $view['feedback'] ) : ?><p class="lt-account-feedback" role="<?php echo $view['feedback']['error'] ? 'alert' : 'status'; ?>"><?php echo esc_html( $view['feedback']['text'] ); ?></p><?php endif; ?>
			<?php if ( in_array( $section, [ 'wallet', 'orders', 'membership', 'cards', 'points', 'referrals', 'messages', 'following' ], true ) ) : ?>
				<?php require __DIR__ . '/account/' . $section . '.php'; ?>
			<?php elseif ( 'notifications' === $section ) : ?>
				<?php require __DIR__ . '/account-notifications.php'; ?>
			<?php elseif ( 'favorites' === $section ) : ?>
				<?php if ( ! $view['favorites'] ) : ?>
					<div class="lt-account-empty"><?php echo Icons::render( 'bookmark' ); ?>在文章底部点击「收藏」，就能在这里找到它。</div>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( $view['action'] ); ?>">
						<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( $view['nonce'] ); ?>">
						<?php foreach ( $view['favorites'] as $row ) : ?>
							<article class="lt-inbox-item lt-favorite">
								<div>
									<?php if ( $row['url'] ) : ?>
										<a href="<?php echo esc_url( $row['url'] ); ?>"><strong><?php echo esc_html( $row['title'] ); ?> <?php echo Icons::render( 'arrow-up-right' ); ?></strong></a>
									<?php else : ?>
										<strong><?php echo esc_html( $row['title'] ); ?></strong>
									<?php endif; ?>
									<?php if ( $row['date'] ) : ?><small>发布于 <?php echo esc_html( $row['date'] ); ?></small><?php endif; ?>
								</div>
								<button type="submit" name="remove" value="<?php echo esc_attr( $row['id'] ); ?>" aria-label="取消收藏《<?php echo esc_attr( $row['title'] ); ?>》">取消收藏</button>
							</article>
						<?php endforeach; ?>
					</form>
				<?php endif; ?>
				<?php if ( $view['prev'] || $view['next'] ) : ?>
					<nav class="lt-account-actions" aria-label="我的收藏分页">
						<?php if ( $view['prev'] ) : ?><a href="<?php echo esc_url( $view['prev'] ); ?>">上一页</a><?php endif; ?>
						<?php if ( $view['next'] ) : ?><a href="<?php echo esc_url( $view['next'] ); ?>">下一页</a><?php endif; ?>
					</nav>
				<?php endif; ?>
			<?php elseif ( 'comments' === $section ) : ?>
				<p class="lt-account-help"><?php echo $view['comments'] ? '最近发表的公开评论' : '还没有公开评论。'; ?></p>
				<?php foreach ( $view['comments'] as $comment ) : ?>
					<a class="lt-inbox-item" href="<?php echo esc_url( $comment['url'] ); ?>">
						<small><?php echo esc_html( $comment['date'] ); ?></small><strong><?php echo esc_html( $comment['title'] ?: '查看原文' ); ?></strong>
						<p><?php echo esc_html( $comment['text'] ); ?></p>
					</a>
				<?php endforeach; ?>
			<?php else : ?>
				<?php if ( $section === 'profile' && $view['avatar'] ) : ?>
					<div class="lt-profile-photo"><img src="<?php echo esc_url( $view['avatar'] ); ?>" width="88" height="88" alt="当前头像">
					<?php if ( $view['upload'] ) : ?><noscript>更换头像需要启用 JavaScript。</noscript><?php endif; ?></div>
				<?php endif; ?>
				<form class="lt-account-form" method="post" action="<?php echo esc_url( $view['action'] ); ?>">
					<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( $view['nonce'] ); ?>">
					<?php if ( 'profile' === $section ) : ?>
						<label>公开显示名<input name="display_name" required autocomplete="nickname" value="<?php echo esc_attr( $view['name'] ); ?>"></label>
						<label>个人简介<textarea rows="5" name="bio"><?php echo esc_textarea( $view['bio'] ); ?></textarea></label>
					<?php else : ?>
						<input type="hidden" name="username" autocomplete="username" value="<?php echo esc_attr( $view['username'] ); ?>">
						<label>当前密码<input name="current_password" type="password" autocomplete="current-password" required></label>
						<label>新密码<input name="new_password" type="password" autocomplete="new-password" minlength="12" required></label>
						<p class="lt-account-help">至少 12 个字符。保存后，其他设备需要重新登录。</p>
						<label>确认新密码<input name="confirm_password" type="password" autocomplete="new-password" minlength="12" required></label>
					<?php endif; ?>
					<?php if ( $view['canEdit'] ) : ?><button class="lt-btn" type="submit"><?php echo 'profile' === $section ? '保存资料' : '修改密码'; ?></button><?php endif; ?>
				</form>
				<?php if ( 'security' === $section && ! empty( $view['phoneEnabled'] ) ) : ?>
					<?php require __DIR__ . '/account/security-phone.php'; ?>
				<?php endif; ?>
			<?php endif; ?>
		</section>
	</div>
<?php endif; ?>
</div>
<?php get_footer(); ?>
