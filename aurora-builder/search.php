<?php
/**
 * Search results template (Module style).
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

$lt_sidebar = is_active_sidebar('primary');
$lt_class   = $lt_sidebar ? 'main' : 'main main-full';
$lt_kw      = trim( get_search_query( false ) );

get_header();
litheme_banner();
?>
<div class="container breadcrumb-wrap">
	<?php litheme_breadcrumb(); ?>
</div>
<div class="container wrap <?php echo esc_attr(litheme_layout_classes()); ?>">
	<main class="<?php echo esc_attr( $lt_class ); ?>">
		<?php get_template_part( 'templates/post-filters' ); ?>
		<?php if ( have_posts() && '' !== $lt_kw ) : ?>
			<ul class="post-loop post-loop-default clearfix">
				<?php
				while ( have_posts() ) :
					the_post();
					get_template_part( 'templates/loop', 'default' );
				endwhile;
				?>
			</ul>
			<?php litheme_pagination(); ?>
		<?php else : ?>
			<ul class="post-loop post-loop-default">
				<?php get_template_part( 'templates/loop', 'none' ); ?>
			</ul>
		<?php endif; ?>
	</main>
	<?php get_sidebar(); ?>
</div>
<?php
get_footer();
