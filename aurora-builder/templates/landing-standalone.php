<?php
/**
 * Standalone Landing Page HTML skeleton (used both for sandboxed editor
 * preview iframe and public `/p/{slug}` rendering).
 *
 * Completely decoupled from host WordPress header/footer/Settings.
 *
 * Expected locals from Litheme\Saas\Router:
 *  - $lt_landing    (array) Landing DTO (seo, tokens, chrome, slug, name)
 *  - $lt_post_id    (int)   Backing lt_landing post ID
 *  - $lt_is_preview (bool)  Whether rendered inside aurora-studio iframe
 *
 * @package Litheme\Saas
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Core\Renderer;
use Litheme\Core\Rest as CoreRest;
use Litheme\Core\Tree;
use Litheme\Saas\Landings;
use Litheme\Saas\StaticCompiler;
use Litheme\Support\Icons;

$lt_tokens     = isset( $lt_landing['tokens'] ) && is_array( $lt_landing['tokens'] ) ? $lt_landing['tokens'] : Landings::default_tokens();
$lt_chrome     = StaticCompiler::effective_chrome( $lt_landing );
$lt_seo        = isset( $lt_landing['seo'] ) && is_array( $lt_landing['seo'] ) ? $lt_landing['seo'] : array();
$lt_pixels     = isset( $lt_landing['pixels'] ) && is_array( $lt_landing['pixels'] ) ? $lt_landing['pixels'] : array();
$lt_mode       = in_array( $lt_tokens['colorMode'] ?? 'light', array( 'auto', 'light', 'dark' ), true ) ? (string) $lt_tokens['colorMode'] : 'light';
$lt_page_title = ! empty( $lt_seo['title'] ) ? (string) $lt_seo['title'] : (string) ( $lt_landing['name'] ?? 'Landing Page' );
$lt_page_desc  = (string) ( $lt_seo['description'] ?? '' );
$lt_og_image   = (string) ( $lt_seo['ogImage'] ?? '' );
$lt_draft      = 'published' !== $lt_landing['status'];
$lt_noindex    = ! empty( $lt_seo['noindex'] ) || $lt_is_preview || $lt_draft;

$lt_resolved_locale  = isset( $lt_locale ) && is_string( $lt_locale ) && '' !== $lt_locale
	? $lt_locale
	: (string) ( $lt_landing['currentVariant']['locale'] ?? $lt_landing['defaultLocale'] ?? 'zh-CN' );
$lt_resolved_variant = isset( $lt_variant_key ) && is_string( $lt_variant_key ) && '' !== $lt_variant_key
	? $lt_variant_key
	: (string) ( $lt_landing['currentVariant']['variantKey'] ?? '' );
if ( '' === $lt_resolved_variant && ! empty( $lt_landing['variants'] ) ) {
	foreach ( $lt_landing['variants'] as $lt_v ) {
		if ( (int) $lt_v['wpPostId'] === (int) $lt_post_id ) {
			$lt_resolved_variant = (string) $lt_v['variantKey'];
			if ( ! isset( $lt_locale ) || '' === $lt_locale ) {
				$lt_resolved_locale = (string) $lt_v['locale'];
			}
			break;
		}
	}
}
if ( '' === $lt_resolved_variant ) {
	$lt_resolved_variant = 'A';
}

$lt_tree            = Tree::load( $lt_post_id );
$lt_compiled        = Renderer::compile( $lt_tree );
$lt_tokens_css      = Landings::compile_tokens_css( $lt_tokens );
$lt_use_lean        = ! $lt_is_preview && is_file( LITHEME_DIR . '/assets/css/landing-runtime.css' ) && is_file( LITHEME_DIR . '/assets/js/landing-runtime.js' );
$lt_css_rel         = $lt_use_lean ? 'assets/css/landing-runtime.css' : 'assets/css/main.css';
$lt_js_rel          = $lt_use_lean ? 'assets/js/landing-runtime.js' : 'assets/js/main.js';
$lt_main_css_ver    = (string) @filemtime( LITHEME_DIR . '/' . $lt_css_rel );
$lt_main_js_ver     = (string) @filemtime( LITHEME_DIR . '/' . $lt_js_rel );
$lt_prev_css_ver    = (string) @filemtime( LITHEME_DIR . '/assets/css/preview.css' );
$lt_prev_js_ver     = (string) @filemtime( LITHEME_DIR . '/assets/js/preview.js' );

$lt_body_classes = array( 'lt-landing-page', 'lt-style-showcase' );
if ( $lt_is_preview ) {
	$lt_body_classes[] = 'lt-preview-mode';
} elseif ( $lt_draft ) {
	$lt_body_classes[] = 'lt-draft-preview';
}
if ( ! empty( $lt_chrome['stickyCtaEnabled'] ) ) {
	$lt_body_classes[] = 'has-sticky-cta';
}
foreach ( \Litheme\Core\Theme::first_module_body_classes( $lt_tree ) as $cls ) {
	$lt_body_classes[] = $cls;
}

Icons::reset();
?>
<!doctype html>
<html lang="<?php echo esc_attr( str_replace( '_', '-', $lt_resolved_locale ) ); ?>" data-lt-default="<?php echo esc_attr( $lt_mode ); ?>" data-lt-theme="<?php echo 'dark' === $lt_mode ? 'dark' : 'light'; ?>" data-lt-landing-id="<?php echo (int) ( $lt_landing['id'] ?? 0 ); ?>" data-lt-variant="<?php echo esc_attr( $lt_resolved_variant ); ?>" data-lt-locale="<?php echo esc_attr( $lt_resolved_locale ); ?>" data-lt-leads-api="<?php echo esc_url( rest_url( CoreRest::NS . '/public/leads' ) ); ?>" data-lt-checkout-api="<?php echo esc_url( rest_url( CoreRest::NS . '/public/landing-orders' ) ); ?>" data-lt-session-api="<?php echo esc_url( add_query_arg( 'lt_lp_session', '1', home_url( '/' ) ) ); ?>" data-lt-beacon="<?php echo esc_url( rest_url( CoreRest::NS . '/public/beacon' ) ); ?>">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=5">
	<link rel="icon" href="<?php echo esc_url( get_site_icon_url( 64 ) ) ?: 'data:,'; ?>">
	<title><?php echo esc_html( $lt_page_title ); ?></title>
	<?php if ( ! $lt_is_preview && ! $lt_draft ) : ?>
		<?php echo StaticCompiler::seo_links( StaticCompiler::landing_urls( $lt_landing ), $lt_resolved_locale ); ?>
	<?php endif; ?>
	<?php if ( '' !== $lt_page_desc ) : ?>
		<meta name="description" content="<?php echo esc_attr( $lt_page_desc ); ?>">
		<meta property="og:description" content="<?php echo esc_attr( $lt_page_desc ); ?>">
	<?php endif; ?>
	<meta property="og:title" content="<?php echo esc_attr( $lt_page_title ); ?>">
	<meta property="og:type" content="website">
	<?php if ( '' !== $lt_og_image ) : ?>
		<meta property="og:image" content="<?php echo esc_url( $lt_og_image ); ?>">
	<?php endif; ?>
	<?php if ( $lt_noindex ) : ?>
		<meta name="robots" content="noindex,nofollow">
	<?php endif; ?>
	<script>
	(() => {
		const d = document.documentElement.dataset;
		d.ltMode = d.ltDefault || 'light';
		d.ltTheme = d.ltMode === 'auto' ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') : d.ltMode;
	})();
	</script>
	<link rel="stylesheet" href="<?php echo esc_url( LITHEME_URI . $lt_css_rel . '?ver=' . $lt_main_css_ver ); ?>">
	<style id="lt-landing-tokens"><?php echo $lt_tokens_css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></style>
	<?php if ( $lt_is_preview ) : ?>
		<?php Renderer::print_preview_css( $lt_post_id ); ?>
	<?php else : ?>
		<style id="lt-page-css"><?php echo $lt_compiled['css']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></style>
	<?php endif; ?>
	<style>
		.lt-lp-header { position: sticky; top: 0; z-index: 40; backdrop-filter: blur(12px); background: rgba(255,255,255,.88); border-bottom: 1px solid rgba(15,23,42,.08); }
		body.lt-preview-mode .lt-lp-header { position: relative; z-index: 5; }
		body.lt-preview-mode .lt-lp-header + #wrap .lt-page { padding-top: 38px; }
		html[data-lt-theme="dark"] .lt-lp-header { background: rgba(15,23,42,.85); border-color: rgba(255,255,255,.08); }
		.lt-lp-header__inner { max-width: var(--lt-container, 1200px); margin: 0 auto; padding: 14px 20px; display: flex; align-items: center; justify-content: space-between; gap: 16px; }
		.lt-lp-header__brand { font-weight: 700; font-size: 17px; color: var(--lt-ink, #0f172a); text-decoration: none; }
		.lt-lp-footer { padding: 28px 20px; border-top: 1px solid rgba(15,23,42,.08); text-align: center; font-size: 13px; color: #64748b; }
		body.has-sticky-cta .lt-lp-footer { padding-bottom: 88px; }
		.lt-lp-footer__inner { max-width: var(--lt-container, 1200px); margin: 0 auto; display: flex; flex-wrap: wrap; justify-content: center; gap: 12px; align-items: center; }
		.lt-lp-badge { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; background: rgba(37,99,235,.08); color: #2563eb; font-size: 12px; font-weight: 500; text-decoration: none; }
	</style>
	<?php if ( $lt_is_preview ) : ?>
		<link rel="stylesheet" href="<?php echo esc_url( LITHEME_URI . 'assets/css/preview.css?ver=' . $lt_prev_css_ver ); ?>">
	<?php elseif ( ! $lt_draft ) : ?>
		<?php echo StaticCompiler::render_whitelisted_pixels( $lt_pixels ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<?php endif; ?>
</head>
<body class="<?php echo esc_attr( implode( ' ', $lt_body_classes ) ); ?>">
	<?php if ( 'minimal' === ( $lt_chrome['headerMode'] ?? 'none' ) ) : ?>
		<header class="lt-lp-header">
			<div class="lt-lp-header__inner">
				<span class="lt-lp-header__brand"><?php echo esc_html( (string) ( $lt_chrome['brandName'] ?: $lt_page_title ) ); ?></span>
				<?php if ( ! empty( $lt_chrome['ctaLabel'] ) ) : ?>
					<a class="lt-btn lt-btn--primary" href="<?php echo esc_url( (string) ( $lt_chrome['ctaUrl'] ?: '#' ) ); ?>"><?php echo esc_html( (string) $lt_chrome['ctaLabel'] ); ?></a>
				<?php endif; ?>
			</div>
		</header>
	<?php endif; ?>

	<main id="wrap" class="site-main" role="main">
		<?php
		// Preview CSS was already emitted in <head> above, so render_page prints .lt-page cleanly.
		Renderer::render_page( $lt_post_id, $lt_is_preview );
		?>
	</main>

	<?php if ( 'none' !== ( $lt_chrome['footerMode'] ?? 'minimal' ) && ( ! empty( $lt_chrome['footerText'] ) || ! empty( $lt_chrome['showBadge'] ) ) ) : ?>
		<footer id="lt-lp-footer" class="lt-lp-footer">
			<div class="lt-lp-footer__inner">
				<?php if ( ! empty( $lt_chrome['footerText'] ) ) : ?>
					<span><?php echo esc_html( (string) $lt_chrome['footerText'] ); ?></span>
				<?php endif; ?>
				<?php if ( ! empty( $lt_chrome['showBadge'] ) ) : ?>
					<a class="lt-lp-badge" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener">Powered by Litheme Studio</a>
				<?php endif; ?>
			</div>
		</footer>
	<?php endif; ?>

	<?php if ( ! empty( $lt_chrome['stickyCtaEnabled'] ) ) : ?>
		<div id="lt-lp-sticky" class="lt-sticky-cta" data-lt-sticky-cta>
			<div class="lt-sticky-cta__inner">
				<span class="lt-sticky-cta__text"><?php echo esc_html( (string) ( $lt_chrome['stickyCtaText'] ?: $lt_page_title ) ); ?></span>
				<a class="lt-btn lt-btn--primary lt-sticky-cta__btn" data-lt-track="sticky-cta" href="<?php echo esc_url( (string) ( $lt_chrome['stickyCtaUrl'] ?: '#contact' ) ); ?>">
					<?php echo esc_html( (string) ( $lt_chrome['stickyCtaLabel'] ?: '立即咨询' ) ); ?>
				</a>
			</div>
		</div>
	<?php endif; ?>

	<?php Icons::sprite(); ?>

	<script>
		window.LithemeFront = <?php echo wp_json_encode(
			array(
				'assets'       => LITHEME_URI . 'assets/',
				'postLightbox' => '0',
				'restUrl'      => esc_url_raw( rest_url( CoreRest::NS . '/' ) ),
				'restNonce'    => $lt_is_preview ? wp_create_nonce( 'wp_rest' ) : '',
				'homeUrl'      => esc_url_raw( home_url( '/' ) ),
			),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		); ?>;
	</script>
	<script type="module" src="<?php echo esc_url( LITHEME_URI . $lt_js_rel . '?ver=' . $lt_main_js_ver ); ?>"></script>
	<?php if ( $lt_is_preview ) : ?>
		<script type="module" src="<?php echo esc_url( LITHEME_URI . 'assets/js/preview.js?ver=' . $lt_prev_js_ver ); ?>"></script>
	<?php endif; ?>
</body>
</html>
