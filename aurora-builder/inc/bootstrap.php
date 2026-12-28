<?php
defined('ABSPATH') || exit;

spl_autoload_register(static function(string $class): void {
	if (!str_starts_with($class, 'Litheme\\')) return;
	$file = __DIR__.'/'.str_replace('\\','/',substr($class,8)).'.php';
	if (is_file($file)) require_once $file;
});

\Litheme\Core\Provider::boot();
\Litheme\Commerce\Provider::boot();
\Litheme\Saas\Provider::boot();
