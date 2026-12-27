<?php
use Litheme\Core\{PostFilters,Settings};
use Litheme\Support\Icons;

defined( 'ABSPATH' ) || exit;

global $wp_query;
$lt_search = is_search();
$lt_keyword = trim( get_search_query( false ) );
$lt_scope = get_query_var( 'lt_scope', '' );
$lt_sort = get_query_var( 'lt_sort', '' );
$lt_category = ! $lt_search && is_category();
$lt_base = match ( true ) {
	$lt_search, $lt_category => home_url( '/' ),
	is_tag() => get_tag_link( get_queried_object_id() ),
	default => get_post_type_archive_link( 'post' ),
};
// GET forms replace the action's query string. Keep the tag or posts page on plain permalinks.
wp_parse_str( (string) wp_parse_url( $lt_base, PHP_URL_QUERY ), $lt_args );
$lt_reset = match ( true ) {
	$lt_search => get_search_link(),
	$lt_category => get_category_link( get_queried_object_id() ),
	default => $lt_base,
};
$lt_categories = get_categories( [ 'hide_empty' => ! $lt_category ] );
$lt_showcase = Settings::get( 'visual_style' ) === 'showcase';
$lt_view = $lt_showcase ? litheme_current_view() : '';
if ( $lt_view !== '' ) {
	$lt_args['lt_view'] = $lt_view;
	$lt_reset = add_query_arg( 'lt_view', $lt_view, $lt_reset );
}
?>
<?php if ( $lt_showcase ) : ?><div class="lt-reading-filters"><?php endif; ?>
<form class="lt-filters" role="search" aria-label="<?php echo $lt_search ? '筛选搜索结果' : '筛选文章'; ?>" action="<?php echo esc_url( $lt_base ); ?>" method="get">
	<?php foreach ( $lt_args as $lt_key => $lt_value ) : ?>
		<?php if ( is_string( $lt_value ) ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $lt_key ); ?>" value="<?php echo esc_attr( $lt_value ); ?>">
		<?php endif; ?>
	<?php endforeach; ?>
	<div class="lt-filters-query">
		<select name="<?php echo $lt_category ? 'cat' : 'lt_scope'; ?>" aria-label="<?php echo $lt_search ? '搜索范围' : '文章分类'; ?>">
			<?php if ( $lt_search ) : ?>
				<?php echo PostFilters::type_options( $lt_scope ); ?>
			<?php elseif ( ! $lt_category ) : ?>
				<option value="">全部分类</option>
			<?php endif; ?>
			<?php if ( $lt_search && $lt_categories ) : ?><optgroup label="文章分类"><?php endif; ?>
			<?php foreach ( $lt_categories as $lt_term ) : ?>
				<?php $lt_value = $lt_category ? $lt_term->term_id : 'category:' . $lt_term->term_id; ?>
				<option value="<?php echo esc_attr( $lt_value ); ?>" <?php selected( $lt_category ? get_queried_object_id() : $lt_scope, $lt_value ); ?>><?php echo esc_html( $lt_term->name ); ?></option>
			<?php endforeach; ?>
			<?php if ( $lt_search && $lt_categories ) : ?></optgroup><?php endif; ?>
		</select>
		<input type="search" name="<?php echo $lt_search ? 's' : 'lt_keyword'; ?>" maxlength="100" aria-label="关键词" placeholder="<?php echo $lt_search ? '输入搜索关键词' : '在列表中搜索'; ?>" value="<?php echo esc_attr( $lt_keyword ); ?>" <?php if ( $lt_search ) echo 'required'; ?>>
	</div>
	<select name="lt_sort" aria-label="排序方式">
		<option value=""><?php echo $lt_search ? '相关度' : '默认排序'; ?></option>
		<?php foreach ( PostFilters::SORTS as $lt_key => [ $lt_label ] ) : ?>
			<option value="<?php echo esc_attr( $lt_key ); ?>" <?php selected( $lt_sort, $lt_key ); ?>><?php echo esc_html( $lt_label ); ?></option>
		<?php endforeach; ?>
	</select>
	<button class="lt-btn" type="submit"><?php echo Icons::render( 'search' ); ?><?php echo $lt_search ? '搜索' : '筛选'; ?></button>
</form>
<?php if ( $lt_showcase ) : ?><div class="lt-reading-bar"><?php endif; ?>
<div class="lt-results-meta">
	<?php if ( ! $lt_search || $lt_keyword !== '' ) : ?>
		<span>共 <strong><?php echo (int) $wp_query->found_posts; ?></strong> 条结果</span>
	<?php endif; ?>
	<?php if ( $lt_scope || $lt_sort || ( ! $lt_search && $lt_keyword !== '' ) ) : ?>
		<a href="<?php echo esc_url( $lt_reset ); ?>">清除筛选</a>
	<?php endif; ?>
</div>
<?php if ( $lt_showcase ) : ?>
		<?php litheme_view_switch( [
			'' => [ 'list', '图文列表' ],
			'grid' => [ 'layout-grid', '卡片网格' ],
			'list' => [ 'rows-3', '紧凑列表' ],
		], $lt_view ); ?>
	</div>
</div>
<?php endif; ?>
