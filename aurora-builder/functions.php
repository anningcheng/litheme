<?php
/**
 * Litheme theme bootstrap.
 *
 * Single-theme architecture: engine classes, modules, admin apps and front-end
 * templates all live inside this theme. No companion plugin is required.
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

define( 'LITHEME_VERSION', '3.3.0' );
// Bump when module fields, generated node styles or the cache format change.
define( 'LITHEME_CACHE_VERSION', '3.3.0-1' );
define( 'LITHEME_DIR', get_template_directory() );
define( 'LITHEME_URI', get_template_directory_uri() . '/' );

require_once LITHEME_DIR . '/inc/bootstrap.php';
