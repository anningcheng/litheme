<?php
defined( 'ABSPATH' ) || exit;
?>
<?php if ( ! $view['pointsAvailable'] || ! $view['pointsEnabled'] ) : ?>
	<div class="lt-account-empty"><?php echo \Litheme\Support\Icons::render( 'coins' ); ?><p><?php echo esc_html( $view['pointsNotice'] ?: '积分功能暂未开启。' ); ?></p></div>
<?php else : ?>
	<div class="lt-wallet-grid">
		<section class="lt-panel lt-wallet-balance">
			<p class="lt-panel-kicker">积分余额</p>
			<p class="lt-wallet-amount"><?php echo (int) $view['pointsBalance']; ?> <small>积分</small></p>
			<p class="lt-account-help">按当前汇率，最多可兑换 <strong><?php echo esc_html( $view['exchangePreview'] ); ?></strong> 到钱包余额（余数不兑）。</p>
		</section>
		<section class="lt-panel">
			<h2>积分兑换</h2>
			<p class="lt-account-help">
				<?php echo (int) $view['pointsRate']; ?> 积分 = ¥1.00，最低 <?php echo (int) $view['pointsMin']; ?> 积分起兑。
				消费每满 1 元可获得 <?php echo esc_html( rtrim( rtrim( number_format( (float) $view['earnRate'], 2, '.', '' ), '0' ), '.' ) ); ?> 积分（以实际到账为准）。
			</p>
			<form class="lt-inline-form" method="post" action="<?php echo esc_url( $view['action'] ); ?>">
				<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( $view['nonce'] ); ?>">
				<input type="hidden" name="lt_action" value="exchange_points">
				<label class="lt-sr-only" for="lt-points-input">兑换积分数量</label>
				<input id="lt-points-input" type="number" name="points" min="<?php echo (int) $view['pointsMin']; ?>" max="<?php echo max( (int) $view['pointsMin'], (int) $view['pointsBalance'] ); ?>" step="1" value="<?php echo (int) $view['pointsMin']; ?>" required>
				<button class="lt-btn" type="submit"<?php echo $view['canExchange'] ? '' : ' disabled'; ?>>兑换到钱包</button>
			</form>
			<?php if ( ! $view['canExchange'] ) : ?><p class="lt-account-help">积分不足最低兑换数量，继续消费或参与活动即可累积积分。</p><?php endif; ?>
		</section>
	</div>
	<section class="lt-wallet-history">
		<div class="lt-panel-head">
			<h2>积分明细</h2>
			<span class="lt-muted">共 <?php echo (int) $view['pointsTotal']; ?> 条</span>
		</div>
		<?php if ( ! $view['transactions'] ) : ?>
			<p class="lt-account-empty lt-account-empty-sm">暂无积分明细。消费订单完成支付后会自动发放积分。</p>
		<?php else : ?>
			<div class="lt-table-wrap">
				<table class="lt-table">
					<thead>
						<tr><th scope="col">时间</th><th scope="col">类型</th><th scope="col">说明</th><th scope="col" class="lt-num">积分</th><th scope="col" class="lt-num">余额</th></tr>
					</thead>
					<tbody>
						<?php foreach ( $view['transactions'] as $row ) : ?>
							<tr>
								<td class="lt-nowrap"><?php echo esc_html( $row['date'] ); ?></td>
								<td><?php echo esc_html( $row['type_label'] ); ?></td>
								<td><?php echo esc_html( $row['note'] ); ?></td>
								<td class="lt-num <?php echo $row['positive'] ? 'is-positive' : 'is-negative'; ?>"><?php echo esc_html( $row['points_label'] ); ?></td>
								<td class="lt-num"><?php echo (int) $row['balance_after']; ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
		<?php if ( $view['prev'] || $view['next'] ) : ?>
			<nav class="lt-account-actions lt-pagination" aria-label="积分明细分页">
				<?php if ( $view['prev'] ) : ?><a href="<?php echo esc_url( $view['prev'] ); ?>">上一页</a><?php endif; ?>
				<span class="lt-muted">第 <?php echo (int) $view['page']; ?> / <?php echo (int) $view['pages']; ?> 页</span>
				<?php if ( $view['next'] ) : ?><a href="<?php echo esc_url( $view['next'] ); ?>">下一页</a><?php endif; ?>
			</nav>
		<?php endif; ?>
	</section>
<?php endif; ?>
