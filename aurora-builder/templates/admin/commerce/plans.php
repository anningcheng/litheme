<?php
use Litheme\Commerce\Admin;
use Litheme\Commerce\Memberships;
use Litheme\Commerce\Money;
?>
	<?php if ( 'form' === ( $data['mode'] ?? '' ) ) : ?>
		<?php
		$plan     = $data['plan'];
		$is_new   = ! empty( $data['is_new'] );
		$groups   = $data['groups'];
		$back_url = Admin::page_url( 'lt-commerce-plans' );
		?>
		<a class="lt-back" href="<?php echo esc_url( $back_url ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>返回会员方案</a>
		<?php if ( '' !== (string) ( $data['missing_service'] ?? '' ) ) : ?>
			<?php $render_service_missing( (string) $data['missing_service'] ); ?>
		<?php elseif ( ! empty( $data['missing'] ) ) : ?>
			<div class="lt-page-head"><div><p class="lt-eyebrow">MEMBERSHIP PLAN</p><h1>方案不存在</h1></div></div>
			<div class="lt-card lt-empty lt-empty--error">
				<span class="lt-empty__icon dashicons dashicons-warning" aria-hidden="true"></span>
				<h2>未找到该会员方案</h2>
				<p>方案可能已被删除，请返回列表查看现有方案。</p>
				<a class="button button-primary" href="<?php echo esc_url( $back_url ); ?>">返回会员方案</a>
			</div>
		<?php else : ?>
			<div class="lt-page-head">
				<div>
					<p class="lt-eyebrow"><?php echo $is_new ? 'NEW MEMBERSHIP PLAN' : 'MEMBERSHIP PLAN #' . (int) $plan['id']; ?></p>
					<h1><?php echo $is_new ? '新增会员方案' : '编辑会员方案'; ?></h1>
					<p class="lt-page-sub">设置价格、有效期、会员组与折扣；权益说明每行一条，将在前台方案卡片中逐条展示。</p>
				</div>
				<div class="lt-page-actions"><a class="button" href="<?php echo esc_url( $back_url ); ?>">返回列表</a></div>
			</div>

			<?php $open_form( 'save_plan', $is_new ? array() : array( 'plan_id' => (int) $plan['id'] ), 'lt-editor-form' ); ?>
			<div class="lt-editor-grid">
				<div class="lt-editor-main">
					<section class="lt-card">
						<div class="lt-card__head">
							<div>
								<h2>方案信息</h2>
								<p>前台会员中心与购买页展示的标题、简介与角标</p>
							</div>
						</div>
						<div class="lt-form-grid">
							<div class="lt-field">
								<label for="lt-plan-title">方案名称 <span class="lt-req">*</span></label>
								<input type="text" id="lt-plan-title" name="title" class="lt-input" value="<?php echo esc_attr( (string) $plan['title'] ); ?>" maxlength="120" required>
							</div>
							<div class="lt-field">
								<label for="lt-plan-badge">角标</label>
								<input type="text" id="lt-plan-badge" name="badge" class="lt-input" value="<?php echo esc_attr( (string) $plan['badge'] ); ?>" maxlength="32" placeholder="如：推荐、超值">
							</div>
							<div class="lt-field lt-field--full">
								<label for="lt-plan-subtitle">副标题</label>
								<input type="text" id="lt-plan-subtitle" name="subtitle" class="lt-input" value="<?php echo esc_attr( (string) $plan['subtitle'] ); ?>" maxlength="190" placeholder="一句话描述方案定位">
							</div>
							<div class="lt-field lt-field--full">
								<label for="lt-plan-description">方案说明</label>
								<textarea id="lt-plan-description" name="description" class="lt-input" rows="4"><?php echo esc_textarea( (string) $plan['description'] ); ?></textarea>
								<p class="lt-help">支持基础 HTML 标签，换行会保留；不安全标签保存时会被过滤。</p>
							</div>
						</div>
					</section>

					<section class="lt-card">
						<div class="lt-card__head">
							<div>
								<h2>价格与时长</h2>
								<p>金额按元录入，保存时转换为整数分；折扣 100 表示无折扣</p>
							</div>
						</div>
						<div class="lt-form-grid">
							<div class="lt-field">
								<label for="lt-plan-price">售价（元） <span class="lt-req">*</span></label>
								<div class="lt-money-input"><span>¥</span><input type="text" id="lt-plan-price" name="price" class="lt-input" value="<?php echo esc_attr( Money::plain( (int) $plan['price'] ) ); ?>" inputmode="decimal" autocomplete="off" placeholder="0.00" required></div>
							</div>
							<div class="lt-field">
								<label for="lt-plan-original-price">原价（元）</label>
								<div class="lt-money-input"><span>¥</span><input type="text" id="lt-plan-original-price" name="original_price" class="lt-input" value="<?php echo esc_attr( Money::plain( (int) $plan['original_price'] ) ); ?>" inputmode="decimal" autocomplete="off" placeholder="0.00"></div>
								<p class="lt-help">用于划线价展示；填 0 或留空表示不设置原价。</p>
							</div>
							<div class="lt-field">
								<label for="lt-plan-duration">会员时长（天） <span class="lt-req">*</span></label>
								<input type="number" id="lt-plan-duration" name="duration_days" class="lt-input" value="<?php echo (int) $plan['duration_days']; ?>" min="1" max="36500" step="1" required>
								<p class="lt-help">1–36500 天；续费时从当前最晚有效期顺延。</p>
							</div>
							<div class="lt-field">
								<label for="lt-plan-discount">会员折扣（1–100） <span class="lt-req">*</span></label>
								<input type="number" id="lt-plan-discount" name="discount_rate" class="lt-input" value="<?php echo (int) $plan['discount_rate']; ?>" min="1" max="100" step="1" required>
								<p class="lt-help">100 表示无折扣；例如 90 表示按 90% 计价（9 折）。</p>
							</div>
						</div>
					</section>

					<section class="lt-card">
						<div class="lt-card__head">
							<div>
								<h2>会员组与权益</h2>
								<p>关联用户组后，有效订阅期内用户自动享有该组权益；权益每行一条</p>
							</div>
						</div>
						<div class="lt-form-grid">
							<div class="lt-field">
								<label for="lt-plan-group">关联会员组</label>
								<select id="lt-plan-group" name="group_id" class="lt-input">
									<option value="0" <?php echo 0 === (int) $plan['group_id'] ? ' selected' : ''; ?>>不绑定会员组</option>
									<?php foreach ( $groups as $group ) : ?>
										<option value="<?php echo (int) $group['id']; ?>" <?php echo (int) $plan['group_id'] === (int) $group['id'] ? ' selected' : ''; ?>>
											<?php echo esc_html( $group['name'] . ( $group['is_default'] ? '（默认组）' : '' ) ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<p class="lt-help">用户组可在 <a href="<?php echo esc_url( Admin::page_url( 'lt-commerce-groups' ) ); ?>">用户分组</a> 中管理。</p>
							</div>
							<div class="lt-field">
								<label for="lt-plan-status">方案状态</label>
								<select id="lt-plan-status" name="status" class="lt-input">
									<option value="active" <?php echo 'active' === $plan['status'] ? ' selected' : ''; ?>>上架中（可购买）</option>
									<option value="inactive" <?php echo 'inactive' === $plan['status'] ? ' selected' : ''; ?>>已下架（不展示）</option>
								</select>
							</div>
							<div class="lt-field lt-field--full">
								<label for="lt-plan-features">权益说明（每行一条）</label>
								<textarea id="lt-plan-features" name="features" class="lt-input" rows="6" placeholder="享受 VIP 会员组专属折扣&#10;会员专属身份标识&#10;优先客服支持"><?php echo esc_textarea( (string) $plan['features_text'] ); ?></textarea>
								<p class="lt-help">最多 50 条，每条不超过 190 个字符；空行会自动忽略。</p>
							</div>
						</div>
					</section>
					<?php if ( class_exists( \Litheme\Saas\QuotaGuard::class ) && \Litheme\Saas\Config::enabled() ) : ?>
						<?php $vip_defaults = \Litheme\Saas\QuotaGuard::vip_benefits( array() ); ?>
						<section class="lt-card">
							<div class="lt-card__head">
								<div>
									<h2>落地页创作者权益</h2>
									<p>留空时沿用主题设置中的有效会员默认值。数值 0 或选择关闭会覆盖默认值。</p>
								</div>
							</div>
							<div class="lt-form-grid">
								<?php foreach ( Memberships::SAAS_LIMITS as $key => [ $label, $min, $max ] ) : ?>
									<div class="lt-field">
										<label for="lt-plan-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
										<input type="number" class="lt-input" id="lt-plan-<?php echo esc_attr( $key ); ?>" name="saas_meta[<?php echo esc_attr( $key ); ?>]"
											value="<?php echo esc_attr( (string) ( $plan['saas_meta'][ $key ] ?? '' ) ); ?>" placeholder="默认 <?php echo (int) $vip_defaults[ $key ]; ?>"
											min="<?php echo (int) $min; ?>" max="<?php echo (int) $max; ?>" step="1">
									</div>
								<?php endforeach; ?>
								<?php foreach ( Memberships::SAAS_SWITCHES as $key => $label ) : ?>
									<?php $choice = isset( $plan['saas_meta'][ $key ] ) ? (int) $plan['saas_meta'][ $key ] : -1; ?>
									<div class="lt-field">
										<label for="lt-plan-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
										<select class="lt-input" id="lt-plan-<?php echo esc_attr( $key ); ?>" name="saas_meta[<?php echo esc_attr( $key ); ?>]">
											<option value="" <?php selected( $choice, -1 ); ?>>沿用默认（<?php echo $vip_defaults[ $key ] ? '开启' : '关闭'; ?>）</option>
											<option value="1" <?php selected( $choice, 1 ); ?>>开启</option>
											<option value="0" <?php selected( $choice, 0 ); ?>>关闭</option>
										</select>
									</div>
								<?php endforeach; ?>
							</div>
						</section>
					<?php endif; ?>
				</div>

				<div class="lt-editor-side">
					<section class="lt-card">
						<div class="lt-card__head">
							<div>
								<h2>排序与保存</h2>
								<p>数值越小越靠前</p>
							</div>
						</div>
						<div class="lt-form-grid lt-form-grid--single">
							<div class="lt-field">
								<label for="lt-plan-sort">排序值</label>
								<input type="number" id="lt-plan-sort" name="sort_order" class="lt-input" value="<?php echo (int) $plan['sort_order']; ?>" step="1">
							</div>
						</div>
						<div class="lt-form-actions lt-form-actions--stack">
							<button type="submit" class="button button-primary button-hero"><span class="dashicons dashicons-saved" aria-hidden="true"></span>保存会员方案</button>
							<a class="button" href="<?php echo esc_url( $back_url ); ?>">取消并返回</a>
						</div>
					</section>
				</div>
			</div>
			<?php $close_form(); ?>
		<?php endif; ?>

	<?php else : ?>
		<?php
		$plans       = $data['plans'];
		$groups      = $data['groups'];
		$sub_counts  = $data['sub_counts'];
		$total       = (int) $data['total'];
		$paged       = (int) $data['paged'];
		$status      = (string) $data['status'];
		$search      = (string) $data['search'];
		$base_url    = (string) $data['base_url'];
		$group_names = array();
		foreach ( $groups as $group ) {
			$group_names[ (int) $group['id'] ] = (string) $group['name'];
		}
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
				<p class="lt-eyebrow">MEMBERSHIPS</p>
				<h1>会员方案</h1>
				<p class="lt-page-sub">维护月卡、年卡等会员方案。已有订阅记录的方案在删除时会自动改为下架，以保留历史订单与订阅。</p>
			</div>
			<div class="lt-page-actions">
				<a class="button button-primary" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-plans', array( 'view' => 'new' ) ) ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>新增方案</a>
			</div>
		</div>

		<?php if ( '' !== (string) ( $data['missing_service'] ?? '' ) ) : ?>
			<?php $render_service_missing( (string) $data['missing_service'] ); ?>
		<?php else : ?>
			<section class="lt-card lt-card--toolbar">
				<form class="lt-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
					<input type="hidden" name="page" value="lt-commerce-plans">
					<label class="screen-reader-text" for="lt-plan-search">搜索会员方案</label>
					<input type="search" id="lt-plan-search" class="lt-input" name="q" value="<?php echo esc_attr( $search ); ?>" placeholder="方案名称 / 副标题">
					<label class="screen-reader-text" for="lt-plan-filter-status">状态</label>
					<select id="lt-plan-filter-status" name="status" class="lt-input">
						<option value="">全部状态</option>
						<option value="active" <?php echo 'active' === $status ? ' selected' : ''; ?>>上架中</option>
						<option value="inactive" <?php echo 'inactive' === $status ? ' selected' : ''; ?>>已下架</option>
					</select>
					<button type="submit" class="button">筛选</button>
					<?php if ( '' !== $search || '' !== $status ) : ?>
						<a class="button button-link" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-plans' ) ); ?>">重置</a>
					<?php endif; ?>
				</form>
			</section>
			<?php if ( '' !== (string) ( $data['error'] ?? '' ) ) : ?>
				<?php $render_inline_error( (string) $data['error'] ); ?>
			<?php endif; ?>
			<section class="lt-card lt-card--table">
				<div class="lt-card__head">
					<div>
						<h2>方案列表</h2>
						<p>共 <?php echo esc_html( number_format_i18n( $total ) ); ?> 个符合条件的方案</p>
					</div>
				</div>
				<div class="lt-table-wrap">
					<table class="lt-table lt-table--plans">
						<thead>
							<tr>
								<th>方案</th>
								<th>售价</th>
								<th>时长与折扣</th>
								<th>会员组</th>
								<th>权益</th>
								<th>订阅</th>
								<th>状态 / 排序</th>
								<th>操作</th>
							</tr>
						</thead>
						<tbody>
							<?php if ( ! $plans ) : ?>
								<?php $empty_table( 8, '还没有符合条件的会员方案', '' !== $search || '' !== $status ? '尝试调整筛选条件，或新增一个方案。' : '点击右上角「新增方案」创建月卡、年卡等会员方案，也可以在概览页补齐示例数据。' ); ?>
							<?php else : ?>
								<?php foreach ( $plans as $item ) : ?>
									<?php
									$item_id   = (int) $item['id'];
									$edit_url  = Admin::page_url( 'lt-commerce-plans', array( 'view' => 'edit', 'plan_id' => $item_id ) );
									$plan_subs = $sub_counts[ $item_id ] ?? array( 'total' => 0, 'active' => 0 );
									$features  = ! empty( $item['feature_list'] ) && is_array( $item['feature_list'] ) ? $item['feature_list'] : array();
									?>
									<tr>
										<td>
											<a class="lt-cell-title" href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( (string) $item['title'] ); ?></a>
											<?php if ( ! empty( $item['badge'] ) ) : ?>
												<span class="lt-inline-badge"><?php echo esc_html( (string) $item['badge'] ); ?></span>
											<?php endif; ?>
											<span class="lt-sub"><?php echo esc_html( (string) $item['subtitle'] ?: 'ID #' . $item_id ); ?></span>
										</td>
										<td>
											<span class="lt-money"><?php echo esc_html( Money::format( (int) $item['price'] ) ); ?></span>
											<?php if ( (int) $item['original_price'] > 0 && (int) $item['original_price'] > (int) $item['price'] ) : ?>
												<span class="lt-sub lt-strike"><?php echo esc_html( Money::format( (int) $item['original_price'] ) ); ?></span>
											<?php endif; ?>
										</td>
										<td>
											<span><?php echo (int) $item['duration_days']; ?> 天</span>
											<span class="lt-sub"><?php echo esc_html( $discount_text( (int) $item['discount_rate'] ) ); ?></span>
										</td>
										<td>
											<?php if ( (int) $item['group_id'] > 0 && isset( $group_names[ (int) $item['group_id'] ] ) ) : ?>
												<?php echo esc_html( $group_names[ (int) $item['group_id'] ] ); ?>
											<?php elseif ( (int) $item['group_id'] > 0 ) : ?>
												<span class="lt-muted">已删除分组 #<?php echo (int) $item['group_id']; ?></span>
											<?php else : ?>
												<span class="lt-muted">不绑定</span>
											<?php endif; ?>
										</td>
										<td>
											<?php if ( $features ) : ?>
												<span><?php echo esc_html( (string) $features[0] ); ?></span>
												<span class="lt-sub">共 <?php echo count( $features ); ?> 条<?php echo count( $features ) > 1 ? '：' . esc_html( (string) $features[1] ) : ''; ?></span>
											<?php else : ?>
												<span class="lt-muted">未填写</span>
											<?php endif; ?>
										</td>
										<td>
											<span><?php echo (int) $plan_subs['total']; ?> 条</span>
											<span class="lt-sub">有效 <?php echo (int) $plan_subs['active']; ?> 条</span>
										</td>
										<td>
											<?php echo Admin::badge( $status_label( (string) $item['status'] ), 'active' === $item['status'] ? 'success' : 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 badge() 中转义。 ?>
											<span class="lt-sub">排序 <?php echo (int) $item['sort_order']; ?></span>
										</td>
										<td>
											<div class="lt-row-actions">
												<a class="button button-small" href="<?php echo esc_url( $edit_url ); ?>">编辑</a>
												<?php
												$open_form(
													'delete_plan',
													array_merge( array( 'plan_id' => $item_id ), $list_ctx ),
													'lt-inline-form',
													'确认删除该会员方案？若已有订阅记录，将仅下架并保留历史订阅；无订阅记录时会被永久删除。'
												);
												?>
												<button type="submit" class="button button-small lt-btn-danger-ghost">删除</button>
												<?php $close_form(); ?>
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
