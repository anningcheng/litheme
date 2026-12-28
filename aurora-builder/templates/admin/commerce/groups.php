<?php
use Litheme\Commerce\Admin;
?>
	<?php if ( 'form' === ( $data['mode'] ?? '' ) ) : ?>
		<?php
		$group    = $data['group'];
		$is_new   = ! empty( $data['is_new'] );
		$back_url = Admin::page_url( 'lt-commerce-groups' );
		?>
		<a class="lt-back" href="<?php echo esc_url( $back_url ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>返回用户分组</a>
		<?php if ( ! empty( $data['missing'] ) ) : ?>
			<div class="lt-page-head"><div><p class="lt-eyebrow">USER GROUP</p><h1>分组不存在</h1></div></div>
			<div class="lt-card lt-empty lt-empty--error">
				<span class="lt-empty__icon dashicons dashicons-warning" aria-hidden="true"></span>
				<h2>未找到该用户分组</h2>
				<p>分组可能已被删除，请返回列表查看现有分组。</p>
				<a class="button button-primary" href="<?php echo esc_url( $back_url ); ?>">返回用户分组</a>
			</div>
		<?php else : ?>
			<div class="lt-page-head">
				<div>
					<p class="lt-eyebrow"><?php echo $is_new ? 'NEW USER GROUP' : 'USER GROUP #' . (int) $group['id']; ?></p>
					<h1><?php echo $is_new ? '新增用户分组' : '编辑用户分组'; ?></h1>
					<p class="lt-page-sub">用户分组可用于专属折扣、内容权限与会员方案关联。同一时间仅有一个默认组。</p>
				</div>
				<div class="lt-page-actions"><a class="button" href="<?php echo esc_url( $back_url ); ?>">返回列表</a></div>
			</div>

			<?php $open_form( 'save_group', $is_new ? array() : array( 'group_id' => (int) $group['id'] ), 'lt-editor-form' ); ?>
			<div class="lt-editor-grid">
				<div class="lt-editor-main">
					<section class="lt-card">
						<div class="lt-card__head">
							<div>
								<h2>分组信息</h2>
								<p>名称、别名与内部说明</p>
							</div>
						</div>
						<div class="lt-form-grid">
							<div class="lt-field">
								<label for="lt-group-name">分组名称 <span class="lt-req">*</span></label>
								<input type="text" id="lt-group-name" name="name" class="lt-input" value="<?php echo esc_attr( (string) $group['name'] ); ?>" maxlength="80" required>
							</div>
							<div class="lt-field">
								<label for="lt-group-slug">别名（slug）</label>
								<input type="text" id="lt-group-slug" name="slug" class="lt-input" value="<?php echo esc_attr( (string) $group['slug'] ); ?>" maxlength="80" placeholder="留空自动生成，如 vip">
								<p class="lt-help"><?php echo $is_new ? '留空会由名称自动生成；重复时会自动追加序号。' : '留空将保留当前别名；修改时会自动去重。'; ?></p>
							</div>
							<div class="lt-field lt-field--full">
								<label for="lt-group-description">分组说明</label>
								<textarea id="lt-group-description" name="description" class="lt-input" rows="4" placeholder="仅后台说明与部分前台成员展示使用"><?php echo esc_textarea( (string) $group['description'] ); ?></textarea>
								<p class="lt-help">最多 2000 个字符。</p>
							</div>
						</div>
					</section>

					<section class="lt-card">
						<div class="lt-card__head">
							<div>
								<h2>折扣与默认设置</h2>
								<p>显式加入该组的用户按此折扣计价；会员方案也可带来分组权益</p>
							</div>
						</div>
						<div class="lt-form-grid">
							<div class="lt-field">
								<label for="lt-group-discount">折扣比例（1–100） <span class="lt-req">*</span></label>
								<input type="number" id="lt-group-discount" name="discount_rate" class="lt-input" value="<?php echo (int) $group['discount_rate']; ?>" min="1" max="100" step="1" required>
								<p class="lt-help">100 表示无折扣；90 表示 9 折；数值越小优惠越大。</p>
							</div>
							<div class="lt-field">
								<label for="lt-group-color">徽标颜色</label>
								<div class="lt-color-field">
									<input type="color" id="lt-group-color" name="badge_color" value="<?php echo esc_attr( $normalize_hex( (string) $group['badge_color'] ) ); ?>">
									<code><?php echo esc_html( $normalize_hex( (string) $group['badge_color'] ) ); ?></code>
								</div>
								<p class="lt-help">显示在用户列表分组标识与会员中心分组徽章上。</p>
							</div>
							<div class="lt-field lt-field--full">
								<div class="lt-check-card">
									<input type="hidden" name="is_default" value="0">
									<label class="lt-check">
										<input type="checkbox" name="is_default" value="1" <?php echo ! empty( $group['is_default'] ) ? ' checked' : ''; ?>>
										<span><strong>设为默认用户组</strong><small>新注册用户会自动加入默认组；启用后会自动取消其他分组的默认标记。默认组不可删除。</small></span>
									</label>
								</div>
							</div>
						</div>
					</section>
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
								<label for="lt-group-sort">排序值</label>
								<input type="number" id="lt-group-sort" name="sort_order" class="lt-input" value="<?php echo (int) $group['sort_order']; ?>" step="1">
							</div>
							<?php if ( ! $is_new ) : ?>
								<div class="lt-field">
									<label>显式成员数</label>
									<div class="lt-readonly-value"><?php echo esc_html( number_format_i18n( (int) ( $group['members'] ?? 0 ) ) ); ?> 人</div>
									<p class="lt-help">统计用户 meta <code>_lt_group_id</code>；通过会员方案临时获得的组成员不在此计数内。</p>
								</div>
							<?php endif; ?>
						</div>
						<div class="lt-form-actions lt-form-actions--stack">
							<button type="submit" class="button button-primary button-hero"><span class="dashicons dashicons-saved" aria-hidden="true"></span>保存用户分组</button>
							<a class="button" href="<?php echo esc_url( $back_url ); ?>">取消并返回</a>
						</div>
					</section>
				</div>
			</div>
			<?php $close_form(); ?>
		<?php endif; ?>

	<?php else : ?>
		<?php
		$groups         = $data['groups'];
		$total          = (int) $data['total'];
		$paged          = (int) $data['paged'];
		$search         = (string) $data['search'];
		$default_filter = (string) $data['default_filter'];
		$base_url       = (string) $data['base_url'];
		$list_ctx       = array_filter(
			array(
				'q'             => $search,
				'default_group' => $default_filter,
				'paged'         => $paged > 1 ? $paged : '',
			),
			static fn( $value ) => '' !== $value
		);
		?>
		<div class="lt-page-head">
			<div>
				<p class="lt-eyebrow">USER GROUPS</p>
				<h1>用户分组</h1>
				<p class="lt-page-sub">创建用户分组、配置专属折扣与默认组。成员数统计用户资料页中显式指定的分组。</p>
			</div>
			<div class="lt-page-actions">
				<a class="button button-primary" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-groups', array( 'view' => 'new' ) ) ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>新增用户分组</a>
			</div>
		</div>

		<section class="lt-card lt-card--toolbar">
			<form class="lt-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="lt-commerce-groups">
				<label class="screen-reader-text" for="lt-group-search">搜索用户分组</label>
				<input type="search" id="lt-group-search" class="lt-input" name="q" value="<?php echo esc_attr( $search ); ?>" placeholder="分组名称 / 别名 / 说明">
				<label class="screen-reader-text" for="lt-group-default-filter">默认组筛选</label>
				<select id="lt-group-default-filter" name="default_group" class="lt-input">
					<option value="">全部类型</option>
					<option value="1" <?php echo '1' === $default_filter ? ' selected' : ''; ?>>仅默认组</option>
					<option value="0" <?php echo '0' === $default_filter ? ' selected' : ''; ?>>非默认组</option>
				</select>
				<button type="submit" class="button">筛选</button>
				<?php if ( '' !== $search || '' !== $default_filter ) : ?>
					<a class="button button-link" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-groups' ) ); ?>">重置</a>
				<?php endif; ?>
			</form>
		</section>

		<section class="lt-card lt-card--table">
			<div class="lt-card__head">
				<div>
					<h2>分组列表</h2>
					<p>共 <?php echo esc_html( number_format_i18n( $total ) ); ?> 个符合条件的分组</p>
				</div>
			</div>
			<div class="lt-table-wrap">
				<table class="lt-table lt-table--groups">
					<thead>
						<tr>
							<th>分组</th>
							<th>别名</th>
							<th>说明</th>
							<th>折扣</th>
							<th>显式成员</th>
							<th>排序</th>
							<th>操作</th>
						</tr>
					</thead>
					<tbody>
						<?php if ( ! $groups ) : ?>
							<?php $empty_table( 7, '还没有符合条件的用户分组', '' !== $search || '' !== $default_filter ? '尝试调整筛选条件，或新增一个分组。' : '点击右上角「新增用户分组」创建普通会员、VIP 会员等分组，也可以在概览页补齐示例数据。' ); ?>
						<?php else : ?>
							<?php foreach ( $groups as $item ) : ?>
								<?php
								$item_id  = (int) $item['id'];
								$edit_url = Admin::page_url( 'lt-commerce-groups', array( 'view' => 'edit', 'group_id' => $item_id ) );
								$color    = sanitize_hex_color( (string) $item['badge_color'] ) ?: '#64748b';
								?>
								<tr>
									<td>
										<div class="lt-group-name">
											<span class="lt-color-dot" style="background: <?php echo esc_attr( $color ); ?>;" aria-hidden="true"></span>
											<a class="lt-cell-title" href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( (string) $item['name'] ); ?></a>
											<?php if ( ! empty( $item['is_default'] ) ) : ?>
												<span class="lt-badge lt-badge--violet">默认组</span>
											<?php endif; ?>
										</div>
										<span class="lt-sub">ID #<?php echo $item_id; ?></span>
									</td>
									<td><code class="lt-code"><?php echo esc_html( (string) $item['slug'] ); ?></code></td>
									<td><span class="lt-clamp"><?php echo esc_html( (string) $item['description'] ?: '—' ); ?></span></td>
									<td><span><?php echo esc_html( $discount_text( (int) $item['discount_rate'] ) ); ?></span></td>
									<td><span><?php echo esc_html( number_format_i18n( (int) $item['members'] ) ); ?> 人</span></td>
									<td><?php echo (int) $item['sort_order']; ?></td>
									<td>
										<div class="lt-row-actions">
											<a class="button button-small" href="<?php echo esc_url( $edit_url ); ?>">编辑</a>
											<?php if ( ! empty( $item['is_default'] ) ) : ?>
												<span class="lt-muted lt-nowrap">默认组保留</span>
											<?php else : ?>
												<?php
												$open_form(
													'delete_group',
													array_merge( array( 'group_id' => $item_id ), $list_ctx ),
													'lt-inline-form',
													'确认删除该用户分组？相关用户的显式分组会被清空，绑定该组的会员方案将改为不绑定。此操作不可撤销。'
												);
												?>
												<button type="submit" class="button button-small lt-btn-danger-ghost">删除</button>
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
