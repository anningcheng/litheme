<?php
defined( 'ABSPATH' ) || exit;
?>
<?php if ( ! $view['referralsAvailable'] || ! $view['referralsEnabled'] ) : ?>
	<div class="lt-account-empty"><?php echo \Litheme\Support\Icons::render( 'share-2' ); ?><p><?php echo esc_html( $view['referralsNotice'] ?: '推广功能暂未开启。' ); ?></p></div>
<?php else : ?>
	<?php if ( ! empty( $view['referralsNotice'] ) ) : ?><p class="lt-account-feedback" role="alert"><?php echo esc_html( $view['referralsNotice'] ); ?></p><?php endif; ?>
	<div class="lt-referral-stats">
		<div class="lt-stat-card"><span>累计邀请</span><strong><?php echo (int) $view['stats']['invitees']; ?></strong></div>
		<div class="lt-stat-card"><span>推广订单</span><strong><?php echo (int) $view['stats']['orders']; ?></strong></div>
		<div class="lt-stat-card"><span>累计佣金</span><strong><?php echo esc_html( $view['stats']['commission_total_label'] ); ?></strong></div>
		<div class="lt-stat-card"><span>本月佣金</span><strong><?php echo esc_html( $view['stats']['commission_month_label'] ); ?></strong></div>
		<div class="lt-stat-card"><span>待处理提现</span><strong><?php echo esc_html( $view['stats']['withdraw_pending_label'] ); ?></strong></div>
		<div class="lt-stat-card"><span>已打款</span><strong><?php echo esc_html( $view['stats']['withdraw_paid_label'] ); ?></strong></div>
	</div>

	<section class="lt-panel lt-referral-invite">
		<h2>专属邀请</h2>
		<p class="lt-account-help">分享邀请链接或邀请码，好友注册并完成订单后，你可获得推广佣金。
			<?php if ( '1' === (string) \Litheme\Core\Settings::get( 'membership_enabled', '1' ) ) : ?>
				会员开通和续费按实付金额的 <?php echo (int) \Litheme\Commerce\Referrals::commission_rate( 'membership' ); ?>% 返佣。
			<?php endif; ?>
		</p>
		<div class="lt-invite-field">
			<span class="lt-card-label">邀请码</span>
			<code class="lt-invite-code"><?php echo esc_html( $view['inviteCode'] ); ?></code>
			<button type="button" class="lt-copy-btn" data-lt-copy="<?php echo esc_attr( $view['inviteCode'] ); ?>">复制邀请码</button>
		</div>
		<div class="lt-invite-field">
			<label class="lt-card-label" for="lt-invite-url">邀请链接</label>
			<input id="lt-invite-url" class="lt-invite-input" type="text" readonly value="<?php echo esc_attr( $view['inviteUrl'] ); ?>">
			<button type="button" class="lt-copy-btn" data-lt-copy="<?php echo esc_attr( $view['inviteUrl'] ); ?>">复制链接</button>
		</div>
	</section>

	<div class="lt-wallet-grid">
		<section class="lt-panel lt-referral-withdraw" id="withdraw">
			<div class="lt-panel-head">
				<h2>申请提现</h2>
				<span class="lt-muted">最低 <?php echo esc_html( $view['withdraw']['minLabel'] ); ?></span>
			</div>
			<p class="lt-account-help">可提现钱包余额：<strong><?php echo esc_html( $view['withdraw']['balanceLabel'] ); ?></strong>。提现将从钱包余额中冻结相应金额。</p>
			<form class="lt-withdraw-form" method="post" action="<?php echo esc_url( $view['action'] ); ?>">
				<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( $view['nonce'] ); ?>">
				<input type="hidden" name="lt_action" value="request_withdraw">
				<label for="lt-withdraw-amount">提现金额（元）</label>
				<input id="lt-withdraw-amount" type="text" name="amount" inputmode="decimal" placeholder="<?php echo esc_attr( number_format( $view['withdraw']['min'] / 100, 2, '.', '' ) ); ?> 起" required>
				<label for="lt-withdraw-method">提现方式</label>
				<select id="lt-withdraw-method" name="method" required>
					<?php foreach ( $view['methods'] as $method_key => $method_label ) : ?>
						<option value="<?php echo esc_attr( $method_key ); ?>"><?php echo esc_html( $method_label ); ?></option>
					<?php endforeach; ?>
				</select>
				<label for="lt-withdraw-account">收款账号信息</label>
				<textarea id="lt-withdraw-account" name="account" rows="3" maxlength="200" placeholder="支付宝填「账号 实名姓名」；微信自动打款填「本人绑定微信」；银行卡/PayPal 填收款信息" required></textarea>
				<button class="lt-btn" type="submit"<?php echo $view['withdraw']['open'] ? '' : ' disabled'; ?>>申请提现</button>
			</form>
			<?php if ( ! $view['withdraw']['open'] ) : ?><p class="lt-account-help">钱包余额不足最低提现金额，暂时无法申请提现。</p><?php endif; ?>
		</section>
		<section class="lt-panel">
			<div class="lt-panel-head"><h2>推广说明</h2></div>
			<ul class="lt-bullet-list">
				<li>好友通过你的邀请链接或邀请码注册后，将与你建立推荐关系。</li>
				<li>好友订单完成支付后，佣金按订单实付金额和推广比例计算并存入钱包。</li>
				<li>佣金可继续用于商城消费，达到最低金额后可申请提现。</li>
				<li>如订单发生退款或违规情况，站点有权调整对应佣金。</li>
			</ul>
		</section>
	</div>

	<section class="lt-referral-history">
		<div class="lt-panel-head">
			<h2>记录明细</h2>
			<span class="lt-muted">共 <?php echo (int) $view['total']; ?> 条</span>
		</div>
		<nav class="lt-filter-tabs" aria-label="推广记录分类">
			<?php foreach ( $view['tabs'] as $tab ) : ?>
				<a href="<?php echo esc_url( $tab['url'] ); ?>"<?php echo $view['tab'] === $tab['key'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $tab['label'] ); ?></a>
			<?php endforeach; ?>
		</nav>
		<?php if ( 'invitees' === $view['tab'] ) : ?>
			<?php if ( ! $view['invitees'] ) : ?>
				<p class="lt-account-empty lt-account-empty-sm">还没有邀请记录，复制上方邀请链接分享给好友吧。</p>
			<?php else : ?>
				<div class="lt-table-wrap">
					<table class="lt-table">
						<thead><tr><th scope="col">好友</th><th scope="col">加入时间</th><th scope="col" class="lt-num">已付款订单</th><th scope="col" class="lt-num">贡献佣金</th></tr></thead>
						<tbody>
							<?php foreach ( $view['invitees'] as $row ) : ?>
								<tr>
									<td>
										<span class="lt-person-inline">
											<?php if ( $row['avatar'] ) : ?><img src="<?php echo esc_url( $row['avatar'] ); ?>" width="28" height="28" alt=""><?php endif; ?>
											<span><?php echo esc_html( $row['name'] ); ?></span>
										</span>
									</td>
									<td class="lt-nowrap"><?php echo esc_html( $row['joined'] ); ?></td>
									<td class="lt-num"><?php echo (int) $row['orders']; ?></td>
									<td class="lt-num"><?php echo esc_html( $row['commission_label'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		<?php elseif ( 'commissions' === $view['tab'] ) : ?>
			<?php if ( ! $view['commissions'] ) : ?>
				<p class="lt-account-empty lt-account-empty-sm">暂无佣金明细。</p>
			<?php else : ?>
				<div class="lt-table-wrap">
					<table class="lt-table">
						<thead><tr><th scope="col">时间</th><th scope="col">好友 / 订单</th><th scope="col" class="lt-num">订单金额</th><th scope="col" class="lt-num">佣金</th><th scope="col">状态</th></tr></thead>
						<tbody>
							<?php foreach ( $view['commissions'] as $row ) : ?>
								<tr>
									<td class="lt-nowrap"><?php echo esc_html( $row['date'] ); ?></td>
									<td>
										<?php echo esc_html( $row['invitee_name'] ); ?><?php if ( $row['title'] || $row['order_no'] ) : ?>
											<small><?php echo esc_html( trim( $row['title'] . ' ' . $row['order_no'] ) ); ?></small>
										<?php endif; ?>
									</td>
									<td class="lt-num"><?php echo esc_html( $row['order_amount_label'] ); ?></td>
									<td class="lt-num"><?php echo esc_html( $row['commission_label'] ); ?><?php if ( (int) $row['rate'] > 0 ) : ?><small><?php echo (int) $row['rate']; ?>%</small><?php endif; ?></td>
									<td><span class="lt-status lt-status-<?php echo esc_attr( $row['status'] ); ?>"><?php echo esc_html( $row['status_label'] ); ?></span></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		<?php else : ?>
			<?php if ( ! $view['withdrawals'] ) : ?>
				<p class="lt-account-empty lt-account-empty-sm">暂无提现记录。</p>
			<?php else : ?>
				<div class="lt-table-wrap">
					<table class="lt-table">
						<thead><tr><th scope="col">申请时间</th><th scope="col" class="lt-num">金额</th><th scope="col">方式 / 账号</th><th scope="col">状态</th><th scope="col">处理时间</th></tr></thead>
						<tbody>
							<?php foreach ( $view['withdrawals'] as $row ) : ?>
								<tr>
									<td class="lt-nowrap"><?php echo esc_html( $row['date'] ); ?></td>
									<td class="lt-num"><?php echo esc_html( $row['amount_label'] ); ?></td>
									<td><?php echo esc_html( $row['method_label'] ); ?><small><?php echo esc_html( $row['account_info'] ); ?></small><?php if ( $row['note'] ) : ?><small>备注：<?php echo esc_html( $row['note'] ); ?></small><?php endif; ?></td>
									<td><span class="lt-status lt-status-<?php echo esc_attr( $row['status'] ); ?>"><?php echo esc_html( $row['status_label'] ); ?></span></td>
									<td class="lt-nowrap"><?php echo esc_html( $row['handled_at'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( $view['prev'] || $view['next'] ) : ?>
			<nav class="lt-account-actions lt-pagination" aria-label="推广记录分页">
				<?php if ( $view['prev'] ) : ?><a href="<?php echo esc_url( $view['prev'] ); ?>">上一页</a><?php endif; ?>
				<span class="lt-muted">第 <?php echo (int) $view['page']; ?> / <?php echo (int) $view['pages']; ?> 页</span>
				<?php if ( $view['next'] ) : ?><a href="<?php echo esc_url( $view['next'] ); ?>">下一页</a><?php endif; ?>
			</nav>
		<?php endif; ?>
	</section>
<?php endif; ?>
