<?php
/**
 * Empty archive / search state (Module style).
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;
?>
<li class="post-loop-empty">
	<img src="<?php echo esc_url( LITHEME_URI . 'assets/images/empty.svg' ); ?>" alt="暂无内容" decoding="async" loading="lazy">
	<?php if ( is_search() ) : ?>
		<?php $lt_kw = trim( get_search_query( false ) ); ?>
		<?php if ( '' !== $lt_kw ) : ?>
			<p>没有找到与“<?php echo esc_html( $lt_kw ); ?>”相关的内容，请更换关键词重试。</p>
		<?php else : ?>
			<p>请输入关键词进行搜索。</p>
		<?php endif; ?>
		<?php get_template_part( 'templates/search-hot' ); ?>
	<?php elseif ( get_search_query( false ) !== '' ) : ?>
		<p>当前列表中没有匹配的文章，请更换关键词或清除筛选。</p>
	<?php else : ?>
		<p>暂时还没有相关内容。</p>
	<?php endif; ?>
</li>
