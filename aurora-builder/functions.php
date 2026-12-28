<?php
/**
 * Litheme 主题引导入口。
 *
 * 单主题架构：引擎类、模块、后台应用和前台模板
 * 全部位于本主题内，无需配套插件。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

define( 'LITHEME_VERSION', '3.3.0' );
// 当模块字段、生成的节点样式或缓存格式变更时，请递增此版本号。
define( 'LITHEME_CACHE_VERSION', '3.3.0-1' );
define( 'LITHEME_DIR', get_template_directory() );
define( 'LITHEME_URI', get_template_directory_uri() . '/' );

require_once LITHEME_DIR . '/inc/bootstrap.php';
