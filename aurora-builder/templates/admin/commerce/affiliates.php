<?php
use Litheme\Commerce\Admin;
use Litheme\Commerce\Money;
?>
	<?php
	$summary          = $data['summary'];
	$withdrawals      = $data['withdrawals'];
	$commissions      = $data['commissions'];
	$withdraw_total   = (int) $data['withdraw_total'];
	$commission_total = (int) $data['commission_total'];
	$wd_status        = (string) $data['wd_status'];
	$wd_search        = (string) $data['wd_search'];
	$wd_paged         = (int) $data['wd_paged'];
	$ref_status       = (string) $data['ref_status'];
	$ref_search       = (string) $data['ref_search'];
	$ref_paged        = (int) $data['ref_paged'];
	$base_url         = (string) $data['base_url'];
	$wallet_ready     = ! empty( $data['wallet_ready'] );
	$action_ctx       = array_filter(
		array(
			'wd_status'  => $wd_status,
			'wd_q'       => $wd_search,
			'wd_paged'   => $wd_paged > 1 ? $wd_paged : '',
			'ref_status' => $ref_status,
			'ref_q'      => $ref_search,
			'ref_paged'  => $ref_paged > 1 ? $ref_paged : '',
		),
		static fn( $value ) => '' !== $value
	);
	$wd_other_ctx = array_filter(
		array(
			'ref_status' => $ref_status,
			'ref_q'      => $ref_search,
			'ref_paged'  => $ref_paged > 1 ? $ref_paged : '',
		),
		static fn( $value ) => '' !== $value
	);
	$ref_other_ctx = array_filter(
		array(
			'wd_status' => $wd_status,
			'wd_q'      => $wd_search,
			'wd_paged'  => $wd_paged > 1 ? $wd_paged : '',
		),
		static fn( $value ) => '' !== $value
	);
	$wd_all_count = (int) $summary['withdraw_pending_count']
		+ (int) ( $summary['withdraw_queued_count'] ?? 0 )
		+ (int) ( $summary['withdraw_processing_count'] ?? 0 )
		+ (int) $summary['withdraw_paid_count']
		+ (int) $summary['withdraw_rejected_count'];
	$wd_tabs = array(
		''           => array( '全部', $wd_all_count ),
		'pending'    => array( '待人工审核', (int) $summary['withdraw_pending_count'] ),
		'queued'     => array( '待自动打款', (int) ( $summary['withdraw_queued_count'] ?? 0 ) ),
		'processing' => array( '渠道对账中', (int) ( $summary['withdraw_processing_count'] ?? 0 ) ),
		'paid'       => array( '已打款', (int) $summary['withdraw_paid_count'] ),
		'rejected'   => array( '已退回', (int) $summary['withdraw_rejected_count'] ),
	);
	$ref_tabs = array(
		''          => '全部',
		'available' => '可用',
		'pending'   => '待结算',
		'paid'      => '已结算',
		'rejected'  => '已拒绝',
	);
	$ref_status_labels = array(
		'available' => '可用',
		'pending'   => '待结算',
		'paid'      => '已结算',
		'rejected'  => '已拒绝',
	);
	?>
	<div class="lt-page-head">
		<div>
			<p class="lt-eyebrow">AFFILIATES &amp; PAYOUTS</p>
			<h1>推广与提现</h1>
			<p class="lt-page-sub">查看邀请关系与佣金支出，处理用户提现申请。拒绝提现会在同一事务中把冻结金额退回钱包余额。</p>
		</div>
		<div class="lt-page-actions">
			<a class="button" href="<?php echo esc_url( Admin::page_url( 'lt-commerce' ) ); ?>">返回概览</a>
		</div>
	</div>

	<div class="lt-stats-grid">
		<div class="lt-stat lt-stat--plain">
			<span class="lt-stat__icon lt-stat__icon--blue dashicons dashicons-groups" aria-hidden="true"></span>
			<span class="lt-stat__body"><span class="lt-stat__label">邀请关系数</span><strong class="lt-stat__value"><?php echo esc_html( number_format_i18n( (int) $summary['relations'] ) ); ?></strong><span class="lt-stat__sub">佣金记录 <?php echo (int) $summary['referral_rows']; ?> 条</span></span>
		</div>
		<div class="lt-stat lt-stat--plain">
			<span class="lt-stat__icon lt-stat__icon--teal dashicons dashicons-chart-line" aria-hidden="true"></span>
			<span class="lt-stat__body"><span class="lt-stat__label">累计佣金支出</span><strong class="lt-stat__value"><?php echo esc_html( Money::format( (int) $summary['commission_total'] ) ); ?></strong><span class="lt-stat__sub">按全部佣金记录合计</span></span>
		</div>
		<div class="lt-stat lt-stat--plain">
			<span class="lt-stat__icon lt-stat__icon--amber dashicons dashicons-money-alt" aria-hidden="true"></span>
			<span class="lt-stat__body"><span class="lt-stat__label">待处理提现</span><strong class="lt-stat__value"><?php echo esc_html( number_format_i18n( (int) $summary['withdraw_pending_count'] ) ); ?><small>笔</small></strong><span class="lt-stat__sub">待打款金额 <?php echo esc_html( Money::format( (int) $summary['withdraw_pending_amount'] ) ); ?></span></span>
		</div>
		<div class="lt-stat lt-stat--plain">
			<span class="lt-stat__icon lt-stat__icon--violet dashicons dashicons-yes-alt" aria-hidden="true"></span>
			<span class="lt-stat__body"><span class="lt-stat__label">已打款提现</span><strong class="lt-stat__value"><?php echo esc_html( number_format_i18n( (int) $summary['withdraw_paid_count'] ) ); ?><small>笔</small></strong><span class="lt-stat__sub">已打款金额 <?php echo esc_html( Money::format( (int) $summary['withdraw_paid_amount'] ) ); ?></span></span>
		</div>
	</div>

	<?php if ( ! $wallet_ready ) : ?>
		<div class="lt-inline-alert lt-inline-alert--warning" role="status"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><span>钱包服务尚未加载，当前无法执行「拒绝并退款」；标记已打款仍可使用。</span></div>
	<?php endif; ?>

	<section class="lt-card lt-card--table">
		<div class="lt-card__head">
			<div>
				<h2>提现申请</h2>
				<p>仅管理员可见完整收款信息；线下打款完成后再标记为已打款。共 <?php echo esc_html( number_format_i18n( $withdraw_total ) ); ?> 笔符合条件的申请。</p>
			</div>
		</div>
		<div class="lt-toolbar-row">
			<nav class="lt-tabs" aria-label="提现状态筛选">
				<?php foreach ( $wd_tabs as $tab_status => $tab_info ) : ?>
					<?php
					$tab_args = array_merge(
						$wd_other_ctx,
						array_filter(
							array(
								'wd_status' => $tab_status,
								'wd_q'      => $wd_search,
							),
							static fn( $value ) => '' !== $value
						)
					);
					?>
					<a class="lt-tab<?php echo $wd_status === $tab_status ? ' is-active' : ''; ?>" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-affiliates', $tab_args ) ); ?>">
						<?php echo esc_html( (string) $tab_info[0] ); ?><span class="lt-tab__count"><?php echo esc_html( number_format_i18n( (int) $tab_info[1] ) ); ?></span>
					</a>
				<?php endforeach; ?>
			</nav>
			<form class="lt-filters lt-filters--inline" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="lt-commerce-affiliates">
				<?php if ( '' !== $wd_status ) : ?>
					<input type="hidden" name="wd_status" value="<?php echo esc_attr( $wd_status ); ?>">
				<?php endif; ?>
				<?php foreach ( array( 'ref_status' => $ref_status, 'ref_q' => $ref_search, 'ref_paged' => $ref_paged > 1 ? $ref_paged : '' ) as $hidden_name => $hidden_value ) : ?>
					<?php if ( '' !== $hidden_value ) : ?>
						<input type="hidden" name="<?php echo esc_attr( $hidden_name ); ?>" value="<?php echo esc_attr( (string) $hidden_value ); ?>">
					<?php endif; ?>
				<?php endforeach; ?>
				<label class="screen-reader-text" for="lt-wd-search">搜索提现申请</label>
				<input type="search" id="lt-wd-search" class="lt-input" name="wd_q" value="<?php echo esc_attr( $wd_search ); ?>" placeholder="用户 / 邮箱 / 收款信息 / 申请 ID">
				<button type="submit" class="button">搜索</button>
				<?php if ( '' !== $wd_search ) : ?>
					<a class="button button-link" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-affiliates', array_merge( $wd_other_ctx, '' !== $wd_status ? array( 'wd_status' => $wd_status ) : array() ) ) ); ?>">清除</a>
				<?php endif; ?>
			</form>
		</div>
		<div class="lt-table-wrap">
			<table class="lt-table lt-table--withdrawals">
				<thead>
					<tr>
						<th>申请 / 用户</th>
						<th>金额</th>
						<th>方式与收款信息</th>
						<th>状态</th>
						<th>申请 / 处理</th>
						<th>操作</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $withdrawals ) : ?>
						<?php $empty_table( 6, '没有符合条件的提现申请', '' !== $wd_search || '' !== $wd_status ? '尝试调整筛选条件。' : '用户申请提现后，会显示在这里等待处理。' ); ?>
					<?php else : ?>
						<?php foreach ( $withdrawals as $withdrawal ) : ?>
							<?php
							$w_id     = (int) $withdrawal['id'];
							$w_status = (string) $withdrawal['status'];
							$w_user   = (string) ( $withdrawal['user_name'] ?? '' );
							$w_email  = (string) ( $withdrawal['user_email'] ?? '' );
							$w_method = (string) ( $withdrawal['method'] ?? '' );
							?>
							<tr>
								<td>
									<a class="lt-cell-title" href="<?php echo esc_url( admin_url( 'user-edit.php?user_id=' . (int) $withdrawal['user_id'] ) ); ?>"><?php echo esc_html( '' !== $w_user ? $w_user : '用户 #' . (int) $withdrawal['user_id'] ); ?></a>
									<span class="lt-sub">申请 #<?php echo $w_id; ?> · 用户 ID <?php echo (int) $withdrawal['user_id']; ?><?php echo '' !== $w_email ? ' · ' . esc_html( $w_email ) : ''; ?></span>
								</td>
								<td><span class="lt-money"><?php echo esc_html( Money::format( (int) $withdrawal['amount'] ) ); ?></span></td>
								<td>
									<span class="lt-badge lt-badge--neutral"><?php echo esc_html( Admin::withdraw_method_label( $w_method ) ); ?></span>
									<div class="lt-account-info"><?php echo nl2br( esc_html( (string) $withdrawal['account_info'] ) ); ?></div>
								</td>
								<td>
									<?php echo Admin::badge( Admin::withdraw_status_label( $w_status ), $withdraw_tones[ $w_status ] ?? 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 badge() 中转义。 ?>
									<?php if ( ! empty( $withdrawal['payout_no'] ) ) : ?>
										<span class="lt-sub">打款单号 <code class="lt-code"><?php echo esc_html( (string) $withdrawal['payout_no'] ); ?></code></span>
									<?php endif; ?>
									<?php if ( ! empty( $withdrawal['payout_ref'] ) ) : ?>
										<span class="lt-sub">渠道凭证 <code class="lt-code"><?php echo esc_html( (string) $withdrawal['payout_ref'] ); ?></code></span>
									<?php endif; ?>
									<?php if ( '' !== trim( (string) ( $withdrawal['note'] ?? '' ) ) ) : ?>
										<span class="lt-sub">备注：<?php echo esc_html( (string) $withdrawal['note'] ); ?></span>
									<?php endif; ?>
								</td>
								<td>
									<span>申请 <?php echo esc_html( $format_dt( $withdrawal['created_at'] ?? '' ) ); ?></span>
									<?php if ( ! empty( $withdrawal['handled_at'] ) ) : ?>
										<span class="lt-sub">
											处理 <?php echo esc_html( $format_dt( $withdrawal['handled_at'] ) ); ?>
											<?php if ( ! empty( $withdrawal['handler_name'] ) ) : ?>
												· <?php echo esc_html( (string) $withdrawal['handler_name'] ); ?>
											<?php endif; ?>
										</span>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( 'pending' === $w_status ) : ?>
										<div class="lt-row-actions">
											<?php
											$open_form(
												'mark_withdraw_paid',
												array_merge( array( 'withdrawal_id' => $w_id ), $action_ctx ),
												'lt-inline-form',
												'确认已通过线下渠道向该用户打款？标记为已打款后不可撤销，请在确认到账后再操作。'
											);
											?>
											<button type="submit" class="button button-small button-primary">标记已打款</button>
											<?php $close_form(); ?>
											<?php
											$open_form(
												'reject_withdraw',
												array_merge( array( 'withdrawal_id' => $w_id ), $action_ctx ),
												'lt-inline-form',
												'确认拒绝该提现申请？冻结金额将退回用户钱包余额，操作不可撤销。'
											);
											?>
											<button type="submit" class="button button-small lt-btn-danger-ghost"<?php echo $wallet_ready ? '' : ' disabled'; ?>>拒绝并退款</button>
											<?php $close_form(); ?>
										</div>
									<?php elseif ( 'queued' === $w_status ) : ?>
										<span class="lt-muted">待自动打款队列执行</span>
									<?php elseif ( 'processing' === $w_status ) : ?>
										<details class="lt-details">
											<summary>人工渠道对账</summary>
											<?php
											$open_form(
												'reconcile_payout',
												array_merge(
													array(
														'withdrawal_id' => $w_id,
														'payout_no'     => (string) ( $withdrawal['payout_no'] ?? '' ),
													),
													$action_ctx
												),
												'lt-reconcile-form',
												'确认已核对支付渠道后台记录并按所选结果完成对账？操作不可撤销。'
											);
											?>
											<div style="display:flex;flex-direction:column;gap:6px;margin-top:8px;min-width:210px">
												<select name="payout_result" class="lt-input" required>
													<option value="paid">核实渠道已到账</option>
													<option value="failed">核实打款失败并退回余额</option>
												</select>
												<input type="text" name="payout_ref" class="lt-input" maxlength="80" value="<?php echo esc_attr( (string) ( $withdrawal['payout_ref'] ?? '' ) ); ?>" placeholder="渠道凭证号（标记已到账必填）">
												<button type="submit" class="button button-small button-primary">提交对账</button>
											</div>
											<?php $close_form(); ?>
										</details>
									<?php else : ?>
										<span class="lt-muted">已处理</span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php echo Admin::pagination( $withdraw_total, (int) $data['wd_per_page'], $wd_paged, $base_url, 'wd_paged' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 pagination() 中转义。 ?>
	</section>

	<section class="lt-card lt-card--table">
		<div class="lt-card__head">
			<div>
				<h2>推广佣金记录</h2>
				<p>被邀请人支付订单后自动生成佣金并计入邀请人钱包；共 <?php echo esc_html( number_format_i18n( $commission_total ) ); ?> 条符合条件的记录。</p>
			</div>
		</div>
		<div class="lt-toolbar-row">
			<nav class="lt-tabs" aria-label="佣金状态筛选">
				<?php foreach ( $ref_tabs as $tab_status => $tab_label ) : ?>
					<?php
					$tab_args = array_merge(
						$ref_other_ctx,
						array_filter(
							array(
								'ref_status' => $tab_status,
								'ref_q'      => $ref_search,
							),
							static fn( $value ) => '' !== $value
						)
					);
					?>
					<a class="lt-tab<?php echo $ref_status === $tab_status ? ' is-active' : ''; ?>" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-affiliates', $tab_args ) ); ?>">
						<?php echo esc_html( $tab_label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>
			<form class="lt-filters lt-filters--inline" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="lt-commerce-affiliates">
				<?php if ( '' !== $ref_status ) : ?>
					<input type="hidden" name="ref_status" value="<?php echo esc_attr( $ref_status ); ?>">
				<?php endif; ?>
				<?php foreach ( array( 'wd_status' => $wd_status, 'wd_q' => $wd_search, 'wd_paged' => $wd_paged > 1 ? $wd_paged : '' ) as $hidden_name => $hidden_value ) : ?>
					<?php if ( '' !== $hidden_value ) : ?>
						<input type="hidden" name="<?php echo esc_attr( $hidden_name ); ?>" value="<?php echo esc_attr( (string) $hidden_value ); ?>">
					<?php endif; ?>
				<?php endforeach; ?>
				<label class="screen-reader-text" for="lt-ref-search">搜索佣金记录</label>
				<input type="search" id="lt-ref-search" class="lt-input" name="ref_q" value="<?php echo esc_attr( $ref_search ); ?>" placeholder="订单号 / 邀请人 / 被邀请人">
				<button type="submit" class="button">搜索</button>
				<?php if ( '' !== $ref_search ) : ?>
					<a class="button button-link" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-affiliates', array_merge( $ref_other_ctx, '' !== $ref_status ? array( 'ref_status' => $ref_status ) : array() ) ) ); ?>">清除</a>
				<?php endif; ?>
			</form>
		</div>
		<div class="lt-table-wrap">
			<table class="lt-table lt-table--commissions">
				<thead>
					<tr>
						<th>时间 / 记录</th>
						<th>邀请人</th>
						<th>被邀请人</th>
						<th>订单</th>
						<th>订单金额</th>
						<th>比例</th>
						<th>佣金</th>
						<th>状态 / 备注</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $commissions ) : ?>
						<?php $empty_table( 8, '没有符合条件的佣金记录', '' !== $ref_search || '' !== $ref_status ? '尝试调整筛选条件。' : '推广订单支付成功后，系统会自动生成佣金记录。' ); ?>
					<?php else : ?>
						<?php foreach ( $commissions as $commission ) : ?>
							<?php
							$c_status  = (string) ( $commission['status'] ?? '' );
							$c_order_no = (string) ( $commission['order_no'] ?? '' );
							$c_order_id = (int) ( $commission['order_id'] ?? 0 );
							?>
							<tr>
								<td>
									<span>#<?php echo (int) $commission['id']; ?></span>
									<span class="lt-sub"><?php echo esc_html( $format_dt( $commission['created_at'] ?? '' ) ); ?></span>
								</td>
								<td>
									<a href="<?php echo esc_url( admin_url( 'user-edit.php?user_id=' . (int) $commission['inviter_id'] ) ); ?>"><?php echo esc_html( (string) ( $commission['inviter_name'] ?? '' ) ?: '用户 #' . (int) $commission['inviter_id'] ); ?></a>
									<span class="lt-sub"><?php echo esc_html( (string) ( $commission['inviter_email'] ?? '' ) ); ?></span>
								</td>
								<td>
									<a href="<?php echo esc_url( admin_url( 'user-edit.php?user_id=' . (int) $commission['invitee_id'] ) ); ?>"><?php echo esc_html( (string) ( $commission['invitee_name'] ?? '' ) ?: '用户 #' . (int) $commission['invitee_id'] ); ?></a>
									<span class="lt-sub"><?php echo esc_html( (string) ( $commission['invitee_email'] ?? '' ) ); ?></span>
								</td>
								<td>
									<?php if ( '' !== $c_order_no ) : ?>
										<a class="lt-order-no" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-orders', array( 'order_no' => $c_order_no ) ) ); ?>"><?php echo esc_html( $c_order_no ); ?></a>
									<?php else : ?>
										<span class="lt-muted"><?php echo $c_order_id > 0 ? '订单 #' . $c_order_id : '—'; ?></span>
									<?php endif; ?>
									<span class="lt-sub"><?php echo esc_html( (string) ( $commission['order_title'] ?? '' ) ?: '—' ); ?></span>
								</td>
								<td><span class="lt-money"><?php echo esc_html( Money::format( (int) $commission['order_amount'] ) ); ?></span></td>
								<td><?php echo (int) $commission['rate']; ?>%</td>
								<td><span class="lt-money lt-money--accent"><?php echo esc_html( Money::format( (int) $commission['commission'] ) ); ?></span></td>
								<td>
									<?php echo Admin::badge( $ref_status_labels[ $c_status ] ?? ( $c_status ?: '未知' ), $commission_tones[ $c_status ] ?? 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 badge() 中转义。 ?>
									<?php if ( '' !== trim( (string) ( $commission['note'] ?? '' ) ) ) : ?>
										<span class="lt-sub"><?php echo esc_html( (string) $commission['note'] ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php echo Admin::pagination( $commission_total, (int) $data['ref_per_page'], $ref_paged, $base_url, 'ref_paged' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 pagination() 中转义。 ?>
	</section>
