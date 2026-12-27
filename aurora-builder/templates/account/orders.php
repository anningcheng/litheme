<?php
defined( 'ABSPATH' ) || exit;
$shop_url = add_query_arg( 'lt_shop', '1', home_url( '/' ) );
$form_action = 'all' === $view['statusFilter'] ? $view['action'] : add_query_arg( 'status', $view['statusFilter'], $view['action'] );
?>
<?php if ( ! $view['ordersAvailable'] ) : ?>
	<div class="lt-account-empty"><?php echo \Litheme\Support\Icons::render( 'receipt' ); ?><p><?php echo esc_html( $view['ordersNotice'] ?: '订单服务尚未启用。' ); ?></p></div>
<?php else : ?>
	<?php if ( ! empty( $view['ordersNotice'] ) ) : ?><p class="lt-account-feedback" role="alert"><?php echo esc_html( $view['ordersNotice'] ); ?></p><?php endif; ?>
	<nav class="lt-filter-tabs" aria-label="订单状态筛选">
		<?php foreach ( $view['statusTabs'] as $tab ) : ?>
			<a href="<?php echo esc_url( $tab['url'] ); ?>"<?php echo $view['statusFilter'] === $tab['key'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $tab['label'] ); ?></a>
		<?php endforeach; ?>
	</nav>
	<?php if ( ! $view['orders'] ) : ?>
		<div class="lt-account-empty">
			<?php echo \Litheme\Support\Icons::render( 'receipt' ); ?>
			<p><?php echo $view['statusFilter'] === 'all' ? '还没有订单。' : '该状态下没有订单。'; ?></p>
			<a class="lt-btn lt-btn-ghost" href="<?php echo esc_url( $shop_url ); ?>">去商城看看</a>
		</div>
	<?php else : ?>
		<div class="lt-order-list">
			<?php foreach ( $view['orders'] as $order ) : ?>
				<article class="lt-order-card">
					<header class="lt-order-head">
						<span class="lt-order-no">订单号 <?php echo esc_html( $order['order_no'] ); ?></span>
						<span class="lt-status lt-status-<?php echo esc_attr( $order['status'] ); ?>"><?php echo esc_html( $order['status_label'] ); ?></span>
					</header>
					<h3 class="lt-order-title"><?php echo esc_html( $order['title'] ?: '订单' ); ?></h3>
					<p class="lt-order-meta">
						<?php echo esc_html( $order['item_type_label'] ); ?> · 数量 <?php echo (int) $order['quantity']; ?> · 下单时间 <?php echo esc_html( $order['created'] ); ?>
						<?php if ( $order['paid_at'] ) : ?> · 支付时间 <?php echo esc_html( $order['paid_at'] ); ?><?php endif; ?>
					</p>
					<div class="lt-order-foot">
						<div class="lt-order-amount">
							<span>应付 <strong><?php echo esc_html( $order['payable_label'] ); ?></strong></span>
							<?php if ( (int) $order['quantity'] > 1 ) : ?><small>原价合计 <?php echo esc_html( $order['amount_label'] ); ?></small><?php endif; ?>
						</div>
						<div class="lt-order-actions">
							<?php if ( $order['checkout_url'] ) : ?>
								<a class="lt-btn lt-btn-sm" href="<?php echo esc_url( $order['checkout_url'] ); ?>">继续支付</a>
							<?php endif; ?>
							<?php if ( $order['success_url'] ) : ?>
								<a class="lt-btn lt-btn-sm lt-btn-ghost" href="<?php echo esc_url( $order['success_url'] ); ?>">查看详情</a>
							<?php endif; ?>
							<?php if ( $order['can_cancel'] ) : ?>
								<form method="post" action="<?php echo esc_url( $form_action ); ?>" class="lt-inline-action" onsubmit="return confirm('确定取消这个订单吗？');">
									<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( $view['nonce'] ); ?>">
									<input type="hidden" name="lt_action" value="cancel_order">
									<input type="hidden" name="order_id" value="<?php echo (int) $order['id']; ?>">
									<button class="lt-btn lt-btn-sm lt-btn-ghost" type="submit">取消订单</button>
								</form>
							<?php endif; ?>
						</div>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	<?php if ( $view['prev'] || $view['next'] ) : ?>
		<nav class="lt-account-actions lt-pagination" aria-label="订单分页">
			<?php if ( $view['prev'] ) : ?><a href="<?php echo esc_url( $view['prev'] ); ?>">上一页</a><?php endif; ?>
			<span class="lt-muted">第 <?php echo (int) $view['page']; ?> / <?php echo (int) $view['pages']; ?> 页，共 <?php echo (int) $view['orderTotal']; ?> 个订单</span>
			<?php if ( $view['next'] ) : ?><a href="<?php echo esc_url( $view['next'] ); ?>">下一页</a><?php endif; ?>
		</nav>
	<?php endif; ?>
<?php endif; ?>
