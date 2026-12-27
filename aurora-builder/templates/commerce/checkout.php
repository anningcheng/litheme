<?php
/**
 * Checkout: order summary, payment methods, QR payment and manual check.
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
<div class="lt-commerce lt-commerce--checkout">
	<div class="container">
		<nav class="ltc-crumbs" aria-label="面包屑">
			<a href="<?php echo esc_url( $ctx['shop_url'] ); ?>">商城</a>
			<span aria-hidden="true">/</span>
			<span aria-current="page">收银台</span>
		</nav>

		<?php if ( 'pending' !== $ctx['state'] ) : ?>
			<?php
			$state_map = [
				'cancelled' => [ 'circle-x', '订单已取消', '该订单已取消，无法继续支付。如仍需购买，请返回商城重新下单。' ],
				'refunded'  => [ 'rotate-ccw', '订单已退款', '该订单已退款，如有疑问请联系站点管理员。' ],
				'expired'   => [ 'hourglass', '订单已超时', '订单超过支付时限，已无法继续支付。请返回商城重新下单。' ],
			];
			$state_info = $state_map[ $ctx['state'] ] ?? $state_map['cancelled'];
			?>
			<div class="ltc-checkout-grid">
				<section class="ltc-panel ltc-state-card">
					<span class="ltc-state-icon"><?php echo Icons::render( $state_info[0] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span class="ltc-eyebrow">收银台</span>
					<h1><?php echo esc_html( $state_info[1] ); ?></h1>
					<p class="ltc-lead"><?php echo esc_html( $state_info[2] ); ?></p>
					<div class="ltc-actions">
						<a class="ltc-btn" href="<?php echo esc_url( $ctx['shop_url'] ); ?>">返回商城</a>
						<a class="ltc-btn ltc-btn--ghost" href="<?php echo esc_url( $ctx['success_url'] ); ?>">查看订单详情</a>
					</div>
				</section>
				<?php require __DIR__ . '/order-summary.php'; ?>
			</div>
		<?php else : ?>
			<div class="ltc-page-head">
				<div>
					<span class="ltc-eyebrow">Checkout</span>
					<h1>确认并支付</h1>
					<p class="ltc-lead">
						<?php if ( $o['expires_local'] !== '' ) : ?>
							请在 <strong><?php echo esc_html( $o['expires_local'] ); ?></strong> 前完成支付，付款成功后页面会自动更新。
						<?php else : ?>
							付款成功后页面会自动更新，请放心支付。
						<?php endif; ?>
					</p>
				</div>
				<a class="ltc-back-link" href="<?php echo esc_url( $ctx['shop_url'] ); ?>">继续购物<?php echo Icons::render( 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
			</div>

			<div class="ltc-checkout-grid">
				<main class="ltc-checkout-main">
					<?php if ( $ctx['error'] !== '' ) : ?>
						<p class="ltc-alert ltc-alert--error" role="alert">
							<?php echo Icons::render( 'circle-alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<span><?php echo esc_html( $ctx['error'] ); ?></span>
						</p>
					<?php endif; ?>

					<?php if ( $ctx['qr'] ) : ?>
						<section class="ltc-panel ltc-qr-panel"
							data-lt-pay-poll
							data-status-url="<?php echo esc_url( $ctx['poll']['status_url'] ); ?>"
							data-success-url="<?php echo esc_url( $ctx['poll']['success_url'] ); ?>"
							data-order-no="<?php echo esc_attr( $ctx['poll']['order_no'] ); ?>">
							<div class="ltc-qr-head">
								<div>
									<span class="ltc-eyebrow">扫码支付</span>
									<h2><?php echo esc_html( $ctx['qr']['gateway_label'] ); ?></h2>
									<p><?php echo esc_html( $ctx['qr']['hint'] ); ?></p>
								</div>
								<span class="ltc-pill ltc-pill--brand"><?php echo esc_html( $o['payable_text'] ); ?></span>
							</div>
							<div class="ltc-qr-body">
								<div class="ltc-qr-box">
									<div class="ltc-qr-code" data-lt-qr="<?php echo esc_attr( $ctx['qr']['content'] ); ?>" role="img" aria-label="支付二维码"></div>
									<span class="ltc-qr-fallback">正在生成二维码…</span>
								</div>
								<div class="ltc-qr-info">
									<p class="ltc-qr-status" data-lt-pay-status role="status" aria-live="polite">等待扫码支付…</p>
									<p class="ltc-qr-note">扫码后请稍候，页面需启用 JavaScript 自动刷新；如未自动跳转，请点击下方按钮查看订单。</p>
									<div class="ltc-qr-actions">
										<button type="button" class="ltc-btn ltc-btn--ghost" data-lt-pay-check><?php echo Icons::render( 'refresh-cw' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>检查支付状态</button>
										<a class="ltc-btn" href="<?php echo esc_url( $ctx['success_url'] ); ?>" data-lt-pay-manual>我已支付，查看订单<?php echo Icons::render( 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
									</div>
									<a class="ltc-link ltc-qr-switch" href="<?php echo esc_url( $ctx['checkout_url'] ); ?>">更换支付方式</a>
								</div>
							</div>
						</section>
					<?php else : ?>
						<section class="ltc-panel ltc-pay-panel">
							<div class="ltc-panel-head">
								<span class="ltc-eyebrow">支付方式</span>
								<h2>选择支付方式</h2>
							</div>

							<?php if ( ! $ctx['has_enabled'] ) : ?>
								<p class="ltc-alert ltc-alert--warn" role="status">
									<?php echo Icons::render( 'circle-alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<span><?php echo $ctx['methods'] ? '当前没有可用的支付方式，请根据下方提示处理，或联系站点管理员配置。' : '暂未配置可用的支付方式，请联系站点管理员。'; ?></span>
								</p>
							<?php endif; ?>

							<?php if ( $ctx['methods'] ) : ?>
								<form class="ltc-pay-form" method="post" action="<?php echo esc_url( $ctx['form_action'] ); ?>">
									<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( $ctx['nonce'] ); ?>">
									<fieldset class="ltc-methods">
										<legend class="screen-reader-text">支付方式</legend>
										<?php foreach ( $ctx['methods'] as $method ) : ?>
											<?php if ( $method['disabled'] ) : ?>
												<div class="ltc-method is-disabled" aria-disabled="true">
													<span class="ltc-method-icon"><?php echo Icons::render( $method['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
													<span class="ltc-method-body">
														<strong><?php echo esc_html( $method['label'] ); ?></strong>
														<?php if ( $method['description'] !== '' ) : ?><small><?php echo esc_html( $method['description'] ); ?></small><?php endif; ?>
														<?php if ( $method['balance_text'] !== '' ) : ?><small class="ltc-method-balance"><?php echo esc_html( $method['balance_text'] ); ?></small><?php endif; ?>
														<em class="ltc-method-reason"><?php echo esc_html( $method['reason'] ); ?></em>
													</span>
													<span class="ltc-method-indicator" aria-hidden="true"></span>
												</div>
											<?php else : ?>
												<label class="ltc-method">
													<input type="radio" name="gateway" value="<?php echo esc_attr( $method['id'] ); ?>"<?php echo $method['checked'] ? ' checked' : ''; ?> required>
													<span class="ltc-method-icon"><?php echo Icons::render( $method['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
													<span class="ltc-method-body">
														<strong><?php echo esc_html( $method['label'] ); ?></strong>
														<?php if ( $method['description'] !== '' ) : ?><small><?php echo esc_html( $method['description'] ); ?></small><?php endif; ?>
														<?php if ( $method['balance_text'] !== '' ) : ?><small class="ltc-method-balance"><?php echo esc_html( $method['balance_text'] ); ?></small><?php endif; ?>
													</span>
													<span class="ltc-method-indicator" aria-hidden="true"></span>
												</label>
											<?php endif; ?>
										<?php endforeach; ?>
									</fieldset>

									<button class="ltc-btn ltc-btn--lg ltc-btn--block ltc-pay-submit" type="submit"<?php echo $ctx['has_enabled'] ? '' : ' disabled'; ?>>
										<?php echo Icons::render( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<span>确认支付 <?php echo esc_html( $o['payable_text'] ); ?></span>
									</button>
									<p class="ltc-pay-terms">点击「确认支付」即表示你已核对订单信息与金额。支付结果以服务器确认为准。</p>
								</form>
							<?php endif; ?>
						</section>
					<?php endif; ?>

					<section class="ltc-buyer-protect" aria-label="买家保障">
						<span class="ltc-buyer-protect-icon"><?php echo Icons::render( 'shield-check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<div>
							<strong>买家保障</strong>
							<ul>
								<li>卡密与交付内容仅在支付成功后展示，请勿向他人泄露。</li>
								<li>如遇支付异常或已扣款未更新，请勿重复付款，先查看订单状态或联系站点管理员。</li>
								<li>订单与支付结果均以服务器确认为准，本页面不会要求你提供密码或验证码。</li>
							</ul>
						</div>
					</section>
				</main>

				<?php require __DIR__ . '/order-summary.php'; ?>
			</div>
		<?php endif; ?>
	</div>
</div>
<?php get_footer(); ?>
