<?php
defined( 'ABSPATH' ) || exit;
$thread = $view['thread'] ?? null;
$compose = $view['compose'] ?? null;
$has_panel = ! empty( $thread ) || ! empty( $compose );
$form_action = $view['action'];
if ( $thread ) $form_action = add_query_arg( 'thread', (int) $thread['id'], $form_action );
elseif ( $compose ) $form_action = add_query_arg( 'to', (int) $compose['id'], $form_action );
?>
<?php if ( ! $view['messagesAvailable'] || ! $view['messagesEnabled'] ) : ?>
	<div class="lt-account-empty"><?php echo \Litheme\Support\Icons::render( 'messages-square' ); ?><p><?php echo esc_html( $view['messagesNotice'] ?: '私信功能暂未开启。' ); ?></p></div>
<?php else : ?>
	<?php if ( ! empty( $view['messagesNotice'] ) ) : ?><p class="lt-account-feedback" role="alert"><?php echo esc_html( $view['messagesNotice'] ); ?></p><?php endif; ?>
	<div class="lt-messages<?php echo $has_panel ? ' has-panel' : ''; ?>">
		<aside class="lt-message-list" aria-label="私信会话">
			<div class="lt-message-list-head">
				<h2>会话</h2>
				<span class="lt-muted"><?php echo $view['messagesUnread'] ? (int) $view['messagesUnread'] . ' 条未读' : '没有未读私信'; ?></span>
			</div>
			<?php if ( $view['threadError'] && ! $thread && ! $compose ) : ?><p class="lt-account-feedback" role="alert"><?php echo esc_html( $view['threadError'] ); ?></p><?php endif; ?>
			<?php if ( ! $view['threads'] ) : ?>
				<div class="lt-account-empty lt-account-empty-sm">
					<?php echo \Litheme\Support\Icons::render( 'inbox' ); ?>
					<p>还没有私信。到作者主页或「我的关注」发起对话吧。</p>
				</div>
			<?php else : ?>
				<?php foreach ( $view['threads'] as $row ) : ?>
					<a class="lt-message-row<?php echo ( $thread && (int) $thread['id'] === (int) $row['thread_id'] ) ? ' is-active' : ''; ?><?php echo $row['unread'] ? ' is-unread' : ''; ?>" href="<?php echo esc_url( $row['url'] ); ?>">
						<?php if ( $row['with']['avatar'] ) : ?><img class="lt-message-avatar" src="<?php echo esc_url( $row['with']['avatar'] ); ?>" width="40" height="40" alt=""><?php else : ?><span class="lt-message-avatar is-fallback" aria-hidden="true"><?php echo esc_html( mb_substr( $row['with']['name'], 0, 1 ) ); ?></span><?php endif; ?>
						<span class="lt-message-row-main">
							<span class="lt-message-row-top"><strong><?php echo esc_html( $row['with']['name'] ); ?></strong><small><?php echo esc_html( $row['date'] ); ?></small></span>
							<span class="lt-message-row-subject"><?php echo esc_html( $row['subject'] ); ?></span>
							<span class="lt-message-row-preview"><?php echo esc_html( $row['preview'] ); ?></span>
						</span>
						<?php if ( $row['unread'] ) : ?><b class="lt-badge" aria-label="<?php echo esc_attr( $row['unread'] . ' 条未读' ); ?>"><?php echo (int) $row['unread']; ?></b><?php endif; ?>
					</a>
				<?php endforeach; ?>
			<?php endif; ?>
			<?php if ( $view['prev'] || $view['next'] ) : ?>
				<nav class="lt-account-actions lt-pagination" aria-label="会话分页">
					<?php if ( $view['prev'] ) : ?><a href="<?php echo esc_url( $view['prev'] ); ?>">上一页</a><?php endif; ?>
					<?php if ( $view['next'] ) : ?><a href="<?php echo esc_url( $view['next'] ); ?>">下一页</a><?php endif; ?>
				</nav>
			<?php endif; ?>
		</aside>
		<section class="lt-message-panel">
			<?php if ( $thread ) : ?>
				<header class="lt-thread-head">
					<?php if ( $thread['with']['avatar'] ) : ?><img class="lt-message-avatar" src="<?php echo esc_url( $thread['with']['avatar'] ); ?>" width="44" height="44" alt=""><?php endif; ?>
					<div>
						<h2><?php echo esc_html( $thread['with']['name'] ); ?></h2>
						<p class="lt-account-help"><?php echo esc_html( $thread['subject'] ); ?></p>
					</div>
					<a class="lt-thread-back" href="<?php echo esc_url( \Litheme\Core\Account::url( 'messages' ) ); ?>">返回列表</a>
				</header>
				<div class="lt-thread-messages">
					<?php foreach ( $thread['messages'] as $message ) : ?>
						<article class="lt-message-bubble<?php echo $message['mine'] ? ' is-mine' : ''; ?>">
							<header><strong><?php echo esc_html( $message['mine'] ? '我' : ( $message['sender_name'] ?: $thread['with']['name'] ) ); ?></strong><small><?php echo esc_html( $message['date'] ); ?></small></header>
							<p><?php echo nl2br( esc_html( $message['body'] ) ); ?></p>
						</article>
					<?php endforeach; ?>
				</div>
				<form class="lt-account-form lt-reply-form" method="post" action="<?php echo esc_url( $form_action ); ?>">
					<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( $view['nonce'] ); ?>">
					<input type="hidden" name="lt_action" value="send_message">
					<input type="hidden" name="thread_id" value="<?php echo (int) $thread['id']; ?>">
					<input type="hidden" name="to" value="<?php echo (int) $thread['with']['id']; ?>">
					<input type="hidden" name="subject" value="<?php echo esc_attr( $thread['subject'] ); ?>">
					<label for="lt-reply-body">回复私信</label>
					<textarea id="lt-reply-body" name="body" rows="3" maxlength="5000" placeholder="输入回复内容…" required></textarea>
					<button class="lt-btn" type="submit">发送回复</button>
				</form>
			<?php elseif ( $compose ) : ?>
				<header class="lt-thread-head">
					<?php if ( $compose['avatar'] ) : ?><img class="lt-message-avatar" src="<?php echo esc_url( $compose['avatar'] ); ?>" width="44" height="44" alt=""><?php endif; ?>
					<div>
						<h2>给 <?php echo esc_html( $compose['name'] ); ?> 发私信</h2>
						<p class="lt-account-help"><?php echo esc_html( $compose['bio'] ?: '发送一条私信开始对话。' ); ?></p>
					</div>
					<a class="lt-thread-back" href="<?php echo esc_url( \Litheme\Core\Account::url( 'messages' ) ); ?>">取消</a>
				</header>
				<form class="lt-account-form lt-compose-form" method="post" action="<?php echo esc_url( $form_action ); ?>">
					<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( $view['nonce'] ); ?>">
					<input type="hidden" name="lt_action" value="send_message">
					<input type="hidden" name="to" value="<?php echo (int) $compose['id']; ?>">
					<label for="lt-message-subject">主题（选填）</label>
					<input id="lt-message-subject" type="text" name="subject" maxlength="80" placeholder="例如：关于你发布的文章">
					<label for="lt-message-body">内容</label>
					<textarea id="lt-message-body" name="body" rows="6" maxlength="5000" placeholder="输入私信内容…" required></textarea>
					<button class="lt-btn" type="submit">发送私信</button>
				</form>
			<?php else : ?>
				<div class="lt-account-empty lt-account-empty-sm">
					<?php echo \Litheme\Support\Icons::render( 'messages-square' ); ?>
					<p>选择左侧的会话查看消息，或从作者主页、我的关注中发起新的私信。</p>
					<?php if ( $view['threadError'] ) : ?><p class="lt-account-help" role="alert"><?php echo esc_html( $view['threadError'] ); ?></p><?php endif; ?>
				</div>
			<?php endif; ?>
		</section>
	</div>
<?php endif; ?>
