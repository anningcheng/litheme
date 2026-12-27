<?php
defined( 'ABSPATH' ) || exit;
?>
<?php if ( ! $view['cardsAvailable'] ) : ?>
	<div class="lt-account-empty"><?php echo \Litheme\Support\Icons::render( 'ticket' ); ?><p><?php echo esc_html( $view['cardsNotice'] ?: '订单服务尚未启用。' ); ?></p></div>
<?php else : ?>
	<?php if ( ! empty( $view['cardsNotice'] ) ) : ?><p class="lt-account-feedback" role="alert"><?php echo esc_html( $view['cardsNotice'] ); ?></p><?php endif; ?>
	<?php if ( ! $view['cardOrders'] ) : ?>
		<div class="lt-account-empty">
			<?php echo \Litheme\Support\Icons::render( 'ticket' ); ?>
			<p>还没有已支付的卡密订单。购买卡密商品并完成支付后，卡号和卡密会显示在这里。</p>
			<a class="lt-btn lt-btn-ghost" href="<?php echo esc_url( $view['shopUrl'] ); ?>">去商城购买</a>
		</div>
	<?php else : ?>
		<div class="lt-card-order-list">
			<?php foreach ( $view['cardOrders'] as $order ) : ?>
				<article class="lt-card-order">
					<header class="lt-card-order-head">
						<div>
							<h2><?php echo esc_html( $order['title'] ?: '卡密订单' ); ?></h2>
							<p class="lt-order-meta">订单号 <?php echo esc_html( $order['order_no'] ); ?> · 数量 <?php echo (int) $order['quantity']; ?> · 支付时间 <?php echo esc_html( $order['paid_at'] ); ?></p>
						</div>
						<span class="lt-status lt-status-paid">已支付</span>
					</header>
					<?php if ( $order['delivery_type'] === 'content' ) : ?>
						<?php if ( $order['content'] !== '' ) : ?>
							<div class="lt-delivery-block">
								<p class="lt-delivery-label">交付内容</p>
								<pre class="lt-delivery-content"><?php echo esc_html( $order['content'] ); ?></pre>
								<button type="button" class="lt-copy-btn" data-lt-copy="<?php echo esc_attr( $order['content'] ); ?>">复制内容</button>
							</div>
						<?php else : ?>
							<p class="lt-account-help">该订单暂无交付内容，请联系站点管理员。</p>
						<?php endif; ?>
					<?php elseif ( $order['cards'] ) : ?>
						<ul class="lt-card-list">
							<?php foreach ( $order['cards'] as $index => $card ) : ?>
								<li class="lt-card-item">
									<p class="lt-card-index">#<?php echo (int) $index + 1; ?></p>
									<div class="lt-card-field">
										<span class="lt-card-label">卡号</span>
										<code><?php echo esc_html( $card['card_no'] ); ?></code>
										<button type="button" class="lt-copy-btn" data-lt-copy="<?php echo esc_attr( $card['card_no'] ); ?>" aria-label="复制卡号">复制</button>
									</div>
									<?php if ( $card['card_secret'] !== '' ) : ?>
										<div class="lt-card-field">
											<span class="lt-card-label">卡密</span>
											<code><?php echo esc_html( $card['card_secret'] ); ?></code>
											<button type="button" class="lt-copy-btn" data-lt-copy="<?php echo esc_attr( $card['card_secret'] ); ?>" aria-label="复制卡密">复制</button>
										</div>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php else : ?>
						<p class="lt-account-help">卡密正在发放或暂不可用，请稍后刷新页面。</p>
					<?php endif; ?>
					<?php if ( $order['view_url'] ) : ?><a class="lt-order-link" href="<?php echo esc_url( $order['view_url'] ); ?>">查看订单详情</a><?php endif; ?>
				</article>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	<?php if ( $view['prev'] || $view['next'] ) : ?>
		<nav class="lt-account-actions lt-pagination" aria-label="卡密订单分页">
			<?php if ( $view['prev'] ) : ?><a href="<?php echo esc_url( $view['prev'] ); ?>">上一页</a><?php endif; ?>
			<span class="lt-muted">第 <?php echo (int) $view['page']; ?> / <?php echo (int) $view['pages']; ?> 页，共 <?php echo (int) $view['cardTotal']; ?> 个订单</span>
			<?php if ( $view['next'] ) : ?><a href="<?php echo esc_url( $view['next'] ); ?>">下一页</a><?php endif; ?>
		</nav>
	<?php endif; ?>
<?php endif; ?>
