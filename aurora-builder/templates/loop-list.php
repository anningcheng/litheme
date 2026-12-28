<?php
/**
 * 紧凑型文章列表项（供默认文章模块的列表模式使用）。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

?>
<li class="list-item">
	<a href="<?php echo esc_url( get_permalink() ); ?>"<?php echo litheme_link_target(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
		<?php the_title(); ?>
	</a>
	<span class="date"><?php the_time( get_option( 'date_format' ) ); ?></span>
</li>
