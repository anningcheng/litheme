<?php
namespace Litheme\Saas\Moderation;

use Litheme\Core\Notifications;
use Litheme\Core\Tree;
use Litheme\Saas\Admin;
use Litheme\Saas\AiService;
use Litheme\Saas\Config;
use Litheme\Saas\Context;
use Litheme\Saas\Installer;
use Litheme\Saas\Landings;
use Litheme\Saas\Moderation as ModerationService;
use Litheme\Saas\QuotaGuard;
use Litheme\Saas\StaticCompiler;
use Litheme\Saas\Workspaces;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/** 落地页审核后台页面 HTML 渲染。 */
final class AdminView {
	public static function render_admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '无权访问落地页审核。', '', array( 'response' => 403 ) );
		}
		$filter = isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : 'pending'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $filter, array( 'pending', 'published', 'rejected', 'banned', 'all' ), true ) ) {
			$filter = 'pending';
		}
		$items  = ModerationService::list_queue( $filter, 80 );
		$notice = isset( $_GET['notice'] ) ? sanitize_text_field( wp_unslash( $_GET['notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs   = array(
			'pending'   => '待审核 (' . ModerationService::pending_count() . ')',
			'published' => '已发布',
			'rejected'  => '已驳回',
			'banned'    => '已下架',
			'all'       => '全部',
		);
		$mode_labels = array(
			'manual'         => '人工审核',
			'ai_then_manual' => 'AI 初审 + 人工复核',
			'ai_auto'        => 'AI 自动审核',
			'off'            => '免审直接上线',
		);
		$decision_labels = array( 'review' => '转人工', 'approve' => '通过', 'reject' => '驳回', 'ban' => '违规下架' );
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline">落地页内容审核</h1>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=lt-settings' ) ); ?>" class="page-title-action">审核与 SaaS 设置</a>
			<p class="description">
				当前审核模式：<strong><?php echo esc_html( $mode_labels[ Config::review_mode() ] ?? Config::review_mode() ); ?></strong>
				· AI 接口状态：<strong><?php echo AiService::configured() ? '已配置' : '未配置（AI 初审将安全转入人工队列）'; ?></strong>
			</p>

			<?php if ( '' !== $notice ) : ?>
				<?php $is_err = str_starts_with( $notice, 'error:' ); ?>
				<div class="notice notice-<?php echo $is_err ? 'error' : 'success'; ?> is-dismissible">
					<p><?php echo esc_html( $is_err ? substr( $notice, 6 ) : '审核操作已生效。' ); ?></p>
				</div>
			<?php endif; ?>

			<ul class="subsubsub">
				<?php
				$idx = 0;
				foreach ( $tabs as $key => $label ) :
					$idx++;
					$url = add_query_arg( array( 'page' => 'lt-saas-reviews', 'filter' => $key ), admin_url( 'admin.php' ) );
					?>
					<li>
						<a href="<?php echo esc_url( $url ); ?>" class="<?php echo $filter === $key ? 'current' : ''; ?>"><?php echo esc_html( $label ); ?></a><?php echo $idx < count( $tabs ) ? ' | ' : ''; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<br class="clear">
			<?php if ( 'pending' === $filter && $items ) : ?>
				<form id="lt-review-batch" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('确认通过并发布所选待审核页面？');">
					<input type="hidden" name="action" value="lt_saas_review_action">
					<?php wp_nonce_field( 'lt_saas_review_action', '_lt_review_nonce' ); ?>
					<button type="submit" name="review_action" value="batch" class="button">批量通过并发布（最多 10 页）</button>
				</form>
			<?php endif; ?>
			<datalist id="lt-review-reasons">
				<?php foreach ( self::REJECTION_REASONS as $reason ) : ?>
					<option value="<?php echo esc_attr( $reason ); ?>"></option>
				<?php endforeach; ?>
			</datalist>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th style="width:22%">落地页 / 路径</th>
						<th style="width:15%">创作者</th>
						<th style="width:12%">当前状态</th>
						<th style="width:23%">AI 初审 / 审核备注</th>
						<th style="width:28%">操作</th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $items ) ) : ?>
					<tr><td colspan="5">当前筛选下暂无落地页记录。</td></tr>
				<?php else : ?>
					<?php foreach ( $items as $item ) : ?>
						<?php $pending_id = 'pending' === $item['reviewStatus'] && 'review' === $item['lastDecision'] ? $item['history'][0]['id'] : 0; ?>
						<tr>
							<td>
								<?php if ( 'pending' === $filter && $pending_id ) : ?>
									<input type="checkbox" form="lt-review-batch" name="selected[<?php echo (int) $item['id']; ?>]" value="<?php echo (int) $pending_id; ?>" aria-label="<?php echo esc_attr( '选择页面 ' . $item['name'] ); ?>">
								<?php endif; ?>
								<strong><?php echo esc_html( $item['name'] ); ?></strong><br>
								<code>/p/<?php echo esc_html( $item['slug'] ); ?></code><br>
								<a href="<?php echo esc_url( $item['previewUrl'] ); ?>" target="_blank" rel="noopener">沙盒预览 ↗</a>
								<?php if ( 'published' === $item['status'] ) : ?>
									· <a href="<?php echo esc_url( $item['publicUrl'] ); ?>" target="_blank" rel="noopener">线上页 ↗</a>
								<?php endif; ?>
							</td>
							<td>
								<?php echo esc_html( $item['creatorName'] ); ?><br>
								<small><?php echo esc_html( $item['creatorEmail'] ); ?></small><br>
								<small style="color:#64748b"><?php echo esc_html( $item['submittedAt'] ); ?></small>
							</td>
							<td>
								<code><?php echo esc_html( $item['status'] ); ?></code><br>
								<small>审核：<?php echo esc_html( $item['reviewStatus'] ); ?></small>
							</td>
							<td>
								<?php if ( $item['riskScore'] > 0 ) : ?>
									<strong>风险分：<?php echo (int) $item['riskScore']; ?></strong><br>
								<?php endif; ?>
								<?php echo esc_html( $item['reviewNote'] ?: ( ! empty( $item['lastReasons'] ) ? implode( '；', $item['lastReasons'] ) : '—' ) ); ?>
								<?php if ( $item['history'] ) : ?>
									<details>
										<summary>审核历史（最近 20 条）</summary>
										<?php foreach ( $item['history'] as $entry ) : ?>
											<p>
												<?php echo esc_html( $entry['createdAt'] . ' UTC · ' . ( $entry['reviewerId'] ? '审核员 #' . $entry['reviewerId'] : '系统' ) . ' · ' . ( $decision_labels[ $entry['decision'] ] ?? $entry['decision'] ) ); ?>
												<br><?php echo esc_html( $entry['note'] ); ?>
											</p>
										<?php endforeach; ?>
									</details>
								<?php endif; ?>
							</td>
							<td>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;flex-direction:column;gap:6px">
									<input type="hidden" name="action" value="lt_saas_review_action">
									<input type="hidden" name="landing_id" value="<?php echo (int) $item['id']; ?>">
									<input type="hidden" name="filter" value="<?php echo esc_attr( $filter ); ?>">
									<?php if ( $pending_id ) : ?>
										<input type="hidden" name="pending_review_id" value="<?php echo (int) $pending_id; ?>">
									<?php endif; ?>
									<?php wp_nonce_field( 'lt_saas_review_action', '_lt_review_nonce' ); ?>
									<input type="text" list="lt-review-reasons" name="review_note" value="" maxlength="480" placeholder="选择或填写审核说明、驳回原因" class="regular-text" style="width:100%">
									<div style="display:flex;gap:6px;flex-wrap:wrap">
										<button type="submit" name="review_action" value="approve" class="button button-primary button-small">通过并发布</button>
										<button type="submit" name="review_action" value="reject" class="button button-small">驳回</button>
										<?php if ( 'banned' !== $item['status'] ) : ?>
											<button type="submit" name="review_action" value="ban" class="button button-link-delete button-small" onclick="return confirm('确认强制下架该落地页？');">违规下架</button>
										<?php endif; ?>
									</div>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
