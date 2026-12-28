<?php
/**
 * 单篇文章的相关文章区块。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Core\Settings;

if ( '1' !== (string) Settings::get( 'related_posts', '1' ) ) {
	return;
}

$lt_num = (int) Settings::get( 'related_num', 6 );
if ( $lt_num > 0 ) {
	litheme_related_posts(get_the_ID(),$lt_num);
}
