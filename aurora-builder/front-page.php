<?php
use Litheme\Core\{Preview,Renderer};

defined('ABSPATH') || exit;
$id = get_queried_object_id();
if (is_page() && get_page_template_slug($id) === 'page-builder.php') {
	get_header();
	Renderer::render_page($id,Preview::is_active());
	get_footer();
} else {
	get_template_part(is_page() ? 'page' : 'index');
}
