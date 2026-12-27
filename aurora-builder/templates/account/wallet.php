<?php
defined( 'ABSPATH' ) || exit;
$shop_url = add_query_arg( 'lt_shop', '1', home_url( '/' ) );
?>
<?php if ( ! $view['walletAvailable'] ) : ?>
	<div class="lt-account-empty"><?php echo \Litheme\Support\Icons::render( 'wallet' ); ?><p><?php echo esc_html( $view['walletNotice'] ?: '钱包服务尚未启用。' ); ?></p></div>
<?php else : ?>
	<?php if ( ! empty( $view['walletNotice'] ) ) : ?><p class="lt-account-feedback" role="alert"><?php echo esc_html( $view['walletNotice'] ); ?></p><?php endif; ?>
	<div class="lt-wallet-grid">
		<section class="lt-panel lt-wallet-balance">
			<p class="lt-panel-kicker">钱包余额</p>
			<p class="lt-wallet-amount"><?php echo esc_html( $view['balanceLabel'] ); ?></p>
			<p class="lt-account-help">余额可在结算时直接支付订单，推广佣金也会入账到钱包。</p>
			<div class="lt-panel-actions">
				<a class="lt-btn lt-btn-ghost" href="<?php echo esc_url( $shop_url ); ?>">去商城逛逛</a>
				<?php if ( ! empty( $view['affiliateEnabled'] ) ) : ?><a class="lt-btn lt-btn-ghost" href="<?php echo esc_url( $view['referralsUrl'] ); ?>#withdraw">申请提现</a><?php endif; ?>
			</div>
		</section>
		<section class="lt-panel lt-wallet-voucher">
			<h2>兑换代金券</h2>
			<p class="lt-account-help">输入代金券码，面额会直接充入钱包余额。</p>
			<form class="lt-inline-form" method="post" action="<?php echo esc_url( $view['action'] ); ?>">
				<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( $view['nonce'] ); ?>">
				<input type="hidden" name="lt_action" value="redeem_voucher">
				<label class="lt-sr-only" for="lt-voucher-code">代金券码</label>
				<input id="lt-voucher-code" type="text" name="code" placeholder="输入代金券码" autocomplete="off" maxlength="64" required>
				<button class="lt-btn" type="submit">兑换</button>
			</form>
			<p class="lt-account-help">每张代金券仅可使用一次，过期或已使用的券码无法兑换。</p>
		</section>
	</div>
	<div class="lt-wallet-grid">
		<section class="lt-panel">
			<div class="lt-panel-head">
				<h2>我的积分</h2>
				<a href="<?php echo esc_url( $view['pointsPageUrl'] ); ?>">积分明细与兑换</a>
			</div>
			<p class="lt-stat-value"><?php echo (int) $view['pointsBalance']; ?> <small>积分</small></p>
			<?php if ( ! empty( $view['pointsEnabled'] ) ) : ?>
				<p class="lt-account-help"><?php echo (int) $view['pointsRate']; ?> 积分可兑 ¥1.00，最低 <?php echo (int) $view['pointsMin']; ?> 积分起兑，余数不兑。</p>
				<div class="lt-panel-actions"><a class="lt-btn lt-btn-ghost" href="<?php echo esc_url( $view['pointsPageUrl'] ); ?>">去兑换</a></div>
			<?php else : ?>
				<p class="lt-account-help">积分功能暂未开启。</p>
			<?php endif; ?>
		</section>
		<section class="lt-panel">
			<div class="lt-panel-head">
				<h2>推广与提现</h2>
				<a href="<?php echo esc_url( $view['referralsUrl'] ); ?>">推广中心</a>
			</div>
			<p class="lt-account-help">邀请好友注册并下单，可获得推广佣金。</p>
			<p class="lt-account-help">最低提现金额：<strong><?php echo esc_html( $view['minWithdrawLabel'] ); ?></strong></p>
			<div class="lt-panel-actions">
				<?php if ( ! empty( $view['affiliateEnabled'] ) ) : ?>
					<a class="lt-btn lt-btn-ghost" href="<?php echo esc_url( $view['referralsUrl'] ); ?>#withdraw">申请提现</a>
				<?php else : ?>
					<span class="lt-account-help">推广功能暂未开启。</span>
				<?php endif; ?>
			</div>
		</section>
	</div>
	<section class="lt-wallet-history">
		<div class="lt-panel-head">
			<h2>余额明细</h2>
			<span class="lt-muted">共 <?php echo (int) $view['transactionTotal']; ?> 条</span>
		</div>
		<?php if ( ! $view['transactions'] ) : ?>
			<p class="lt-account-empty lt-account-empty-sm">暂无余额明细。兑换代金券或获得推广佣金后会显示在这里。</p>
		<?php else : ?>
			<div class="lt-table-wrap">
				<table class="lt-table">
					<thead>
						<tr><th scope="col">时间</th><th scope="col">类型</th><th scope="col">说明</th><th scope="col" class="lt-num">金额</th><th scope="col" class="lt-num">余额</th></tr>
					</thead>
					<tbody>
						<?php foreach ( $view['transactions'] as $row ) : ?>
							<tr>
								<td class="lt-nowrap"><?php echo esc_html( $row['date'] ); ?></td>
								<td><?php echo esc_html( $row['type_label'] ); ?></td>
								<td><?php echo esc_html( $row['note'] ); ?></td>
								<td class="lt-num <?php echo $row['positive'] ? 'is-positive' : 'is-negative'; ?>"><?php echo esc_html( $row['amount_label'] ); ?></td>
								<td class="lt-num"><?php echo esc_html( $row['balance_after_label'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
		<?php if ( $view['prev'] || $view['next'] ) : ?>
			<nav class="lt-account-actions lt-pagination" aria-label="余额明细分页">
				<?php if ( $view['prev'] ) : ?><a href="<?php echo esc_url( $view['prev'] ); ?>">上一页</a><?php endif; ?>
				<span class="lt-muted">第 <?php echo (int) $view['page']; ?> / <?php echo (int) $view['pages']; ?> 页</span>
				<?php if ( $view['next'] ) : ?><a href="<?php echo esc_url( $view['next'] ); ?>">下一页</a><?php endif; ?>
			</nav>
		<?php endif; ?>
	</section>
<?php endif; ?>
