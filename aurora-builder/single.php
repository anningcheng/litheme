<?php
/**
 * Single post template (banner, breadcrumb, content, tags/share, previous/next,
 * related posts, comments, sidebar).
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Core\Settings;
use Litheme\Support\Icons;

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
			$lt_discussion = $lt_comments_open && ( comments_open() || get_comments_number() );
			?>
			<article <?php post_class( 'entry' ); ?>>
				<?php if ( ! litheme_banner_title() ) : ?>
					<h1 class="entry-title"><?php the_title(); ?></h1>
					<?php get_template_part( 'templates/entry', 'meta' ); ?>
				<?php endif; ?>
				<?php if ( Settings::get( 'visual_style' ) === 'showcase' && is_singular( 'post' ) && ! post_password_required() && get_the_author() ) : ?>
					<div class="lt-byline">
						<?php echo get_avatar( (int) get_post_field( 'post_author', get_the_ID() ), 64, '', '' ); ?>
						<span><span class="screen-reader-text">作者</span><a href="<?php echo esc_url( get_author_posts_url( (int) get_post_field( 'post_author', get_the_ID() ) ) ); ?>" rel="author"><?php echo esc_html( get_the_author() ); ?></a></span>
						<?php if ( get_the_modified_date( 'Y-m-d' ) !== get_the_date( 'Y-m-d' ) ) : ?>
							<time datetime="<?php echo esc_attr( get_the_modified_date( 'c' ) ); ?>">更新于 <?php echo esc_html( get_the_modified_date() ); ?></time>
						<?php endif; ?>
						<?php if ( $lt_discussion ) : ?>
							<a href="#comments"><?php echo Icons::render( 'message-circle' ); ?> <?php echo get_comments_number() ? esc_html( number_format_i18n( get_comments_number() ) ) . ' 条评论' : '发表评论'; ?></a>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<?php if ( is_singular( 'post' ) && Settings::get( 'post_toc' ) === '1' && ! post_password_required() ) : ?>
					<details class="lt-article-toc" hidden>
						<summary>文章目录 <small></small></summary>
						<nav aria-label="文章目录"><ol></ol></nav>
					</details>
				<?php endif; ?>
				<div class="entry-content<?php echo '1' === (string) Settings::get( 'show_indent', '0' ) ? ' text-indent' : ''; ?>">
					<?php the_content(); ?>
				</div>
				<?php
				litheme_pagination();
				get_template_part( 'templates/entry', 'footer' );
				?>
			</article>
			<?php
			get_template_part( 'templates/entry', 'related' );
			if ( $lt_discussion ) {
				comments_template();
			}
		endwhile;
		?>
	</div>
	<?php get_sidebar(); ?>
</div>
<?php
get_footer();
