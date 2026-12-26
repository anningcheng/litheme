<?php
/**
 * Post entry metadata bar (category, date, optional views).
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

$lt_cats = get_the_category_list( ', ' );
?>
<div class="entry-meta">
	<?php if ( $lt_cats ) : ?>
		<span class="entry-emta-item"><?php echo \Litheme\Support\Icons::render('folder-open') . ' ' . $lt_cats; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core & SVG. ?></span>
	<?php endif; ?>
	<time class="entry-emta-item entry-date published" datetime="<?php echo esc_attr( get_post_time( 'c' ) ); ?>">
		<?php echo \Litheme\Support\Icons::render('calendar' ); ?> <?php the_time( get_option( 'date_format') ); ?> <?php the_time( get_option( 'time_format' ) ); ?>
	</time>
	<?php if ( function_exists( 'the_views' ) ) : ?>
		<span class="entry-emta-item"><?php echo \Litheme\Support\Icons::render('eye' ); ?> <?php echo (int) get_post_meta( get_the_ID(), 'views',true); ?></span>
	<?php endif; ?>
</div>
