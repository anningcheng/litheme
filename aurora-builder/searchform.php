<?php
/**
 * Search form, Module style (used by the header search reveal and the footer).
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;
?>
<form role="search" method="get" class="search-form" action="<?php echo esc_url( home_url( '/' ) ); ?>">
	<select name="lt_scope" class="lt-search-scope" aria-label="搜索范围"><?php echo \Litheme\Core\PostFilters::type_options( get_query_var( 'lt_scope', '' ) ); ?></select>
	<input type="search" class="keyword" name="s" maxlength="100" placeholder="搜索…" aria-label="搜索" value="<?php echo esc_attr( get_search_query( false ) ); ?>" required>
	<button type="submit" class="submit" aria-label="搜索">
		<?php echo \Litheme\Support\Icons::render('search'); ?>
	</button>
</form>
