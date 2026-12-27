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
			<p class="lt-account-help">余额可在结算时直接支付订单；推广佣金与落地页收款收益也会入账到钱包。</p>
			<?php if ( ! empty( $view['pendingSettlement'] ) ) : ?>
				<p class="lt-account-help">待结算落地页收益（冷静期）：<strong><?php echo esc_html( $view['pendingSettlementLabel'] ); ?></strong></p>
			<?php endif; ?>
			<div class="lt-panel-actions">
				<a class="lt-btn lt-btn-ghost" href="<?php echo esc_url( $shop_url ); ?>">去商城逛逛</a>
				<?php if ( ! empty( $view['landingsUrl'] ) ) : ?><a class="lt-btn lt-btn-ghost" href="<?php echo esc_url( $view['landingsUrl'] ); ?>">我的落地页</a><?php endif; ?>
				<?php if ( ! empty( $view['withdrawEnabled'] ) ) : ?><a class="lt-btn lt-btn-ghost" href="#lt-wallet-withdraw">申请提现</a><?php endif; ?>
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
		<section class="lt-panel" id="lt-wallet-withdraw">
			<div class="lt-panel-head">
				<h2>余额提现</h2>
				<?php if ( ! empty( $view['affiliateEnabled'] ) ) : ?><a href="<?php echo esc_url( $view['referralsUrl'] ); ?>">推广中心</a><?php endif; ?>
			</div>
			<p class="lt-account-help">推广佣金与落地页收款净收益均可申请提现，最低 <strong><?php echo esc_html( $view['minWithdrawLabel'] ); ?></strong>，提交后将由管理员核对打款。</p>
			<?php if ( ! empty( $view['withdrawEnabled'] ) ) : ?>
				<form class="lt-withdraw-form" method="post" action="<?php echo esc_url( $view['action'] ); ?>">
					<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( $view['nonce'] ); ?>">
					<input type="hidden" name="lt_action" value="request_withdraw">
					<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
						<input type="number" name="amount" step="0.01" min="<?php echo esc_attr( number_format( (int) $view['minWithdraw'] / 100, 2, '.', '' ) ); ?>" placeholder="提现金额（元）" required>
						<select name="method" required>
							<?php foreach ( (array) ( $view['withdrawMethods'] ?? [] ) as $m_key => $m_label ) : ?>
								<option value="<?php echo esc_attr( $m_key ); ?>"><?php echo esc_html( $m_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<input type="text" name="account" maxlength="200" placeholder="支付宝填「账号 实名姓名」；微信自动打款填「本人绑定微信」；银行卡/PayPal填收款账号" required>
					<div>
						<button class="lt-btn" type="submit"<?php echo (int) $view['balance'] < (int) $view['minWithdraw'] ? ' disabled' : ''; ?>>
							<?php echo (int) $view['balance'] < (int) $view['minWithdraw'] ? '余额未达提现门槛' : '提交提现申请'; ?>
						</button>
					</div>
				</form>
			<?php else : ?>
				<p class="lt-account-help">提现功能暂未开启。</p>
			<?php endif; ?>
		</section>
	</div>
	<?php if ( ! empty( $view['withdrawals'] ) ) : ?>
		<section class="lt-wallet-history" style="margin-bottom:20px">
			<div class="lt-panel-head">
				<h2>最近提现记录</h2>
				<span class="lt-muted">共 <?php echo (int) count( $view['withdrawals'] ); ?> 条</span>
			</div>
			<div class="lt-table-wrap">
				<table class="lt-table">
					<thead>
						<tr><th scope="col">时间</th><th scope="col">方式</th><th scope="col">收款账号</th><th scope="col" class="lt-num">金额</th><th scope="col">状态</th></tr>
					</thead>
					<tbody>
						<?php foreach ( $view['withdrawals'] as $wd ) : ?>
							<tr>
								<td class="lt-nowrap"><?php echo esc_html( $wd['date'] ); ?></td>
								<td><?php echo esc_html( $wd['method_label'] ); ?></td>
								<td><?php echo esc_html( $wd['account_info'] ); ?></td>
								<td class="lt-num"><?php echo esc_html( $wd['amount_label'] ); ?></td>
								<td><?php echo esc_html( $wd['status_label'] ); ?><?php if ( $wd['note'] !== '' ) : ?> · <?php echo esc_html( $wd['note'] ); ?><?php endif; ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>
	<?php endif; ?>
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
