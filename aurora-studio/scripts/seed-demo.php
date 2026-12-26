<?php
/** Run through wp eval-file scripts/seed-demo.php <id> with Litheme active. */
use Litheme\Core\{DemoContent,Tree};
if (!defined('WP_CLI') || !WP_CLI) exit;
$id = absint($args[0] ?? 0);
if (!$id || get_post_type($id)!=='page' || get_page_template_slug($id)!=='page-builder.php') {
	WP_CLI::error('请选择使用可视化页面搭建模板的页面。');
}
foreach ([Tree::META_KEY,Tree::REVISION_KEY,Tree::SNAPSHOT_KEY,'_lt_compiled_css','_lt_used_assets'] as $key) {
	if (metadata_exists('post',$id,$key)) WP_CLI::error('页面已有搭建数据，已停止。');
}
$tree = Tree::validate(DemoContent::tree($id));
Tree::save($id,$tree);
update_post_meta($id,Tree::REVISION_KEY,1);
WP_CLI::success('已创建演示页面内容。');
