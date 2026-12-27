<?php
/**
 * Guest order lookup: order number + buyer email must both match.
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Commerce\Storefront;
use Litheme\Support\Icons;

$ctx = Storefront::context();
get_header();
?>
<div class="lt-commerce lt-commerce--lookup">
	<div class="container">
		<nav class="ltc-crumbs" aria-label="面包屑">
			<a href="<?php echo esc_url( $ctx['shop_url'] ); ?>">商城</a>
			<span aria-hidden="true">/</span>
			<span aria-current="page">订单查询</span>
		</nav>

		<div class="ltc-lookup-grid">
			<section class="ltc-panel ltc-lookup-card">
				<span class="ltc-icon-badge"><?php echo Icons::render( 'receipt' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="ltc-eyebrow">Order lookup</span>
				<h1>查询我的订单</h1>
				<p class="ltc-lead">输入订单号与下单时填写的邮箱，即可查看卡密、交付内容与支付状态。</p>

				<?php if ( $ctx['error'] !== '' ) : ?>
					<p class="ltc-alert ltc-alert--error" role="alert">
						<?php echo Icons::render( 'circle-alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( $ctx['error'] ); ?></span>
					</p>
				<?php endif; ?>

				<form class="ltc-form" method="post" action="<?php echo esc_url( $ctx['action'] ); ?>">
					<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( $ctx['nonce'] ); ?>">
					<label class="ltc-field" for="ltc-lookup-order">
						<span>订单号</span>
						<input id="ltc-lookup-order" type="text" name="order_no" value="<?php echo esc_attr( $ctx['order_no'] ); ?>" placeholder="例如 LT20260101…" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="32" required>
					</label>
					<label class="ltc-field" for="ltc-lookup-email">
						<span>下单邮箱</span>
						<input id="ltc-lookup-email" type="email" name="buyer_email" value="<?php echo esc_attr( $ctx['email'] ); ?>" placeholder="name@example.com" autocomplete="email" inputmode="email" maxlength="190" required>
					</label>
					<button class="ltc-btn ltc-btn--lg ltc-btn--block" type="submit">查询订单<?php echo Icons::render( 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
				</form>

				<p class="ltc-fine">
					<?php echo Icons::render( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span>为保护隐私，订单号与邮箱必须同时匹配，才会显示订单内容。</span>
				</p>
			</section>

			<aside class="ltc-lookup-side">
				<div class="ltc-side-card">
					<h2><?php echo Icons::render( 'circle-help' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>找不到订单？</h2>
					<ul>
						<li>订单号以 <code>LT</code> 开头，可在付款成功页或「我的订单」中查看。</li>
						<li>请填写下单时使用的邮箱，注意不要带有多余空格。</li>
						<li>若已完成支付但仍查不到订单，请联系站点管理员并提供订单号。</li>
					</ul>
					<?php if ( $ctx['logged_in'] && $ctx['orders_url'] !== '' ) : ?>
						<a class="ltc-btn ltc-btn--ghost ltc-btn--block" href="<?php echo esc_url( $ctx['orders_url'] ); ?>">前往我的订单<?php echo Icons::render( 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
					<?php endif; ?>
					<a class="ltc-link" href="<?php echo esc_url( $ctx['shop_url'] ); ?>">返回商城</a>
				</div>
			</aside>
		</div>
	</div>
</div>
<?php get_footer(); ?>
