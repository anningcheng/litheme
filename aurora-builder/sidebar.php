<?php
/**
 * Sidebar template (Module style).
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

$lt_sidebar = is_active_sidebar('primary');
if ( $lt_sidebar ) :
	?>
	<aside class="<?php echo 'lt-sidebar'; ?>">
		<?php litheme_sidebar(); ?>
	</aside>
	<?php
endif;
