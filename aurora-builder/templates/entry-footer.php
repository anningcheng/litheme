<?php
/**
 * Single post footer: tags, share links and previous/next posts.
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Core\{Account,Favorites,Settings};
use Litheme\Support\Icons;

$lt_url     = rawurlencode( get_permalink() );
$lt_title   = rawurlencode( html_entity_decode( get_the_title(), ENT_QUOTES, 'UTF-8' ) );
$lt_targets = array(
	'weibo'    => array( '微博', "https://service.weibo.com/share/share.php?url=$lt_url&title=$lt_title" ),
	'qq'       => array( 'QQ', "https://connect.qq.com/widget/shareqq/index.html?url=$lt_url&title=$lt_title" ),
	'qzone'    => array( 'QQ空间', "https://sns.qzone.qq.com/cgi-bin/qzshare/cgi_qzshare_onekey?url=$lt_url&title=$lt_title" ),
	'linkedin' => array( 'LinkedIn', "https://www.linkedin.com/sharing/share-offsite/?url=$lt_url" ),
	'x'        => array( 'X', "https://twitter.com/intent/tweet?url=$lt_url&text=$lt_title" ),
	'mail'     => array( '邮件', "mailto:?subject=$lt_title&body=$lt_url" ),
);
$lt_shares  = array_intersect( (array) Settings::get( 'post_shares', array() ), array( 'wechat', ...array_keys( $lt_targets ) ) );
$lt_tags    = get_the_tag_list( '<div class="entry-tag">', '', '</div>' );
$lt_near    = array_filter( array( 'prev' => get_previous_post( true ), 'next' => get_next_post( true ) ) );
$lt_favorite = Favorites::enabled() && Favorites::available( get_post() );
?>
<?php if ( $lt_tags || $lt_shares || $lt_favorite ) : ?>
	<footer class="entry-footer">
		<?php echo $lt_tags; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>
		<?php if ( $lt_favorite ) : ?>
			<?php if ( is_user_logged_in() ) : ?>
				<?php $lt_saved = Favorites::contains( get_the_ID() ); ?>
				<form method="post" id="lt-favorite">
					<?php wp_nonce_field( 'lt_favorite_' . get_the_ID(), '_lt_nonce', false ); ?>
					<input type="hidden" name="lt_favorite" value="<?php echo $lt_saved ? '0' : '1'; ?>">
					<button type="submit" aria-pressed="<?php echo $lt_saved ? 'true' : 'false'; ?>" aria-label="收藏文章">
						<?php echo Icons::render( 'bookmark' ); ?><span><?php echo $lt_saved ? '已收藏' : '收藏'; ?></span>
					</button>
					<a href="<?php echo esc_url( Account::url( 'favorites' ) ); ?>">我的收藏</a>
					<span role="status"></span>
				</form>
			<?php else : ?>
				<a id="lt-favorite" href="<?php echo esc_url( Account::entry_url( wp_get_canonical_url() . '#lt-favorite' ) ); ?>"><?php echo Icons::render( 'bookmark' ); ?>登录后收藏</a>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( $lt_shares ) : ?>
			<div class="entry-share">
				<span class="entry-share-title">分享到</span>
				<?php foreach ( $lt_shares as $lt_share ) : ?>
					<?php if ( 'wechat' === $lt_share ) : ?>
						<button type="button" class="lt-share-wechat" data-url="<?php echo esc_url( get_permalink() ); ?>">微信</button>
					<?php else : ?>
						<a href="<?php echo esc_url( $lt_targets[ $lt_share ][1] ); ?>" target="_blank" rel="nofollow noopener noreferrer"><?php echo esc_html( $lt_targets[ $lt_share ][0] ); ?></a>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</footer>
<?php endif; ?>
<?php if ( $lt_near ) : ?>
	<nav class="entry-page" aria-label="上一篇和下一篇">
		<?php foreach ( $lt_near as $lt_rel => $lt_post ) : ?>
			<a rel="<?php echo esc_attr( $lt_rel ); ?>" href="<?php echo esc_url( get_permalink( $lt_post ) ); ?>">
				<small><?php echo 'prev' === $lt_rel ? '上一篇' : '下一篇'; ?></small>
				<span><?php echo esc_html( get_the_title( $lt_post ) ); ?></span>
			</a>
		<?php endforeach; ?>
	</nav>
<?php endif; ?>
