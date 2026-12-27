<?php
/**
 * Order price summary used by the checkout and order result pages.
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Commerce\Storefront;
use Litheme\Support\Icons;

$ctx = Storefront::context();
$o   = $ctx['o'];
?>
<aside class="ltc-summary" aria-label="订单摘要">
	<div class="ltc-summary-head">
		<span class="ltc-eyebrow">订单摘要</span>
		<?php echo Icons::render( 'receipt' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
	<h2 class="ltc-summary-title"><?php echo esc_html( $o['title'] ); ?></h2>
	<div class="ltc-summary-meta">
		<span>数量 × <?php echo (int) $o['quantity']; ?></span>
		<span class="ltc-status ltc-status--<?php echo esc_attr( $o['status'] ); ?>"><?php echo esc_html( $o['status_label'] ); ?></span>
	</div>
	<dl class="ltc-summary-list">
		<div>
			<dt>商品单价</dt>
			<dd><?php echo esc_html( $o['unit_text'] ); ?></dd>
		</div>
		<div>
			<dt>商品金额</dt>
			<dd><?php echo esc_html( $o['amount_text'] ); ?></dd>
		</div>
		<?php if ( $o['discount_amount'] > 0 ) : ?>
			<div class="is-discount">
				<dt>优惠金额</dt>
				<dd>−<?php echo esc_html( $o['discount_text'] ); ?></dd>
			</div>
		<?php endif; ?>
	</dl>
	<div class="ltc-summary-total">
		<span>应付金额</span>
		<strong><?php echo esc_html( $o['payable_text'] ); ?></strong>
	</div>
	<?php if ( 'paid' === $o['status'] ) : ?>
		<p class="ltc-summary-paid">
			<?php echo Icons::render( 'circle-check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span>已支付 <?php echo esc_html( $o['paid_text'] ); ?></span>
		</p>
	<?php endif; ?>
	<div class="ltc-summary-foot">
		<div>
			<span>订单号</span>
			<code><?php echo esc_html( $o['order_no'] ); ?></code>
		</div>
		<?php if ( $o['created_local'] !== '' ) : ?>
			<div>
				<span>下单时间</span>
				<span><?php echo esc_html( $o['created_local'] ); ?></span>
			</div>
		<?php endif; ?>
		<?php if ( $o['buyer_email'] !== '' ) : ?>
			<div>
				<span>买家邮箱</span>
				<span><?php echo esc_html( $o['buyer_email'] ); ?></span>
			</div>
		<?php endif; ?>
	</div>
</aside>
