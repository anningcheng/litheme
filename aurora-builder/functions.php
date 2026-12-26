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

define( 'LITHEME_VERSION', '3.0.2' );
// Bump when module fields, module CSS or the compiled cache format change.
define( 'LITHEME_CACHE_VERSION', '3.0.0-2' );
define( 'LITHEME_DIR', get_template_directory() );
define( 'LITHEME_URI', get_template_directory_uri() . '/' );

require_once LITHEME_DIR . '/inc/bootstrap.php';
