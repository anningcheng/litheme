<?php
defined( 'ABSPATH' ) || exit;
?>
<?php if ( ! empty( $view['membershipNotice'] ) ) : ?>
	<p class="lt-account-feedback" role="alert"><?php echo esc_html( $view['membershipNotice'] ); ?></p>
<?php endif; ?>
<?php if ( ! empty( $view['activeMembership'] ) ) : ?>
	<?php $active = $view['activeMembership']; ?>
	<section class="lt-panel lt-membership-current">
		<div>
			<p class="lt-panel-kicker">当前会员</p>
			<h2 class="lt-membership-plan"><?php echo esc_html( $active['title'] ?: '有效会员' ); ?><?php if ( $active['badge'] ) : ?> <span class="lt-plan-badge"><?php echo esc_html( $active['badge'] ); ?></span><?php endif; ?></h2>
			<p class="lt-account-help">
				<?php if ( $active['started_at'] ) : ?><?php echo esc_html( $active['started_at'] ); ?> 起，<?php endif; ?>
				有效期至 <strong><?php echo esc_html( $active['expires_at'] ); ?></strong>
			</p>
		</div>
		<div class="lt-membership-days">
			<strong><?php echo (int) $active['days_left']; ?></strong>
			<span>剩余天数</span>
		</div>
	</section>
<?php elseif ( $view['membershipEnabled'] && $view['membershipAvailable'] ) : ?>
	<section class="lt-panel lt-membership-current is-empty">
		<div>
			<p class="lt-panel-kicker">当前会员</p>
			<h2 class="lt-membership-plan">尚未开通会员</h2>
			<p class="lt-account-help">选择下方的会员方案，开通后立即享受会员折扣与专属权益。</p>
		</div>
	</section>
<?php endif; ?>

<?php if ( $view['membershipEnabled'] && $view['plans'] ) : ?>
	<section class="lt-panel">
		<h2>会员权益对比</h2>
		<div class="lt-table-wrap">
			<table class="lt-table" aria-label="会员权益对比">
				<thead>
					<tr>
						<th scope="col">会员方案</th>
						<th scope="col">商城商品计价</th>
						<th scope="col">专属下载资源</th>
						<th scope="col">付费资源</th>
						<?php if ( $view['showCreatorBenefits'] ) : ?>
							<th scope="col">落地页上限</th>
							<th scope="col">平台服务费</th>
							<th scope="col">每月 AI 点数</th>
							<th scope="col">免人工审核</th>
							<th scope="col">隐藏品牌角标</th>
							<th scope="col">高级模板</th>
						<?php endif; ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $view['plans'] as $plan ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $plan['title'] ); ?></th>
							<td class="lt-nowrap"><?php echo (int) $plan['discount_rate'] < 100 ? '原价的 ' . (int) $plan['discount_rate'] . '%' : '原价'; ?></td>
							<td class="lt-nowrap"><?php echo esc_html( $plan['resourceGroup'] ?: '未绑定用户组' ); ?></td>
							<td class="lt-nowrap">单独购买</td>
							<?php if ( $view['showCreatorBenefits'] ) : ?>
								<?php $benefits = $plan['creatorBenefits']; ?>
								<td><?php echo $benefits['max_pages'] < 0 ? '不限' : (int) $benefits['max_pages']; ?></td>
								<td><?php echo (int) $benefits['commission_rate']; ?>%</td>
								<td><?php echo (int) $benefits['monthly_ai_credits']; ?></td>
								<td><?php echo $benefits['skip_review'] ? '是' : '否'; ?></td>
								<td><?php echo $benefits['remove_badge'] ? '是' : '否'; ?></td>
								<td><?php echo $benefits['pro_templates'] ? '是' : '否'; ?></td>
							<?php endif; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</section>
	<div class="lt-plan-grid">
		<?php foreach ( $view['plans'] as $plan ) : ?>
			<article class="lt-plan-card<?php echo $plan['is_current'] ? ' is-current' : ''; ?>">
				<?php if ( $plan['badge'] ) : ?><span class="lt-plan-badge"><?php echo esc_html( $plan['badge'] ); ?></span><?php endif; ?>
				<h3 class="lt-plan-title"><?php echo esc_html( $plan['title'] ); ?></h3>
				<?php if ( $plan['subtitle'] ) : ?><p class="lt-plan-sub"><?php echo esc_html( $plan['subtitle'] ); ?></p><?php endif; ?>
				<p class="lt-plan-price">
					<strong><?php echo esc_html( $plan['price_label'] ); ?></strong>
					<?php if ( $plan['original_price_label'] ) : ?><s><?php echo esc_html( $plan['original_price_label'] ); ?></s><?php endif; ?>
					<span>/ <?php echo (int) $plan['duration_days']; ?> 天</span>
				</p>
				<?php if ( $plan['features'] ) : ?>
					<ul class="lt-plan-features">
						<?php foreach ( $plan['features'] as $feature ) : ?>
							<li><?php echo \Litheme\Support\Icons::render( 'check' ); ?><span><?php echo esc_html( $feature ); ?></span></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<?php if ( $plan['description'] ) : ?><p class="lt-account-help"><?php echo esc_html( $plan['description'] ); ?></p><?php endif; ?>
				<?php if ( (int) $plan['discount_rate'] < 100 ) : ?><p class="lt-plan-discount">商城商品按原价的 <?php echo (int) $plan['discount_rate']; ?>% 计价</p><?php endif; ?>
				<form class="lt-plan-buy" method="post" action="<?php echo esc_url( $view['buyUrl'] ); ?>">
					<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( $view['purchaseNonce'] ); ?>">
					<input type="hidden" name="type" value="membership">
					<input type="hidden" name="plan_id" value="<?php echo (int) $plan['id']; ?>">
					<input type="hidden" name="return_to" value="<?php echo esc_attr( $view['returnUrl'] ); ?>">
					<button class="lt-btn" type="submit"><?php echo $plan['is_current'] ? '续费会员' : '立即开通'; ?></button>
				</form>
			</article>
		<?php endforeach; ?>
	</div>
<?php elseif ( $view['membershipEnabled'] && $view['membershipAvailable'] && empty( $view['membershipNotice'] ) ) : ?>
	<div class="lt-account-empty"><?php echo \Litheme\Support\Icons::render( 'crown' ); ?><p>暂时没有可购买的会员方案，请稍后再来。</p></div>
<?php endif; ?>

<section class="lt-panel lt-membership-note">
	<h2>会员权益说明</h2>
	<ul class="lt-bullet-list">
		<li>会员有效期内按方案折扣购买商城商品，折扣在结算时自动应用。</li>
		<?php if ( $view['showCreatorBenefits'] ) : ?>
			<li>落地页创作权益按到期时间最晚的有效方案计算。会员到期后，已上线页面可继续访问，新建页数和新订单服务费按当前身份计算。</li>
		<?php endif; ?>
		<li>会员购买成功后即时生效；续费会在当前到期时间基础上顺延。</li>
		<li>会员为虚拟服务，开通后不支持无理由退款；购买前请确认方案时长与权益。</li>
		<li>如遇支付或到账问题，请保留订单号并联系站点管理员。</li>
	</ul>
	<p class="lt-account-help">需要卡密？前往 <a href="<?php echo esc_url( $view['shopUrl'] ); ?>">商城</a> 选购，已购卡密可在「我的卡密」查看。</p>
</section>
