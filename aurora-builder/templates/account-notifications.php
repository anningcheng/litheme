<?php
defined( 'ABSPATH' ) || exit;
if ( ! $view['ready'] ) {
	echo '<p>系统通知尚未启用，请联系站点管理员。</p>';
	return;
}
?>
<form method="post" action="<?php echo esc_url( $view['action'] ); ?>">
	<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( $view['nonce'] ); ?>">
	<div class="lt-inbox-head">
		<span><?php echo $view['unread'] ? (int) $view['unread'] . ' 条未读' : '没有未读通知'; ?></span>
		<?php if ( $view['unread'] ) : ?><button name="read" value="all">全部标为已读</button><?php endif; ?>
	</div>
	<?php if ( ! $view['items'] ) : ?><p class="lt-account-empty">这里还没有通知。</p><?php endif; ?>
	<?php foreach ( $view['items'] as $row ) : ?>
	<article class="lt-inbox-item<?php echo $row['read'] ? '' : ' is-unread'; ?>">
		<small><?php echo esc_html( $row['date'] ); ?></small>
		<strong><?php echo esc_html( $row['title'] ); ?></strong>
		<p><?php echo esc_html( $row['message'] ); ?></p>
		<?php if ( ! $row['read'] ) : ?><button name="read" value="<?php echo esc_attr( $row['id'] ); ?>">标为已读</button><?php endif; ?>
	</article>
	<?php endforeach; ?>
</form>
<nav class="lt-account-actions" aria-label="通知分页">
	<?php if ( $view['prev'] ) : ?><a href="<?php echo esc_url( $view['prev'] ); ?>">上一页</a><?php endif; ?>
	<?php if ( $view['next'] ) : ?><a href="<?php echo esc_url( $view['next'] ); ?>">下一页</a><?php endif; ?>
</nav>
