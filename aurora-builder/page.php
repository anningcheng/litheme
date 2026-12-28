<?php
/**
 * 标准页面模板（模块风格：横幅 + 面包屑 + 内容 + 侧边栏）。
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
				</div>
				<?php litheme_pagination(); ?>
			</article>
			<?php
		endwhile;
		?>
	</div>
	<?php get_sidebar(); ?>
</div>
<?php
get_footer();
