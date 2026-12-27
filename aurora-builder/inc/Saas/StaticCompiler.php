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

	public static function effective_chrome( array $landing ): array {
		$chrome = $landing['chrome'] ?? Landings::default_chrome();
		if ( ( 'none' === $chrome['footerMode'] || empty( $chrome['showBadge'] ) )
			&& ! QuotaGuard::has_feature( (int) $landing['workspaceId'], 'remove_badge' ) ) {
			if ( 'none' === $chrome['footerMode'] ) {
				$chrome['footerMode'] = 'minimal';
				$chrome['footerText'] = '';
			}
			$chrome['showBadge'] = true;
		}
		return $chrome;
	}

	/** All A/B variants of a language share one indexable URL. */
	public static function locale_urls( string $base, string $default, array $locales ): array {
		if ( ! in_array( $default, $locales, true ) ) {
			$default = $locales[0] ?? $default;
		}
		$urls = array( $default => $base );
		foreach ( $locales as $locale ) {
			if ( $locale !== $default ) {
				$urls[ $locale ] = add_query_arg( 'lang', $locale, $base );
			}
		}
		return $urls;
	}

	public static function landing_urls( array $landing ): array {
		$locales = array();
		foreach ( $landing['variants'] as $variant ) {
			if ( 'active' === $variant['status'] ) {
				$locales[ $variant['locale'] ] = true;
			}
		}
		return self::locale_urls( $landing['publicUrl'], $landing['defaultLocale'], array_keys( $locales ) );
	}

	public static function seo_links( array $urls, string $locale ): string {
		$html = '<link rel="canonical" href="' . esc_url( $urls[ $locale ] ?? reset( $urls ) ) . '">' . "\n";
		if ( count( $urls ) > 1 ) {
			$urls['x-default'] = reset( $urls );
			foreach ( $urls as $language => $url ) {
				$html .= '<link rel="alternate" hreflang="' . esc_attr( $language ) . '" href="' . esc_url( $url ) . '">' . "\n";
			}
		}
		return $html;
	}

	/**
	 * Render a standalone, self-contained HTML5 document for one landing variant.
	 *
	 * @param array  $landing     Landing DTO.
	 * @param int    $wp_post_id  Backing lt_landing post ID.
	 * @param string $locale      Locale code.
	 * @param string $variant_key Variant key (A/B/C).
	 * @param array  $opts        Options: portable (bool), asset_base (string), preview_tree (validated template).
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
		$chrome = self::effective_chrome( $landing );
		$seo    = isset( $landing['seo'] ) && is_array( $landing['seo'] ) ? $landing['seo'] : array();
		$pixels = isset( $landing['pixels'] ) && is_array( $landing['pixels'] ) ? $landing['pixels'] : array();
		$mode   = in_array( $tokens['colorMode'] ?? 'light', array( 'auto', 'light', 'dark' ), true ) ? (string) $tokens['colorMode'] : 'light';
		$title  = ! empty( $seo['title'] ) ? (string) $seo['title'] : (string) ( $landing['name'] ?? 'Landing Page' );
		$desc   = (string) ( $seo['description'] ?? '' );
		$og_img = (string) ( $seo['ogImage'] ?? '' );

		$preview = isset( $opts['preview_tree'] );
		$tree = $opts['preview_tree'] ?? $opts['release_tree'] ?? Context::run(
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

		$beacon_url   = $portable ? '' : esc_url_raw( rest_url( CoreRest::NS . '/public/beacon' ) );
		$leads_url    = esc_url_raw( rest_url( CoreRest::NS . '/public/leads' ) );
		$checkout_url = esc_url_raw( rest_url( CoreRest::NS . '/public/landing-orders' ) );
		$session_url  = $portable ? '' : esc_url_raw( add_query_arg( 'lt_lp_session', '1', home_url( '/' ) ) );
		$locale_urls = $preview || $portable ? array() : self::landing_urls( $landing );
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
			. '.lt-lp-badge{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;background:rgba(37,99,235,.08);color:#2563eb;font-size:12px;font-weight:500;text-decoration:none}'
			. '.lt-lp-lang{display:inline-flex;align-items:center;gap:4px;padding:4px;border-radius:999px;background:rgba(15,23,42,.06);font-size:12px}'
			. '.lt-lp-lang a{padding:4px 9px;border-radius:999px;color:inherit;text-decoration:none;font-weight:500;opacity:.75}'
			. '.lt-lp-lang a.is-active{background:#fff;color:#0f172a;opacity:1;box-shadow:0 1px 2px rgba(15,23,42,.12)}'
			. '.lt-lp-lang-float{position:fixed;top:14px;right:14px;z-index:45;backdrop-filter:blur(10px);background:rgba(255,255,255,.88);border:1px solid rgba(15,23,42,.1);box-shadow:0 4px 12px rgba(15,23,42,.08)}';

		$head_extra = $preview ? '<style>a,form,button{pointer-events:none}</style>' : self::render_whitelisted_pixels( $pixels );

		$html  = "<!doctype html>\n";
		$html .= '<html lang="' . esc_attr( str_replace( '_', '-', $locale ) ) . '"'
			. ' data-lt-default="' . esc_attr( $mode ) . '"'
			. ' data-lt-theme="' . ( 'dark' === $mode ? 'dark' : 'light' ) . '"'
			. ' data-lt-landing-id="' . (int) $landing['id'] . '"'
			. ' data-lt-variant="' . esc_attr( $variant_key ) . '"'
			. ' data-lt-locale="' . esc_attr( $locale ) . '"'
			. ' data-lt-beacon="' . esc_attr( $beacon_url ) . '"'
			. ' data-lt-leads-api="' . esc_attr( $leads_url ) . '"'
			. ' data-lt-checkout-api="' . esc_attr( $checkout_url ) . '"'
			. ' data-lt-session-api="' . esc_attr( $session_url ) . "\">\n<head>\n";
		$html .= "<meta charset=\"utf-8\">\n";
		$html .= "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1, maximum-scale=5\">\n";
		$icon_url = ! $portable && function_exists( 'get_site_icon_url' ) ? (string) get_site_icon_url( 64 ) : '';
		$html .= '<link rel="icon" href="' . ( '' !== $icon_url ? esc_url( $icon_url ) : 'data:,' ) . "\">\n";
		$html .= '<title>' . esc_html( $title ) . "</title>\n";
		if ( $locale_urls ) {
			$html .= self::seo_links( $locale_urls, $locale );
		}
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
		if ( ! $preview ) {
			$html .= '<script>(()=>{const d=document.documentElement.dataset;d.ltMode=d.ltDefault||"light";d.ltTheme=d.ltMode==="auto"?(matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light"):d.ltMode})();</script>' . "\n";
		}
		if ( $preview ) {
			// The sandboxed srcdoc has an opaque origin. Give it the same CSS without an external request.
			$html .= '<style>' . file_get_contents( LITHEME_DIR . '/assets/css/landing-runtime.css' ) . "</style>\n";
		} else {
			$html .= '<link rel="stylesheet" href="' . esc_url( $css_href ) . "\">\n";
		}
		$html .= '<style id="lt-landing-tokens">' . $tokens_css . "</style>\n";
		$html .= '<style id="lt-page-css">' . $compiled['css'] . $chrome_css . "</style>\n";
		$html .= $head_extra;
		$html .= "</head>\n";
		$html .= '<body class="' . esc_attr( implode( ' ', $body_cls ) ) . "\">\n";

		$lang_switcher_html = '';
		if ( count( $locale_urls ) > 1 ) {
			$lang_labels = array( 'zh-CN' => '中文', 'en-US' => 'EN', 'ja-JP' => '日本語', 'es-ES' => 'ES', 'ko-KR' => '한국어', 'fr-FR' => 'FR', 'de-DE' => 'DE' );
			$links_html  = '';
			foreach ( $locale_urls as $loc_code => $loc_url ) {
				$loc_label   = $lang_labels[ $loc_code ] ?? $loc_code;
				$active_cls  = $loc_code === $locale ? ' class="is-active"' : '';
				$links_html .= '<a href="' . esc_url( $loc_url ) . '"' . $active_cls . '>' . esc_html( $loc_label ) . '</a>';
			}
			$lang_switcher_html = $links_html;
		}

		if ( 'minimal' === ( $chrome['headerMode'] ?? 'none' ) ) {
			$html .= '<header class="lt-lp-header"><div class="lt-lp-header__inner">';
			$html .= '<span class="lt-lp-header__brand">' . esc_html( (string) ( $chrome['brandName'] ?: $title ) ) . '</span>';
			$html .= '<div style="display:flex;align-items:center;gap:10px">';
			if ( '' !== $lang_switcher_html ) {
				$html .= '<nav class="lt-lp-lang" aria-label="Language">' . $lang_switcher_html . '</nav>';
			}
			if ( ! empty( $chrome['ctaLabel'] ) ) {
				$html .= '<a class="lt-btn lt-btn--primary" href="' . esc_url( (string) ( $chrome['ctaUrl'] ?: '#' ) ) . '">' . esc_html( (string) $chrome['ctaLabel'] ) . '</a>';
			}
			$html .= "</div></div></header>\n";
		} elseif ( '' !== $lang_switcher_html ) {
			$html .= '<nav class="lt-lp-lang lt-lp-lang-float" aria-label="Language">' . $lang_switcher_html . "</nav>\n";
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
		if ( $preview ) {
			return $html . "</body>\n</html>\n";
		}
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

		if ( 'banned' === $landing['status'] ) {
			return new WP_Error( 'lt_landing_banned', '该落地页已封禁，无法发布。', array( 'status' => 403 ) );
		}
		if ( ! $landing['primaryPostId'] || ! Context::run( $workspace_id, true, static fn() => Tree::load( $landing['primaryPostId'] ) ) ) {
			return new WP_Error( 'lt_landing_empty', '默认页面没有内容，请在编辑器中添加模块后再发布。', array( 'status' => 422 ) );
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
		MediaVault::harden_directory( rtrim( $uploads['basedir'], '/\\' ) . '/lt-releases' );

		$manifest = array(
			'landingUuid'   => $landing['uuid'],
			'landingId'     => $landing_id,
			'releaseId'     => $version_no,
			'defaultLocale' => $landing['defaultLocale'],
			'noindex'       => ! empty( $landing['seo']['noindex'] ),
			'abEnabled'     => ! empty( $landing['abEnabled'] ),
			'locales'       => array(),
		);

		$hash_ctx = hash_init( 'sha256' );
		$files    = 0;
		$trees    = array();

		foreach ( $landing['variants'] as $v ) {
			if ( 'active' !== $v['status'] ) {
				continue;
			}
			$locale = (string) $v['locale'];
			$vkey   = (string) $v['variantKey'];
			// Payment and lead settings belong to this release, never to the public manifest or an unapproved draft.
			$tree = Context::run( $workspace_id, true, static fn(): array => Tree::load( (int) $v['wpPostId'] ) );
			$trees[ $locale ][ $vkey ] = $tree;
			$html = self::compile_variant_html( $landing, (int) $v['wpPostId'], $locale, $vkey, array( 'release_tree' => $tree ) );
			$rel    = $locale . '/' . $vkey . '.html';
			$target = $local_dir . '/' . $rel;
			if ( ! wp_mkdir_p( dirname( $target ) ) || file_put_contents( $target, $html ) !== strlen( $html ) ) {
				return new WP_Error( 'lt_release_write_failed', '页面文件写入失败，请检查发布目录。', array( 'status' => 500 ) );
			}
			hash_update( $hash_ctx, $rel . ':' . $html );
			$files++;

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

		$trees_json    = wp_json_encode( $trees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$manifest_json = (string) wp_json_encode( $manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
		if ( ! $files || ! $trees_json || ! $manifest_json || file_put_contents( $local_dir . '/manifest.json', $manifest_json ) !== strlen( $manifest_json ) ) {
			return new WP_Error( 'lt_release_manifest_failed', '未生成有效的发布清单，请检查可用版本和发布目录。', array( 'status' => 500 ) );
		}
		hash_update( $hash_ctx, 'manifest:' . $manifest_json );
		$content_hash = hash_final( $hash_ctx );

		$now = Config::now();
		$inserted = $wpdb->insert(
			$releases_tbl,
			array(
				'landing_id'      => $landing_id,
				'version_no'      => $version_no,
				'content_hash'    => $content_hash,
				'artifact_prefix' => $prefix,
				'manifest_json'   => $manifest_json,
				'private_trees_json' => $trees_json,
				'edge_status'     => 'live',
				'published_by'    => $user_id,
				'created_at'      => $now,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
		);
		if ( ! $inserted ) {
			return new WP_Error( 'lt_release_insert_failed', '发布版本保存失败。', array( 'status' => 500 ) );
		}
		$release_id = (int) $wpdb->insert_id;

		$activated = $wpdb->update(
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

		if ( ! $activated ) {
			return new WP_Error( 'lt_release_activation_failed', '无法启用新版本，请重新发布。', array( 'status' => 500 ) );
		}

		return array(
			'id'            => $release_id,
			'landingId'     => $landing_id,
			'versionNo'     => $version_no,
			'contentHash'   => $content_hash,
			'artifactPath'  => $prefix,
			'edgeStatus'    => 'live',
			'variantCount'  => $files,
			'publishedAt'   => $now,
			'publicUrl'     => $landing['publicUrl'],
		);
	}

	/** No fallback to editable posts, even on legacy releases without a private snapshot. */
	public static function published_tree( array $landing, string $locale, string $variant_key, ?int &$publisher_id = null ): ?array {
		global $wpdb;
		$publisher_id = null;
		if ( empty( $landing['activeReleaseId'] ) ) {
			return null;
		}
		$tbl = Config::table( 'releases' );
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT published_by, private_trees_json FROM {$tbl} WHERE id = %d AND landing_id = %d",
			$landing['activeReleaseId'], $landing['id']
		) );
		$trees = json_decode( (string) ( $row->private_trees_json ?? '' ), true );
		if ( ! is_array( $trees[ $locale ][ $variant_key ] ?? null ) ) {
			return null;
		}
		$publisher_id = (int) $row->published_by;
		return $trees[ $locale ][ $variant_key ];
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
			$wpdb->prepare( "SELECT id, version_no, content_hash, edge_status, created_at FROM {$tbl} WHERE landing_id = %d ORDER BY version_no DESC LIMIT 20", $landing_id )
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
		if ( 'banned' === $landing['status'] ) {
			return new WP_Error( 'lt_landing_banned', '该落地页已封禁，无法回滚。', array( 'status' => 403 ) );
		}
		$tbl = Config::table( 'releases' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT version_no FROM {$tbl} WHERE id = %d AND landing_id = %d LIMIT 1", $release_id, $landing_id ) );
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

		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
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

		$primary_variant = null;
		foreach ( $landing['variants'] as $v ) {
			if ( (int) $v['wpPostId'] === (int) $landing['primaryPostId'] ) {
				$primary_variant = $v;
				break;
			}
		}
		$export_locale  = (string) ( $primary_variant['locale'] ?? $landing['defaultLocale'] );
		$export_variant = (string) ( $primary_variant['variantKey'] ?? 'A' );

		$html = self::compile_variant_html(
			$landing,
			(int) $landing['primaryPostId'],
			$export_locale,
			$export_variant,
			array( 'portable' => true )
		);
		$zip->addFromString( 'index.html', $html );

		// Vite splits the form runtime into a shared chunk and loads sliders on demand.
		$manifest = json_decode( (string) file_get_contents( LITHEME_DIR . '/assets/theme-manifest.json' ), true );
		$pending  = array( 'ts/landing-runtime.ts' );
		$added    = array();
		while ( $pending ) {
			$key = array_pop( $pending );
			if ( isset( $added[ $key ] ) ) {
				continue;
			}
			$entry = $manifest[ $key ] ?? array();
			$file  = $entry['file'] ?? '';
			if ( ! preg_match( '~^js/(?:chunks/)?[a-zA-Z0-9_-]+\.js$~D', $file ) || ! is_readable( LITHEME_DIR . '/assets/' . $file ) ) {
				$zip->close();
				wp_delete_file( $tmp );
				return new WP_Error( 'lt_zip_assets', '落地页脚本缺失，请重新构建主题前端。', array( 'status' => 500 ) );
			}
			$zip->addFile( LITHEME_DIR . '/assets/' . $file, 'assets/' . substr( $file, 3 ) );
			$added[ $key ] = true;
			$pending = array_merge( $pending, $entry['imports'] ?? array(), $entry['dynamicImports'] ?? array() );
		}
		$css_path = LITHEME_DIR . '/assets/css/landing-runtime.css';
		$img_path = LITHEME_DIR . '/assets/images/blue-hour.webp';
		if ( is_file( $css_path ) ) {
			$zip->addFile( $css_path, 'assets/landing-runtime.css' );
		}
		if ( is_file( $img_path ) ) {
			$zip->addFile( $img_path, 'assets/blue-hour.webp' );
		}
		$zip->close();
		return $tmp;
	}

	/**
	 * Load the active published release metadata, parsed manifest and local directory.
	 *
	 * @return array{id:int,versionNo:int,dir:string,manifest:array}|null
	 */
	public static function release_manifest( array $landing ): ?array {
		global $wpdb;
		$rid = (int) ( $landing['activeReleaseId'] ?? 0 );
		if ( $rid <= 0 ) {
			return null;
		}
		$tbl = Config::table( 'releases' );
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, version_no, manifest_json FROM {$tbl} WHERE id = %d AND landing_id = %d LIMIT 1",
				$rid,
				(int) ( $landing['id'] ?? 0 )
			)
		);
		if ( ! $row || (int) $row->version_no <= 0 ) {
			return null;
		}
		$ver     = (int) $row->version_no;
		$uploads = wp_get_upload_dir();
		$dir     = rtrim( $uploads['basedir'], '/\\' ) . '/lt-releases/' . $landing['uuid'] . '/' . $ver;
		if ( ! is_dir( $dir ) ) {
			return null;
		}
		$manifest = is_string( $row->manifest_json ) && '' !== $row->manifest_json
			? json_decode( $row->manifest_json, true )
			: null;
		if ( ! is_array( $manifest ) && is_file( $dir . '/manifest.json' ) ) {
			$manifest = json_decode( (string) file_get_contents( $dir . '/manifest.json' ), true );
		}
		if ( ! is_array( $manifest ) ) {
			return null;
		}
		return array(
			'id'        => (int) $row->id,
			'versionNo' => $ver,
			'dir'       => $dir,
			'manifest'  => $manifest,
		);
	}

	/**
	 * Safely resolve a compiled HTML artifact path inside a local release directory.
	 */
	public static function release_file( array $release, string $rel_path ): ?string {
		$dir = (string) ( $release['dir'] ?? '' );
		$rel = ltrim( str_replace( '\\', '/', $rel_path ), '/' );
		if ( '' === $dir || '' === $rel || str_contains( $rel, '..' ) || ! str_ends_with( $rel, '.html' ) ) {
			return null;
		}
		$base = realpath( $dir );
		$full = realpath( $dir . '/' . $rel );
		if ( ! $base || ! $full || ! str_starts_with( $full, $base . DIRECTORY_SEPARATOR ) || ! is_file( $full ) ) {
			return null;
		}
		return $full;
	}

	/**
	 * Locate the precompiled local static HTML file for an active published release.
	 */
	public static function local_static_file( array $landing, string $locale = '', string $variant_key = '' ): ?string {
		$release = self::release_manifest( $landing );
		if ( ! $release ) {
			return null;
		}
		$loc = '' !== $locale ? $locale : (string) $landing['defaultLocale'];
		if ( '' === $variant_key ) {
			$variants = $release['manifest']['locales'][ $loc ]['variants'] ?? array();
			if ( is_array( $variants ) && ! empty( $variants ) ) {
				foreach ( $variants as $v ) {
					if ( ! empty( $v['isControl'] ) && ! empty( $v['path'] ) ) {
						return self::release_file( $release, (string) $v['path'] );
					}
				}
				if ( ! empty( $variants[0]['path'] ) ) {
					return self::release_file( $release, (string) $variants[0]['path'] );
				}
			}
			$variant_key = 'A';
		}
		return self::release_file( $release, $loc . '/' . $variant_key . '.html' );
	}

	/**
	 * Output only structured whitelisted ad-tracking Pixels (zero arbitrary JS injection).
	 */
	public static function render_whitelisted_pixels( array $pixels ): string {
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
		if ( ! empty( $pixels['tiktokPixelId'] ) && preg_match( '/^[A-Za-z0-9]{8,30}$/', (string) $pixels['tiktokPixelId'] ) ) {
			$id   = esc_js( (string) $pixels['tiktokPixelId'] );
			$out .= "<script>!function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=['page','track','identify','instances','debug','on','off','once','ready','alias','group','enableCookie','disableCookie'];ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.load=function(e,n){var i='https://analytics.tiktok.com/i18n/pixel/events.js';ttq._i=ttq._i||{};ttq._i[e]=[];ttq._i[e]._u=i;ttq._t=ttq._t||{};ttq._t[e]=+new Date;ttq._o=ttq._o||{};ttq._o[e]=n||{};var o=d.createElement('script');o.type='text/javascript';o.async=!0;o.src=i+'?sdkid='+e+'&lib='+t;var a=d.getElementsByTagName('script')[0];a.parentNode.insertBefore(o,a)};ttq.load('{$id}');ttq.page();}(window,document,'ttq');</script>\n";
		}
		return $out;
	}
}
