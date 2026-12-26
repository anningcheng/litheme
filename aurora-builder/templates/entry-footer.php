<?php
/**
 * Single post entry footer: tags + social share icons + previous/next links.
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Core\Settings;

$lt_shares = Settings::get( 'post_shares', array() );
?>
<div class="entry-footer">
	<div class="entry-tag"><?php the_tags( '', ' ' ); ?></div>
	<?php if ( is_array( $lt_shares ) && $lt_shares ) : ?>
		<div class="entry-share">
			<span class="entry-share-title">分享到：</span>
			<?php foreach ( $lt_shares as $lt_share ) : ?>
				<?php
				$lt_share = sanitize_key( (string) $lt_share );
				$url = rawurlencode(get_permalink());
				$title = rawurlencode(get_the_title());
				$targets = [
					'weibo'=>['微博',"https://service.weibo.com/share/share.php?url=$url&title=$title"],
					'qq'=>['QQ',"https://connect.qq.com/widget/shareqq/index.html?url=$url&title=$title"],
					'qzone'=>['QQ空间',"https://sns.qzone.qq.com/cgi_qzshare/cgi_qzshare_onekey?url=$url&title=$title"],
					'linkedin'=>['LinkedIn',"https://www.linkedin.com/sharing/share-offsite/?url=$url"],
					'x'=>['X',"https://twitter.com/intent/tweet?url=$url&text=$title"],
					'mail'=>['邮件',"mailto:?subject=$title&body=$url"],
				];
				if ($lt_share==='wechat') {
					echo '<button type="button" class="lt-share">微信分享</button>';
				} elseif (isset($targets[$lt_share])) {
					[$label,$href] = $targets[$lt_share];
					echo '<a href="'.esc_url($href).'" target="_blank" rel="nofollow noopener noreferrer">'.esc_html($label).'</a>';
				}
				?>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	<div class="entry-page">
		<p><?php previous_post_link( '上一篇：%link', '%title', true ); ?></p>
		<p><?php next_post_link( '下一篇：%link', '%title', true ); ?></p>
	</div>
</div>
