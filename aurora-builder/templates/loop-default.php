<?php
/**
 * Default post loop card (Module style, used by archives & default-posts module).
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

?>
<li class="post-item">
	<?php if ( has_post_thumbnail() ) : ?>
		<div class="item-img">
			<a href="<?php the_permalink(); ?>" title="<?php echo esc_attr( get_the_title() ); ?>"<?php echo litheme_link_target(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
				<?php the_post_thumbnail( 'default', array( 'loading' => 'lazy', 'decoding' => 'async' ) ); ?>
			</a>
		</div>
	<?php endif; ?>
	<div class="item-content">
		<h2 class="item-title">
			<a href="<?php the_permalink(); ?>"<?php echo litheme_link_target(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
				<?php the_title(); ?>
			</a>
		</h2>
		<div class="item-excerpt">
			<?php the_excerpt(); ?>
		</div>
		<div class="item-meta">
			<?php the_category( ', ' ); ?>
			<span class="item-meta-li date"<?php echo 'post' !== get_post_type() ? ' style="margin-left:0;"' : ''; ?>><?php the_time( get_option( 'date_format' ) ); ?></span>
		</div>
	</div>
</li>
