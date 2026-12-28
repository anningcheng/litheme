<?php
use Litheme\Commerce\Admin;
use Litheme\Commerce\Money;
?>
	<?php if ( 'detail' === ( $data['mode'] ?? '' ) ) : ?>
		<?php
		$order         = $data['order'];
		$back_url      = Admin::page_url( 'lt-commerce-orders' );
		$order_missing = ! empty( $data['order_missing'] );
		?>
		<a class="lt-back" href="<?php echo esc_url( $back_url ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>返回订单列表</a>
		<?php if ( '' !== (string) ( $data['missing_service'] ?? '' ) ) : ?>
			<?php $render_service_missing( (string) $data['missing_service'] ); ?>
		<?php elseif ( $order_missing || ! is_array( $order ) ) : ?>
			<div class="lt-page-head">
				<div>
					<p class="lt-eyebrow">ORDER</p>
					<h1>订单详情</h1>
					<p class="lt-page-sub">未找到订单号 <code><?php echo esc_html( (string) $data['order_no'] ); ?></code> 对应的订单。</p>
				</div>
			</div>
			<div class="lt-card lt-empty lt-empty--error">
				<span class="lt-empty__icon dashicons dashicons-warning" aria-hidden="true"></span>
				<h2>订单不存在</h2>
				<p>该订单可能已被删除，或订单号输入有误。</p>
				<a class="button button-primary" href="<?php echo esc_url( $back_url ); ?>">返回订单列表</a>
			</div>
		<?php else : ?>
			<?php
			$order_id     = (int) ( $order['id'] ?? 0 );
			$order_no     = (string) ( $order['order_no'] ?? '' );
			$o_status     = (string) ( $order['status'] ?? '' );
			$o_fulfill    = (string) ( $order['fulfillment'] ?? 'none' );
			$item_type    = (string) ( $order['item_type'] ?? '' );
			$cards        = $data['cards'];
			$entitlements = $data['entitlements'];
			$subs         = $data['subs'];
			$product      = $data['product'];
			$buyer_user   = $data['user'];
			$meta         = $order['meta'] ?? array();
			if ( is_string( $meta ) ) {
				$decoded = json_decode( $meta, true );
				$meta    = is_array( $decoded ) ? $decoded : $meta;
			}
			$meta_json = '';
			if ( is_array( $meta ) && $meta ) {
				$encoded   = wp_json_encode( $meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
				$meta_json = is_string( $encoded ) ? $encoded : '';
			} elseif ( is_string( $meta ) && '' !== trim( $meta ) ) {
				$meta_json = $meta;
			}
			?>
			<div class="lt-page-head">
				<div>
					<p class="lt-eyebrow">ORDER #<?php echo esc_html( $order_no ); ?></p>
					<h1>订单详情</h1>
					<div class="lt-head-badges">
						<?php echo Admin::badge( Admin::order_status_label( $o_status ), $order_tones[ $o_status ] ?? 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 badge() 中转义。 ?>
						<?php echo Admin::badge( Admin::fulfillment_label( $o_fulfill ), $fulfill_tones[ $o_fulfill ] ?? 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 badge() 中转义。 ?>
						<span class="lt-muted">下单于 <?php echo esc_html( $format_dt( $order['created_at'] ?? '' ) ); ?></span>
					</div>
				</div>
				<div class="lt-page-actions">
					<?php if ( 'pending' === $o_status ) : ?>
						<?php
						$open_form(
							'cancel_order',
							array(
								'order_id' => $order_id,
								'order_no' => $order_no,
								'from'     => 'detail',
							),
							'lt-inline-form',
							'确认取消该待支付订单？预留卡密会被释放，此操作不会产生扣款或退款。'
						);
						?>
						<button type="submit" class="button lt-btn-danger"><span class="dashicons dashicons-dismiss" aria-hidden="true"></span>取消待支付订单</button>
						<?php $close_form(); ?>
					<?php endif; ?>
					<a class="button" href="<?php echo esc_url( $back_url ); ?>">返回订单列表</a>
				</div>
			</div>

			<div class="lt-detail-grid">
				<div class="lt-detail-main">
					<section class="lt-card">
						<div class="lt-card__head">
							<div>
								<h2>商品与金额</h2>
								<p>订单中的商品信息及费用构成</p>
							</div>
						</div>
						<div class="lt-order-item">
							<div class="lt-order-item__icon dashicons <?php echo 'membership' === $item_type ? 'dashicons-awards' : 'dashicons-cart'; ?>" aria-hidden="true"></div>
							<div class="lt-order-item__body">
								<strong><?php echo esc_html( (string) ( $order['title'] ?? '—' ) ); ?></strong>
								<span class="lt-muted">
									<?php echo esc_html( Admin::item_type_label( $item_type ) ); ?>
									· 商品 / 项目 ID <?php echo (int) ( $order['item_id'] ?? 0 ); ?>
									<?php if ( '' !== (string) ( $order['item_key'] ?? '' ) ) : ?>
										· 标识 <code><?php echo esc_html( (string) $order['item_key'] ); ?></code>
									<?php endif; ?>
								</span>
							</div>
							<div class="lt-order-item__qty">× <?php echo (int) ( $order['quantity'] ?? 1 ); ?></div>
						</div>
						<dl class="lt-summary-list">
							<div><dt>原价合计</dt><dd><?php echo esc_html( Money::format( (int) ( $order['amount'] ?? 0 ) ) ); ?></dd></div>
							<div><dt>优惠金额</dt><dd class="lt-discount">− <?php echo esc_html( Money::format( (int) ( $order['discount_amount'] ?? 0 ) ) ); ?></dd></div>
							<div class="lt-summary-list__total"><dt>应付金额</dt><dd><?php echo esc_html( Money::format( (int) ( $order['payable_amount'] ?? 0 ) ) ); ?></dd></div>
							<div><dt>已付金额</dt><dd><?php echo esc_html( Money::format( (int) ( $order['paid_amount'] ?? 0 ) ) ); ?></dd></div>
						</dl>
					</section>

					<?php if ( 'workspace_pack' === $item_type ) : ?>
						<section class="lt-card">
							<h2><?php echo esc_html( $delivery_label( $order['item_key'] ) ); ?></h2>
							<p>个人工作空间 #<?php echo (int) $order['meta']['workspace_id']; ?> · 本单共 <?php echo (int) $order['meta']['pack_units']; ?> <?php echo 'ai_credits' === $order['item_key'] ? '点' : '页'; ?></p>
							<?php if ( 'refunded' === $o_status ) : ?>
								<p><?php echo 'done' === $order['fulfillment'] ? '已扣回本单权益。' : '本单未发放权益，无需扣回。'; ?></p>
							<?php endif; ?>
						</section>
					<?php elseif ( 'card' === $item_type ) : ?>
						<?php if ( $product && 'content' === ( $product['delivery_type'] ?? '' ) ) : ?>
							<section class="lt-card">
								<div class="lt-card__head">
									<div>
										<h2>内容交付物</h2>
										<p>此商品为内容交付模式，以下内容仅管理员可见</p>
									</div>
									<?php if ( 'paid' !== $o_status ) : ?>
										<span class="lt-badge lt-badge--neutral">尚未支付</span>
									<?php endif; ?>
								</div>
								<?php if ( 'paid' === $o_status ) : ?>
									<pre class="lt-pre"><?php echo esc_html( (string) ( $product['delivery_content'] ?? '' ) ); ?></pre>
								<?php else : ?>
									<p class="lt-soft-text">订单支付完成后，买家可在订单页查看交付内容；在此之后管理员可核对下方内容。</p>
									<pre class="lt-pre"><?php echo esc_html( (string) ( $product['delivery_content'] ?? '' ) ); ?></pre>
								<?php endif; ?>
							</section>
						<?php endif; ?>
						<section class="lt-card lt-card--table">
							<div class="lt-card__head">
								<div>
									<h2>已发放卡密</h2>
									<p>仅展示已售出并分配给本订单的卡密</p>
								</div>
								<span class="lt-count-pill"><?php echo count( $cards ); ?> 张</span>
							</div>
							<?php if ( $cards ) : ?>
								<div class="lt-table-wrap">
									<table class="lt-table lt-table--cards">
										<thead><tr><th>卡号</th><th>卡密</th></tr></thead>
										<tbody>
											<?php foreach ( $cards as $card ) : ?>
												<tr>
													<td><code class="lt-code"><?php echo esc_html( (string) ( $card['card_no'] ?? '' ) ); ?></code></td>
													<td><code class="lt-code lt-code--secret"><?php echo esc_html( (string) ( $card['card_secret'] ?? '' ) ?: '—' ); ?></code></td>
												</tr>
											<?php endforeach; ?>
										</tbody>
									</table>
								</div>
							<?php else : ?>
								<div class="lt-empty lt-empty--table">
									<span class="lt-empty__icon dashicons dashicons-cart" aria-hidden="true"></span>
									<strong>暂无已发放卡密</strong>
									<p>
										<?php
										if ( 'pending' === $o_status ) {
											echo '订单尚未支付，支付成功并完成履约后会自动发放卡密。';
										} elseif ( 'cancelled' === $o_status ) {
											echo '订单已取消，未发放卡密。';
										} elseif ( 'failed' === $o_fulfill ) {
											echo '履约失败，尚未发卡。请查看元数据中的失败原因并人工处理。';
										} else {
											echo '本订单暂无分配卡密。若为内容交付商品，请查看上方内容交付物。';
										}
										?>
									</p>
								</div>
							<?php endif; ?>
						</section>
					<?php endif; ?>

					<?php if ( $subs ) : ?>
						<section class="lt-card lt-card--table">
							<div class="lt-card__head">
								<div>
									<h2>会员订阅</h2>
									<p>由本订单开通或延长的会员记录</p>
								</div>
							</div>
							<div class="lt-table-wrap">
								<table class="lt-table">
									<thead><tr><th>方案</th><th>开始时间</th><th>到期时间</th><th>状态</th></tr></thead>
									<tbody>
										<?php foreach ( $subs as $sub ) : ?>
											<tr>
												<td>
													<span class="lt-cell-title"><?php echo esc_html( (string) ( $sub['plan_title'] ?? '方案 #' . (int) ( $sub['plan_id'] ?? 0 ) ) ); ?></span>
													<span class="lt-sub">订阅 #<?php echo (int) ( $sub['id'] ?? 0 ); ?></span>
												</td>
												<td class="lt-nowrap"><?php echo esc_html( $format_dt( $sub['starts_at'] ?? '' ) ); ?></td>
												<td class="lt-nowrap"><?php echo esc_html( $format_dt( $sub['expires_at'] ?? '' ) ); ?></td>
												<td><?php echo Admin::badge( 'active' === ( $sub['status'] ?? '' ) ? '生效中' : '已取消', 'active' === ( $sub['status'] ?? '' ) ? 'success' : 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 badge() 中转义。 ?></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						</section>
					<?php endif; ?>

					<?php if ( $entitlements ) : ?>
						<section class="lt-card lt-card--table">
							<div class="lt-card__head">
								<div>
									<h2>内容权益</h2>
									<p>由本订单发放的阅读、复制或下载等权益</p>
								</div>
							</div>
							<div class="lt-table-wrap">
								<table class="lt-table">
									<thead><tr><th>权益类型</th><th>内容标识</th><th>归属</th><th>到期时间</th><th>发放时间</th></tr></thead>
									<tbody>
										<?php foreach ( $entitlements as $entitlement ) : ?>
											<tr>
												<td><?php echo esc_html( Admin::item_type_label( (string) ( $entitlement['item_type'] ?? '' ) ) ); ?></td>
												<td><code class="lt-code"><?php echo esc_html( (string) ( $entitlement['item_key'] ?? '' ) ); ?></code></td>
												<td>
													<?php if ( (int) ( $entitlement['user_id'] ?? 0 ) > 0 ) : ?>
														用户 #<?php echo (int) $entitlement['user_id']; ?>
													<?php else : ?>
														<span class="lt-muted">访客凭据</span>
													<?php endif; ?>
												</td>
												<td class="lt-nowrap"><?php echo '' !== (string) ( $entitlement['expires_at'] ?? '' ) ? esc_html( $format_dt( $entitlement['expires_at'] ) ) : '长期有效'; ?></td>
												<td class="lt-nowrap"><?php echo esc_html( $format_dt( $entitlement['created_at'] ?? '' ) ); ?></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						</section>
					<?php endif; ?>

					<section class="lt-card">
						<div class="lt-card__head">
							<div>
								<h2>订单元数据</h2>
								<p>支付回执、履约失败原因等原始 JSON 数据</p>
							</div>
						</div>
						<?php if ( '' !== $meta_json ) : ?>
							<details class="lt-details">
								<summary>展开查看元数据</summary>
								<pre class="lt-pre lt-pre--json"><?php echo esc_html( $meta_json ); ?></pre>
							</details>
						<?php else : ?>
							<p class="lt-muted">无额外元数据。</p>
						<?php endif; ?>
					</section>
				</div>

				<div class="lt-detail-side">
					<section class="lt-card">
						<div class="lt-card__head">
							<div>
								<h2>订单信息</h2>
								<p>时间均为站点时区</p>
							</div>
						</div>
						<dl class="lt-kv">
							<div><dt>订单号</dt><dd><code class="lt-code"><?php echo esc_html( $order_no ); ?></code></dd></div>
							<div><dt>创建时间</dt><dd><?php echo esc_html( $format_dt( $order['created_at'] ?? '', 'Y-m-d H:i:s' ) ); ?></dd></div>
							<div><dt>支付时间</dt><dd><?php echo esc_html( $format_dt( $order['paid_at'] ?? '', 'Y-m-d H:i:s' ) ); ?></dd></div>
							<div><dt>订单过期</dt><dd><?php echo esc_html( $format_dt( $order['expires_at'] ?? '', 'Y-m-d H:i:s' ) ); ?></dd></div>
							<div><dt>支付方式</dt><dd><?php echo esc_html( (string) ( $order['gateway'] ?? '' ) ?: '—' ); ?></dd></div>
							<div><dt>支付流水</dt><dd><code class="lt-code lt-code--break"><?php echo esc_html( (string) ( $order['gateway_txn'] ?? '' ) ?: '—' ); ?></code></dd></div>
							<div><dt>下单用户</dt><dd>
								<?php if ( is_array( $buyer_user ) ) : ?>
									<?php if ( ! empty( $buyer_user['edit_url'] ) ) : ?>
										<a href="<?php echo esc_url( $buyer_user['edit_url'] ); ?>"><?php echo esc_html( (string) $buyer_user['name'] ); ?></a>
									<?php else : ?>
										<?php echo esc_html( (string) $buyer_user['name'] ); ?>
									<?php endif; ?>
									<span class="lt-sub">#<?php echo (int) $buyer_user['id']; ?><?php echo '' !== (string) $buyer_user['email'] ? ' · ' . esc_html( (string) $buyer_user['email'] ) : ''; ?></span>
								<?php else : ?>
									<span class="lt-muted">访客下单</span>
								<?php endif; ?>
							</dd></div>
							<div><dt>买家姓名</dt><dd><?php echo esc_html( (string) ( $order['buyer_name'] ?? '' ) ?: '—' ); ?></dd></div>
							<div><dt>买家邮箱</dt><dd><code class="lt-code lt-code--break"><?php echo esc_html( (string) ( $order['buyer_email'] ?? '' ) ?: '—' ); ?></code></dd></div>
							<div><dt>买家电话</dt><dd><?php echo esc_html( (string) ( $order['buyer_phone'] ?? '' ) ?: '—' ); ?></dd></div>
							<div><dt>下单 IP</dt><dd><code class="lt-code"><?php echo esc_html( (string) ( $order['ip'] ?? '' ) ?: '—' ); ?></code></dd></div>
							<div><dt>最后更新</dt><dd><?php echo esc_html( $format_dt( $order['updated_at'] ?? '', 'Y-m-d H:i:s' ) ); ?></dd></div>
						</dl>
					</section>

					<section class="lt-card lt-card--soft" id="lt-order-refund">
						<div class="lt-card__head">
							<div>
								<h2>履约与售后</h2>
								<p>后台标记退款不会自动向支付渠道打款，请先在原支付渠道完成退款</p>
							</div>
						</div>
						<div class="lt-note-list">
							<?php if ( 'pending' === $o_status ) : ?>
								<div class="lt-note-list__item">
									<span class="lt-note-list__icon dashicons dashicons-clock" aria-hidden="true"></span>
									<p>待支付订单可取消；取消会释放预留卡密，不会产生扣款或退款。</p>
								</div>
							<?php endif; ?>
							<?php if ( 'failed' === $o_fulfill ) : ?>
								<div class="lt-note-list__item lt-note-list__item--danger">
									<span class="lt-note-list__icon dashicons dashicons-warning" aria-hidden="true"></span>
									<p>履约失败：订单仍为已支付，请查看元数据中的失败原因，人工补发卡密或权益。</p>
								</div>
							<?php endif; ?>
							<?php if ( 'paid' === $o_status ) : ?>
								<div class="lt-note-list__item">
									<span class="lt-note-list__icon dashicons dashicons-info-outline" aria-hidden="true"></span>
									<p>如已在原支付渠道完成全额退款，可在下方标记退款。系统将自动触发落地页分账取消/钱包扣回或权益包扣回。</p>
								</div>
							<?php elseif ( 'refunded' === $o_status ) : ?>
								<?php
								$refund_reason     = is_array( $meta ) ? (string) ( $meta['refund_reason'] ?? '' ) : '';
								$refunded_at       = is_array( $meta ) ? (string) ( $meta['refunded_at'] ?? '' ) : '';
								$settlement_status = (string) ( $data['settlement_status'] ?? '' );
								$settle_labels     = array(
									'cancelled'        => '待结算分账已取消',
									'reversed'         => '已从创作者钱包扣回',
									'clawback_pending' => '钱包余额不足，待补缴冲正（已暂停创作者提现）',
									'pending'          => '分账待结算',
									'settled'          => '分账已入账',
								);
								?>
								<div class="lt-note-list__item">
									<span class="lt-note-list__icon dashicons dashicons-undo" aria-hidden="true"></span>
									<p>
										<strong>已标记退款</strong>
										<?php if ( '' !== $refunded_at ) : ?>
											（<?php echo esc_html( $format_dt( $refunded_at, 'Y-m-d H:i:s' ) ); ?>）
										<?php endif; ?>
										<?php if ( '' !== $refund_reason ) : ?>
											<br>退款原因：<?php echo esc_html( $refund_reason ); ?>
										<?php endif; ?>
										<?php if ( 'landing' === $item_type && '' !== $settlement_status ) : ?>
											<br>分账冲正状态：<strong><?php echo esc_html( $settle_labels[ $settlement_status ] ?? $settlement_status ); ?></strong>
										<?php endif; ?>
									</p>
								</div>
								<?php if ( 'landing' === $item_type && 'clawback_pending' === $settlement_status ) : ?>
									<?php
									$open_form(
										'retry_clawback',
										array(
											'order_id' => $order_id,
											'order_no' => $order_no,
										),
										'lt-inline-form',
										'确认创作者钱包余额已充足并重试扣回分账金额？'
									);
									?>
									<button type="submit" class="button button-primary">重试分账冲正</button>
									<?php $close_form(); ?>
								<?php endif; ?>
							<?php endif; ?>
						</div>
						<?php if ( 'paid' === $o_status ) : ?>
							<hr class="lt-divider">
							<?php
							$open_form(
								'refund_order',
								array(
									'order_id' => $order_id,
									'order_no' => $order_no,
								),
								'lt-refund-form',
								'确认已向买家全额退款并标记此订单为已退款？落地页订单将自动取消待结算分账或从创作者钱包扣回，操作不可撤销。'
							);
							?>
							<div class="lt-form-grid lt-form-grid--single">
								<div class="lt-field">
									<label for="lt-refund-reason">退款原因 <span class="lt-req">*</span></label>
									<input type="text" id="lt-refund-reason" name="refund_reason" class="lt-input" maxlength="300" placeholder="例如：买家申请售后，已原路全额退回" required>
								</div>
								<div class="lt-field">
									<label>
										<input type="checkbox" name="refund_confirmed" value="1" required>
										我确认已通过原支付渠道向买家完成全额退款
									</label>
								</div>
								<div>
									<button type="submit" class="button lt-btn-danger">确认标记退款</button>
								</div>
							</div>
							<?php $close_form(); ?>
						<?php endif; ?>
					</section>
				</div>
			</div>
		<?php endif; ?>
	<?php else : ?>
		<?php
		$status   = (string) $data['status'];
		$search   = (string) $data['search'];
		$paged    = (int) $data['paged'];
		$total    = (int) $data['total'];
		$base_url = (string) $data['base_url'];
		$orders   = $data['orders'];
		$counts   = $data['counts'];
		$tabs     = array(
			''          => '全部',
			'pending'   => '待支付',
			'paid'      => '已支付',
			'cancelled' => '已取消',
			'refunded'  => '已退款',
		);
		$list_ctx = array_filter(
			array(
				'status' => $status,
				'q'      => $search,
				'paged'  => $paged > 1 ? $paged : '',
			),
			static fn( $value ) => '' !== $value
		);
		?>
		<div class="lt-page-head">
			<div>
				<p class="lt-eyebrow">ORDERS</p>
				<h1>订单管理</h1>
				<p class="lt-page-sub">按状态筛选并搜索订单号、买家邮箱或商品名称；已支付订单不会在本页自动退款。</p>
			</div>
			<div class="lt-page-actions">
				<a class="button" href="<?php echo esc_url( Admin::page_url( 'lt-commerce' ) ); ?>">返回概览</a>
			</div>
		</div>

		<?php if ( '' !== (string) ( $data['missing_service'] ?? '' ) ) : ?>
			<?php $render_service_missing( (string) $data['missing_service'] ); ?>
		<?php else : ?>
			<section class="lt-card lt-card--toolbar">
				<nav class="lt-tabs" aria-label="订单状态筛选">
					<?php foreach ( $tabs as $tab_status => $tab_label ) : ?>
						<?php
						$tab_args = array_filter(
							array(
								'status' => $tab_status,
								'q'      => $search,
							),
							static fn( $value ) => '' !== $value
						);
						$tab_count = '' === $tab_status ? (int) $counts['all'] : (int) ( $counts[ $tab_status ] ?? 0 );
						?>
						<a class="lt-tab<?php echo $status === $tab_status ? ' is-active' : ''; ?>" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-orders', $tab_args ) ); ?>">
							<?php echo esc_html( $tab_label ); ?><span class="lt-tab__count"><?php echo esc_html( number_format_i18n( $tab_count ) ); ?></span>
						</a>
					<?php endforeach; ?>
				</nav>
				<form class="lt-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
					<input type="hidden" name="page" value="lt-commerce-orders">
					<?php if ( '' !== $status ) : ?>
						<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
					<?php endif; ?>
					<label class="screen-reader-text" for="lt-order-search">搜索订单</label>
					<input type="search" id="lt-order-search" class="lt-input" name="q" value="<?php echo esc_attr( $search ); ?>" placeholder="订单号 / 邮箱 / 商品名称">
					<button type="submit" class="button">搜索</button>
					<?php if ( '' !== $search ) : ?>
						<a class="button button-link" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-orders', '' !== $status ? array( 'status' => $status ) : array() ) ); ?>">清除搜索</a>
					<?php endif; ?>
				</form>
			</section>

			<?php if ( '' !== (string) ( $data['error'] ?? '' ) ) : ?>
				<?php $render_inline_error( (string) $data['error'] ); ?>
			<?php endif; ?>

			<section class="lt-card lt-card--table">
				<div class="lt-card__head">
					<div>
						<h2>订单列表</h2>
						<p>共 <?php echo esc_html( number_format_i18n( $total ) ); ?> 笔符合条件的订单</p>
					</div>
				</div>
				<div class="lt-table-wrap">
					<table class="lt-table lt-table--orders">
						<thead>
							<tr>
								<th>订单号 / 时间</th>
								<th>商品</th>
								<th>买家</th>
								<th>金额</th>
								<th>状态 / 履约</th>
								<th>支付渠道</th>
								<th>操作</th>
							</tr>
						</thead>
						<tbody>
							<?php if ( ! $orders ) : ?>
								<?php $empty_table( 7, '没有符合条件的订单', '' !== $search || '' !== $status ? '尝试切换状态或清除搜索条件后重试。' : '顾客下单后，订单会显示在这里。' ); ?>
							<?php else : ?>
								<?php foreach ( $orders as $row ) : ?>
									<?php
									$row_id     = (int) ( $row['id'] ?? 0 );
									$row_no     = (string) ( $row['order_no'] ?? '' );
									$row_status = (string) ( $row['status'] ?? '' );
									$row_fulfil = (string) ( $row['fulfillment'] ?? 'none' );
									$detail_url = Admin::page_url( 'lt-commerce-orders', array( 'order_no' => $row_no ) );
									?>
									<tr>
										<td>
											<a class="lt-order-no" href="<?php echo esc_url( $detail_url ); ?>"><?php echo esc_html( $row_no ); ?></a>
											<span class="lt-sub"><?php echo esc_html( $format_dt( $row['created_at'] ?? '' ) ); ?></span>
										</td>
										<td>
											<span class="lt-cell-title"><?php echo esc_html( (string) ( $row['title'] ?? '—' ) ); ?></span>
											<span class="lt-sub"><?php echo esc_html( Admin::item_type_label( (string) ( $row['item_type'] ?? '' ) ) ); ?> × <?php echo (int) ( $row['quantity'] ?? 1 ); ?></span>
										</td>
										<td>
											<span><?php echo esc_html( (string) ( $row['buyer_name'] ?? '' ) ?: '—' ); ?></span>
											<span class="lt-sub"><?php echo esc_html( (string) ( $row['buyer_email'] ?? '' ) ?: '—' ); ?></span>
										</td>
										<td>
											<span class="lt-money"><?php echo esc_html( Money::format( (int) ( $row['payable_amount'] ?? 0 ) ) ); ?></span>
											<span class="lt-sub">
												<?php if ( (int) ( $row['discount_amount'] ?? 0 ) > 0 ) : ?>
													优惠 <?php echo esc_html( Money::format( (int) $row['discount_amount'] ) ); ?> ·
												<?php endif; ?>
												实付 <?php echo esc_html( Money::format( (int) ( $row['paid_amount'] ?? 0 ) ) ); ?>
											</span>
										</td>
										<td>
											<?php echo Admin::badge( Admin::order_status_label( $row_status ), $order_tones[ $row_status ] ?? 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 badge() 中转义。 ?>
											<span class="lt-sub"><?php echo esc_html( Admin::fulfillment_label( $row_fulfil ) ); ?></span>
										</td>
										<td>
											<span><?php echo esc_html( (string) ( $row['gateway'] ?? '' ) ?: '—' ); ?></span>
											<?php if ( '' !== (string) ( $row['gateway_txn'] ?? '' ) ) : ?>
												<span class="lt-sub lt-ellipsis" title="<?php echo esc_attr( (string) $row['gateway_txn'] ); ?>"><?php echo esc_html( (string) $row['gateway_txn'] ); ?></span>
											<?php endif; ?>
										</td>
										<td>
											<div class="lt-row-actions">
												<a class="button button-small" href="<?php echo esc_url( $detail_url ); ?>">查看详情</a>
												<?php if ( 'paid' === $row_status ) : ?>
													<a class="button button-small lt-btn-danger-ghost" href="<?php echo esc_url( $detail_url . '#lt-order-refund' ); ?>">标记退款</a>
												<?php endif; ?>
												<?php if ( 'pending' === $row_status ) : ?>
													<?php
													$open_form(
														'cancel_order',
														array_merge(
															array(
																'order_id' => $row_id,
																'order_no' => $row_no,
																'from'     => 'list',
															),
															$list_ctx
														),
														'lt-inline-form',
														'确认取消该待支付订单？预留卡密会被释放，此操作不会产生扣款或退款。'
													);
													?>
													<button type="submit" class="button button-small lt-btn-danger-ghost">取消订单</button>
													<?php $close_form(); ?>
												<?php endif; ?>
											</div>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
				<?php echo Admin::pagination( $total, (int) $data['per_page'], $paged, $base_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 pagination() 中转义。 ?>
			</section>
		<?php endif; ?>
	<?php endif; ?>
