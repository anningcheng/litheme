<?php
/**
 * Product detail with the unified purchase form.
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Commerce\Storefront;
use Litheme\Support\Icons;

$ctx     = Storefront::context();
$product = $ctx['product'];
get_header();
?>
<div class="lt-commerce lt-commerce--product">
	<div class="container">
		<nav class="ltc-crumbs" aria-label="面包屑">
			<a href="<?php echo esc_url( $ctx['shop_url'] ); ?>">商城</a>
			<span aria-hidden="true">/</span>
			<span aria-current="page"><?php echo esc_html( $product['title'] ); ?></span>
		</nav>

		<div class="ltc-shop-nav-wrap ltc-shop-nav-wrap--inline">
			<?php require __DIR__ . '/nav.php'; ?>
		</div>

		<div class="ltc-product">
			<div class="ltc-product-media<?php echo $product['cover'] === '' ? ' is-placeholder' : ''; ?>">
				<?php if ( $product['cover'] !== '' ) : ?>
					<img src="<?php echo esc_url( $product['cover'] ); ?>" alt="<?php echo esc_attr( $product['title'] ); ?>" width="720" height="540">
				<?php else : ?>
					<span class="ltc-media-placeholder ltc-media-placeholder--lg"><?php echo Icons::render( 'content' === $product['delivery_type'] ? 'package' : 'key' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<?php endif; ?>
				<div class="ltc-media-tags">
					<span class="ltc-tag"><?php echo esc_html( $product['delivery_label'] ); ?></span>
					<?php if ( $product['sold_out'] ) : ?><span class="ltc-tag ltc-tag--muted">已售罄</span><?php endif; ?>
				</div>
			</div>

			<div class="ltc-product-info">
				<span class="ltc-eyebrow"><?php echo esc_html( $product['delivery_label'] ); ?></span>
				<h1><?php echo esc_html( $product['title'] ); ?></h1>
				<?php if ( $product['subtitle'] !== '' ) : ?>
					<p class="ltc-product-sub"><?php echo esc_html( $product['subtitle'] ); ?></p>
				<?php endif; ?>

				<div class="ltc-price ltc-price--lg">
					<strong><?php echo esc_html( $product['price_text'] ); ?></strong>
					<?php if ( $product['original_text'] !== '' ) : ?>
						<del><?php echo esc_html( $product['original_text'] ); ?></del>
					<?php endif; ?>
				</div>

				<ul class="ltc-assurances">
					<li><?php echo Icons::render( 'zap' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $product['delivery_note'] ); ?></span></li>
					<li><?php echo Icons::render( 'package' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $product['stock_text'] ); ?> · 每单限购 <?php echo (int) $product['max_per_order']; ?> 件</span></li>
					<li><?php echo Icons::render( 'shield-check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span>支付与订单状态均以服务器确认为准，请放心购买。</span></li>
				</ul>

				<form class="ltc-buy-box" method="post" action="<?php echo esc_url( $ctx['buy_url'] ); ?>">
					<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( $ctx['nonce'] ); ?>">
					<input type="hidden" name="type" value="card">
					<input type="hidden" name="product_id" value="<?php echo (int) $product['id']; ?>">
					<input type="hidden" name="return_to" value="<?php echo esc_attr( $ctx['return_to'] ); ?>">
					<?php if ( ! $ctx['sold_out'] ) : ?>
						<div class="ltc-qty-row">
							<label class="ltc-qty-label" for="ltc-qty">购买数量</label>
							<div class="ltc-qty-control" data-ltc-qty-group>
								<button type="button" data-ltc-qty="-1" aria-label="减少数量"><?php echo Icons::render( 'minus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
								<input id="ltc-qty" name="quantity" type="number" inputmode="numeric" min="1" max="<?php echo (int) $ctx['max_qty']; ?>" value="1" required>
								<button type="button" data-ltc-qty="1" aria-label="增加数量"><?php echo Icons::render( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
							</div>
							<span class="ltc-qty-hint">最多 <?php echo (int) $ctx['max_qty']; ?> 件</span>
						</div>
						<button class="ltc-btn ltc-btn--lg ltc-btn--block" type="submit">立即购买<?php echo Icons::render( 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
					<?php else : ?>
						<button class="ltc-btn ltc-btn--lg ltc-btn--block" type="button" disabled>已售罄</button>
					<?php endif; ?>
				</form>

				<?php if ( $ctx['guest_note'] !== '' ) : ?>
					<p class="ltc-guest-note"><?php echo Icons::render( 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $ctx['guest_note'] ); ?></span></p>
				<?php endif; ?>
			</div>
		</div>

		<?php if ( $product['description_html'] !== '' ) : ?>
			<section class="ltc-panel ltc-product-desc" aria-labelledby="ltc-desc-title">
				<div class="ltc-panel-head">
					<span class="ltc-eyebrow">Details</span>
					<h2 id="ltc-desc-title">商品详情</h2>
				</div>
				<div class="ltc-rich"><?php echo $product['description_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized with wp_kses_post(). ?></div>
			</section>
		<?php endif; ?>
	</div>
</div>
<?php get_footer(); ?>
