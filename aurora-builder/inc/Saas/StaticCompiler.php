<?php
/**
 * Immutable Static Site Compiler (SSG), Release Publisher & ZIP Exporter.
 *
 * Compiles every active locale/variant of a landing page into self-contained
 * static HTML + manifest.json, writes immutable release snapshots to local
 * storage (zero-dependency dev/self-hosted mode) and optionally syncs to
 * Cloudflare R2 + KV when credentials are configured.
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use Litheme\Core\Renderer;
use Litheme\Core\Rest as CoreRest;
use Litheme\Core\Tree;
use Litheme\Support\Icons;
use WP_Error;
use ZipArchive;

defined( 'ABSPATH' ) || exit;

final class StaticCompiler {

	public static function boot(): void {
		if ( ! Config::enabled() ) {
			return;
		}
		add_action( 'lt_landing_published', array( self::class, 'on_editor_published' ), 10, 1 );
	}

	/**
	 * Automatically build a static release whenever a landing variant publishes from the editor.
	 */
	public static function on_editor_published( int $wp_post_id ): void {
		$info = Landings::find_by_post_id( $wp_post_id );
		if ( ! $info ) {
			return;
		}
		self::publish_release( (int) $info['workspaceId'], (int) $info['id'], get_current_user_id() );
	}

	/**
	 * Render a standalone, self-contained HTML5 document for one landing variant.
	 *
	 * @param array  $landing     Landing DTO.
	 * @param int    $wp_post_id  Backing lt_landing post ID.
	 * @param string $locale      Locale code.
	 * @param string $variant_key Variant key (A/B/C).
	 * @param array  $opts        Options: portable (bool), asset_base (string).
	 * @return string
	 */
	public static function compile_variant_html(
		array $landing,
		int $wp_post_id,
		string $locale = 'zh-CN',
		string $variant_key = 'A',
		array $opts = array()
	): string {
		$portable   = ! empty( $opts['portable'] );
		$asset_base = isset( $opts['asset_base'] ) && is_string( $opts['asset_base'] )
			? rtrim( $opts['asset_base'], '/' )
			: rtrim( LITHEME_URI . 'assets', '/' );

		$tokens = isset( $landing['tokens'] ) && is_array( $landing['tokens'] ) ? $landing['tokens'] : Landings::default_tokens();
		$chrome = isset( $landing['chrome'] ) && is_array( $landing['chrome'] ) ? $landing['chrome'] : Landings::default_chrome();
		$seo    = isset( $landing['seo'] ) && is_array( $landing['seo'] ) ? $landing['seo'] : array();
		$pixels = isset( $landing['pixels'] ) && is_array( $landing['pixels'] ) ? $landing['pixels'] : array();
		$mode   = in_array( $tokens['colorMode'] ?? 'light', array( 'auto', 'light', 'dark' ), true ) ? (string) $tokens['colorMode'] : 'light';
		$title  = ! empty( $seo['title'] ) ? (string) $seo['title'] : (string) ( $landing['name'] ?? 'Landing Page' );
		$desc   = (string) ( $seo['description'] ?? '' );
		$og_img = (string) ( $seo['ogImage'] ?? '' );

		$tree = Context::run(
			(int) $landing['workspaceId'],
			true,
			static fn(): array => Tree::load( $wp_post_id )
		);

		$compiled   = Renderer::compile( $tree );
		$scene_url  = $portable ? './assets/blue-hour.webp' : $asset_base . '/images/blue-hour.webp';
		$tokens_css = Landings::compile_tokens_css( $tokens, $scene_url );

		Icons::reset();
		Icons::force_sprite( true );
		try {
			$nodes_html = Context::run(
				(int) $landing['workspaceId'],
				true,
				static fn(): string => Renderer::render_nodes( $tree, 0, 'root', false )
			);
			$sprite_html = Icons::sprite_html();
		} finally {
			Icons::force_sprite( false );
			Icons::reset();
		}

		$css_href = $portable
			? './assets/landing-runtime.css'
			: $asset_base . '/css/landing-runtime.css?ver=' . (string) @filemtime( LITHEME_DIR . '/assets/css/landing-runtime.css' );
		$js_src   = $portable
			? './assets/landing-runtime.js'
			: $asset_base . '/js/landing-runtime.js?ver=' . (string) @filemtime( LITHEME_DIR . '/assets/js/landing-runtime.js' );

		$beacon_url = $portable ? '' : esc_url_raw( rest_url( CoreRest::NS . '/public/beacon' ) );
		$leads_url  = esc_url_raw( rest_url( CoreRest::NS . '/public/leads' ) );
		$body_cls   = array_merge(
			array( 'lt-landing-page', 'lt-style-showcase' ),
			! empty( $chrome['stickyCtaEnabled'] ) ? array( 'has-sticky-cta' ) : array(),
			\Litheme\Core\Theme::first_module_body_classes( $tree )
		);

		$chrome_css = '.lt-lp-header{position:sticky;top:0;z-index:40;backdrop-filter:blur(12px);background:rgba(255,255,255,.88);border-bottom:1px solid rgba(15,23,42,.08)}'
			. 'html[data-lt-theme="dark"] .lt-lp-header{background:rgba(15,23,42,.85);border-color:rgba(255,255,255,.08)}'
			. '.lt-lp-header__inner{max-width:var(--lt-container,1200px);margin:0 auto;padding:14px 20px;display:flex;align-items:center;justify-content:space-between;gap:16px}'
			. '.lt-lp-header__brand{font-weight:700;font-size:17px;color:var(--lt-ink,#0f172a);text-decoration:none}'
			. '.lt-lp-footer{padding:28px 20px;border-top:1px solid rgba(15,23,42,.08);text-align:center;font-size:13px;color:#64748b}'
			. 'body.has-sticky-cta .lt-lp-footer{padding-bottom:88px}'
			. '.lt-lp-footer__inner{max-width:var(--lt-container,1200px);margin:0 auto;display:flex;flex-wrap:wrap;justify-content:center;gap:12px;align-items:center}'
			. '.lt-lp-badge{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;background:rgba(37,99,235,.08);color:#2563eb;font-size:12px;font-weight:500;text-decoration:none}';

		$head_extra = self::render_whitelisted_pixels( $pixels );

		$html  = "<!doctype html>\n";
		$html .= '<html lang="' . esc_attr( str_replace( '_', '-', $locale ) ) . '"'
			. ' data-lt-default="' . esc_attr( $mode ) . '"'
			. ' data-lt-theme="' . ( 'dark' === $mode ? 'dark' : 'light' ) . '"'
			. ' data-lt-landing-id="' . (int) $landing['id'] . '"'
			. ' data-lt-variant="' . esc_attr( $variant_key ) . '"'
			. ' data-lt-locale="' . esc_attr( $locale ) . '"'
			. ' data-lt-beacon="' . esc_attr( $beacon_url ) . '"'
			. ' data-lt-leads-api="' . esc_attr( $leads_url ) . "\">\n<head>\n";
		$html .= "<meta charset=\"utf-8\">\n";
		$html .= "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1, maximum-scale=5\">\n";
		$html .= '<title>' . esc_html( $title ) . "</title>\n";
		if ( '' !== $desc ) {
			$html .= '<meta name="description" content="' . esc_attr( $desc ) . "\">\n";
			$html .= '<meta property="og:description" content="' . esc_attr( $desc ) . "\">\n";
		}
		$html .= '<meta property="og:title" content="' . esc_attr( $title ) . "\">\n";
		$html .= "<meta property=\"og:type\" content=\"website\">\n";
		if ( '' !== $og_img ) {
			$html .= '<meta property="og:image" content="' . esc_url( $og_img ) . "\">\n";
		}
		if ( ! empty( $seo['noindex'] ) ) {
			$html .= "<meta name=\"robots\" content=\"noindex,nofollow\">\n";
		}
		$html .= '<script>(()=>{const d=document.documentElement.dataset;d.ltMode=d.ltDefault||"light";d.ltTheme=d.ltMode==="auto"?(matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light"):d.ltMode})();</script>' . "\n";
		$html .= '<link rel="stylesheet" href="' . esc_url( $css_href ) . "\">\n";
		$html .= '<style id="lt-landing-tokens">' . $tokens_css . "</style>\n";
		$html .= '<style id="lt-page-css">' . $compiled['css'] . $chrome_css . "</style>\n";
		$html .= $head_extra;
		$html .= "</head>\n";
		$html .= '<body class="' . esc_attr( implode( ' ', $body_cls ) ) . "\">\n";

		if ( 'minimal' === ( $chrome['headerMode'] ?? 'none' ) ) {
			$html .= '<header class="lt-lp-header"><div class="lt-lp-header__inner">';
			$html .= '<span class="lt-lp-header__brand">' . esc_html( (string) ( $chrome['brandName'] ?: $title ) ) . '</span>';
			if ( ! empty( $chrome['ctaLabel'] ) ) {
				$html .= '<a class="lt-btn lt-btn--primary" href="' . esc_url( (string) ( $chrome['ctaUrl'] ?: '#' ) ) . '">' . esc_html( (string) $chrome['ctaLabel'] ) . '</a>';
			}
			$html .= "</div></header>\n";
		}

		$html .= '<main id="wrap" class="site-main" role="main"><div class="lt-page">' . $nodes_html . "</div></main>\n";

		if ( 'none' !== ( $chrome['footerMode'] ?? 'minimal' ) && ( ! empty( $chrome['footerText'] ) || ! empty( $chrome['showBadge'] ) ) ) {
			$html .= '<footer class="lt-lp-footer"><div class="lt-lp-footer__inner">';
			if ( ! empty( $chrome['footerText'] ) ) {
				$html .= '<span>' . esc_html( (string) $chrome['footerText'] ) . '</span>';
			}
			if ( ! empty( $chrome['showBadge'] ) ) {
				$html .= '<a class="lt-lp-badge" href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener">Powered by Litheme Studio</a>';
			}
			$html .= "</div></footer>\n";
		}

		if ( ! empty( $chrome['stickyCtaEnabled'] ) ) {
			$html .= '<div class="lt-sticky-cta" data-lt-sticky-cta><div class="lt-sticky-cta__inner">'
				. '<span class="lt-sticky-cta__text">' . esc_html( (string) ( $chrome['stickyCtaText'] ?: $title ) ) . '</span>'
				. '<a class="lt-btn lt-btn--primary lt-sticky-cta__btn" data-lt-track="sticky-cta" href="' . esc_url( (string) ( $chrome['stickyCtaUrl'] ?: '#contact' ) ) . '">'
				. esc_html( (string) ( $chrome['stickyCtaLabel'] ?: '立即咨询' ) ) . '</a>'
				. "</div></div>\n";
		}

		$html .= $sprite_html . "\n";
		$html .= '<script>window.LithemeFront=' . wp_json_encode(
			array(
				'assets'       => $portable ? './assets/' : $asset_base . '/',
				'postLightbox' => '0',
				'restUrl'      => esc_url_raw( rest_url( CoreRest::NS . '/' ) ),
				'restNonce'    => '',
				'homeUrl'      => esc_url_raw( home_url( '/' ) ),
			),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		) . ";</script>\n";
		$html .= '<script type="module" src="' . esc_url( $js_src ) . "\"></script>\n";
		$html .= "</body>\n</html>\n";

		return $html;
	}

	/**
	 * Build an immutable static release for all active variants & persist snapshot.
	 *
	 * @return array|WP_Error
	 */
	public static function publish_release( int $workspace_id, int $landing_id, int $user_id ): array|WP_Error {
		global $wpdb;
		$landing = Landings::get( $landing_id, $workspace_id );
		if ( ! $landing ) {
			return new WP_Error( 'lt_landing_not_found', '落地页不存在。', array( 'status' => 404 ) );
		}

		$releases_tbl = Config::table( 'releases' );
		$last_ver     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(version_no) FROM {$releases_tbl} WHERE landing_id = %d", $landing_id ) );
		$version_no   = $last_ver + 1;
		$prefix       = 'releases/' . $landing['uuid'] . '/' . $version_no;

		$uploads   = wp_get_upload_dir();
		$local_dir = rtrim( $uploads['basedir'], '/\\' ) . '/lt-releases/' . $landing['uuid'] . '/' . $version_no;
		if ( ! wp_mkdir_p( $local_dir ) ) {
			return new WP_Error( 'lt_release_dir_failed', '无法创建静态发布目录。', array( 'status' => 500 ) );
		}

		$manifest = array(
			'landingUuid'   => $landing['uuid'],
			'landingId'     => $landing_id,
			'releaseId'     => $version_no,
			'defaultLocale' => $landing['defaultLocale'],
			'abEnabled'     => ! empty( $landing['abEnabled'] ),
			'locales'       => array(),
		);

		$hash_ctx = hash_init( 'sha256' );
		$files    = array();

		foreach ( $landing['variants'] as $v ) {
			if ( 'paused' === ( $v['status'] ?? 'active' ) ) {
				continue;
			}
			$locale = (string) $v['locale'];
			$vkey   = (string) $v['variantKey'];
			$html   = self::compile_variant_html( $landing, (int) $v['wpPostId'], $locale, $vkey );
			$rel    = $locale . '/' . $vkey . '.html';
			$target = $local_dir . '/' . $rel;
			wp_mkdir_p( dirname( $target ) );
			file_put_contents( $target, $html );
			hash_update( $hash_ctx, $rel . ':' . $html );
			$files[ $rel ] = $html;

			if ( ! isset( $manifest['locales'][ $locale ] ) ) {
				$manifest['locales'][ $locale ] = array( 'variants' => array() );
			}
			$manifest['locales'][ $locale ]['variants'][] = array(
				'key'       => $vkey,
				'weight'    => (int) $v['trafficWeight'],
				'isControl' => ! empty( $v['isControl'] ),
				'path'      => $rel,
			);
		}

		$manifest_json = (string) wp_json_encode( $manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
		file_put_contents( $local_dir . '/manifest.json', $manifest_json );
		hash_update( $hash_ctx, 'manifest:' . $manifest_json );
		$content_hash = hash_final( $hash_ctx );

		$now = Config::now();
		$wpdb->insert(
			$releases_tbl,
			array(
				'landing_id'      => $landing_id,
				'version_no'      => $version_no,
				'content_hash'    => $content_hash,
				'artifact_prefix' => $prefix,
				'manifest_json'   => $manifest_json,
				'edge_status'     => 'live',
				'published_by'    => $user_id,
				'created_at'      => $now,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s' )
		);
		$release_id = (int) $wpdb->insert_id;

		$wpdb->update(
			Config::table( 'landings' ),
			array(
				'active_release_id' => $release_id,
				'status'            => 'published',
				'updated_at'        => $now,
			),
			array( 'id' => $landing_id, 'workspace_id' => $workspace_id ),
			array( '%d', '%s', '%s' ),
			array( '%d', '%d' )
		);

		self::sync_cloudflare_edge( $landing, $version_no, $files, $manifest_json );

		return array(
			'id'            => $release_id,
			'landingId'     => $landing_id,
			'versionNo'     => $version_no,
			'contentHash'   => $content_hash,
			'artifactPath'  => $prefix,
			'edgeStatus'    => 'live',
			'variantCount'  => count( $files ),
			'publishedAt'   => $now,
			'publicUrl'     => $landing['publicUrl'],
		);
	}

	/**
	 * List immutable releases for one landing page.
	 *
	 * @return array<int,array>
	 */
	public static function list_releases( int $workspace_id, int $landing_id ): array {
		global $wpdb;
		$landing = Landings::get( $landing_id, $workspace_id );
		if ( ! $landing ) {
			return array();
		}
		$tbl  = Config::table( 'releases' );
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$tbl} WHERE landing_id = %d ORDER BY version_no DESC LIMIT 20", $landing_id )
		);
		$out  = array();
		foreach ( $rows ?: array() as $row ) {
			$out[] = array(
				'id'           => (int) $row->id,
				'versionNo'    => (int) $row->version_no,
				'contentHash'  => (string) $row->content_hash,
				'edgeStatus'   => (string) $row->edge_status,
				'isActive'     => (int) $row->id === (int) $landing['activeReleaseId'],
				'createdAt'    => (string) $row->created_at,
			);
		}
		return $out;
	}

	/**
	 * Atomically roll back a landing page to an earlier static release.
	 *
	 * @return array|WP_Error
	 */
	public static function rollback( int $workspace_id, int $landing_id, int $release_id ): array|WP_Error {
		global $wpdb;
		$landing = Landings::get( $landing_id, $workspace_id );
		if ( ! $landing ) {
			return new WP_Error( 'lt_landing_not_found', '落地页不存在。', array( 'status' => 404 ) );
		}
		$tbl = Config::table( 'releases' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE id = %d AND landing_id = %d LIMIT 1", $release_id, $landing_id ) );
		if ( ! $row ) {
			return new WP_Error( 'lt_release_not_found', '发布版本不存在。', array( 'status' => 404 ) );
		}
		$wpdb->update(
			Config::table( 'landings' ),
			array(
				'active_release_id' => $release_id,
				'status'            => 'published',
				'updated_at'        => Config::now(),
			),
			array( 'id' => $landing_id, 'workspace_id' => $workspace_id ),
			array( '%d', '%s', '%s' ),
			array( '%d', '%d' )
		);
		return array(
			'activeReleaseId' => $release_id,
			'versionNo'       => (int) $row->version_no,
			'rolledBack'      => true,
		);
	}

	/**
	 * Build a portable standalone static ZIP file and return its temp path.
	 *
	 * @return string|WP_Error
	 */
	public static function build_export_zip( int $workspace_id, int $landing_id ): string|WP_Error {
		if ( ! class_exists( ZipArchive::class ) ) {
			return new WP_Error( 'lt_zip_missing', '服务器未启用 PHP ZipArchive 扩展。', array( 'status' => 500 ) );
		}
		$landing = Landings::get( $landing_id, $workspace_id );
		if ( ! $landing || empty( $landing['primaryPostId'] ) ) {
			return new WP_Error( 'lt_landing_not_found', '落地页不存在。', array( 'status' => 404 ) );
		}

		$tmp = wp_tempnam( 'lt-export-' . $landing['slug'] . '.zip' );
		if ( ! $tmp ) {
			return new WP_Error( 'lt_temp_failed', '无法创建临时导出文件。', array( 'status' => 500 ) );
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $tmp, ZipArchive::OVERWRITE | ZipArchive::CREATE ) ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return new WP_Error( 'lt_zip_failed', '无法初始化静态导出压缩包。', array( 'status' => 500 ) );
		}

		$html = self::compile_variant_html(
			$landing,
			(int) $landing['primaryPostId'],
			$landing['defaultLocale'],
			'A',
			array( 'portable' => true )
		);
		$zip->addFromString( 'index.html', $html );

		$css_path = LITHEME_DIR . '/assets/css/landing-runtime.css';
		$js_path  = LITHEME_DIR . '/assets/js/landing-runtime.js';
		$img_path = LITHEME_DIR . '/assets/images/blue-hour.webp';
		if ( is_file( $css_path ) ) {
			$zip->addFile( $css_path, 'assets/landing-runtime.css' );
		}
		if ( is_file( $js_path ) ) {
			$zip->addFile( $js_path, 'assets/landing-runtime.js' );
		}
		if ( is_file( $img_path ) ) {
			$zip->addFile( $img_path, 'assets/blue-hour.webp' );
		}
		$zip->close();
		return $tmp;
	}

	/**
	 * Locate the precompiled local static HTML file for an active published release.
	 */
	public static function local_static_file( array $landing, string $locale = '', string $variant_key = 'A' ): ?string {
		global $wpdb;
		$rid = (int) ( $landing['activeReleaseId'] ?? 0 );
		if ( $rid <= 0 ) {
			return null;
		}
		$tbl = Config::table( 'releases' );
		$ver = (int) $wpdb->get_var( $wpdb->prepare( "SELECT version_no FROM {$tbl} WHERE id = %d LIMIT 1", $rid ) );
		if ( $ver <= 0 ) {
			return null;
		}
		$loc     = '' !== $locale ? $locale : (string) $landing['defaultLocale'];
		$uploads = wp_get_upload_dir();
		$file    = rtrim( $uploads['basedir'], '/\\' ) . '/lt-releases/' . $landing['uuid'] . '/' . $ver . '/' . $loc . '/' . $variant_key . '.html';
		return is_file( $file ) ? $file : null;
	}

	/**
	 * Output only structured whitelisted ad-tracking Pixels (zero arbitrary JS injection).
	 */
	private static function render_whitelisted_pixels( array $pixels ): string {
		$out = '';
		if ( ! empty( $pixels['ga4Id'] ) && preg_match( '/^G-[A-Z0-9]{4,20}$/', (string) $pixels['ga4Id'] ) ) {
			$id   = esc_js( (string) $pixels['ga4Id'] );
			$out .= '<script async src="https://www.googletagmanager.com/gtag/js?id=' . esc_attr( $id ) . '"></script>'
				. "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','{$id}');</script>\n";
		}
		if ( ! empty( $pixels['metaPixelId'] ) && preg_match( '/^\d{8,20}$/', (string) $pixels['metaPixelId'] ) ) {
			$id   = esc_js( (string) $pixels['metaPixelId'] );
			$out .= "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','{$id}');fbq('track','PageView');</script>\n";
		}
		return $out;
	}

	/**
	 * Optional Cloudflare KV route update when CF env credentials are present.
	 */
	private static function sync_cloudflare_edge( array $landing, int $version_no, array $files, string $manifest_json ): void {
		$account_id = (string) ( getenv( 'LITHEME_CF_ACCOUNT_ID' ) ?: '' );
		$api_token  = (string) ( getenv( 'LITHEME_CF_API_TOKEN' ) ?: '' );
		$kv_ns_id   = (string) ( getenv( 'LITHEME_CF_KV_NAMESPACE_ID' ) ?: '' );
		if ( '' === $account_id || '' === $api_token || '' === $kv_ns_id ) {
			return;
		}
		$domains = Domains::for_landing( (int) $landing['workspaceId'], (int) $landing['id'] );
		foreach ( $domains as $d ) {
			$key   = 'domain:' . $d['hostname'];
			$value = wp_json_encode(
				array(
					'landingUuid'   => $landing['uuid'],
					'releaseId'     => $version_no,
					'status'        => 'live',
					'defaultLocale' => $landing['defaultLocale'],
				)
			);
			wp_remote_request(
				"https://api.cloudflare.com/client/v4/accounts/{$account_id}/storage/kv/namespaces/{$kv_ns_id}/values/" . rawurlencode( $key ),
				array(
					'method'  => 'PUT',
					'timeout' => 8,
					'headers' => array(
						'Authorization' => 'Bearer ' . $api_token,
						'Content-Type'  => 'application/json',
					),
					'body'    => $value,
				)
			);
		}
	}
}
