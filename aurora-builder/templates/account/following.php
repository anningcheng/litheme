<?php
defined( 'ABSPATH' ) || exit;
$tab = $view['tab'];
$form_action = 'following' === $tab ? $view['action'] : add_query_arg( 'view', $tab, $view['action'] );
?>
<?php if ( ! $view['followingAvailable'] || ! $view['followEnabled'] ) : ?>
	<div class="lt-account-empty"><?php echo \Litheme\Support\Icons::render( 'users' ); ?><p><?php echo esc_html( $view['followNotice'] ?: '关注功能暂未开启。' ); ?></p></div>
<?php else : ?>
	<?php if ( ! empty( $view['followNotice'] ) ) : ?><p class="lt-account-feedback" role="alert"><?php echo esc_html( $view['followNotice'] ); ?></p><?php endif; ?>
	<nav class="lt-filter-tabs" aria-label="关注列表分类">
		<?php foreach ( $view['tabs'] as $item ) : ?>
			<a href="<?php echo esc_url( $item['url'] ); ?>"<?php echo $tab === $item['key'] ? ' aria-current="page"' : ''; ?>>
				<?php echo esc_html( $item['label'] ); ?><?php if ( $item['count'] !== null ) : ?><span class="lt-tab-count"><?php echo (int) $item['count']; ?></span><?php endif; ?>
			</a>
		<?php endforeach; ?>
	</nav>
	<?php if ( ! $view['people'] ) : ?>
		<div class="lt-account-empty">
			<?php echo \Litheme\Support\Icons::render( 'users' ); ?>
			<?php if ( 'following' === $tab ) : ?>
				<p>还没有关注任何人。去「发现用户」看看吧。</p>
				<a class="lt-btn lt-btn-ghost" href="<?php echo esc_url( \Litheme\Core\Account::url( 'following', 1, [ 'view' => 'discover' ] ) ); ?>">发现用户</a>
			<?php elseif ( 'followers' === $tab ) : ?>
				<p>还没有粉丝。完善资料、多发表内容会让更多人关注你。</p>
			<?php else : ?>
				<p>暂时没有可以推荐的用户。</p>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<div class="lt-follow-grid">
			<?php foreach ( $view['people'] as $person ) : ?>
				<article class="lt-follow-card">
					<a class="lt-follow-avatar" href="<?php echo esc_url( $person['profile_url'] ); ?>" aria-label="查看 <?php echo esc_attr( $person['name'] ); ?> 的主页">
						<?php if ( $person['avatar'] ) : ?><img src="<?php echo esc_url( $person['avatar'] ); ?>" width="56" height="56" alt="" loading="lazy"><?php else : ?><span aria-hidden="true"><?php echo esc_html( mb_substr( $person['name'], 0, 1 ) ); ?></span><?php endif; ?>
					</a>
					<div class="lt-follow-info">
						<a class="lt-follow-name" href="<?php echo esc_url( $person['profile_url'] ); ?>"><?php echo esc_html( $person['name'] ); ?></a>
						<?php if ( $person['bio'] !== '' ) : ?><p class="lt-follow-bio"><?php echo esc_html( wp_html_excerpt( $person['bio'], 90, '…' ) ); ?></p><?php else : ?><p class="lt-follow-bio">这个人很低调，还没有填写简介。</p><?php endif; ?>
						<div class="lt-follow-actions">
							<form method="post" action="<?php echo esc_url( $form_action ); ?>">
								<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( $view['nonce'] ); ?>">
								<input type="hidden" name="lt_action" value="<?php echo $person['is_following'] ? 'unfollow' : 'follow'; ?>">
								<input type="hidden" name="target_id" value="<?php echo (int) $person['id']; ?>">
								<input type="hidden" name="return_to" value="<?php echo esc_attr( $view['returnTo'] ); ?>">
								<button class="lt-btn lt-btn-sm<?php echo $person['is_following'] ? ' lt-btn-ghost' : ''; ?>" type="submit"><?php echo $person['is_following'] ? '取消关注' : '关注'; ?></button>
							</form>
							<?php if ( $person['message_url'] ) : ?><a class="lt-btn lt-btn-sm lt-btn-ghost" href="<?php echo esc_url( $person['message_url'] ); ?>">私信</a><?php endif; ?>
						</div>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	<?php if ( $view['prev'] || $view['next'] ) : ?>
		<nav class="lt-account-actions lt-pagination" aria-label="关注列表分页">
			<?php if ( $view['prev'] ) : ?><a href="<?php echo esc_url( $view['prev'] ); ?>">上一页</a><?php endif; ?>
			<span class="lt-muted">第 <?php echo (int) $view['page']; ?> / <?php echo (int) $view['pages']; ?> 页</span>
			<?php if ( $view['next'] ) : ?><a href="<?php echo esc_url( $view['next'] ); ?>">下一页</a><?php endif; ?>
		</nav>
	<?php endif; ?>
<?php endif; ?>
