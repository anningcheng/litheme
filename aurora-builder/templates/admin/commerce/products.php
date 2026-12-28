<?php
use Litheme\Commerce\Admin;
use Litheme\Commerce\Money;
use Litheme\Commerce\Shop;
?>
	<?php if ( 'form' === ( $data['mode'] ?? '' ) ) : ?>
		<?php
		$product  = $data['product'];
		$is_new   = ! empty( $data['is_new'] );
		$back_url = Admin::page_url( 'lt-commerce-products' );
		?>
		<a class="lt-back" href="<?php echo esc_url( $back_url ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>返回商品列表</a>
		<?php if ( '' !== (string) ( $data['missing_service'] ?? '' ) ) : ?>
			<?php $render_service_missing( (string) $data['missing_service'] ); ?>
		<?php elseif ( ! empty( $data['missing'] ) ) : ?>
			<div class="lt-page-head"><div><p class="lt-eyebrow">PRODUCT</p><h1>商品不存在</h1></div></div>
			<div class="lt-card lt-empty lt-empty--error">
				<span class="lt-empty__icon dashicons dashicons-warning" aria-hidden="true"></span>
				<h2>未找到该商品</h2>
				<p>商品可能已被删除，请返回列表查看现有商品。</p>
				<a class="button button-primary" href="<?php echo esc_url( $back_url ); ?>">返回商品列表</a>
			</div>
		<?php else : ?>
			<div class="lt-page-head">
				<div>
					<p class="lt-eyebrow"><?php echo $is_new ? 'NEW PRODUCT' : 'PRODUCT #' . (int) $product['id']; ?></p>
					<h1><?php echo $is_new ? '新增商品' : '编辑商品'; ?></h1>
					<p class="lt-page-sub">配置商品信息、价格与交付方式。金额按元录入，保存时由服务端转换为整数分。</p>
				</div>
				<div class="lt-page-actions">
					<?php if ( ! $is_new ) : ?>
						<a class="button" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-products', array( 'view' => 'inventory', 'product_id' => (int) $product['id'] ) ) ); ?>">
						<span class="dashicons dashicons-archive" aria-hidden="true"></span><?php echo 'cards' === $product['delivery_type'] ? '管理卡密库存' : '查看库存'; ?>
						</a>
					<?php endif; ?>
					<a class="button" href="<?php echo esc_url( $back_url ); ?>">返回列表</a>
				</div>
			</div>

			<?php
			$open_form(
				'save_product',
				$is_new ? array() : array( 'product_id' => (int) $product['id'] ),
				'lt-editor-form'
			);
			?>
			<div class="lt-editor-grid">
				<div class="lt-editor-main">
					<section class="lt-card">
						<div class="lt-card__head">
							<div>
								<h2>基础信息</h2>
								<p>展示在商城列表与商品详情中的文字与封面</p>
							</div>
						</div>
						<div class="lt-form-grid">
							<div class="lt-field">
								<label for="lt-product-title">商品名称 <span class="lt-req">*</span></label>
								<input type="text" id="lt-product-title" name="title" class="lt-input" value="<?php echo esc_attr( (string) $product['title'] ); ?>" maxlength="190" required>
							</div>
							<div class="lt-field">
								<label for="lt-product-subtitle">副标题</label>
								<input type="text" id="lt-product-subtitle" name="subtitle" class="lt-input" value="<?php echo esc_attr( (string) $product['subtitle'] ); ?>" maxlength="190" placeholder="一句话卖点，可留空">
							</div>
							<div class="lt-field lt-field--full">
								<label for="lt-product-description">商品描述</label>
								<textarea id="lt-product-description" name="description" class="lt-input" rows="5" placeholder="商品说明、使用场景与交付说明"><?php echo esc_textarea( (string) $product['description'] ); ?></textarea>
								<p class="lt-help">支持基础 HTML 标签，换行会保留；不安全标签保存时会被过滤。</p>
							</div>
							<div class="lt-field lt-field--full">
								<label for="lt-product-cover">封面图片 URL</label>
								<input type="url" id="lt-product-cover" name="cover" class="lt-input" value="<?php echo esc_attr( (string) $product['cover'] ); ?>" maxlength="500" placeholder="https://example.com/cover.jpg">
								<p class="lt-help">支持 http(s) 图片地址；留空则在列表显示占位图标。</p>
							</div>
						</div>
					</section>

					<section class="lt-card">
						<div class="lt-card__head">
							<div>
								<h2>价格与交付</h2>
								<p>售价按元填写，最多两位小数</p>
							</div>
						</div>
						<div class="lt-form-grid">
							<div class="lt-field">
								<label for="lt-product-price">售价（元） <span class="lt-req">*</span></label>
								<div class="lt-money-input"><span>¥</span><input type="text" id="lt-product-price" name="price" class="lt-input" value="<?php echo esc_attr( Money::plain( (int) $product['price'] ) ); ?>" inputmode="decimal" autocomplete="off" placeholder="0.00" required></div>
							</div>
							<div class="lt-field">
								<label for="lt-product-original-price">原价（元）</label>
								<div class="lt-money-input"><span>¥</span><input type="text" id="lt-product-original-price" name="original_price" class="lt-input" value="<?php echo esc_attr( Money::plain( (int) $product['original_price'] ) ); ?>" inputmode="decimal" autocomplete="off" placeholder="0.00"></div>
								<p class="lt-help">用于划线价展示；填 0 或留空表示不设置原价。</p>
							</div>
							<div class="lt-field">
								<label for="lt-product-delivery-type">交付方式 <span class="lt-req">*</span></label>
								<select id="lt-product-delivery-type" name="delivery_type" class="lt-input" data-lt-delivery-select>
									<option value="cards" <?php echo 'cards' === $product['delivery_type'] ? ' selected' : ''; ?>>卡密交付（导入卡密库存）</option>
									<option value="content" <?php echo 'content' === $product['delivery_type'] ? ' selected' : ''; ?>>内容交付（固定内容 / 多次可售）</option>
									<?php foreach ( Shop::PACK_TYPES as $key => $label ) : ?>
										<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $product['delivery_type'] ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="lt-field">
								<label for="lt-product-status">上架状态</label>
								<select id="lt-product-status" name="status" class="lt-input">
									<option value="active" <?php echo 'active' === $product['status'] ? ' selected' : ''; ?>>上架中（前台可购买）</option>
									<option value="inactive" <?php echo 'inactive' === $product['status'] ? ' selected' : ''; ?>>已下架（前台不展示）</option>
								</select>
							</div>
							<div class="lt-field">
								<label for="lt-product-stock-limit">库存上限</label>
								<input type="number" id="lt-product-stock-limit" name="stock_limit" class="lt-input" value="<?php echo (int) $product['stock_limit']; ?>" min="-1" step="1">
								<p class="lt-help">内容和权益包按库存上限减去已售数量计算，-1 表示不限。卡密库存以可用卡密为准。</p>
							</div>
							<div class="lt-field">
								<label for="lt-product-max-per-order">每单限购</label>
								<input type="number" id="lt-product-max-per-order" name="max_per_order" class="lt-input" value="<?php echo (int) $product['max_per_order']; ?>" min="1" max="1000" step="1">
								<p class="lt-help">单笔订单允许购买的最大数量（1–1000）。</p>
							</div>
							<div class="lt-field lt-field--full" data-lt-delivery-panel="cards">
								<div class="lt-callout">
									<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
									<div><strong>卡密交付</strong><p>保存商品后，在「库存与卡密」中批量导入卡密。买家付款后系统从可用卡密中自动分配，可售库存等于可用卡密数量。</p></div>
								</div>
							</div>
							<div class="lt-field lt-field--full" data-lt-delivery-panel="content">
								<label for="lt-product-delivery-content">交付内容</label>
								<textarea id="lt-product-delivery-content" name="delivery_content" class="lt-input" rows="6" placeholder="买家付款后在订单详情中看到的内容，例如下载地址、群号或使用说明。"><?php echo 'content' === $product['delivery_type'] ? esc_textarea( (string) $product['delivery_content'] ) : ''; ?></textarea>
								<p class="lt-help">仅内容交付模式必填。请勿在此填写会失效的一次性卡密。</p>
							</div>
							<?php foreach ( Shop::PACK_TYPES as $key => $label ) : ?>
								<div class="lt-field lt-field--full" data-lt-delivery-panel="<?php echo esc_attr( $key ); ?>">
									<label for="lt-product-<?php echo esc_attr( $key ); ?>"><?php echo 'ai_credits' === $key ? '每份 AI 点数' : '每份新增页数'; ?> <span class="lt-req">*</span></label>
									<input type="number" class="lt-input" min="1" max="999999" step="1" id="lt-product-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo $key === $product['delivery_type'] ? (int) $product['delivery_content'] : ''; ?>">
									<p class="lt-help">开启落地页平台后可售。仅限登录购买，付款后自动叠加到个人工作空间，退款时扣回。<?php echo 'ai_credits' === $key ? '优先消耗每月赠送的点数，购买的点数可跨月使用。' : '只增加可建页数，仍需满足站点的建页资格。'; ?></p>
								</div>
							<?php endforeach; ?>
						</div>
					</section>
				</div>

				<div class="lt-editor-side">
					<section class="lt-card">
						<div class="lt-card__head">
							<div>
								<h2>展示与排序</h2>
								<p>控制列表顺序与运营数据</p>
							</div>
						</div>
						<div class="lt-form-grid lt-form-grid--single">
							<div class="lt-field">
								<label for="lt-product-sort">排序值</label>
								<input type="number" id="lt-product-sort" name="sort_order" class="lt-input" value="<?php echo (int) $product['sort_order']; ?>" step="1">
								<p class="lt-help">数值越小越靠前；相同排序按 ID 倒序。</p>
							</div>
							<?php if ( ! $is_new ) : ?>
								<div class="lt-field">
									<label>累计销量</label>
									<div class="lt-readonly-value"><?php echo esc_html( number_format_i18n( (int) $product['sales'] ) ); ?> 件</div>
									<p class="lt-help">销量由支付履约自动累计，不在此处修改。</p>
								</div>
							<?php endif; ?>
						</div>
						<div class="lt-form-actions lt-form-actions--stack">
							<button type="submit" class="button button-primary button-hero">
								<span class="dashicons dashicons-saved" aria-hidden="true"></span>保存商品
							</button>
							<a class="button" href="<?php echo esc_url( $back_url ); ?>">取消并返回</a>
						</div>
					</section>
				</div>
			</div>
			<?php $close_form(); ?>
		<?php endif; ?>

	<?php elseif ( 'inventory' === ( $data['mode'] ?? '' ) ) : ?>
		<?php
		$product      = $data['product'];
		$back_url     = Admin::page_url( 'lt-commerce-products' );
		$card_status  = (string) $data['card_status'];
		$card_search  = (string) $data['card_search'];
		$paged        = (int) $data['paged'];
		$total        = (int) $data['total'];
		$base_url     = (string) $data['base_url'];
		$cards        = $data['cards'];
		$card_stats   = $data['card_stats'];
		$inventory_ctx = array_filter(
			array(
				'status' => $card_status,
				'q'      => $card_search,
				'paged'  => $paged > 1 ? $paged : '',
			),
			static fn( $value ) => '' !== $value
		);
		?>
		<a class="lt-back" href="<?php echo esc_url( $back_url ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span>返回商品列表</a>
		<?php if ( '' !== (string) ( $data['missing_service'] ?? '' ) ) : ?>
			<?php $render_service_missing( (string) $data['missing_service'] ); ?>
		<?php elseif ( ! empty( $data['missing'] ) || ! is_array( $product ) ) : ?>
			<div class="lt-page-head"><div><p class="lt-eyebrow">INVENTORY</p><h1>商品不存在</h1></div></div>
			<div class="lt-card lt-empty lt-empty--error">
				<span class="lt-empty__icon dashicons dashicons-warning" aria-hidden="true"></span>
				<h2>未找到该商品</h2>
				<p>商品可能已被删除，请返回商品列表重新选择。</p>
				<a class="button button-primary" href="<?php echo esc_url( $back_url ); ?>">返回商品列表</a>
			</div>
		<?php else : ?>
			<?php $is_cards_product = 'cards' === ( $product['delivery_type'] ?? '' ); ?>
			<div class="lt-page-head">
				<div>
					<p class="lt-eyebrow">INVENTORY · PRODUCT #<?php echo (int) $product['id']; ?></p>
					<h1><?php echo esc_html( (string) $product['title'] ); ?> · 库存与卡密</h1>
					<div class="lt-head-badges">
						<?php echo Admin::badge( $delivery_label( (string) $product['delivery_type'] ), $is_cards_product ? 'info' : 'violet' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 badge() 中转义。 ?>
						<?php echo Admin::badge( $status_label( (string) $product['status'] ), 'active' === $product['status'] ? 'success' : 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 badge() 中转义。 ?>
						<span class="lt-muted">售价 <?php echo esc_html( Money::format( (int) $product['price'] ) ); ?></span>
					</div>
				</div>
				<div class="lt-page-actions">
					<a class="button button-primary" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-products', array( 'view' => 'edit', 'product_id' => (int) $product['id'] ) ) ); ?>">编辑商品</a>
					<a class="button" href="<?php echo esc_url( $back_url ); ?>">返回列表</a>
				</div>
			</div>

			<?php if ( $is_cards_product ) : ?>
				<div class="lt-stats-grid lt-stats-grid--compact">
					<div class="lt-stat lt-stat--plain">
						<span class="lt-stat__body"><span class="lt-stat__label">可售库存</span><strong class="lt-stat__value"><?php echo esc_html( number_format_i18n( max( 0, (int) $data['stock'] ) ) ); ?></strong><span class="lt-stat__sub">可被下单的可用卡密</span></span>
					</div>
					<div class="lt-stat lt-stat--plain">
						<span class="lt-stat__body"><span class="lt-stat__label">可用卡密</span><strong class="lt-stat__value lt-text-success"><?php echo esc_html( number_format_i18n( (int) $card_stats['available'] ) ); ?></strong><span class="lt-stat__sub">尚未售出且未禁用</span></span>
					</div>
					<div class="lt-stat lt-stat--plain">
						<span class="lt-stat__body"><span class="lt-stat__label">已预留</span><strong class="lt-stat__value lt-text-warning"><?php echo esc_html( number_format_i18n( (int) $card_stats['reserved'] ) ); ?></strong><span class="lt-stat__sub">待支付订单锁定中</span></span>
					</div>
					<div class="lt-stat lt-stat--plain">
						<span class="lt-stat__body"><span class="lt-stat__label">已售出</span><strong class="lt-stat__value"><?php echo esc_html( number_format_i18n( (int) $card_stats['sold'] ) ); ?></strong><span class="lt-stat__sub">累计销量 <?php echo (int) $product['sales']; ?> 件</span></span>
					</div>
					<div class="lt-stat lt-stat--plain">
						<span class="lt-stat__body"><span class="lt-stat__label">已禁用</span><strong class="lt-stat__value lt-text-muted"><?php echo esc_html( number_format_i18n( (int) $card_stats['disabled'] ) ); ?></strong><span class="lt-stat__sub">全部卡密 <?php echo (int) $card_stats['all']; ?> 张</span></span>
					</div>
				</div>

				<div class="lt-inventory-grid">
					<section class="lt-card">
						<div class="lt-card__head">
							<div>
								<h2>导入卡密</h2>
								<p>批量补充库存，重复卡号会自动跳过</p>
							</div>
						</div>
						<?php $open_form( 'import_cards', array_merge( array( 'product_id' => (int) $product['id'] ), $inventory_ctx ) ); ?>
						<div class="lt-form-grid lt-form-grid--single">
							<div class="lt-field">
								<label for="lt-import-cards">卡密内容 <span class="lt-req">*</span></label>
								<textarea id="lt-import-cards" name="cards" class="lt-input lt-textarea--mono" rows="10" placeholder="LT-XXXX-0001----SECRET-0001&#10;LT-XXXX-0002----SECRET-0002&#10;仅卡号也可以单独一行" required></textarea>
								<p class="lt-help">每行一条：<code>卡号----卡密</code> 或仅 <code>卡号</code>。空行忽略，库内与批次内重复卡号会跳过。</p>
							</div>
							<div class="lt-field">
								<label for="lt-import-batch">批次号（可选）</label>
								<input type="text" id="lt-import-batch" name="batch_no" class="lt-input" maxlength="64" placeholder="留空自动生成，例如 B20260101A1B2">
								<p class="lt-help">用于区分进货批次，最多 64 个字符。</p>
							</div>
						</div>
						<div class="lt-form-actions">
							<button type="submit" class="button button-primary"><span class="dashicons dashicons-upload" aria-hidden="true"></span>导入卡密</button>
						</div>
						<?php $close_form(); ?>
					</section>

					<section class="lt-card lt-card--table">
						<div class="lt-card__head">
							<div>
								<h2>卡密库存</h2>
								<p>共 <?php echo esc_html( number_format_i18n( $total ) ); ?> 张符合条件的卡密</p>
							</div>
						</div>
						<form class="lt-filters lt-filters--card" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
							<input type="hidden" name="page" value="lt-commerce-products">
							<input type="hidden" name="view" value="inventory">
							<input type="hidden" name="product_id" value="<?php echo (int) $product['id']; ?>">
							<label class="screen-reader-text" for="lt-card-search">搜索卡密</label>
							<input type="search" id="lt-card-search" class="lt-input" name="q" value="<?php echo esc_attr( $card_search ); ?>" placeholder="卡号 / 批次号">
							<label class="screen-reader-text" for="lt-card-status">卡密状态</label>
							<select id="lt-card-status" name="status" class="lt-input">
								<option value="">全部状态</option>
								<option value="available" <?php echo 'available' === $card_status ? ' selected' : ''; ?>>可用</option>
								<option value="reserved" <?php echo 'reserved' === $card_status ? ' selected' : ''; ?>>已预留</option>
								<option value="sold" <?php echo 'sold' === $card_status ? ' selected' : ''; ?>>已售出</option>
								<option value="disabled" <?php echo 'disabled' === $card_status ? ' selected' : ''; ?>>已禁用</option>
							</select>
							<button type="submit" class="button">筛选</button>
							<?php if ( '' !== $card_search || '' !== $card_status ) : ?>
								<a class="button button-link" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-products', array( 'view' => 'inventory', 'product_id' => (int) $product['id'] ) ) ); ?>">重置</a>
							<?php endif; ?>
						</form>
						<div class="lt-table-wrap">
							<table class="lt-table lt-table--cards">
								<thead>
									<tr>
										<th>卡号</th>
										<th>卡密</th>
										<th>批次</th>
										<th>状态</th>
										<th>关联订单 / 时间</th>
										<th>操作</th>
									</tr>
								</thead>
								<tbody>
									<?php if ( ! $cards ) : ?>
										<?php $empty_table( 6, '暂无符合条件的卡密', '' !== $card_search || '' !== $card_status ? '尝试调整筛选条件或重置。' : '在左侧粘贴卡密并导入，即可开始销售。' ); ?>
									<?php else : ?>
										<?php foreach ( $cards as $card ) : ?>
											<?php
											$c_status = (string) ( $card['status'] ?? '' );
											$c_tone   = array(
												'available' => 'success',
												'reserved'  => 'warning',
												'sold'      => 'info',
												'disabled'  => 'neutral',
											)[ $c_status ] ?? 'neutral';
											$c_label  = array(
												'available' => '可用',
												'reserved'  => '已预留',
												'sold'      => '已售出',
												'disabled'  => '已禁用',
											)[ $c_status ] ?? $c_status;
											?>
											<tr>
												<td><code class="lt-code"><?php echo esc_html( (string) ( $card['card_no'] ?? '' ) ); ?></code></td>
												<td><code class="lt-code lt-code--secret"><?php echo esc_html( (string) ( $card['card_secret'] ?? '' ) ?: '—' ); ?></code></td>
												<td><?php echo esc_html( (string) ( $card['batch_no'] ?? '' ) ?: '—' ); ?></td>
												<td><?php echo Admin::badge( $c_label, $c_tone ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 badge() 中转义。 ?></td>
												<td>
													<?php if ( (int) ( $card['order_id'] ?? 0 ) > 0 ) : ?>
														<span>订单 #<?php echo (int) $card['order_id']; ?></span>
													<?php endif; ?>
													<?php if ( ! empty( $card['reserved_until'] ) ) : ?>
														<span class="lt-sub">预留至 <?php echo esc_html( $format_dt( $card['reserved_until'] ) ); ?></span>
													<?php endif; ?>
													<?php if ( ! empty( $card['sold_at'] ) ) : ?>
														<span class="lt-sub">售出 <?php echo esc_html( $format_dt( $card['sold_at'] ) ); ?></span>
													<?php endif; ?>
													<?php if ( empty( $card['order_id'] ) && empty( $card['reserved_until'] ) && empty( $card['sold_at'] ) ) : ?>
														<span class="lt-sub">导入 <?php echo esc_html( $format_dt( $card['created_at'] ?? '' ) ); ?></span>
													<?php endif; ?>
												</td>
												<td>
													<?php if ( 'available' === $c_status ) : ?>
														<?php
														$open_form(
															'disable_card',
															array_merge(
																array(
																	'product_id' => (int) $product['id'],
																	'card_id'    => (int) ( $card['id'] ?? 0 ),
																),
																$inventory_ctx
															),
															'lt-inline-form',
															'确认禁用该卡密？禁用后它不会再被售出或分配给订单，此操作不可撤销。'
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
				</div>
			<?php else : ?>
				<div class="lt-stats-grid lt-stats-grid--compact">
					<div class="lt-stat lt-stat--plain">
						<span class="lt-stat__body"><span class="lt-stat__label">可售库存</span><strong class="lt-stat__value"><?php echo (int) $data['stock'] < 0 ? '不限' : esc_html( number_format_i18n( max( 0, (int) $data['stock'] ) ) ); ?></strong><span class="lt-stat__sub">按库存上限与销量实时计算</span></span>
					</div>
					<div class="lt-stat lt-stat--plain">
						<span class="lt-stat__body"><span class="lt-stat__label">累计销量</span><strong class="lt-stat__value"><?php echo esc_html( number_format_i18n( (int) ( $product['sales'] ?? 0 ) ) ); ?></strong><span class="lt-stat__sub">已支付并完成履约的数量</span></span>
					</div>
					<div class="lt-stat lt-stat--plain">
						<span class="lt-stat__body"><span class="lt-stat__label">库存上限</span><strong class="lt-stat__value"><?php echo (int) $product['stock_limit'] < 0 ? '不限' : esc_html( number_format_i18n( (int) $product['stock_limit'] ) ); ?></strong><span class="lt-stat__sub">可在编辑商品中修改</span></span>
					</div>
					<div class="lt-stat lt-stat--plain">
						<span class="lt-stat__body"><span class="lt-stat__label">交付方式</span><strong class="lt-stat__value lt-stat__value--sm"><?php echo esc_html( $delivery_label( $product['delivery_type'] ) ); ?></strong><span class="lt-stat__sub"><?php echo 'content' === $product['delivery_type'] ? '付款后展示固定内容' : '付款后发放至个人工作空间'; ?></span></span>
					</div>
				</div>
				<section class="lt-card">
					<div class="lt-card__head">
						<div>
							<h2>商品库存说明</h2>
							<p>此商品无需导入卡密，库存由「库存上限 − 累计销量」计算</p>
						</div>
						<a class="button" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-products', array( 'view' => 'edit', 'product_id' => (int) $product['id'] ) ) ); ?>">修改库存上限</a>
					</div>
					<div class="lt-callout">
						<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
						<div>
							<strong>当前库存：<?php echo (int) $data['stock'] < 0 ? '不限' : esc_html( number_format_i18n( max( 0, (int) $data['stock'] ) ) ) . ' 件'; ?></strong>
							<p>买家每次付款都会使销量增加对应数量；库存上限设为 -1 时不限制销量。如需补充可售数量，请提高库存上限。</p>
						</div>
					</div>
					<h3 class="lt-subhead">交付内容预览（仅管理员可见）</h3>
					<?php if ( isset( Shop::PACK_TYPES[ $product['delivery_type'] ] ) ) : ?>
						<p>每份 <?php echo (int) $product['delivery_content']; ?> <?php echo 'ai_credits' === $product['delivery_type'] ? '点' : '页'; ?></p>
					<?php elseif ( '' !== trim( (string) ( $product['delivery_content'] ?? '' ) ) ) : ?>
						<pre class="lt-pre"><?php echo esc_html( (string) $product['delivery_content'] ); ?></pre>
					<?php else : ?>
						<p class="lt-soft-text">尚未填写交付内容，请编辑商品补充，否则买家付款后无法获得有效交付物。</p>
					<?php endif; ?>
				</section>
			<?php endif; ?>
		<?php endif; ?>

	<?php else : ?>
		<?php
		$products = $data['products'];
		$total    = (int) $data['total'];
		$paged    = (int) $data['paged'];
		$status   = (string) $data['status'];
		$type     = (string) $data['type'];
		$search   = (string) $data['search'];
		$base_url = (string) $data['base_url'];
		$list_ctx = array_filter(
			array(
				'status' => $status,
				'type'   => $type,
				'q'      => $search,
				'paged'  => $paged > 1 ? $paged : '',
			),
			static fn( $value ) => '' !== $value
		);
		?>
		<div class="lt-page-head">
			<div>
				<p class="lt-eyebrow">PRODUCTS</p>
				<h1>商品与卡密</h1>
				<p class="lt-page-sub">管理数字商品、交付方式与库存。库存页支持批量导入、筛选与禁用卡密。</p>
			</div>
			<div class="lt-page-actions">
				<a class="button button-primary" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-products', array( 'view' => 'new' ) ) ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>新增商品</a>
			</div>
		</div>

		<section class="lt-card lt-card--toolbar">
			<form class="lt-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="lt-commerce-products">
				<label class="screen-reader-text" for="lt-product-search">搜索商品</label>
				<input type="search" id="lt-product-search" class="lt-input" name="q" value="<?php echo esc_attr( $search ); ?>" placeholder="商品名称 / 副标题">
				<label class="screen-reader-text" for="lt-product-filter-status">状态</label>
				<select id="lt-product-filter-status" name="status" class="lt-input">
					<option value="">全部状态</option>
					<option value="active" <?php echo 'active' === $status ? ' selected' : ''; ?>>上架中</option>
					<option value="inactive" <?php echo 'inactive' === $status ? ' selected' : ''; ?>>已下架</option>
				</select>
				<label class="screen-reader-text" for="lt-product-filter-type">交付方式</label>
				<select id="lt-product-filter-type" name="type" class="lt-input">
					<option value="">全部交付方式</option>
					<option value="cards" <?php echo 'cards' === $type ? ' selected' : ''; ?>>卡密交付</option>
					<option value="content" <?php echo 'content' === $type ? ' selected' : ''; ?>>内容交付</option>
						<?php foreach ( Shop::PACK_TYPES as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $type ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
				</select>
				<button type="submit" class="button">筛选</button>
				<?php if ( '' !== $search || '' !== $status || '' !== $type ) : ?>
					<a class="button button-link" href="<?php echo esc_url( Admin::page_url( 'lt-commerce-products' ) ); ?>">重置</a>
				<?php endif; ?>
			</form>
		</section>

		<?php if ( empty( $data['shop_ready'] ) ) : ?>
			<div class="lt-inline-alert lt-inline-alert--warning" role="status"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><span>商品服务尚未加载，库存数据暂不可用；列表仍可查看。</span></div>
		<?php endif; ?>

		<section class="lt-card lt-card--table">
			<div class="lt-card__head">
				<div>
					<h2>商品列表</h2>
					<p>共 <?php echo esc_html( number_format_i18n( $total ) ); ?> 个符合条件的商品</p>
				</div>
			</div>
			<div class="lt-table-wrap">
				<table class="lt-table lt-table--products">
					<thead>
						<tr>
							<th>商品</th>
							<th>交付方式</th>
							<th>售价</th>
							<th>库存 / 销量</th>
							<th>状态</th>
							<th>排序</th>
							<th>操作</th>
						</tr>
					</thead>
					<tbody>
						<?php if ( ! $products ) : ?>
							<?php $empty_table( 7, '还没有符合条件的商品', '' !== $search || '' !== $status || '' !== $type ? '尝试调整筛选条件，或新增一个商品。' : '点击右上角「新增商品」创建第一个数字商品，也可以先在概览页补齐示例数据。' ); ?>
						<?php else : ?>
							<?php foreach ( $products as $item ) : ?>
								<?php
								$item_id    = (int) $item['id'];
								$is_cards   = 'cards' === $item['delivery_type'];
								$edit_url   = Admin::page_url( 'lt-commerce-products', array( 'view' => 'edit', 'product_id' => $item_id ) );
								$stock_url  = Admin::page_url( 'lt-commerce-products', array( 'view' => 'inventory', 'product_id' => $item_id ) );
								$stock      = $item['stock'];
								$stock_text = '—';
								if ( null !== $stock ) {
									if ( ! $is_cards && (int) $item['stock_limit'] < 0 ) {
										$stock_text = '不限';
									} else {
										$stock_text = number_format_i18n( max( 0, (int) $stock ) );
									}
								}
								?>
								<tr>
									<td>
										<div class="lt-product-cell">
											<?php if ( '' !== (string) $item['cover'] ) : ?>
												<img class="lt-thumb" src="<?php echo esc_url( (string) $item['cover'] ); ?>" alt="" loading="lazy" width="56" height="56">
											<?php else : ?>
												<span class="lt-thumb lt-thumb--placeholder"><span class="dashicons dashicons-format-image" aria-hidden="true"></span></span>
											<?php endif; ?>
											<div>
												<a class="lt-cell-title" href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( (string) $item['title'] ); ?></a>
												<span class="lt-sub"><?php echo esc_html( (string) $item['subtitle'] ?: 'ID #' . $item_id ); ?></span>
											</div>
										</div>
									</td>
									<td>
										<?php echo Admin::badge( $delivery_label( (string) $item['delivery_type'] ), $is_cards ? 'info' : 'violet' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 badge() 中转义。 ?>
									</td>
									<td>
										<span class="lt-money"><?php echo esc_html( Money::format( (int) $item['price'] ) ); ?></span>
										<?php if ( (int) $item['original_price'] > 0 && (int) $item['original_price'] > (int) $item['price'] ) : ?>
											<span class="lt-sub lt-strike"><?php echo esc_html( Money::format( (int) $item['original_price'] ) ); ?></span>
										<?php endif; ?>
									</td>
									<td>
										<span><strong><?php echo esc_html( $stock_text ); ?></strong><?php echo null !== $stock && ( $is_cards || (int) $item['stock_limit'] >= 0 ) ? ' 件' : ''; ?></span>
										<span class="lt-sub">已售 <?php echo (int) $item['sales']; ?> 件</span>
									</td>
									<td><?php echo Admin::badge( $status_label( (string) $item['status'] ), 'active' === $item['status'] ? 'success' : 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在 badge() 中转义。 ?></td>
									<td><?php echo (int) $item['sort_order']; ?></td>
									<td>
										<div class="lt-row-actions">
											<a class="button button-small" href="<?php echo esc_url( $edit_url ); ?>">编辑</a>
											<a class="button button-small" href="<?php echo esc_url( $stock_url ); ?>"><?php echo $is_cards ? '卡密库存' : '库存说明'; ?></a>
											<?php
											$open_form(
												'delete_product',
												array_merge( array( 'product_id' => $item_id ), $list_ctx ),
												'lt-inline-form',
												'确认删除该商品？未售出（含预留）的卡密会一并清理，待支付订单将无法履约；已售卡密与历史订单保留。此操作不可撤销。'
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
