<?php
/**
 * Author archive: profile card, follow / message actions and public posts.
 *
 * @package Litheme
 */

use Litheme\Commerce\Follows;
use Litheme\Commerce\Groups;
use Litheme\Commerce\Messages;
use Litheme\Core\Account;

defined( 'ABSPATH' ) || exit;

$lt_author_id = (int) get_queried_object_id();
$lt_author    = get_userdata( $lt_author_id );
if ( ! $lt_author instanceof WP_User ) {
	get_header();
	echo '<div class="container wrap"><p class="lt-author-empty">未找到该作者。</p></div>';
	get_footer();
	return;
}

$lt_viewer      = get_current_user_id();
$lt_is_self     = $lt_viewer > 0 && $lt_viewer === $lt_author_id;
$lt_follow_on   = Follows::enabled();
$lt_message_on  = Messages::enabled();
$lt_following   = $lt_viewer > 0 ? Follows::is_following( $lt_viewer, $lt_author_id ) : false;
$lt_followers   = $lt_follow_on ? Follows::count_followers( $lt_author_id ) : 0;
$lt_following_n = $lt_follow_on ? Follows::count_following( $lt_author_id ) : 0;
$lt_author_url  = get_author_posts_url( $lt_author_id );
$lt_name        = wp_specialchars_decode( $lt_author->display_name, ENT_QUOTES );
$lt_bio         = trim( wp_strip_all_tags( (string) $lt_author->description ) );
$lt_avatar      = get_option( 'show_avatars' ) ? (string) get_avatar_url( $lt_author_id, [ 'size' => 192 ] ) : '';
$lt_group       = Groups::primary( $lt_author_id );
$lt_badge_color = '#2563eb';
if ( $lt_group && isset( $lt_group['badge_color'] ) && preg_match( '/^#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?$/D', (string) $lt_group['badge_color'] ) ) {
	$lt_badge_color = (string) $lt_group['badge_color'];
}
$lt_initial = function_exists( 'mb_substr' ) ? mb_substr( $lt_name, 0, 1 ) : substr( $lt_name, 0, 1 );

$lt_paged    = isset( $_GET['lt_apage'] ) && is_string( $_GET['lt_apage'] ) ? max( 1, absint( wp_unslash( $_GET['lt_apage'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only pagination.
$lt_per_page = 10;
$lt_query    = new WP_Query(
	[
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'author'              => $lt_author_id,
		'posts_per_page'      => $lt_per_page,
		'paged'               => $lt_paged,
		'orderby'             => 'date',
		'order'               => 'DESC',
		'ignore_sticky_posts' => true,
	]
);
$lt_total_posts = (int) $lt_query->found_posts;
$lt_total_pages = (int) $lt_query->max_num_pages;
$lt_return_to   = $lt_paged > 1 ? add_query_arg( 'lt_apage', $lt_paged, $lt_author_url ) : $lt_author_url;
$lt_message_url = Account::url( 'messages' ) . '&to=' . $lt_author_id;

get_header();
?>
<div class="container breadcrumb-wrap">
	<?php litheme_breadcrumb(); ?>
</div>
<div class="container wrap lt-author-wrap">
	<div class="lt-author">
		<header class="lt-author-card">
			<?php if ( $lt_avatar !== '' ) : ?>
				<img class="lt-author-avatar" src="<?php echo esc_url( $lt_avatar ); ?>" width="112" height="112" alt="<?php echo esc_attr( $lt_name ); ?>的头像">
			<?php else : ?>
				<span class="lt-author-avatar lt-author-avatar--initial" aria-hidden="true"><?php echo esc_html( $lt_initial ); ?></span>
			<?php endif; ?>
			<div class="lt-author-info">
				<p class="lt-author-eyebrow">作者</p>
				<h1 id="lt-author-name" class="lt-author-name">
					<a href="<?php echo esc_url( $lt_author_url ); ?>" rel="author"><?php echo esc_html( $lt_name ); ?></a>
					<?php if ( $lt_group ) : ?>
						<span class="lt-author-badge" style="--lt-author-badge: <?php echo esc_attr( $lt_badge_color ); ?>"><?php echo esc_html( (string) $lt_group['name'] ); ?></span>
					<?php endif; ?>
				</h1>
				<?php if ( $lt_bio !== '' ) : ?>
					<p class="lt-author-bio"><?php echo nl2br( esc_html( $lt_bio ) ); ?></p>
				<?php else : ?>
					<p class="lt-author-bio lt-author-bio--empty">这位作者还没有填写简介。</p>
				<?php endif; ?>
				<ul class="lt-author-stats">
					<li><strong><?php echo esc_html( number_format_i18n( $lt_total_posts ) ); ?></strong><span>文章</span></li>
					<?php if ( $lt_follow_on ) : ?>
						<li><strong><?php echo esc_html( number_format_i18n( $lt_followers ) ); ?></strong><span>粉丝</span></li>
						<li><strong><?php echo esc_html( number_format_i18n( $lt_following_n ) ); ?></strong><span>关注</span></li>
					<?php endif; ?>
				</ul>
			</div>
			<div class="lt-author-actions">
				<?php if ( $lt_follow_on && ! $lt_is_self ) : ?>
					<?php if ( $lt_viewer > 0 ) : ?>
						<form class="lt-author-follow" method="post" action="<?php echo esc_url( Account::url( 'following' ) ); ?>">
							<input type="hidden" name="_lt_nonce" value="<?php echo esc_attr( wp_create_nonce( 'lt_following' ) ); ?>">
							<input type="hidden" name="lt_action" value="<?php echo $lt_following ? 'unfollow' : 'follow'; ?>">
							<input type="hidden" name="target_id" value="<?php echo esc_attr( (string) $lt_author_id ); ?>">
							<input type="hidden" name="return_to" value="<?php echo esc_url( $lt_return_to ); ?>">
							<button class="lt-btn<?php echo $lt_following ? ' lt-btn--ghost' : ''; ?>" type="submit"><?php echo $lt_following ? '取消关注' : '关注作者'; ?></button>
						</form>
					<?php else : ?>
						<a class="lt-btn" href="<?php echo esc_url( Account::entry_url( $lt_return_to ) ); ?>">登录后关注</a>
					<?php endif; ?>
				<?php endif; ?>
				<?php if ( $lt_message_on && ! $lt_is_self ) : ?>
					<?php if ( $lt_viewer > 0 ) : ?>
						<a class="lt-btn lt-btn--ghost" href="<?php echo esc_url( $lt_message_url ); ?>">发私信</a>
					<?php else : ?>
						<a class="lt-btn lt-btn--ghost" href="<?php echo esc_url( Account::entry_url( $lt_message_url ) ); ?>">登录后私信</a>
					<?php endif; ?>
				<?php endif; ?>
				<?php if ( $lt_is_self ) : ?>
					<a class="lt-btn lt-btn--ghost" href="<?php echo esc_url( Account::url( 'profile' ) ); ?>">编辑资料</a>
				<?php endif; ?>
			</div>
		</header>

		<section class="lt-author-posts" aria-labelledby="lt-author-posts-title">
			<div class="lt-author-section-head">
				<h2 id="lt-author-posts-title">作者文章</h2>
				<span>共 <?php echo esc_html( number_format_i18n( $lt_total_posts ) ); ?> 篇</span>
			</div>
			<?php if ( $lt_query->have_posts() ) : ?>
				<ul class="lt-author-list">
					<?php foreach ( $lt_query->posts as $lt_post ) : ?>
						<?php
						$lt_post_id = (int) $lt_post->ID;
						$lt_link    = get_permalink( $lt_post );
						$lt_title   = get_the_title( $lt_post );
						$lt_excerpt = post_password_required( $lt_post ) ? '' : trim( wp_trim_words( wp_strip_all_tags( strip_shortcodes( get_the_excerpt( $lt_post ) ) ), 44, '…' ) );
						?>
						<li class="lt-author-post">
							<?php if ( has_post_thumbnail( $lt_post ) && ! post_password_required( $lt_post ) ) : ?>
								<a class="lt-author-thumb" href="<?php echo esc_url( $lt_link ); ?>" tabindex="-1" aria-hidden="true">
									<?php echo get_the_post_thumbnail( $lt_post, 'medium', [ 'loading' => 'lazy', 'decoding' => 'async', 'alt' => wp_strip_all_tags( $lt_title ) ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core generated img tag. ?>
								</a>
							<?php endif; ?>
							<div class="lt-author-post-body">
								<h3 class="lt-author-post-title"><a href="<?php echo esc_url( $lt_link ); ?>"><?php echo esc_html( wp_strip_all_tags( $lt_title ) ); ?></a></h3>
								<p class="lt-author-post-meta">
									<time datetime="<?php echo esc_attr( get_the_date( 'c', $lt_post ) ); ?>"><?php echo esc_html( get_the_date( '', $lt_post ) ); ?></time>
									<?php if ( post_password_required( $lt_post ) ) : ?>
										<span>受密码保护</span>
									<?php endif; ?>
								</p>
								<?php if ( $lt_excerpt !== '' ) : ?>
									<p class="lt-author-post-excerpt"><?php echo esc_html( $lt_excerpt ); ?></p>
								<?php endif; ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php if ( $lt_total_pages > 1 ) : ?>
					<?php
					$lt_base  = $lt_author_url . ( str_contains( $lt_author_url, '?' ) ? '&' : '?' ) . 'lt_apage=%#%';
					$lt_links = paginate_links(
						[
							'base'      => $lt_base,
							'format'    => '',
							'current'   => $lt_paged,
							'total'     => $lt_total_pages,
							'prev_text' => '上一页',
							'next_text' => '下一页',
							'type'      => 'array',
							'add_args'  => false,
						]
					);
					?>
					<?php if ( is_array( $lt_links ) && $lt_links ) : ?>
						<nav class="lt-pagination lt-author-pagination" aria-label="作者文章分页">
							<div class="nav-links">
								<?php foreach ( $lt_links as $lt_link_html ) : ?>
									<?php echo wp_kses_post( $lt_link_html ); ?>
								<?php endforeach; ?>
							</div>
						</nav>
					<?php endif; ?>
				<?php endif; ?>
			<?php else : ?>
				<p class="lt-author-empty">作者还没有发布公开文章。</p>
			<?php endif; ?>
		</section>
	</div>
</div>
<?php
get_footer();
