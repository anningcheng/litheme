<?php
use Litheme\Core\{PostFilters,Products,Settings};
use Litheme\Support\Icons;

defined( 'ABSPATH' ) || exit;

global $wp_query;
$lt_archive = get_post_type_archive_link( Products::TYPE );
$lt_category = is_tax( Products::TAXONOMY ) ? get_queried_object() : null;
$lt_base = $lt_category ? get_term_link( $lt_category ) : $lt_archive;
$lt_keyword = get_search_query( false );
$lt_sort = get_query_var( 'lt_sort', '' );
$lt_showcase = Settings::get( 'visual_style' ) === 'showcase';
$lt_list = $lt_showcase && litheme_current_view() === 'list';
$lt_filters = $lt_list ? [ 'lt_view' => 'list' ] : [];
$lt_sorts = [ '' => '默认排序' ];
foreach ( [ 'latest', 'oldest', 'updated' ] as $lt_key ) $lt_sorts[ $lt_key ] = PostFilters::SORTS[ $lt_key ][0];
if ( $lt_keyword !== '' ) $lt_filters['lt_keyword'] = rawurlencode( $lt_keyword );
if ( $lt_sort !== '' ) $lt_filters['lt_sort'] = $lt_sort;
// GET submissions replace the query string, including the product archive or taxonomy key.
wp_parse_str( (string) wp_parse_url( $lt_base, PHP_URL_QUERY ), $lt_args );
if ( $lt_list ) $lt_args['lt_view'] = 'list';
if ( $lt_showcase && $lt_sort !== '' ) $lt_args['lt_sort'] = $lt_sort;
$lt_categories = get_categories( [ 'taxonomy' => Products::TAXONOMY ] );
if ( $lt_category && ! in_array( $lt_category->term_id, array_column( $lt_categories, 'term_id' ), true ) ) {
	$lt_categories[] = $lt_category;
}

get_header();
litheme_banner();
?>
<div class="container breadcrumb-wrap"><?php litheme_breadcrumb(); ?></div>
<main class="container wrap lt-catalog" id="lt-catalog">
	<?php if ( ! litheme_banner_title() ) : ?>
		<h1 class="entry-title"><?php echo esc_html( $lt_category ? $lt_category->name : '产品中心' ); ?></h1>
	<?php endif; ?>
	<?php if ( $lt_showcase ) : ?><div class="lt-catalog-tools"><?php endif; ?>
	<?php if ( $lt_categories ) : ?>
		<nav class="lt-product-categories" aria-label="产品分类">
			<?php if ( $lt_showcase ) : ?><strong>分类</strong><?php endif; ?>
			<a href="<?php echo esc_url( add_query_arg( $lt_filters, $lt_archive ) ); ?>" <?php if ( ! $lt_category ) echo 'aria-current="page"'; ?>>全部产品</a>
			<?php foreach ( $lt_categories as $lt_term ) : ?>
				<?php $lt_link = get_term_link( $lt_term ); if ( is_wp_error( $lt_link ) ) continue; ?>
				<a href="<?php echo esc_url( add_query_arg( $lt_filters, $lt_link ) ); ?>" <?php if ( $lt_category && $lt_category->term_id === $lt_term->term_id ) echo 'aria-current="page"'; ?>><?php echo esc_html( $lt_term->name ); ?></a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>
	<?php if ( $lt_showcase ) : ?>
		<nav class="lt-catalog-sort" aria-label="产品排序">
			<strong>排序</strong>
			<?php foreach ( $lt_sorts as $lt_key => $lt_label ) : ?>
				<?php $lt_link = add_query_arg( [ 'lt_sort' => $lt_key ?: false ] + $lt_filters, $lt_base ); ?>
				<a href="<?php echo esc_url( $lt_link . '#lt-catalog' ); ?>" <?php if ( $lt_sort === $lt_key ) echo 'aria-current="true"'; ?>><?php echo esc_html( $lt_label ); ?></a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>
	<form class="lt-filters" role="search" aria-label="筛选产品" method="get" action="<?php echo esc_url( $lt_base ); ?>">
		<?php foreach ( $lt_args as $lt_key => $lt_value ) : ?>
			<?php if ( is_string( $lt_value ) ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $lt_key ); ?>" value="<?php echo esc_attr( $lt_value ); ?>">
			<?php endif; ?>
		<?php endforeach; ?>
		<div class="lt-filters-query">
			<input type="search" name="lt_keyword" maxlength="100" aria-label="产品关键词" placeholder="搜索产品" value="<?php echo esc_attr( $lt_keyword ); ?>">
		</div>
		<?php if ( ! $lt_showcase ) : ?>
			<select name="lt_sort" aria-label="排序方式">
				<?php foreach ( $lt_sorts as $lt_key => $lt_label ) : ?>
					<option value="<?php echo esc_attr( $lt_key ); ?>" <?php selected( $lt_sort, $lt_key ); ?>><?php echo esc_html( $lt_label ); ?></option>
				<?php endforeach; ?>
			</select>
		<?php endif; ?>
		<button class="lt-btn" type="submit"><?php echo Icons::render( 'search' ); ?>筛选</button>
	</form>
	<div class="lt-results-meta">
		<span>共 <strong><?php echo (int) $wp_query->found_posts; ?></strong> 款产品</span>
		<?php if ( $lt_sort !== '' || $lt_keyword !== '' ) : ?>
			<a href="<?php echo esc_url( $lt_list ? add_query_arg( 'lt_view', 'list', $lt_base ) : $lt_base ); ?>">清除筛选</a>
		<?php endif; ?>
	</div>
	<?php if ( $lt_showcase ) : ?>
		<?php litheme_view_switch( [ '' => [ 'layout-grid', '卡片网格' ], 'list' => [ 'rows-3', '紧凑列表' ] ], $lt_list ? 'list' : '' ); ?>
		</div>
	<?php endif; ?>
	<?php if ( have_posts() ) : ?>
		<div class="lt-catalog-grid lt-grid<?php if ( $lt_list ) echo ' lt-catalog-list'; ?>">
			<?php while ( have_posts() ) : the_post(); ?>
				<?php
				$lt_product = post_password_required() ? null : Products::data( get_the_ID() );
				$lt_terms = $lt_product && $lt_showcase ? get_the_terms( get_the_ID(), Products::TAXONOMY ) : false;
				$lt_excerpt = $lt_product && $lt_list ? wp_trim_words( wp_strip_all_tags( get_the_excerpt() ), 88 ) : '';
				?>
				<article>
					<a href="<?php the_permalink(); ?>"<?php echo litheme_link_target(); ?>>
						<figure>
							<?php echo $lt_product ? ( litheme_image( Products::thumbnail_id( get_the_ID() ), '', [ 'size' => 'large' ] ) ?: Icons::render( 'package' ) ) : Icons::render( 'lock' ); ?>
						</figure>
						<div class="lt-catalog-info">
							<?php if ( is_array( $lt_terms ) && $lt_terms ) : ?>
								<span class="lt-catalog-category"><?php echo esc_html( implode( '、', wp_list_pluck( $lt_terms, 'name' ) ) ); ?></span>
							<?php endif; ?>
							<h2><?php the_title(); ?></h2>
							<?php if ( $lt_excerpt !== '' ) : ?><p><?php echo esc_html( $lt_excerpt ); ?></p><?php endif; ?>
						</div>
						<?php if ( $lt_product ) : ?>
							<div class="lt-catalog-meta">
								<b><?php echo esc_html( $lt_product['price'] !== '' ? '¥' . $lt_product['price'] : '咨询价格' ); ?></b>
								<?php if ( $lt_product['sku'] !== '' ) : ?><span><?php echo esc_html( $lt_product['sku'] ); ?></span><?php endif; ?>
							</div>
						<?php endif; ?>
					</a>
				</article>
			<?php endwhile; ?>
		</div>
		<?php litheme_pagination(); ?>
	<?php else : ?>
		<div class="lt-catalog-empty">
			<?php echo Icons::render( 'package-search' ); ?>
			<p><?php echo $lt_keyword !== '' ? '没有匹配的产品，请更换关键词或清除筛选。' : '暂无产品。'; ?></p>
			<?php if ( $lt_category ) : ?><a href="<?php echo esc_url( $lt_archive ); ?>">浏览全部产品</a><?php endif; ?>
		</div>
	<?php endif; ?>
</main>
<?php get_footer(); ?>
