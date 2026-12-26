<?php
/**
 * Compact post list item (used by default-posts module list mode).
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
