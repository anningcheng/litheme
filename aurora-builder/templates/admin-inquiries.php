<?php
defined( 'ABSPATH' ) || exit;
?>
<div class="wrap">
	<h1>产品询价</h1>
	<p>仅站点管理员可查看。请在完成跟进后按本站隐私政策及时清理联系方式。</p>
	<table class="widefat striped">
		<thead><tr><th>产品 / 时间</th><th>联系人</th><th>询价内容</th><th>跟进状态</th></tr></thead>
		<tbody>
		<?php if ( ! $list->posts ) : ?><tr><td colspan="4">本页暂无询价。</td></tr><?php endif; ?>
		<?php foreach ( $list->posts as $record ) : ?>
			<?php
			$data = json_decode( $record->post_content, true );
			$done = get_post_meta( $record->ID, '_lt_handled', true ) === '1';
			?>
			<tr style="overflow-wrap:anywhere">
				<td><strong><?php echo esc_html( $record->post_title ); ?></strong><br>
					<?php echo esc_html( $data['sku'] ?? '' ); ?><br><?php echo esc_html( get_the_date( 'Y-m-d H:i', $record ) ); ?></td>
				<td><?php echo esc_html( $data['name'] ?? '' ); ?><br><?php echo esc_html( $data['contact'] ?? '' ); ?></td>
				<td><?php echo nl2br( esc_html( $data['message'] ?? '' ) ); ?></td>
				<td>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="lt_handle_inquiry">
						<input type="hidden" name="inquiry_id" value="<?php echo (int) $record->ID; ?>">
						<input type="hidden" name="paged" value="<?php echo (int) $page; ?>">
						<?php wp_nonce_field( 'lt_handle_' . $record->ID, '_wpnonce', false ); ?>
						<p><?php echo $done ? '已处理' : '<strong>待处理</strong>'; ?></p>
						<button class="button" name="operation" value="<?php echo $done ? 'reopen' : 'done'; ?>"><?php echo $done ? '重新跟进' : '标为已处理'; ?></button>
						<details><summary style="cursor:pointer;margin-block:8px">删除记录</summary>
							<label><input type="checkbox" name="confirm" value="1">确认永久删除</label>
							<button class="button-link-delete" name="operation" value="delete">删除</button>
						</details>
					</form>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<p>
		<?php if ( $page > 1 ) : ?><a class="button" href="<?php echo esc_url( self::url( $page - 1 ) ); ?>">上一页</a><?php endif; ?>
		<?php if ( $page < $list->max_num_pages ) : ?><a class="button" href="<?php echo esc_url( self::url( $page + 1 ) ); ?>">下一页</a><?php endif; ?>
	</p>
</div>
