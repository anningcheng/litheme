<?php
use Litheme\Core\{Docs,Settings};
use Litheme\Support\Icons;

defined( 'ABSPATH' ) || exit;

$lt_showcase = Settings::get( 'visual_style' ) === 'showcase';
get_header();
?>
<div class="container breadcrumb-wrap"><?php litheme_breadcrumb(); ?></div>
<div class="container wrap lt-docs">
	<?php get_template_part( 'templates/doc-sidebar' ); ?>
	<main class="lt-doc-main">
		<?php while ( have_posts() ) : the_post(); ?>
			<article <?php post_class( 'entry' ); ?>>
				<h1 class="entry-title"><?php echo esc_html( get_the_title() ?: '无标题文档' ); ?></h1>
				<div class="entry-meta">
					<time datetime="<?php echo esc_attr( get_the_modified_date( 'c' ) ); ?>"><?php if ( $lt_showcase ) echo Icons::render( 'clock' ) . ' '; ?>更新于 <?php echo esc_html( get_the_modified_date() ); ?></time>
				</div>
				<?php if ( Settings::get( 'post_toc' ) === '1' && ! post_password_required() ) : ?>
					<details class="lt-article-toc" hidden>
						<summary>本页目录 <small></small></summary>
						<nav aria-label="本页目录"><ol></ol></nav>
					</details>
				<?php endif; ?>
				<div class="entry-content"><?php the_content(); ?></div>
				<?php litheme_pagination(); ?>
				<?php $lt_children = $lt_showcase && ! post_password_required() ? Docs::children( get_the_ID() ) : []; ?>
				<?php if ( $lt_children ) : ?>
					<nav class="lt-doc-children" id="lt-doc-children" aria-label="本章内容">
						<h2>本章内容</h2>
						<?php foreach ( $lt_children as $lt_child ) : ?>
							<a href="<?php echo esc_url( get_permalink( $lt_child ) ); ?>">
								<?php echo Icons::render( 'file-text' ) . esc_html( get_the_title( $lt_child ) ?: '无标题文档' ) . Icons::render( 'chevron-right' ); ?>
							</a>
						<?php endforeach; ?>
					</nav>
				<?php endif; ?>
			</article>
			<?php $lt_adjacent = Docs::adjacent( get_the_ID() ); ?>
			<?php if ( $lt_adjacent ) : ?>
				<nav class="entry-page" aria-label="相邻文档">
					<?php foreach ( $lt_adjacent as $lt_rel => $lt_doc ) : ?>
						<a rel="<?php echo esc_attr( $lt_rel ); ?>" href="<?php echo esc_url( get_permalink( $lt_doc ) ); ?>">
							<small><?php echo $lt_rel === 'prev' ? Icons::render( 'arrow-left' ) . ' 上一篇' : '下一篇 ' . Icons::render( 'arrow-right' ); ?></small>
							<span><?php echo esc_html( get_the_title( $lt_doc ) ?: '无标题文档' ); ?></span>
						</a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>
		<?php endwhile; ?>
	</main>
</div>
<?php get_footer(); ?>
