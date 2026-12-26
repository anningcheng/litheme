<?php
/**
 * Document head; the visible header lives in templates/site-header.php so the
 * page builder can re-render it on its own.
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="renderer" content="webkit">
	<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=5">
	<meta name="format-detection" content="telephone=no">
	<meta name="theme-color" content="<?php echo esc_attr( \Litheme\Core\Settings::get( 'primary_color' ) ); ?>">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="lt-skip-link" href="#wrap">跳到主要内容</a>
<?php litheme_chrome( 'header' ); ?>
<div id="wrap" class="site-main" role="main">
