<?php
/**
 * Document head; the visible header lives in templates/site-header.php so the
 * page builder can re-render it on its own.
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;
use Litheme\Core\Settings;
$lt_mode = Settings::get( 'color_mode' );
$lt_storage = Settings::get( 'color_switch' ) === '1' ? 'litheme:mode:' . get_current_blog_id() : '';
?>
<!doctype html>
<html <?php language_attributes(); ?> data-lt-default="<?php echo esc_attr( $lt_mode ); ?>" data-lt-storage="<?php echo esc_attr( $lt_storage ); ?>" data-lt-theme="<?php echo $lt_mode === 'dark' ? 'dark' : 'light'; ?>">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<?php // Resolve the saved preference before loading CSS, including on cached pages. ?>
	<script>
	(() => {
		const data = document.documentElement.dataset
		let choice
		try { if (data.ltStorage) choice = localStorage.getItem(data.ltStorage) } catch {}
		data.ltMode = ['auto', 'dark', 'light'].includes(choice) ? choice : data.ltDefault
		data.ltTheme = data.ltMode === 'auto' ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') : data.ltMode
	})()
	</script>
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
