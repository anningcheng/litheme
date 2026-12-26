<?php
/**
 * Standard page template (Module style: banner + breadcrumb + content + sidebar).
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

$lt_sidebar = is_active_sidebar('primary');
$lt_class   = $lt_sidebar ? 'main' : 'main main-full';

get_header();
litheme_banner();
?>
<div class="container breadcrumb-wrap">
	<?php litheme_breadcrumb(); ?>
</div>
<div class="container wrap <?php echo esc_attr(litheme_layout_classes()); ?>">
	<div class="<?php echo esc_attr( $lt_class ); ?>">
		<?php
		while ( have_posts() ) :
			the_post();
			?>
			<article <?php post_class( 'entry' ); ?>>
				<?php if ( ! litheme_banner_title() ) : ?>
					<h1 class="entry-title"><?php the_title(); ?></h1>
				<?php endif; ?>
				<div class="entry-content">
					<?php the_content(); ?>
					<?php litheme_pagination(); ?>
				</div>
			</article>
			<?php
		endwhile;
		?>
	</div>
	<?php get_sidebar(); ?>
</div>
<?php
get_footer();
