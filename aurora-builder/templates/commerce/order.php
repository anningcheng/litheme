<?php
/**
 * Order result / detail: status, cards, delivery content, entitlements and
 * membership entry points.
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Commerce\Storefront;
use Litheme\Support\Icons;

$ctx = Storefront::context();
$o   = $ctx['o'];
get_header();
?>
<div class="lt-commerce lt-commerce--order">
	<div class="container">
		<nav class="ltc-crumbs" aria-label="面包屑">
			<a href="<?php echo esc_url( $ctx['shop_url'] ); ?>">商城</a>
			<span aria-hidden="true">/</span>
			<span aria-current="page">订单详情</span>
		</nav>

		<section class="ltc-result ltc-result--<?php echo esc_attr( $ctx['tone'] ); ?>"<?php echo $ctx['poll'] ? ' data-lt-pay-poll data-status-url="' . esc_url( $ctx['poll']['status_url'] ) . '" data-success-url="' . esc_url( $ctx['poll']['success_url'] ) . '" data-order-no="' . esc_attr( $ctx['poll']['order_no'] ) . '"' : ''; ?>>
			<div class="ltc-result-main">
				<span class="ltc-result-icon"><?php echo Icons::render( $ctx['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<div class="ltc-result-copy">
					<span class="ltc-eyebrow">订单 <?php echo esc_html( $o['order_no'] ); ?></span>
					<h1><?php echo esc_html( $ctx['heading'] ); ?></h1>
					<p class="ltc-lead"><?php echo esc_html( $ctx['message'] ); ?></p>
					<?php if ( $ctx['poll'] ) : ?>
						<p class="ltc-result-poll" data-lt-pay-status role="status" aria-live="polite">正在等待支付结果，支付完成后页面会自动更新。</p>
					<?php endif; ?>
				</div>
			</div>
			<div class="ltc-result-actions">
				<?php foreach ( $ctx['actions'] as $action ) : ?>
					<a class="ltc-btn<?php echo empty( $action['primary'] ) ? ' ltc-btn--ghost' : ''; ?>" href="<?php echo esc_url( $action['url'] ); ?>"><?php echo esc_html( $action['label'] ); ?></a>
				<?php endforeach; ?>
			</div>
		</section>

		<?php if ( $ctx['pay_error'] ) : ?>
			<p class="ltc-alert <?php echo 'paid' === $ctx['state'] ? 'ltc-alert--info' : 'ltc-alert--warn'; ?>" role="status">
				<?php echo Icons::render( 'paid' === $ctx['state'] ? 'circle-check' : 'circle-alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span><?php echo esc_html( $ctx['pay_error_text'] ); ?></span>
			</p>
		<?php endif; ?>

		<div class="ltc-order-grid">
			<div class="ltc-order-main">
				<?php if ( 'paid' === $ctx['state'] && ( 'card' === $o['item_type'] || $ctx['cards'] ) ) : ?>
					<?php if ( $ctx['cards'] ) : ?>
						<section class="ltc-panel ltc-delivery" aria-labelledby="ltc-delivery-title">
							<div class="ltc-panel-head ltc-panel-head--row">
								<div>
									<span class="ltc-eyebrow">Digital delivery</span>
									<h2 id="ltc-delivery-title">已发放卡密</h2>
								</div>
								<span class="ltc-pill ltc-pill--success"><?php echo Icons::render( 'circle-check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>已发放 <?php echo (int) count( $ctx['cards'] ); ?> 张</span>
							</div>
							<p class="ltc-delivery-note">请复制并妥善保管以下卡号与卡密，避免泄露给他人。</p>
							<div class="ltc-cards">
								<?php foreach ( $ctx['cards'] as $index => $card ) : ?>
									<article class="ltc-card">
										<div class="ltc-card-head">
											<span class="ltc-card-index">#<?php echo (int) $index + 1; ?></span>
											<span class="ltc-card-tag">卡密</span>
										</div>
										<dl class="ltc-card-fields">
											<div class="ltc-card-field">
												<dt>卡号</dt>
												<dd><code><?php echo esc_html( $card['card_no'] ); ?></code></dd>
												<button type="button" class="ltc-copy-btn" data-lt-copy="<?php echo esc_attr( $card['card_no'] ); ?>" aria-label="复制卡号"><?php echo Icons::render( 'copy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span>复制</span></button>
											</div>
											<?php if ( $card['card_secret'] !== '' ) : ?>
												<div class="ltc-card-field">
													<dt>卡密</dt>
													<dd><code class="ltc-secret"><?php echo esc_html( $card['card_secret'] ); ?></code></dd>
													<button type="button" class="ltc-copy-btn" data-lt-copy="<?php echo esc_attr( $card['card_secret'] ); ?>" aria-label="复制卡密"><?php echo Icons::render( 'copy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span>复制</span></button>
												</div>
											<?php endif; ?>
										</dl>
									</article>
								<?php endforeach; ?>
							</div>
						</section>
					<?php elseif ( $ctx['delivery_content'] !== '' ) : ?>
						<section class="ltc-panel ltc-delivery" aria-labelledby="ltc-delivery-title">
							<div class="ltc-panel-head ltc-panel-head--row">
								<div>
									<span class="ltc-eyebrow">Digital delivery</span>
									<h2 id="ltc-delivery-title">交付内容</h2>
								</div>
								<span class="ltc-pill ltc-pill--success"><?php echo Icons::render( 'circle-check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>已解锁</span>
							</div>
							<p class="ltc-delivery-note">请复制并妥善保存以下交付内容。</p>
							<textarea id="ltc-delivery-content" class="ltc-delivery-text" readonly rows="8" spellcheck="false" aria-label="交付内容"><?php echo esc_textarea( $ctx['delivery_content'] ); ?></textarea>
							<div class="ltc-delivery-actions">
								<button type="button" class="ltc-btn ltc-btn--ghost" data-lt-copy-target="#ltc-delivery-content"><?php echo Icons::render( 'copy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span>复制交付内容</span></button>
							</div>
						</section>
					<?php elseif ( $ctx['card_waiting'] ) : ?>
						<section class="ltc-panel ltc-delivery ltc-delivery--pending" role="status">
							<span class="ltc-delivery-state-icon"><?php echo Icons::render( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<div>
								<h2>卡密正在发放中</h2>
								<p>支付已成功，系统正在为你发放卡密。请稍候刷新本页查看。</p>
								<a class="ltc-btn ltc-btn--ghost" href="<?php echo esc_url( $ctx['order_url'] ); ?>"><?php echo Icons::render( 'refresh-cw' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>刷新查看</a>
							</div>
						</section>
					<?php else : ?>
						<section class="ltc-panel ltc-delivery ltc-delivery--warn" role="alert">
							<span class="ltc-delivery-state-icon"><?php echo Icons::render( 'circle-alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<div>
								<h2>交付信息暂不可用</h2>
								<p>支付已成功，但我们暂时无法显示交付内容。请联系站点管理员并提供订单号 <strong><?php echo esc_html( $o['order_no'] ); ?></strong>，我们会尽快为你处理。</p>
								<a class="ltc-btn ltc-btn--ghost" href="<?php echo esc_url( $ctx['order_url'] ); ?>"><?php echo Icons::render( 'refresh-cw' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>刷新查看</a>
							</div>
						</section>
					<?php endif; ?>
				<?php endif; ?>
				<?php if ( 'paid' === $ctx['state'] && 'landing' === $o['item_type'] && ( ! $ctx['cards'] || $ctx['delivery_content'] !== '' || $ctx['delivery_url'] !== '' ) ) : ?>
					<section class="ltc-panel ltc-delivery" aria-labelledby="ltc-landing-delivery-title">
						<div class="ltc-panel-head ltc-panel-head--row">
							<div>
								<span class="ltc-eyebrow">Digital delivery</span>
								<h2 id="ltc-landing-delivery-title">订单交付信息</h2>
							</div>
							<span class="ltc-pill ltc-pill--success"><?php echo Icons::render( 'circle-check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>已支付</span>
						</div>
						<?php if ( 'failed' === $o['fulfillment'] ) : ?>
							<p class="ltc-delivery-note" role="alert">自动交付未完成，请凭订单号联系站长处理。</p>
						<?php elseif ( '' !== $ctx['delivery_content'] ) : ?>
							<p class="ltc-delivery-note">请复制并妥善保存以下交付内容：</p>
							<textarea id="ltc-delivery-content" class="ltc-delivery-text" readonly rows="6" spellcheck="false" aria-label="交付内容"><?php echo esc_textarea( $ctx['delivery_content'] ); ?></textarea>
							<div class="ltc-delivery-actions" style="display:flex;gap:10px;flex-wrap:wrap">
								<button type="button" class="ltc-btn ltc-btn--ghost" data-lt-copy-target="#ltc-delivery-content"><?php echo Icons::render( 'copy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span>复制交付内容</span></button>
								<?php if ( ! empty( $ctx['delivery_url'] ) ) : ?>
									<a class="ltc-btn" href="<?php echo esc_url( $ctx['delivery_url'] ); ?>" target="_blank" rel="noopener">前往交付链接<?php echo Icons::render( 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
								<?php endif; ?>
							</div>
						<?php elseif ( ! empty( $ctx['delivery_url'] ) ) : ?>
							<p class="ltc-delivery-note">付款已完成，点击下方按钮立即获取已购资源或服务。</p>
							<a class="ltc-btn" href="<?php echo esc_url( $ctx['delivery_url'] ); ?>" target="_blank" rel="noopener">立即获取交付内容<?php echo Icons::render( 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
						<?php else : ?>
							<p class="ltc-delivery-note">付款已完成，请保留订单号 <strong><?php echo esc_html( $o['order_no'] ); ?></strong> 作为凭证。</p>
						<?php endif; ?>
					</section>
				<?php elseif ( 'paid' === $ctx['state'] && 'membership' === $o['item_type'] ) : ?>
					<section class="ltc-panel ltc-delivery ltc-delivery--info">
						<span class="ltc-delivery-state-icon ltc-delivery-state-icon--brand"><?php echo Icons::render( 'crown' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<div>
							<h2>会员权益已开通</h2>
							<p>你的会员方案已经生效，可在会员中心查看当前方案、到期时间与专属权益。</p>
							<?php if ( $ctx['membership_url'] !== '' ) : ?>
								<a class="ltc-btn" href="<?php echo esc_url( $ctx['membership_url'] ); ?>">前往会员中心<?php echo Icons::render( 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
							<?php endif; ?>
						</div>
					</section>
				<?php elseif ( 'paid' === $ctx['state'] && $ctx['article_url'] !== '' ) : ?>
					<section class="ltc-panel ltc-delivery ltc-delivery--info">
						<span class="ltc-delivery-state-icon ltc-delivery-state-icon--brand"><?php echo Icons::render( 'lock-open' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<div>
							<h2>内容已解锁</h2>
							<p>你已获得本次购买的内容权限，返回文章即可查看或下载。使用同一账号或当前浏览器访客身份即可访问。</p>
							<a class="ltc-btn" href="<?php echo esc_url( $ctx['article_url'] ); ?>"><?php echo esc_html( $ctx['entitlement_label'] ); ?><?php echo Icons::render( 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
						</div>
					</section>
				<?php endif; ?>

				<?php if ( 'pending' === $ctx['state'] ) : ?>
					<section class="ltc-panel ltc-pending-card">
						<span class="ltc-delivery-state-icon ltc-delivery-state-icon--brand"><?php echo Icons::render( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<div>
							<h2>还未完成支付</h2>
							<p>
								请返回收银台选择支付方式并完成付款<?php echo $o['expires_local'] !== '' ? '，订单将在 ' . esc_html( $o['expires_local'] ) . ' 超时' : ''; ?>。
								付款成功后，本页面会自动更新为已支付状态。
							</p>
							<div class="ltc-actions">
								<a class="ltc-btn" href="<?php echo esc_url( $ctx['checkout_url'] ); ?>">继续支付<?php echo Icons::render( 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
								<a class="ltc-btn ltc-btn--ghost" href="<?php echo esc_url( $ctx['order_url'] ); ?>"><?php echo Icons::render( 'refresh-cw' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>手动刷新</a>
							</div>
						</div>
					</section>
				<?php endif; ?>

				<section class="ltc-panel ltc-info" aria-labelledby="ltc-info-title">
					<div class="ltc-panel-head">
						<span class="ltc-eyebrow">Order info</span>
						<h2 id="ltc-info-title">订单信息</h2>
					</div>
					<dl class="ltc-info-list">
						<div>
							<dt>订单号</dt>
							<dd class="ltc-info-copy">
								<code><?php echo esc_html( $o['order_no'] ); ?></code>
								<button type="button" class="ltc-copy-btn ltc-copy-btn--icon" data-lt-copy="<?php echo esc_attr( $o['order_no'] ); ?>" aria-label="复制订单号"><?php echo Icons::render( 'copy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span>复制</span></button>
							</dd>
						</div>
						<div>
							<dt>订单状态</dt>
							<dd><span class="ltc-status ltc-status--<?php echo esc_attr( $o['status'] ); ?>"><?php echo esc_html( $o['status_label'] ); ?></span></dd>
						</div>
						<div>
							<dt>商品名称</dt>
							<dd><?php echo esc_html( $o['title'] ); ?></dd>
						</div>
						<div>
							<dt>购买数量</dt>
							<dd><?php echo (int) $o['quantity']; ?></dd>
						</div>
						<?php if ( $o['buyer_email'] !== '' ) : ?>
							<div>
								<dt>买家邮箱</dt>
								<dd><?php echo esc_html( $o['buyer_email'] ); ?></dd>
							</div>
						<?php endif; ?>
						<?php if ( $o['created_local'] !== '' ) : ?>
							<div>
								<dt>下单时间</dt>
								<dd><?php echo esc_html( $o['created_local'] ); ?></dd>
							</div>
						<?php endif; ?>
						<?php if ( $o['paid_local'] !== '' ) : ?>
							<div>
								<dt>支付时间</dt>
								<dd><?php echo esc_html( $o['paid_local'] ); ?></dd>
							</div>
						<?php endif; ?>
						<?php if ( $o['gateway_label'] !== '—' ) : ?>
							<div>
								<dt>支付方式</dt>
								<dd><?php echo esc_html( $o['gateway_label'] ); ?></dd>
							</div>
						<?php endif; ?>
						<?php if ( 'paid' === $o['status'] ) : ?>
							<div>
								<dt>发放状态</dt>
								<dd><?php echo esc_html( $o['fulfillment_label'] ); ?></dd>
							</div>
						<?php endif; ?>
					</dl>
				</section>

				<?php if ( $o['is_guest'] ) : ?>
					<section class="ltc-guest-tip">
						<?php echo Icons::render( 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<div>
							<strong>访客订单提示</strong>
							<p>请妥善保存订单号与下单邮箱，可凭二者在「订单查询」中再次查看本订单。<a class="ltc-link" href="<?php echo esc_url( $ctx['lookup_url'] ); ?>">前往查询订单</a></p>
						</div>
					</section>
				<?php endif; ?>
			</div>

			<?php require __DIR__ . '/order-summary.php'; ?>
		</div>
	</div>
</div>
<?php get_footer(); ?>
