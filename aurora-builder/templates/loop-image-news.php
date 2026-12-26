<?php
/**
 * Image-news card loop item (used by image-posts module).
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

?>
<li class="post-item">
	<div class="post-item-inner">
		<a href="<?php the_permalink(); ?>" title="<?php echo esc_attr( get_the_title() ); ?>"<?php echo litheme_link_target(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<?php echo litheme_post_thumb( get_the_ID(), 'default' ); ?>
		</a>
		<h2 class="item-title">
			<a href="<?php the_permalink(); ?>"<?php echo litheme_link_target(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php the_title(); ?></a>
		</h2>
		<div class="item-excerpt"><?php the_excerpt(); ?></div>
		<div class="item-meta">
			<?php
			$lt_cats = get_the_category();
			$lt_cat  = ! empty( $lt_cats[0] ) ? $lt_cats[0] : null;
			if ( $lt_cat ) :
				$lt_cat_link = get_term_link( $lt_cat->term_id );
				if ( ! is_wp_error( $lt_cat_link ) ) :
					?>
					<a class="item-cat" href="<?php echo esc_url( $lt_cat_link ); ?>"<?php echo litheme_link_target(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
						<?php echo esc_html( $lt_cat->name ); ?>
					</a>
					<?php
				endif;
			endif;
			?>
			<span class="item-date"><?php the_time( get_option( 'date_format' ) ); ?></span>
		</div>
	</div>
</li>
