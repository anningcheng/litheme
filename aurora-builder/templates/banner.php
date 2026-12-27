<?php
/**
 * Inner-page top banner (Module style).
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Core\{Docs,Settings};

$lt_style = (string) Settings::get( 'banner_style', '1' );
$lt_color = '1' === (string) Settings::get( 'banner_color', '0' ) ? ' banner-black' : '';
$lt_id    = isset( $args['id'] ) && $args['id'] ? $args['id'] : get_queried_object_id();
$lt_showcase = Settings::get( 'visual_style' ) === 'showcase';
$lt_img   = \Litheme\Support\Media::url(Settings::get('banner_image')) ?: LITHEME_URI.'assets/images/'.($lt_showcase ? 'blue-hour.webp' : 'banner.jpg');

$lt_title = '';
$lt_desc  = '';

if ( '0' !== $lt_style ) {
	if ( is_singular() ) {
		$lt_title = get_the_title();
		if ( is_singular( 'post' ) ) {
			ob_start();
			get_template_part( 'templates/entry', 'meta' );
			$lt_desc = (string) ob_get_clean();
		}
	} elseif ( is_search() ) {
		$lt_title = '搜索结果';
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$lt_title = (string) single_term_title( '', false );
		$lt_desc  = (string) term_description();
	} elseif ( is_post_type_archive( Docs::TYPE ) ) {
		$lt_title = '文档中心';
		$lt_desc = Docs::search_form( get_search_query( false ) );
	} elseif ( is_post_type_archive() ) {
		$lt_title = is_post_type_archive( 'lt_product' ) ? '产品中心' : (string) post_type_archive_title( '', false );
	} elseif ( is_author() ) {
		$lt_title = (string) get_the_author();
	} elseif ( is_archive() ) {
		$lt_title = wp_strip_all_tags( (string) get_the_archive_title() );
	} elseif ( is_home() ) {
		$lt_title = '文章动态';
	} elseif ( is_404() ) {
		$lt_title = '404 页面不存在';
	}
}

if ( '' === $lt_title && '' === $lt_desc ) {
	$lt_style = 'none';
}
?>
<div class="banner banner-style-<?php echo esc_attr( $lt_style ); ?><?php echo esc_attr( $lt_color ); ?>">
	<?php if ( '' !== $lt_img ) : ?>
		<img class="banner-img" src="<?php echo esc_url( $lt_img ); ?>" alt="" decoding="async" fetchpriority="high">
	<?php endif; ?>
	<?php if ( '0' !== $lt_style && 'none' !== $lt_style ) : ?>
		<div class="banner-content">
			<div class="container">
				<?php if ( '' !== $lt_title ) : ?>
					<h1 class="banner-title"><?php echo esc_html( $lt_title ); ?></h1>
				<?php endif; ?>
				<?php if ( '' !== $lt_desc ) : ?>
					<div class="banner-desc"><?php echo $lt_desc; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered from core/template parts. ?></div>
				<?php endif; ?>
			</div>
		</div>
	<?php endif; ?>
</div>
