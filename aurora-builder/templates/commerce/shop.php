<?php
/**
 * Shop index: products and membership plans.
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Commerce\Storefront;
use Litheme\Support\Icons;

$ctx      = Storefront::context();
$products = $ctx['products'];
$plans    = $ctx['plans'];
get_header();
?>
<div class="lt-commerce lt-commerce--shop">
	<header class="ltc-hero">
		<div class="container">
			<div class="ltc-hero-inner">
				<div class="ltc-hero-copy">
					<span class="ltc-eyebrow">Litheme Store</span>
					<h1>精选数字商品，<br>即买即用</h1>
					<p>软件授权、会员权益与优质内容，一次购买，自动交付。支持多种支付方式，订单随时可查。</p>
					<div class="ltc-hero-points">
						<span><?php echo Icons::render( 'zap' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>付款后自动发放</span>
						<span><?php echo Icons::render( 'shield-check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>安全支付与订单保障</span>
					</div>
				</div>
				<?php if ( $ctx['has_items'] ) : ?>
					<div class="ltc-hero-card" aria-hidden="true">
						<span class="ltc-hero-card-icon"><?php echo Icons::render( 'shopping-bag' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<div class="ltc-hero-card-stats">
							<div>
								<strong><?php echo (int) count( $products ); ?></strong>
								<small>件商品在售</small>
							</div>
							<div>
								<strong><?php echo (int) count( $plans ); ?></strong>
								<small>个会员方案</small>
							</div>
						</div>
						<span class="ltc-hero-card-line"></span>
						<p>自动交付 · 订单可查 · 安心购买</p>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</header>

	<div class="container ltc-shop-nav-wrap">
		<?php require __DIR__ . '/nav.php'; ?>
	</div>

	<main class="ltc-shop-body">
		<div class="container">
			<?php if ( ! $ctx['has_items'] ) : ?>
				<div class="ltc-empty">
					<span class="ltc-empty-icon"><?php echo Icons::render( 'shopping-bag' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<h2>商城即将上新</h2>
					<p>目前还没有在售的商品或会员方案，请稍后再来看看。</p>
					<a class="ltc-btn ltc-btn--ghost" href="<?php echo esc_url( home_url( '/' ) ); ?>">返回首页</a>
				</div>
			<?php else : ?>

				<?php if ( $products ) : ?>
					<section class="ltc-section" aria-labelledby="ltc-products-title">
						<div class="ltc-section-head">
							<div>
								<span class="ltc-eyebrow">Products</span>
								<h2 id="ltc-products-title">全部商品</h2>
							</div>
							<span class="ltc-count">共 <?php echo (int) count( $products ); ?> 件</span>
						</div>
						<div class="ltc-grid">
							<?php foreach ( $products as $product ) : ?>
								<article class="ltc-product-card<?php echo $product['sold_out'] ? ' is-sold-out' : ''; ?>">
									<a class="ltc-product-card-media" href="<?php echo esc_url( $product['url'] ); ?>" tabindex="-1" aria-hidden="true">
										<?php if ( $product['cover'] !== '' ) : ?>
											<img src="<?php echo esc_url( $product['cover'] ); ?>" alt="" loading="lazy" width="640" height="400">
										<?php else : ?>
											<span class="ltc-media-placeholder"><?php echo Icons::render( 'content' === $product['delivery_type'] ? 'package' : 'key' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
										<?php endif; ?>
										<span class="ltc-tag<?php echo $product['sold_out'] ? ' ltc-tag--muted' : ''; ?>"><?php echo $product['sold_out'] ? '已售罄' : esc_html( $product['delivery_label'] ); ?></span>
									</a>
									<div class="ltc-product-card-body">
										<h3><a href="<?php echo esc_url( $product['url'] ); ?>"><?php echo esc_html( $product['title'] ); ?></a></h3>
										<?php if ( $product['subtitle'] !== '' ) : ?>
											<p class="ltc-product-card-sub"><?php echo esc_html( $product['subtitle'] ); ?></p>
										<?php elseif ( $product['excerpt'] !== '' ) : ?>
											<p class="ltc-product-card-sub"><?php echo esc_html( $product['excerpt'] ); ?></p>
										<?php endif; ?>
										<div class="ltc-product-card-foot">
											<div class="ltc-price">
												<strong><?php echo esc_html( $product['price_text'] ); ?></strong>
												<?php if ( $product['original_text'] !== '' ) : ?><del><?php echo esc_html( $product['original_text'] ); ?></del><?php endif; ?>
											</div>
											<a class="ltc-card-link" href="<?php echo esc_url( $product['url'] ); ?>">查看详情<?php echo Icons::render( 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
										</div>
										<div class="ltc-product-card-meta">
											<span><?php echo esc_html( $product['stock_text'] ); ?></span>
											<span>已售 <?php echo (int) $product['sales']; ?></span>
										</div>
									</div>
								</article>
							<?php endforeach; ?>
						</div>
					</section>
				<?php endif; ?>

				<?php if ( $plans ) : ?>
					<section class="ltc-section ltc-plans-section" aria-labelledby="ltc-plans-title">
						<div class="ltc-section-head">
							<div>
								<span class="ltc-eyebrow">Membership</span>
								<h2 id="ltc-plans-title">会员方案</h2>
								<p>开通会员，享受更优惠的商品价格与专属权益。</p>
							</div>
							<?php if ( $ctx['is_guest'] ) : ?>
								<span class="ltc-count">购买会员需先登录</span>
							<?php endif; ?>
						</div>
						<div class="ltc-plans">
							<?php foreach ( $plans as $plan ) : ?>
								<article class="ltc-plan<?php echo $plan['badge'] !== '' ? ' has-badge' : ''; ?>">
									<?php if ( $plan['badge'] !== '' ) : ?>
										<span class="ltc-plan-badge"><?php echo esc_html( $plan['badge'] ); ?></span>
									<?php endif; ?>
									<h3><?php echo esc_html( $plan['title'] ); ?></h3>
									<?php if ( $plan['subtitle'] !== '' ) : ?>
										<p class="ltc-plan-sub"><?php echo esc_html( $plan['subtitle'] ); ?></p>
									<?php endif; ?>
									<div class="ltc-plan-price">
										<strong><?php echo esc_html( $plan['price_text'] ); ?></strong>
										<span>/ <?php echo esc_html( $plan['duration_label'] ); ?></span>
										<?php if ( $plan['original_text'] !== '' ) : ?><del><?php echo esc_html( $plan['original_text'] ); ?></del><?php endif; ?>
									</div>
									<?php
									$plan_note = '';
									if ( $plan['discount_label'] !== '' ) {
										$plan_note = '购物享 ' . $plan['discount_label'] . ' 优惠';
									}
									if ( $plan['description'] !== '' ) {
										$plan_note .= ( $plan_note !== '' ? ' · ' : '' ) . $plan['description'];
									}
									?>
									<?php if ( $plan_note !== '' ) : ?>
										<p class="ltc-plan-note"><?php echo esc_html( $plan_note ); ?></p>
									<?php endif; ?>
									<?php if ( $plan['features'] ) : ?>
										<ul class="ltc-plan-features">
											<?php foreach ( $plan['features'] as $feature ) : ?>
												<li><?php echo Icons::render( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $feature ); ?></span></li>
											<?php endforeach; ?>
										</ul>
									<?php endif; ?>
									<form method="post" action="<?php echo esc_url( $ctx['buy_url'] ); ?>" class="ltc-plan-form">
										<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( $ctx['purchase_nonce'] ); ?>">
										<input type="hidden" name="type" value="membership">
										<input type="hidden" name="plan_id" value="<?php echo (int) $plan['id']; ?>">
										<input type="hidden" name="return_to" value="<?php echo esc_attr( $ctx['return_to'] ); ?>">
										<button class="ltc-btn ltc-btn--block" type="submit">立即开通<?php echo Icons::render( 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
									</form>
								</article>
							<?php endforeach; ?>
						</div>
					</section>
				<?php endif; ?>

				<div class="ltc-trust-strip">
					<div class="ltc-trust-item">
						<span class="ltc-trust-icon"><?php echo Icons::render( 'zap' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<div><strong>自动交付</strong><span>付款后立即可用，无需等待人工处理。</span></div>
					</div>
					<div class="ltc-trust-item">
						<span class="ltc-trust-icon"><?php echo Icons::render( 'shield-check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<div><strong>安全支付</strong><span>支付结果经服务端校验，订单状态实时确认。</span></div>
					</div>
					<div class="ltc-trust-item">
						<span class="ltc-trust-icon"><?php echo Icons::render( 'receipt' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<div><strong>订单可查</strong><span>登录用户中心，或凭订单号与邮箱随时查询。</span></div>
					</div>
				</div>

			<?php endif; ?>
		</div>
	</main>
</div>
<?php get_footer(); ?>
