<?php
/**
 * Independent full-screen white-label SaaS Workspace shell (`/app`).
 * Zero wp-admin chrome, zero theme header/footer leakage.
 *
 * Expected locals from Litheme\Saas\Router:
 *  - $lt_saas_entry  (string) Vite ES module entry URL
 *  - $lt_saas_styles (array<string>) Stylesheet URLs
 *  - $lt_saas_config (array) Runtime config injected into window.LithemeStudio
 *
 * @package Litheme\Saas
 */

defined( 'ABSPATH' ) || exit;
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex,nofollow">
	<link rel="icon" href="<?php echo esc_url( get_site_icon_url( 64 ) ) ?: 'data:,'; ?>">
	<title><?php echo esc_html( ( $lt_saas_config['themeName'] ?? 'Litheme Studio' ) . ' · 落地页工作台' ); ?></title>
	<?php foreach ( $lt_saas_styles as $lt_css_url ) : ?>
		<link rel="stylesheet" href="<?php echo esc_url( $lt_css_url ); ?>?ver=<?php echo esc_attr( LITHEME_VERSION ); ?>">
	<?php endforeach; ?>
	<style>
		html, body { margin: 0; padding: 0; height: 100%; background: #f8fafc; color: #0f172a; font-family: "PingFang SC", "Hiragino Sans GB", "Microsoft YaHei", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; -webkit-font-smoothing: antialiased; }
		#lt-admin-app { min-height: 100%; }
	</style>
</head>
<body class="lt-saas-shell">
	<div id="lt-admin-app" data-screen="saas"></div>
	<script>
		window.LithemeStudio = <?php echo wp_json_encode( $lt_saas_config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?>;
	</script>
	<script type="module" src="<?php echo esc_url( $lt_saas_entry ); ?>?ver=<?php echo esc_attr( LITHEME_VERSION ); ?>"></script>
</body>
</html>
