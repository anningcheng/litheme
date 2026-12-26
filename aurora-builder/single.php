<?php
/**
 * Single post template (Module style: banner + breadcrumb + meta + content +
 * tags/prev-next + related posts + comments + sidebar).
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Core\Settings;

$lt_sidebar       = is_active_sidebar('primary');
$lt_class         = $lt_sidebar ? 'main' : 'main main-full';
$lt_comments_open = '1' === (string) Settings::get( 'comments_open', '1' );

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
					<?php get_template_part( 'templates/entry', 'meta' ); ?>
				<?php endif; ?>
				<div class="entry-content<?php echo '1' === (string) Settings::get( 'show_indent', '0' ) ? ' text-indent' : ''; ?>">
					<?php the_content(); ?>
					<?php litheme_pagination(); ?>
				</div>
				<?php
				get_template_part( 'templates/entry', 'footer' );
				get_template_part( 'templates/entry', 'related' );
				if ( $lt_comments_open && ( comments_open() || get_comments_number() ) ) {
					comments_template();
				}
				?>
			</article>
			<?php
		endwhile;
		?>
	</div>
	<?php get_sidebar(); ?>
</div>
<?php
get_footer();
