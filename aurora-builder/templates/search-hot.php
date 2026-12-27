<?php
use Litheme\Core\Settings;

defined( 'ABSPATH' ) || exit;

$lt_hot = array_slice( array_filter( array_map( 'trim', preg_split( '/[,，\n]+/u', Settings::get( 'search_hot' ) ) ), 'strlen' ), 0, 12 );
if ( $lt_hot ) : ?>
	<p class="lt-search__hot">热门搜索
		<?php foreach ( $lt_hot as $lt_word ) : ?>
			<a href="<?php echo esc_url( get_search_link( $lt_word ) ); ?>"><?php echo esc_html( $lt_word ); ?></a>
		<?php endforeach; ?>
	</p>
<?php endif; ?>
