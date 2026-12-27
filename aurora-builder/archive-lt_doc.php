<?php
use Litheme\Core\{Docs,Settings};
use Litheme\Support\Icons;

defined( 'ABSPATH' ) || exit;

global $wp_query;
$lt_keyword = get_search_query( false );
$lt_showcase = Settings::get( 'visual_style' ) === 'showcase';
$lt_search_banner = $lt_showcase && litheme_banner_title();
$lt_chapters = [];
if ( $lt_showcase && $lt_keyword === '' && ! is_paged() ) {
	foreach ( Docs::children() as $lt_root ) {
		if ( Docs::children( $lt_root->ID ) ) $lt_chapters[] = $lt_root;
		if ( count( $lt_chapters ) === 4 ) break;
	}
}
get_header();
if ( $lt_showcase ) litheme_banner();
?>
<div class="container breadcrumb-wrap"><?php litheme_breadcrumb(); ?></div>
<div class="container wrap lt-docs">
	<?php get_template_part( 'templates/doc-sidebar', null, [ 'search_in_banner' => $lt_search_banner ] ); ?>
	<main class="lt-doc-main">
		<?php if ( ! $lt_search_banner ) : ?><h1 class="entry-title">文档中心</h1><?php endif; ?>
		<?php if ( $lt_chapters ) : ?>
			<nav class="lt-doc-chapters" aria-label="按章节浏览">
				<?php foreach ( $lt_chapters as $lt_chapter ) : ?>
					<?php $lt_sections = Docs::children( $lt_chapter->ID ); ?>
					<section>
						<h2><a href="<?php echo esc_url( get_permalink( $lt_chapter ) ); ?>">
							<?php echo Icons::render( 'book-open' ); ?>
							<?php echo esc_html( get_the_title( $lt_chapter ) ?: '无标题文档' ); ?>
						</a></h2>
						<?php foreach ( array_slice( $lt_sections, 0, 3 ) as $lt_section ) : ?>
							<a href="<?php echo esc_url( get_permalink( $lt_section ) ); ?>"><?php echo esc_html( get_the_title( $lt_section ) ?: '无标题文档' ); ?></a>
						<?php endforeach; ?>
						<?php if ( count( $lt_sections ) > 3 ) : ?>
							<a class="lt-doc-more" href="<?php echo esc_url( get_permalink( $lt_chapter ) . '#lt-doc-children' ); ?>">查看全部 <?php echo count( $lt_sections ); ?> 节 <?php echo Icons::render( 'arrow-right' ); ?></a>
						<?php endif; ?>
					</section>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>
		<div class="lt-doc-overview">
			<?php if ( $lt_keyword !== '' ) : ?>
				<span>“<?php echo esc_html( $lt_keyword ); ?>”的搜索结果，共 <?php echo (int) $wp_query->found_posts; ?> 篇</span>
				<a href="<?php echo esc_url( get_post_type_archive_link( Docs::TYPE ) ); ?>">清除搜索</a>
			<?php else : ?>
				<span><?php if ( $lt_showcase ) echo Icons::render( 'clock' ); ?>最近更新</span><span>共 <?php echo (int) $wp_query->found_posts; ?> 篇</span>
			<?php endif; ?>
		</div>
		<?php if ( have_posts() ) : ?>
			<ul class="lt-doc-list">
				<?php while ( have_posts() ) : the_post(); ?>
					<li>
						<a href="<?php the_permalink(); ?>">
							<?php echo Icons::render( 'file-text' ); ?>
							<h2><?php echo esc_html( get_the_title() ?: '无标题文档' ); ?></h2>
							<time datetime="<?php echo esc_attr( get_the_modified_date( 'c' ) ); ?>"><?php echo esc_html( get_the_modified_date( 'Y-m-d' ) ); ?></time>
							<?php $lt_excerpt = wp_trim_words( wp_strip_all_tags( get_the_excerpt() ), 90 ); ?>
							<?php if ( $lt_excerpt !== '' ) : ?><p><?php echo esc_html( $lt_excerpt ); ?></p><?php endif; ?>
						</a>
					</li>
				<?php endwhile; ?>
			</ul>
			<?php litheme_pagination(); ?>
		<?php else : ?>
			<div class="lt-doc-empty">
				<?php echo Icons::render( 'book-open' ); ?>
				<?php if ( $lt_keyword !== '' ) : ?>
					<p>没有找到匹配的文档。请试试其他关键词，或<a href="<?php echo esc_url( get_post_type_archive_link( Docs::TYPE ) ); ?>">查看全部文档</a>。</p>
				<?php else : ?>
					<p>暂时没有公开文档。<a href="<?php echo esc_url( home_url( '/' ) ); ?>">返回首页</a></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</main>
</div>
<?php get_footer(); ?>
