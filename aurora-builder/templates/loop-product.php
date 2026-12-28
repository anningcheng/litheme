<?php
/**
 * 商品卡片循环项（供商品与热门轮播模块使用）。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

global $ptype;
$lt_ptype   = ! empty( $ptype ) ? sanitize_html_class( (string) $ptype ) : 'p';
?>
<li class="post-item">
	<div class="<?php echo esc_attr( $lt_ptype ); ?>-item-wrap">
		<a class="thumb" href="<?php echo esc_url( get_permalink() ); ?>" title="<?php echo esc_attr( get_the_title() ); ?>"<?php echo litheme_link_target(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<?php echo litheme_post_thumb( get_the_ID(), 'post-thumbnail' ); ?>
		</a>
		<h3 class="title">
			<a href="<?php echo esc_url( get_permalink() ); ?>"<?php echo litheme_link_target(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php the_title(); ?></a>
		</h3>
	</div>
</li>
