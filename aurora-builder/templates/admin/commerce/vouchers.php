<?php
use Litheme\Commerce\Admin;
use Litheme\Commerce\Money;
?>
	<?php
	$status        = (string) $data['status'];
	$search        = (string) $data['search'];
	$paged         = (int) $data['paged'];
	$total         = (int) $data['total'];
	$base_url      = (string) $data['base_url'];
	$vouchers      = $data['vouchers'];
	$status_counts = $data['status_counts'];
	$all_count     = 0;
	foreach ( $status_counts as $count_info ) {
		$all_count += (int) $count_info['count'];
	}
	$tabs = array(
		''          => '全部',
		'available' => '可使用',
		'used'      => '已使用',
		'disabled'  => '已禁用',
	);
	?>
	<div class="lt-page-head">
		<div>
			<p class="lt-eyebrow">VOUCHERS</p>
			<h1>代金券</h1>
			<p class="lt-page-sub">生成充值代金券、按条件搜索与禁用未使用券，并导出当前筛选结果为 CSV。用户兑换后金额进入钱包余额。</p>
		</div>
	</div>

	<div class="lt-stats-grid lt-stats-grid--compact">
		<div class="lt-stat lt-stat--plain">
			<span class="lt-stat__icon lt-stat__icon--teal dashicons dashicons-tickets-alt" aria-hidden="true"></span>
			<span class="lt-stat__body"><span class="lt-stat__label">可使用</span><strong class="lt-stat__value"><?php echo esc_html( number_format_i18n( (int) $status_counts['available']['count'] ) ); ?><small>张</small></strong><span class="lt-stat__sub">面额合计 <?php echo esc_html( Money::format( (int) $status_counts['available']['amount'] ) ); ?></span></span>
		</div>
		<div class="lt-stat lt-stat--plain">
			<span class="lt-stat__icon lt-stat__icon--blue dashicons dashicons-yes-alt" aria-hidden="true"></span>
			<span class="lt-stat__body"><span class="lt-stat__label">已使用</span><strong class="lt-stat__value"><?php echo esc_html( number_format_i18n( (int) $status_counts['used']['count'] ) ); ?><small>张</small></strong><span class="lt-stat__sub">已兑换入账 <?php echo esc_html( Money::format( (int) $status_counts['used']['amount'] ) ); ?></span></span>
		</div>
		<div class="lt-stat lt-stat--plain">
			<span class="lt-stat__icon lt-stat__icon--slate dashicons dashicons-dismiss" aria-hidden="true"></span>
			<span class="lt-stat__body"><span class="lt-stat__label">已禁用</span><strong class="lt-stat__value"><?php echo esc_html( number_format_i18n( (int) $status_counts['disabled']['count'] ) ); ?><small>张</small></strong><span class="lt-stat__sub">禁用后不可兑换，记录保留</span></span>
		</div>
	</div>

	<section class="lt-card">
		<div class="lt-card__head">
			<div>
				<h2>生成代金券批次</h2>
				<p>一次生成 1–200 张不重复券码；面额按元填写，过期日期可选（按站点时区当日 23:59:59 到期）</p>
			</div>
		</div>
		<?php $open_form( 'generate_vouchers', array(), 'lt-voucher-gen-form' ); ?>
		<div class="lt-form-grid lt-form-grid--voucher">
			<div class="lt-field">
				<label for="lt-voucher-amount">面额（元） <span class="lt-req">*</span></label>
				<div class="lt-money-input"><span>¥</span><input type="text" id="lt-voucher-amount" name="amount" class="lt-input" value="" inputmode="decimal" autocomplete="off" placeholder="20.00" required></div>
			</div>
			<div class="lt-field">
				<label for="lt-voucher-quantity">生成数量（1–200） <span class="lt-req">*</span></label>
				<input type="number" id="lt-voucher-quantity" name="quantity" class="lt-input" value="10" min="1" max="200" step="1" required>
			</div>
			<div class="lt-field">
				<label for="lt-voucher-prefix">券码前缀（可选）</label>
				<input type="text" id="lt-voucher-prefix" name="prefix" class="lt-input" value="" maxlength="12" placeholder="如 VIP" autocomplete="off">
				<p class="lt-help">1–12 位字母或数字，将自动转为大写。</p>
			</div>
			<div class="lt-field">
				<label for="lt-voucher-expires">过期日期（可选）</label>
				<input type="date" id="lt-voucher-expires" name="expires_at" class="lt-input" value="">
				<p class="lt-help">留空表示长期有效；不可早于当前时间。</p>
			</div>
			<div class="lt-field">
				<label for="lt-voucher-title">代金券标题 <span class="lt-req">*</span></label>
				<input type="text" id="lt-voucher-title" name="title" class="lt-input" value="商城代金券" maxlength="160" required>
				<p class="lt-help">展示在用户钱包与兑换记录中。</p>
			</div>
			<div class="lt-field lt-field--action">
				<button type="submit" class="button button-primary button-hero"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>生成代金券</button>
			</div>
		</div>
		<?php $close_form(); ?>
	</section>

	<section class="lt-card lt-card--table">
		<div class="lt-card__head">
			<div>
				<h2>代金券列表</h2>
				<p>共 <?php echo esc_html( number_format_i18n( $total ) ); ?> 张符合条件的代金券</p>
			</div>
			<?php
			$open_form(
				'export_vouchers',
				array_filter(
					array(
						'status' => $status,
						'q'      => $search,
					),
					static fn( $value ) => '' !== $value
				),
				'lt-inline-form'
			);
			?>
			<button type="submit" class="button"><span class="dashicons dashicons-download" aria-hidden="true"></span>导出当前筛选 CSV</button>
			<?php $close_form(); ?>
		</div>
		<div class="lt-toolbar-row">
			<nav class="lt-tabs" aria-label="代金券状态筛选">
				<?php foreach ( $tabs as $tab_status => $tab_label ) : ?>
					<?php
					$tab_args = array_filter(
						array(
							'status' => $tab_status,
							'q'      => $search,
						),
						static fn( $value ) => '' !== $value
					);
					$tab_count = '' === $tab_status ? $all_count : (int) $status_counts[ $tab_status ]['count'];
					?>
					<a class="lt-tab<?php echo $status === $tab_status ? ' is-active' : ''; ?>" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-vouchers', $tab_args ) ); ?>">
						<?php echo esc_html( $tab_label ); ?><span class="lt-tab__count"><?php echo esc_html( number_format_i18n( $tab_count ) ); ?></span>
					</a>
				<?php endforeach; ?>
			</nav>
			<form class="lt-filters lt-filters--inline" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="lt-commerce-vouchers">
				<?php if ( '' !== $status ) : ?>
					<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
				<?php endif; ?>
				<label class="screen-reader-text" for="lt-voucher-search">搜索代金券</label>
				<input type="search" id="lt-voucher-search" class="lt-input" name="q" value="<?php echo esc_attr( $search ); ?>" placeholder="券码 / 标题 / 批次号">
				<button type="submit" class="button">搜索</button>
				<?php if ( '' !== $search ) : ?>
					<a class="button button-link" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-vouchers', '' !== $status ? array( 'status' => $status ) : array() ) ); ?>">清除</a>
				<?php endif; ?>
			</form>
		</div>
		<div class="lt-table-wrap">
			<table class="lt-table lt-table--vouchers">
				<thead>
					<tr>
						<th>券码</th>
						<th>标题 / 批次</th>
						<th>面额</th>
						<th>状态</th>
						<th>使用情况</th>
						<th>有效期 / 创建时间</th>
						<th>操作</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $vouchers ) : ?>
						<?php $empty_table( 7, '还没有符合条件的代金券', '' !== $search || '' !== $status ? '尝试切换状态或清除搜索条件。' : '在上方填写面额与数量，生成第一批代金券。' ); ?>
					<?php else : ?>
						<?php foreach ( $vouchers as $voucher ) : ?>
							<?php
							$v_id      = (int) $voucher['id'];
							$v_status  = (string) $voucher['status'];
							$v_expired = ! empty( $voucher['expires_at'] ) && strtotime( (string) $voucher['expires_at'] . ' UTC' ) < time();
							$v_user    = (string) ( $voucher['user_name'] ?? '' );
							$v_used_by = (int) ( $voucher['used_by'] ?? 0 );
							$v_ctx     = array_filter(
								array(
									'status' => $status,
									'q'      => $search,
									'paged'  => $paged > 1 ? $paged : '',
								),
								static fn( $value ) => '' !== $value
							);
							?>
							<tr>
								<td>
									<div class="lt-code-row">
										<code class="lt-code"><?php echo esc_html( (string) $voucher['code'] ); ?></code>
										<button type="button" class="lt-copy-btn" data-lt-copy="<?php echo esc_attr( (string) $voucher['code'] ); ?>" aria-label="复制券码 <?php echo esc_attr( (string) $voucher['code'] ); ?>">复制</button>
									</div>
								</td>
								<td>
									<span class="lt-cell-title"><?php echo esc_html( (string) $voucher['title'] ); ?></span>
									<span class="lt-sub">批次 <?php echo esc_html( (string) $voucher['batch_no'] ?: '—' ); ?></span>
								</td>
								<td><span class="lt-money"><?php echo esc_html( Money::format( (int) $voucher['amount'] ) ); ?></span></td>
								<td>
									<?php echo Admin::badge( Admin::voucher_status_label( $v_status ), $voucher_tones[ $v_status ] ?? 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 badge() 中转义。 ?>
									<?php if ( 'available' === $v_status && $v_expired ) : ?>
										<span class="lt-badge lt-badge--warning">已过期</span>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( $v_used_by > 0 ) : ?>
										<span><?php echo esc_html( '' !== $v_user ? $v_user : '用户 #' . $v_used_by ); ?></span>
										<span class="lt-sub">ID #<?php echo (int) $v_used_by; ?><?php echo ! empty( $voucher['used_at'] ) ? ' · ' . esc_html( $format_dt( $voucher['used_at'] ) ) : ''; ?></span>
									<?php else : ?>
										<span class="lt-muted">—</span>
									<?php endif; ?>
								</td>
								<td>
									<span><?php echo ! empty( $voucher['expires_at'] ) ? esc_html( $format_dt( $voucher['expires_at'] ) ) : '长期有效'; ?></span>
									<span class="lt-sub">创建 <?php echo esc_html( $format_dt( $voucher['created_at'] ?? '' ) ); ?></span>
								</td>
								<td>
									<?php if ( 'available' === $v_status ) : ?>
										<?php
										$open_form(
											'disable_voucher',
											array_merge( array( 'voucher_id' => $v_id ), $v_ctx ),
											'lt-inline-form',
											'确认禁用该代金券？禁用后用户将无法兑换，且不可恢复。'
										);
										?>
										<button type="submit" class="button button-small lt-btn-danger-ghost">禁用</button>
										<?php $close_form(); ?>
									<?php else : ?>
										<span class="lt-muted">—</span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php echo Admin::pagination( $total, (int) $data['per_page'], $paged, $base_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 pagination() 中转义。 ?>
	</section>
