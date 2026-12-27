<?php
/**
 * Guest email step between the unified purchase form and the checkout.
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Commerce\Storefront;
use Litheme\Support\Icons;

$ctx     = Storefront::context();
$summary = $ctx['summary'];
get_header();
?>
<div class="lt-commerce lt-commerce--guest">
	<div class="container ltc-narrow">
		<nav class="ltc-crumbs" aria-label="面包屑">
			<a href="<?php echo esc_url( $ctx['back_url'] !== '' ? $ctx['back_url'] : $ctx['action'] ); ?>">返回上一步</a>
			<span aria-hidden="true">/</span>
			<span aria-current="page">填写接收邮箱</span>
		</nav>

		<div class="ltc-guest-grid">
			<section class="ltc-panel ltc-guest-card">
				<span class="ltc-eyebrow">Guest checkout</span>
				<h1>填写接收邮箱</h1>
				<p class="ltc-lead">填写邮箱后即可继续前往收银台。订单信息、卡密与交付内容会与这个邮箱关联，可用于之后凭订单号与邮箱查询订单。</p>

				<div class="ltc-order-mini">
					<span class="ltc-order-mini-icon"><?php echo Icons::render( 'content' === $summary['kind'] || str_contains( $summary['kind'], '内容' ) ? 'package' : ( str_contains( $summary['kind'], '付费' ) ? 'file-text' : 'shopping-bag' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<div>
						<strong><?php echo esc_html( $summary['title'] ); ?></strong>
						<span><?php echo esc_html( $summary['kind'] ); ?><?php echo $summary['quantity'] > 1 ? ' · 数量 × ' . (int) $summary['quantity'] : ''; ?></span>
					</div>
				</div>

				<?php if ( $ctx['email_error'] !== '' ) : ?>
					<p class="ltc-alert ltc-alert--error" role="alert">
						<?php echo Icons::render( 'circle-alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( $ctx['email_error'] ); ?></span>
					</p>
				<?php endif; ?>

				<form class="ltc-form" method="post" action="<?php echo esc_url( $ctx['action'] ); ?>">
					<?php foreach ( $ctx['hidden'] as $field_name => $field_value ) : ?>
						<input type="hidden" name="<?php echo esc_attr( $field_name ); ?>" value="<?php echo esc_attr( $field_value ); ?>">
					<?php endforeach; ?>

					<label class="ltc-field" for="ltc-buyer-email">
						<span>接收邮箱 <em>必填</em></span>
						<input id="ltc-buyer-email" type="email" name="buyer_email" value="<?php echo esc_attr( $ctx['email'] ); ?>" placeholder="name@example.com" autocomplete="email" inputmode="email" maxlength="190" required>
						<small>请填写常用邮箱，订单号与这个邮箱将用于之后查询订单。</small>
					</label>
					<label class="ltc-field" for="ltc-buyer-name">
						<span>称呼 <em class="ltc-optional">选填</em></span>
						<input id="ltc-buyer-name" type="text" name="buyer_name" value="<?php echo esc_attr( $ctx['name'] ); ?>" placeholder="如何称呼你" autocomplete="name" maxlength="60">
					</label>

					<button class="ltc-btn ltc-btn--lg ltc-btn--block" type="submit">继续前往支付<?php echo Icons::render( 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
				</form>

				<p class="ltc-fine">
					<?php echo Icons::render( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span>我们只会将此邮箱用于本次订单的关联与查询，不会用于营销。</span>
				</p>
			</section>

			<aside class="ltc-guest-side">
				<div class="ltc-side-card">
					<h2><?php echo Icons::render( 'shield-check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>访客购买说明</h2>
					<ul>
						<li>无需注册账号，填写邮箱即可继续支付。</li>
						<li>付款成功后，卡密或交付内容会展示在订单结果页。</li>
						<li>请妥善保存订单号与邮箱，用于之后查询订单。</li>
					</ul>
					<p>已有账号？<a class="ltc-link" href="<?php echo esc_url( $ctx['need_login'] ); ?>">登录后购买</a>，可享会员与分组优惠。</p>
				</div>
			</aside>
		</div>
	</div>
</div>
<?php get_footer(); ?>
