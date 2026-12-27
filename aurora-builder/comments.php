<?php
/**
 * Comments template (Module style).
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

if ( post_password_required() || '1' !== (string) \Litheme\Core\Settings::get( 'comments_open', '1' ) ) {
	return;
}
?>
<div id="comments" class="entry-comments">
	<?php
	$lt_commenter = wp_get_current_commenter();
	$lt_req       = (bool) get_option( 'require_name_email' );
	$lt_fields    = array(
		'author' => '<div class="comment-form-author"><label for="author">' . '昵称' . ( $lt_req ? ' <span class="required">*</span>' : '' ) . '</label><input id="author" name="author" type="text" value="' . esc_attr( $lt_commenter['comment_author'] ) . '" size="30"' . ( $lt_req ? ' class="required" required' : '' ) . '></div>',
		'email'  => '<div class="comment-form-email"><label for="email">' . '邮箱' . ( $lt_req ? ' <span class="required">*</span>' : '' ) . '</label><input id="email" name="email" type="email" value="' . esc_attr( $lt_commenter['comment_author_email'] ) . '" size="30"' . ( $lt_req ? ' class="required" required' : '' ) . '></div>',
	);

	$lt_submit_prefix = '';
	if ( is_user_logged_in() ) {
		$lt_user          = wp_get_current_user();
		$lt_identity      = $lt_user->exists() ? $lt_user->display_name : '';
		$lt_submit_prefix = '<div class="form-submit-text">' . get_avatar( $lt_user->ID, 60, '', $lt_identity ) . '<span>' . esc_html( $lt_identity ) . '</span></div>';
	}

	comment_form(
		array(
			'title_reply'        => '发表评论',
			'must_log_in'        => '<p class="must-log-in">请先<a href="' . esc_url( \Litheme\Core\Account::entry_url( get_permalink() . '#respond' ) ) . '">登录</a>后发表评论。</p>',
			'title_reply_to'     => '回复 %s',
			'title_reply_before' => '<h3 id="reply-title" class="comment-reply-title">',
			'title_reply_after'  => '</h3>',
			'fields'             => apply_filters( 'comment_form_default_fields', $lt_fields ),
			'comment_field'      => '<div class="comment-form-comment"><textarea id="comment" name="comment" class="required" rows="4" placeholder="写下你的评论…" aria-label="评论内容" required></textarea></div>',
			'logged_in_as'       => '',
			'submit_field'       => '<div class="form-submit">' . $lt_submit_prefix . '%1$s %2$s</div>',
			'label_submit'       => '提交评论',
			'class_submit'       => 'lt-btn btn-primary btn-sm submit',
			'submit_button'      => '<button name="%1$s" type="submit" id="%2$s" class="%3$s">%4$s</button>',
			'format'             => 'html5',
			'cancel_reply_link'  => '取消回复',
		)
	);
	?>

	<?php if ( have_comments() ) : ?>
		<h3 class="comments-title">
			评论（<?php echo esc_html( number_format_i18n( get_comments_number() ) ); ?>）
		</h3>

		<ul class="comments-list">
			<?php
			wp_list_comments(
				array(
					'style'       => 'ul',
					'short_ping'  => true,
					'type'        => 'comment',
					'avatar_size' => 60,
					'format'      => 'html5',
					'reply_text'  => \Litheme\Support\Icons::render('message-circle') . '<span>回复</span>',
				)
			);
			?>
		</ul>
		<?php litheme_comments_pagination(); ?>
		<?php if ( ! comments_open() ) : ?>
			<p class="no-comments">评论已关闭。</p>
		<?php endif; ?>
	<?php endif; ?>
</div>
