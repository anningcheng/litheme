<?php
defined('ABSPATH') || exit;

spl_autoload_register(static function(string $class): void {
	if (!str_starts_with($class, 'Litheme\\')) return;
	$file = __DIR__.'/'.str_replace('\\','/',substr($class,8)).'.php';
	if (is_file($file)) require_once $file;
});
require_once __DIR__.'/Support/TemplateTags.php';
add_action('wp_footer', [\Litheme\Support\Icons::class,'sprite'], 100);
foreach (['Theme','SavedBlocks','MenuMeta','Assets','Preview','Rest','Admin','Installer','Updater'] as $service) {
	('Litheme\\Core\\'.$service)::boot();
}
