<?php
use Litheme\Commerce\Admin;
use Litheme\Commerce\Money;
?>
	<?php
	$stats         = $data['stats'];
	$recent_orders = $data['recent_orders'];
	$orders_error  = (string) ( $data['orders_error'] ?? '' );
	?>
	<div class="lt-page-head">
		<div>
			<p class="lt-eyebrow">LITHEME COMMERCE</p>
			<h1>商城运营概览</h1>
			<p class="lt-page-sub">订单、卡密、会员、代金券与推广提现的整体运行情况。</p>
		</div>
		<div class="lt-page-actions">
			<a class="button" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-orders' ) ); ?>">查看订单</a>
			<a class="button button-primary" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-products', array( 'view' => 'new' ) ) ); ?>">
				<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>新增商品
			</a>
		</div>
	</div>

	<section class="lt-hero">
		<div class="lt-hero__main">
			<span class="lt-hero__eyebrow">累计成交额</span>
			<div class="lt-hero__amount"><?php echo esc_html( Money::format( (int) $stats['revenue'] ) ); ?></div>
			<div class="lt-hero__meta">
				<span>今日成交 <strong><?php echo esc_html( Money::format( (int) $stats['today_revenue'] ) ); ?></strong>（<?php echo (int) $stats['today_orders']; ?> 笔）</span>
				<span>已支付订单 <strong><?php echo (int) $stats['paid']; ?></strong> / 全部 <?php echo (int) $stats['all']; ?> 笔</span>
			</div>
		</div>
		<div class="lt-hero__side">
			<div class="lt-hero__actions">
				<a class="lt-hero__btn" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-plans', array( 'view' => 'new' ) ) ); ?>">新增会员方案</a>
				<a class="lt-hero__btn" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-vouchers' ) ); ?>">生成代金券</a>
			</div>
			<p class="lt-hero__note">支付渠道、短信、推广比例与会员开关统一在「主题设置 → 商城与社交」中维护。</p>
		</div>
	</section>

	<div class="lt-stats-grid">
		<a class="lt-stat lt-stat--link" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-orders', array( 'status' => 'pending' ) ) ); ?>">
			<span class="lt-stat__icon lt-stat__icon--amber dashicons dashicons-clock" aria-hidden="true"></span>
			<span class="lt-stat__body">
				<span class="lt-stat__label">待支付订单</span>
				<strong class="lt-stat__value"><?php echo esc_html( number_format_i18n( (int) $stats['pending'] ) ); ?></strong>
				<span class="lt-stat__sub">已取消 <?php echo (int) $stats['cancelled']; ?> 笔 · 已退款 <?php echo (int) $stats['refunded']; ?> 笔</span>
			</span>
		</a>
		<a class="lt-stat lt-stat--link" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-vouchers', array( 'status' => 'available' ) ) ); ?>">
			<span class="lt-stat__icon lt-stat__icon--teal dashicons dashicons-tickets-alt" aria-hidden="true"></span>
			<span class="lt-stat__body">
				<span class="lt-stat__label">可用代金券</span>
				<strong class="lt-stat__value"><?php echo esc_html( number_format_i18n( (int) $stats['vouchers_available_count'] ) ); ?><small>张</small></strong>
				<span class="lt-stat__sub">可用面额合计 <?php echo esc_html( Money::format( (int) $stats['vouchers_available_amount'] ) ); ?></span>
			</span>
		</a>
		<a class="lt-stat lt-stat--link" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-affiliates', array( 'wd_status' => 'pending' ) ) ); ?>">
			<span class="lt-stat__icon lt-stat__icon--violet dashicons dashicons-money-alt" aria-hidden="true"></span>
			<span class="lt-stat__body">
				<span class="lt-stat__label">待处理提现</span>
				<strong class="lt-stat__value"><?php echo esc_html( number_format_i18n( (int) $stats['withdraw_pending_count'] ) ); ?><small>笔</small></strong>
				<span class="lt-stat__sub">待打款金额 <?php echo esc_html( Money::format( (int) $stats['withdraw_pending_amount'] ) ); ?></span>
			</span>
		</a>
		<a class="lt-stat lt-stat--link" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-products' ) ); ?>">
			<span class="lt-stat__icon lt-stat__icon--blue dashicons dashicons-cart" aria-hidden="true"></span>
			<span class="lt-stat__body">
				<span class="lt-stat__label">在售商品 / 全部商品</span>
				<strong class="lt-stat__value"><?php echo (int) $stats['products_active']; ?><small> / <?php echo (int) $stats['products_total']; ?></small></strong>
				<span class="lt-stat__sub">会员方案 <?php echo (int) $stats['plans_active']; ?> 个在售 / 共 <?php echo (int) $stats['plans_total']; ?> 个</span>
			</span>
		</a>
	</div>

	<?php if ( is_array( $data['landing_finances'] ?? null ) ) : ?>
		<?php
		$lf         = $data['landing_finances'];
		$lf_items   = is_array( $lf['items'] ?? null ) ? $lf['items'] : array();
		$lf_unres   = (int) ( $lf['unresolved'] ?? 0 );
		$lf_page    = max( 1, (int) ( $lf['page'] ?? 1 ) );
		$lf_base    = Admin::page_url( 'lt-commerce' );
		?>
		<section class="lt-card" id="lt-landing-finances">
			<div class="lt-card__head">
				<div>
					<h2>落地页资金总览</h2>
					<p>汇总平台落地页收款成交、服务费、冷静期待结算池与待补缴冲正台账；提现按有落地页收款记录的创作者钱包合计（共用钱包不区分资金来源）。</p>
				</div>
				<a class="lt-link" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-affiliates' ) ); ?>">提现管理 <span aria-hidden="true">→</span></a>
			</div>
			<div class="lt-stats-grid">
				<div class="lt-stat lt-stat--plain">
					<span class="lt-stat__icon lt-stat__icon--blue dashicons dashicons-chart-bar" aria-hidden="true"></span>
					<span class="lt-stat__body">
						<span class="lt-stat__label">累计落地页成交额</span>
						<strong class="lt-stat__value"><?php echo esc_html( Money::format( (int) ( $lf['gross'] ?? 0 ) ) ); ?></strong>
						<span class="lt-stat__sub">平台服务费收入 <?php echo esc_html( Money::format( (int) ( $lf['fee'] ?? 0 ) ) ); ?></span>
					</span>
				</div>
				<div class="lt-stat lt-stat--plain">
					<span class="lt-stat__icon lt-stat__icon--amber dashicons dashicons-clock" aria-hidden="true"></span>
					<span class="lt-stat__body">
						<span class="lt-stat__label">冷静期待结算池</span>
						<strong class="lt-stat__value"><?php echo esc_html( Money::format( (int) ( $lf['pending'] ?? 0 ) ) ); ?></strong>
						<span class="lt-stat__sub">到期自动转入创作者钱包</span>
					</span>
				</div>
				<div class="lt-stat lt-stat--plain">
					<span class="lt-stat__icon lt-stat__icon--teal dashicons dashicons-money-alt" aria-hidden="true"></span>
					<span class="lt-stat__body">
						<span class="lt-stat__label">创作者已提现 / 待审</span>
						<strong class="lt-stat__value"><?php echo esc_html( Money::format( (int) ( $lf['paid'] ?? 0 ) ) ); ?></strong>
						<span class="lt-stat__sub">待人工审 <?php echo esc_html( Money::format( (int) ( $lf['review'] ?? 0 ) ) ); ?> · 自动打款中 <?php echo esc_html( Money::format( (int) ( $lf['processing'] ?? 0 ) ) ); ?></span>
					</span>
				</div>
				<div class="lt-stat lt-stat--plain">
					<span class="lt-stat__icon lt-stat__icon--violet dashicons dashicons-warning" aria-hidden="true"></span>
					<span class="lt-stat__body">
						<span class="lt-stat__label">待补缴退款冲正</span>
						<strong class="lt-stat__value"><?php echo esc_html( Money::format( (int) ( $lf['debt'] ?? 0 ) ) ); ?></strong>
						<span class="lt-stat__sub">未结清 <?php echo $lf_unres; ?> 笔（期间暂停提现）</span>
					</span>
				</div>
			</div>
			<?php if ( $lf_items ) : ?>
				<div class="lt-table-wrap" style="margin-top:16px">
					<table class="lt-table">
						<thead>
							<tr>
								<th>待补缴退款订单</th>
								<th>创作者</th>
								<th>待扣回金额</th>
								<th>操作</th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $lf_items as $debt_row ) : ?>
								<?php
								$debt_no  = (string) ( $debt_row['order_no'] ?? '' );
								$debt_uid = (int) ( $debt_row['creator_user_id'] ?? 0 );
								$debt_amt = (int) ( $debt_row['net_amount'] ?? 0 );
								?>
								<tr>
									<td><a class="lt-order-no" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-orders', array( 'order_no' => $debt_no ) ) ); ?>"><?php echo esc_html( $debt_no ); ?></a></td>
									<td><a href="<?php echo esc_url( admin_url( 'user-edit.php?user_id=' . $debt_uid ) ); ?>">用户 #<?php echo $debt_uid; ?></a></td>
									<td><span class="lt-money"><?php echo esc_html( Money::format( $debt_amt ) ); ?></span></td>
									<td><a class="button button-small" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-orders', array( 'order_no' => $debt_no ) ) . '#lt-order-refund' ); ?>">查看并重试冲正</a></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php echo Admin::pagination( $lf_unres, 10, $lf_page, $lf_base, 'debt_page' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 pagination() 中转义。 ?>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<div class="lt-overview-grid">
		<section class="lt-card lt-card--table">
			<div class="lt-card__head">
				<div>
					<h2>最近订单</h2>
					<p>最新 6 笔订单及履约状态</p>
				</div>
				<a class="lt-link" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-orders' ) ); ?>">全部订单 <span aria-hidden="true">→</span></a>
			</div>
			<?php if ( '' !== $orders_error ) : ?>
				<?php $render_inline_error( $orders_error ); ?>
			<?php elseif ( ! $recent_orders ) : ?>
				<div class="lt-empty lt-empty--table">
					<span class="lt-empty__icon dashicons dashicons-portfolio" aria-hidden="true"></span>
					<strong>还没有订单</strong>
					<p>顾客在前台商城或文章付费入口下单后，订单会显示在这里。</p>
				</div>
			<?php else : ?>
				<div class="lt-table-wrap">
					<table class="lt-table lt-table--recent">
						<thead>
							<tr>
								<th>订单 / 买家</th>
								<th>商品</th>
								<th>金额</th>
								<th>状态</th>
								<th>下单时间</th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $recent_orders as $order ) : ?>
								<?php
								$order_no  = (string) ( $order['order_no'] ?? '' );
								$o_status  = (string) ( $order['status'] ?? '' );
								$o_fulfill = (string) ( $order['fulfillment'] ?? 'none' );
								$payable   = (int) ( $order['payable_amount'] ?? 0 );
								$paid      = (int) ( $order['paid_amount'] ?? 0 );
								?>
								<tr>
									<td>
										<a class="lt-order-no" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-orders', array( 'order_no' => $order_no ) ) ); ?>"><?php echo esc_html( $order_no ); ?></a>
										<span class="lt-sub"><?php echo esc_html( (string) ( $order['buyer_email'] ?? '' ) ?: '—' ); ?></span>
									</td>
									<td>
										<span class="lt-cell-title"><?php echo esc_html( (string) ( $order['title'] ?? '—' ) ); ?></span>
										<span class="lt-sub"><?php echo esc_html( Admin::item_type_label( (string) ( $order['item_type'] ?? '' ) ) ); ?> × <?php echo (int) ( $order['quantity'] ?? 1 ); ?></span>
									</td>
									<td>
										<span class="lt-money"><?php echo esc_html( Money::format( $payable ) ); ?></span>
										<?php if ( 'paid' === $o_status ) : ?>
											<span class="lt-sub">实付 <?php echo esc_html( Money::format( $paid ) ); ?></span>
										<?php endif; ?>
									</td>
									<td>
										<?php echo Admin::badge( Admin::order_status_label( $o_status ), $order_tones[ $o_status ] ?? 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 badge() 中转义。 ?>
										<?php if ( 'paid' === $o_status ) : ?>
											<span class="lt-sub"><?php echo esc_html( Admin::fulfillment_label( $o_fulfill ) ); ?></span>
										<?php endif; ?>
									</td>
									<td class="lt-nowrap">
										<span><?php echo esc_html( $format_dt( $order['created_at'] ?? '' ) ); ?></span>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</section>

		<div class="lt-side-stack">
			<section class="lt-card">
				<div class="lt-card__head">
					<div>
						<h2>快捷入口</h2>
						<p>直接进入常用运营操作</p>
					</div>
				</div>
				<div class="lt-quick-grid">
					<a class="lt-quick" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-orders' ) ); ?>">
						<span class="lt-quick__icon dashicons dashicons-list-view" aria-hidden="true"></span>
						<span><strong>订单管理</strong><small>筛选、查看与取消</small></span>
					</a>
					<a class="lt-quick" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-products' ) ); ?>">
						<span class="lt-quick__icon dashicons dashicons-cart" aria-hidden="true"></span>
						<span><strong>商品与卡密</strong><small>上架商品、导入库存</small></span>
					</a>
					<a class="lt-quick" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-plans' ) ); ?>">
						<span class="lt-quick__icon dashicons dashicons-awards" aria-hidden="true"></span>
						<span><strong>会员方案</strong><small>月卡、年卡与权益</small></span>
					</a>
					<a class="lt-quick" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-vouchers' ) ); ?>">
						<span class="lt-quick__icon dashicons dashicons-tickets-alt" aria-hidden="true"></span>
						<span><strong>代金券</strong><small>生成、禁用与导出</small></span>
					</a>
					<a class="lt-quick" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-affiliates' ) ); ?>">
						<span class="lt-quick__icon dashicons dashicons-chart-line" aria-hidden="true"></span>
						<span><strong>推广与提现</strong><small>佣金明细、打款与退款</small></span>
					</a>
					<a class="lt-quick" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-groups' ) ); ?>">
						<span class="lt-quick__icon dashicons dashicons-groups" aria-hidden="true"></span>
						<span><strong>用户分组</strong><small>折扣、默认组与成员</small></span>
					</a>
				</div>
			</section>

			<section class="lt-card lt-card--soft">
				<div class="lt-card__head">
					<div>
						<h2>配置与示例数据</h2>
						<p>支付、短信、推广比例等请前往主题设置</p>
					</div>
				</div>
				<p class="lt-soft-text">「主题设置 → 商城与社交」集中管理订单过期时间、支付渠道、会员与积分、推广佣金及提现门槛。</p>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=lt-settings' ) ); ?>">前往主题设置 <span aria-hidden="true">→</span></a>
				<hr class="lt-divider">
				<h3 class="lt-subhead">补齐示例数据</h3>
				<p class="lt-soft-text">仅向空表写入：普通会员 / VIP 用户组、月卡 / 年卡、一个 ¥99 卡密商品与 10 张卡密、5 张 ¥20 体验券。不会覆盖已有配置。</p>
				<?php
				$open_form(
					'seed_demo',
					array(),
					'lt-inline-form',
					'示例数据只会补齐空表，不会覆盖已有商品、方案、用户组或代金券。确认继续？'
				);
				?>
				<button type="submit" class="button button-secondary">
								<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>补齐示例数据
				</button>
				<?php $close_form(); ?>
			</section>
		</div>
	</div>
