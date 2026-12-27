<?php
/**
 * Litheme commerce operations screen.
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Commerce\Admin;
use Litheme\Commerce\Memberships;
use Litheme\Commerce\Money;
use Litheme\Commerce\Shop;

$view        = isset( $data['view'] ) && is_string( $data['view'] ) ? $data['view'] : 'overview';
$installed   = ! empty( $data['installed'] );
$fatal_error = isset( $data['fatal_error'] ) ? (string) $data['fatal_error'] : '';

$open_form = static function ( string $lt_action, array $hidden = array(), string $class = '', string $confirm = '' ): void {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lt-form ' . esc_attr( $class ) . '"';
	if ( '' !== $confirm ) {
		echo ' data-lt-confirm="' . esc_attr( $confirm ) . '"';
	}
	echo '>';
	echo '<input type="hidden" name="action" value="lt_commerce_action">';
	echo '<input type="hidden" name="lt_action" value="' . esc_attr( $lt_action ) . '">';
	foreach ( $hidden as $name => $value ) {
		echo '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '">';
	}
	wp_nonce_field( Admin::NONCE, Admin::NONCE_FIELD, false );
};

$close_form = static function (): void {
	echo '</form>';
};

$render_service_missing = static function ( string $service ): void {
	echo '<div class="lt-card lt-empty lt-empty--error">';
	echo '<span class="lt-empty__icon dashicons dashicons-warning" aria-hidden="true"></span>';
	echo '<h2>核心服务尚未加载</h2>';
	echo '<p>' . esc_html( $service ) . '尚未加载，请稍后刷新页面重试。</p>';
	echo '</div>';
};

$render_inline_error = static function ( string $message ): void {
	echo '<div class="lt-inline-alert lt-inline-alert--error" role="alert"><span class="dashicons dashicons-warning" aria-hidden="true"></span><span>' . esc_html( $message ) . '</span></div>';
};

$empty_table = static function ( int $colspan, string $title, string $description = '' ): void {
	echo '<tr class="lt-empty-row"><td colspan="' . (int) $colspan . '"><div class="lt-empty lt-empty--table">';
	echo '<span class="lt-empty__icon dashicons dashicons-portfolio" aria-hidden="true"></span>';
	echo '<strong>' . esc_html( $title ) . '</strong>';
	if ( '' !== $description ) {
		echo '<p>' . esc_html( $description ) . '</p>';
	}
	echo '</div></td></tr>';
};

$format_dt = static function ( $utc, string $format = 'Y-m-d H:i' ): string {
	return Admin::format_dt( is_string( $utc ) ? $utc : null, $format );
};

$order_tones = array(
	'pending'   => 'warning',
	'paid'      => 'success',
	'cancelled' => 'neutral',
	'refunded'  => 'info',
);
$fulfill_tones = array(
	'none'    => 'neutral',
	'pending' => 'warning',
	'done'    => 'success',
	'failed'  => 'danger',
);
$voucher_tones = array(
	'available' => 'success',
	'used'      => 'info',
	'disabled'  => 'neutral',
);
$withdraw_tones = array(
	'pending'    => 'warning',
	'queued'     => 'info',
	'processing' => 'warning',
	'paid'       => 'success',
	'rejected'   => 'danger',
);
$commission_tones = array(
	'available' => 'success',
	'pending'   => 'warning',
	'paid'      => 'info',
	'rejected'  => 'neutral',
);

$status_label = static function ( string $status ): string {
	$labels = array(
		'active'   => '上架中',
		'inactive' => '已下架',
	);
	return $labels[ $status ] ?? $status;
};

$delivery_label = static function ( string $type ): string {
	$labels = array(
		'cards'   => '卡密交付',
		'content' => '内容交付',
	) + Shop::PACK_TYPES;
	return $labels[ $type ] ?? $type;
};

$discount_text = static function ( int $rate ): string {
	if ( $rate >= 100 ) {
		return '无折扣';
	}
	$zhe = rtrim( rtrim( number_format( $rate / 10, 1, '.', '' ), '0' ), '.' );
	return $rate . '%（' . $zhe . ' 折）';
};

$normalize_hex = static function ( string $color ): string {
	$color = sanitize_hex_color( $color );
	if ( ! $color ) {
		return '#2563eb';
	}
	if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/i', $color, $matches ) ) {
		return '#' . $matches[1] . $matches[1] . $matches[2] . $matches[2] . $matches[3] . $matches[3];
	}
	return strtolower( $color );
};
?>
<?php if ( ! $installed || '' !== $fatal_error ) : ?>
	<div class="wrap lt-commerce">
		<div class="lt-page-head">
			<div>
				<p class="lt-eyebrow">LITHEME COMMERCE</p>
				<h1><?php echo esc_html( (string) ( $data['page_title'] ?? '商城运营' ) ); ?></h1>
				<p class="lt-page-sub">后台运营管理</p>
			</div>
		</div>
		<div class="lt-card lt-empty lt-empty--error">
			<span class="lt-empty__icon dashicons dashicons-warning" aria-hidden="true"></span>
			<h2><?php echo $installed ? '页面加载遇到问题' : '商城数据表尚未就绪'; ?></h2>
			<p>
				<?php
				echo esc_html(
					'' !== $fatal_error
						? $fatal_error
						: '商城数据表尚未完成初始化。请确认数据库账号具备建表权限，然后刷新本页重试。'
				);
				?>
			</p>
			<a class="button button-primary" href="<?php echo esc_url( Admin::page_url( $view ) ); ?>">重新加载</a>
		</div>
	</div>
	<?php return; ?>
<?php endif; ?>

<div class="wrap lt-commerce lt-commerce--<?php echo esc_attr( $view ); ?>">
<?php if ( 'overview' === $view ) : ?>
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
				<?php echo Admin::pagination( $lf_unres, 10, $lf_page, $lf_base, 'debt_page' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside pagination(). ?>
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
										<?php echo Admin::badge( Admin::order_status_label( $o_status ), $order_tones[ $o_status ] ?? 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside badge(). ?>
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

<?php elseif ( 'orders' === $view ) : ?>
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
						<?php echo Admin::badge( Admin::order_status_label( $o_status ), $order_tones[ $o_status ] ?? 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside badge(). ?>
						<?php echo Admin::badge( Admin::fulfillment_label( $o_fulfill ), $fulfill_tones[ $o_fulfill ] ?? 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside badge(). ?>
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
												<td><?php echo Admin::badge( 'active' === ( $sub['status'] ?? '' ) ? '生效中' : '已取消', 'active' === ( $sub['status'] ?? '' ) ? 'success' : 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside badge(). ?></td>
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
											<?php echo Admin::badge( Admin::order_status_label( $row_status ), $order_tones[ $row_status ] ?? 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside badge(). ?>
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
				<?php echo Admin::pagination( $total, (int) $data['per_page'], $paged, $base_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside pagination(). ?>
			</section>
		<?php endif; ?>
	<?php endif; ?>

<?php elseif ( 'products' === $view ) : ?>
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
						<?php echo Admin::badge( $delivery_label( (string) $product['delivery_type'] ), $is_cards_product ? 'info' : 'violet' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside badge(). ?>
						<?php echo Admin::badge( $status_label( (string) $product['status'] ), 'active' === $product['status'] ? 'success' : 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside badge(). ?>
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
												<td><?php echo Admin::badge( $c_label, $c_tone ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside badge(). ?></td>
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
						<?php echo Admin::pagination( $total, (int) $data['per_page'], $paged, $base_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside pagination(). ?>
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
										<?php echo Admin::badge( $delivery_label( (string) $item['delivery_type'] ), $is_cards ? 'info' : 'violet' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside badge(). ?>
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
									<td><?php echo Admin::badge( $status_label( (string) $item['status'] ), 'active' === $item['status'] ? 'success' : 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside badge(). ?></td>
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
			<?php echo Admin::pagination( $total, (int) $data['per_page'], $paged, $base_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside pagination(). ?>
		</section>
	<?php endif; ?>

<?php elseif ( 'plans' === $view ) : ?>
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
											<?php echo Admin::badge( $status_label( (string) $item['status'] ), 'active' === $item['status'] ? 'success' : 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside badge(). ?>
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
				<?php echo Admin::pagination( $total, (int) $data['per_page'], $paged, $base_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside pagination(). ?>
			</section>
		<?php endif; ?>
	<?php endif; ?>

<?php elseif ( 'vouchers' === $view ) : ?>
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
									<?php echo Admin::badge( Admin::voucher_status_label( $v_status ), $voucher_tones[ $v_status ] ?? 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside badge(). ?>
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
		<?php echo Admin::pagination( $total, (int) $data['per_page'], $paged, $base_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside pagination(). ?>
	</section>

<?php elseif ( 'affiliates' === $view ) : ?>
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
									<?php echo Admin::badge( Admin::withdraw_status_label( $w_status ), $withdraw_tones[ $w_status ] ?? 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside badge(). ?>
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
		<?php echo Admin::pagination( $withdraw_total, (int) $data['wd_per_page'], $wd_paged, $base_url, 'wd_paged' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside pagination(). ?>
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
									<?php echo Admin::badge( $ref_status_labels[ $c_status ] ?? ( $c_status ?: '未知' ), $commission_tones[ $c_status ] ?? 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside badge(). ?>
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
		<?php echo Admin::pagination( $commission_total, (int) $data['ref_per_page'], $ref_paged, $base_url, 'ref_paged' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside pagination(). ?>
	</section>

<?php elseif ( 'groups' === $view ) : ?>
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
			<?php echo Admin::pagination( $total, (int) $data['per_page'], $paged, $base_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside pagination(). ?>
		</section>
	<?php endif; ?>
<?php endif; ?>
</div>
