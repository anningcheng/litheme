<?php
/**
 * Front-end SaaS router:
 *  - `/app` or `?lt_app=1` → Independent white-label Vue 3 SaaS console (zero wp-admin chrome)
 *  - `?lt_lp_preview={post_id}&_lt_nonce=...` → Sandboxed landing preview iframe for aurora-studio
 *  - `/p/{slug}` or `?lt_lp={slug}` → Public standalone landing page renderer
 *  - Blocks wp-admin entry for locked-down `lt_saas_user` accounts
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use Litheme\Core\Account;
use Litheme\Core\Assets;
use Litheme\Core\Preview;
use Litheme\Core\Rest as CoreRest;
use Litheme\Core\Settings;

defined( 'ABSPATH' ) || exit;

final class Router {

	private const BOT_UA = '/bot|crawler|spider|slurp|bingpreview|facebookexternalhit|whatsapp|baiduspider|googlebot/i';

	public static function boot(): void {
		if ( ! Config::enabled() ) {
			return;
		}
		add_action( 'init', array( self::class, 'register_rewrites' ), 8 );
		add_filter( 'query_vars', array( self::class, 'query_vars' ) );
		add_filter( 'robots_txt', static function ( string $output, bool $public ): string {
			return $public ? rtrim( $output ) . "\nSitemap: " . self::sitemap_url() . "\n" : $output;
		}, 10, 2 );
		add_action( 'template_redirect', array( self::class, 'dispatch' ), -2 );
		add_action( 'admin_init', array( self::class, 'guard_wp_admin' ), 1 );
		add_filter( 'show_admin_bar', array( self::class, 'hide_admin_bar_for_tenants' ), 20 );
	}

	public static function register_rewrites(): void {
		add_rewrite_rule( '^app(?:/.*)?$', 'index.php?' . Config::QUERY_APP . '=1', 'top' );
		add_rewrite_rule( '^lp-sitemap\.xml$', 'index.php?lt_lp_sitemap=1', 'top' );
		add_rewrite_rule( '^p/([a-zA-Z0-9_-]+)/?$', 'index.php?' . Config::QUERY_LANDING . '=$matches[1]', 'top' );
	}

	public static function query_vars( array $vars ): array {
		$vars[] = Config::QUERY_APP;
		$vars[] = Config::QUERY_LANDING;
		$vars[] = Config::QUERY_PREVIEW;
		$vars[] = 'lt_lp_sitemap';
		return $vars;
	}

	/**
	 * Redirect pure SaaS tenant users away from wp-admin to `/app`.
	 */
	public static function guard_wp_admin(): void {
		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			return;
		}
		if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'manage_options' ) ) {
			$uid    = get_current_user_id();
			$target = true === QuotaGuard::can_create_landings( $uid ) ? Config::app_url() : Account::url();
			wp_safe_redirect( $target );
			exit;
		}
	}

	public static function hide_admin_bar_for_tenants( bool $show ): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		return $show;
	}

	public static function dispatch(): void {
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		if ( '/lp-sitemap.xml' === self::request_path() || isset( $_GET['lt_lp_sitemap'] ) ) {
			self::render_sitemap();
			exit;
		}

		// 1. Standalone SaaS Studio Console (/app or ?lt_app=1)
		if ( self::is_app_request() ) {
			self::render_saas_app();
			exit;
		}

		// 2. Signed Landing Page Editor Preview (?lt_lp_preview={post_id})
		$preview_id = isset( $_GET[ Config::QUERY_PREVIEW ] ) ? absint( $_GET[ Config::QUERY_PREVIEW ] ) : absint( get_query_var( Config::QUERY_PREVIEW ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $preview_id > 0 ) {
			self::render_landing_preview( $preview_id );
			exit;
		}

		// 2b. Authenticated Static ZIP Export & Leads CSV Export
		$export_id = isset( $_GET['lt_lp_export'] ) ? absint( $_GET['lt_lp_export'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $export_id > 0 ) {
			self::download_static_export( $export_id );
			exit;
		}
		if ( ! empty( $_GET['lt_leads_csv'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			self::download_leads_csv();
			exit;
		}

		// 2c. Same-origin visitor session/nonce probe for static landing pages (never cached)
		if ( ! empty( $_GET['lt_lp_session'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			nocache_headers();
			header( 'Cache-Control: private, no-store, max-age=0' );
			header( 'Vary: Cookie' );
			header( 'X-Content-Type-Options: nosniff' );
			$logged_in = is_user_logged_in();
			wp_send_json(
				array(
					'loggedIn' => $logged_in,
					'nonce'    => $logged_in ? wp_create_nonce( 'wp_rest' ) : '',
				)
			);
		}

		// 3. Public Standalone Landing Page (/p/{slug} or ?lt_lp={slug})
		$slug = self::detect_landing_slug();
		if ( '' !== $slug ) {
			self::render_public_landing( $slug );
			exit;
		}
	}

	private static function sitemap_url(): string {
		return Config::has_pretty_permalinks() ? home_url( '/lp-sitemap.xml' ) : add_query_arg( 'lt_lp_sitemap', '1', home_url( '/' ) );
	}

	private static function render_sitemap(): void {
		global $wpdb;
		nocache_headers();
		if ( Rest::check_public_rate_limit( 'sitemap', 30 ) ) {
			status_header( 429 );
			header( 'Retry-After: 60' );
			return;
		}
		$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			status_header( 405 );
			header( 'Allow: GET, HEAD' );
			return;
		}
		$page = $_GET['lp_page'] ?? null;
		if ( '1' !== ( $_GET['lt_lp_sitemap'] ?? '1' ) ||
			( null !== $page && ( ! is_string( $page ) || ! preg_match( '/^[1-9]\d{0,5}$/D', $page ) ) ) ||
			! get_option( 'blog_public', '1' ) ) {
			status_header( 404 );
			return;
		}

		$landings = Config::table( 'landings' );
		$releases = Config::table( 'releases' );
		$now = Config::now();
		$where = $wpdb->prepare(
			"l.status = 'published' AND (l.publish_at IS NULL OR l.publish_at <= %s)
			 AND (l.expire_at IS NULL OR l.expire_at > %s)", $now, $now
		);
		$size = 1000;
		$pages = (int) ceil( $wpdb->get_var( "SELECT COUNT(*) FROM {$landings} l WHERE {$where}" ) / $size );
		if ( null !== $page && (int) $page > $pages ) {
			status_header( 404 );
			return;
		}
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		if ( 'HEAD' === $method ) {
			return;
		}
		$xml = static fn( string $value ): string => htmlspecialchars( $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		if ( $pages > 1 && null === $page ) {
			echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
			for ( $i = 1; $i <= $pages; $i++ ) {
				echo '<sitemap><loc>' . $xml( add_query_arg( 'lp_page', (string) $i, self::sitemap_url() ) ) . '</loc></sitemap>';
			}
			echo '</sitemapindex>';
			return;
		}
		$offset = ( (int) ( $page ?? 1 ) - 1 ) * $size;
		$rows = $wpdb->get_results(
			"SELECT l.slug, l.default_locale, l.seo_json, r.manifest_json FROM {$landings} l
			 LEFT JOIN {$releases} r ON r.id = l.active_release_id AND r.landing_id = l.id
			 WHERE {$where} ORDER BY l.id LIMIT {$size} OFFSET {$offset}"
		);
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
		foreach ( $rows as $row ) {
			$seo = json_decode( (string) $row->seo_json, true );
			$manifest = json_decode( (string) $row->manifest_json, true );
			if ( ! empty( $seo['noindex'] ) || ! empty( $manifest['noindex'] ) ) {
				continue;
			}
			$locales = array_keys( $manifest['locales'] ?? array() );
			$urls = StaticCompiler::locale_urls( Config::landing_url( $row->slug ), $manifest['defaultLocale'] ?? $row->default_locale, $locales );
			foreach ( $urls as $url ) {
				echo '<url><loc>' . $xml( $url ) . '</loc></url>';
			}
		}
		echo '</urlset>';
	}

	private static function is_app_request(): bool {
		if ( ! empty( $_GET[ Config::QUERY_APP ] ) || get_query_var( Config::QUERY_APP ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
		$path = self::request_path();
		return '/app' === $path || str_starts_with( $path, '/app/' );
	}

	private static function detect_landing_slug(): string {
		$raw = '';
		if ( isset( $_GET[ Config::QUERY_LANDING ] ) && is_string( $_GET[ Config::QUERY_LANDING ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$raw = wp_unslash( $_GET[ Config::QUERY_LANDING ] );
		} elseif ( get_query_var( Config::QUERY_LANDING ) ) {
			$raw = (string) get_query_var( Config::QUERY_LANDING );
		} else {
			$path = self::request_path();
			if ( preg_match( '#^/p/([^/]+)/?$#', $path, $m ) ) {
				$raw = rawurldecode( $m[1] );
			}
		}
		return sanitize_title( $raw );
	}

	private static function request_path(): string {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home && str_starts_with( $path, $home ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		return '/' . ltrim( $path, '/' );
	}

	private static function render_saas_app(): void {
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( Account::entry_url( Config::app_url() ) );
			exit;
		}

		$user_id   = get_current_user_id();
		$user      = wp_get_current_user();
		$personal  = Workspaces::ensure_personal( $user_id );
		$all_ws    = Workspaces::for_user( $user_id );
		$active_id = ! empty( $all_ws ) ? (int) $all_ws[0]['id'] : ( ! is_wp_error( $personal ) ? (int) $personal['id'] : 0 );

		$entry = Assets::manifest_entry( 'src/main.ts' );
		if ( ! $entry || empty( $entry['file'] ) ) {
			status_header( 503 );
			wp_die( 'Litheme SaaS 工作台前端尚未构建，请在 aurora-studio 目录运行 npm run build。', '工作台未就绪', array( 'response' => 503 ) );
		}

		$css_files = array();
		$visited   = array();
		$collect_css = static function ( string $key ) use ( &$collect_css, &$css_files, &$visited ): void {
			if ( isset( $visited[ $key ] ) ) {
				return;
			}
			$visited[ $key ] = true;
			$chunk           = Assets::manifest_entry( $key );
			if ( ! $chunk ) {
				return;
			}
			if ( ! empty( $chunk['css'] ) && is_array( $chunk['css'] ) ) {
				foreach ( $chunk['css'] as $c ) {
					$css_files[] = $c;
				}
			}
			if ( ! empty( $chunk['imports'] ) && is_array( $chunk['imports'] ) ) {
				foreach ( $chunk['imports'] as $imp ) {
					$collect_css( (string) $imp );
				}
			}
		};
		foreach ( array( 'src/main.ts', 'src/views/saas/SaasApp.vue', 'src/views/builder/BuilderApp.vue' ) as $chunk_key ) {
			$collect_css( $chunk_key );
		}
		$css_files = array_values( array_unique( $css_files ) );

		$site_logo = trim( (string) Settings::get( 'logo', '' ) );
		$logo_url  = '' !== $site_logo ? $site_logo : ( LITHEME_URI . 'assets/images/litheme-logo.png' );
		$access_check = QuotaGuard::can_create_landings( $user_id );
		$studio_config = array(
			'icons'             => \Litheme\Support\Icons::all(),
			'palette'           => Settings::palette(),
			'userId'            => $user_id,
			'screen'            => 'saas',
			'mode'              => 'landing',
			'themeName'         => get_bloginfo( 'name' ) ?: 'Litheme Studio',
			'logoUrl'           => esc_url_raw( $logo_url ),
			'brandUrl'          => esc_url_raw( home_url( '/' ) ),
			'restUrl'           => esc_url_raw( rest_url( CoreRest::NS . '/' ) ),
			'nonce'             => wp_create_nonce( 'wp_rest' ),
			'pageId'            => 0,
			'previewUrl'        => '',
			'siteUrl'           => esc_url_raw( home_url( '/' ) ),
			'appUrl'            => esc_url_raw( Config::app_url() ),
			'accountUrl'        => esc_url_raw( Account::url() ),
			'walletUrl'         => esc_url_raw( Account::url( 'wallet' ) ),
			'membershipUrl'     => esc_url_raw( Account::url( 'membership' ) ),
			'referralsUrl'      => ( class_exists( \Litheme\Commerce\Referrals::class ) && \Litheme\Commerce\Referrals::enabled() ) ? esc_url_raw( Account::url( 'referrals' ) ) : '',
			'inviteUrl'         => ( class_exists( \Litheme\Commerce\Referrals::class ) && \Litheme\Commerce\Referrals::enabled() ) ? esc_url_raw( \Litheme\Commerce\Referrals::invite_url( $user_id ) ) : '',
			'reviewsUrl'        => current_user_can( 'manage_options' ) ? esc_url_raw( admin_url( 'admin.php?page=lt-saas-reviews' ) ) : '',
			'logoutUrl'         => esc_url_raw( wp_logout_url( home_url( '/' ) ) ),
			'settingsUrl'       => current_user_can( 'edit_theme_options' ) ? esc_url_raw( admin_url( 'admin.php?page=lt-settings' ) ) : '',
			'builderUrl'        => esc_url_raw( Config::app_url() ),
			'pagesUrl'          => esc_url_raw( Config::app_url() ),
			'menusUrl'          => '',
			'editUrl'           => '',
			'canEditTheme'      => false,
			'isPlatformAdmin'   => current_user_can( 'manage_options' ),
			'canCreateLandings' => ! is_wp_error( $access_check ),
			'accessMessage'     => is_wp_error( $access_check ) ? $access_check->get_error_message() : '',
			'reviewRequired'    => Moderation::needs_review( $user_id ),
			'reviewMode'        => Config::review_mode(),
			'paymentsEnabled'   => Config::payments_enabled(),
			'allowZipExport'    => Config::allow_zip_export(),
			'pendingReviews'    => current_user_can( 'manage_options' ) ? Moderation::pending_count() : 0,
			'commissionRate'    => QuotaGuard::commission_rate_for_user( $user_id ),
			'version'           => LITHEME_VERSION,
			'user'              => array(
				'id'     => $user_id,
				'name'   => (string) $user->display_name,
				'email'  => (string) $user->user_email,
				'avatar' => (string) get_avatar_url( $user_id, array( 'size' => 80 ) ),
			),
			'workspaces'        => $all_ws,
			'activeWorkspaceId' => $active_id,
		);

		$lt_saas_entry  = LITHEME_URI . 'assets/build/' . $entry['file'];
		$lt_saas_styles = array_map( static fn( string $f ): string => LITHEME_URI . 'assets/build/' . $f, $css_files );
		$lt_saas_config = $studio_config;

		status_header( 200 );
		require LITHEME_DIR . '/templates/saas-app.php';
	}

	private static function render_landing_preview( int $post_id ): void {
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		$nonce = isset( $_GET['_lt_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_lt_nonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if (
			! is_user_logged_in()
			|| ! wp_verify_nonce( $nonce, 'lt_preview_' . $post_id )
			|| ( ! current_user_can( 'manage_options' ) && ! Landings::can_edit_post( $post_id, get_current_user_id() ) )
		) {
			wp_die( '无权访问此落地页预览。', '预览不可用', array( 'response' => 403 ) );
		}

		$landing = Landings::find_by_post_id( $post_id );
		if ( ! $landing ) {
			wp_die( '落地页不存在。', '未找到', array( 'response' => 404 ) );
		}

		header( "Content-Security-Policy: frame-ancestors 'self'" );
		Preview::force_active( true );

		$lt_landing     = $landing;
		$lt_post_id     = $post_id;
		$lt_locale      = (string) ( $landing['currentVariant']['locale'] ?? $landing['defaultLocale'] ?? 'zh-CN' );
		$lt_variant_key = (string) ( $landing['currentVariant']['variantKey'] ?? 'A' );
		$lt_is_preview  = true;

		status_header( 200 );
		Context::run(
			(int) $landing['workspaceId'],
			true,
			static function () use ( $lt_landing, $lt_post_id, $lt_locale, $lt_variant_key, $lt_is_preview ): void {
				require LITHEME_DIR . '/templates/landing-standalone.php';
			}
		);
	}

	private static function download_leads_csv(): void {
		// Existing export links use GET. Keep search terms and the nonce out of new download URLs.
		$input = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ? $_POST : $_GET;
		$wid   = absint( $input['wid'] ?? 0 );
		$nonce = is_string( $input['_wpnonce'] ?? null ) ? sanitize_text_field( wp_unslash( $input['_wpnonce'] ) ) : '';
		if ( ! is_user_logged_in() || ! wp_verify_nonce( $nonce, 'wp_rest' ) || ! Workspaces::can( $wid, get_current_user_id(), 'viewer' ) ) {
			wp_die( '无权导出线索数据。', '禁止访问', array( 'response' => 403 ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="litheme-leads-' . gmdate( 'Ymd' ) . '.csv"' );
		Leads::download_csv( $wid, array(
			'landingId' => absint( $input['lid'] ?? 0 ),
			'status'    => is_string( $input['status'] ?? null ) ? wp_unslash( $input['status'] ) : '',
			'search'    => is_string( $input['search'] ?? null ) ? wp_unslash( $input['search'] ) : '',
		) );
	}

	private static function download_static_export( int $landing_id ): void {
		$wid   = isset( $_GET['wid'] ) ? absint( $_GET['wid'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! is_user_logged_in() || ! wp_verify_nonce( $nonce, 'wp_rest' ) || ! Workspaces::can( $wid, get_current_user_id(), 'editor' ) ) {
			wp_die( '无权导出该落地页源码包。', '禁止访问', array( 'response' => 403 ) );
		}
		if ( ! current_user_can( 'manage_options' ) && ! Config::allow_zip_export() ) {
			wp_die( '当前站点未开启静态源码包导出。', '禁止访问', array( 'response' => 403 ) );
		}
		$landing = Landings::get( $landing_id, $wid );
		$zip     = StaticCompiler::build_export_zip( $wid, $landing_id );
		if ( is_wp_error( $zip ) || ! $landing ) {
			wp_die( is_wp_error( $zip ) ? $zip->get_error_message() : '导出失败。', '导出错误', array( 'response' => 400 ) );
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $landing['slug'] . '-static.zip' ) . '"' );
		header( 'Content-Length: ' . (string) filesize( $zip ) );
		readfile( $zip ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		@unlink( $zip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	private static function render_public_landing( string $slug ): void {
		$landing = Landings::get_by_slug( $slug );
		if ( ! $landing || empty( $landing['primaryPostId'] ) ) {
			status_header( 404 );
			wp_die( '该落地页不存在或已下线。', '页面不存在', array( 'response' => 404 ) );
		}

		if ( $landing['publishAt'] || $landing['expireAt'] ) {
			nocache_headers();
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			if ( in_array( $landing['availability'], array( 'scheduled', 'expired' ), true ) ) {
				$ended = 'expired' === $landing['availability'];
				$title = $ended ? '活动已结束' : '活动尚未开始';
				header( 'X-Robots-Tag: noindex, nofollow' );
				wp_die(
					'<h1>' . $title . '</h1><p>' . ( $ended ? '感谢关注，本次活动已停止接受报名和订单。' : '请在活动开始后再来。' ) . '</p>',
					$title, array( 'response' => $ended ? 410 : 404 )
				);
			}
		}
		if ( ! empty( $landing['seo']['noindex'] ) || ! get_option( 'blog_public', '1' ) ) {
			header( 'X-Robots-Tag: noindex, nofollow' );
		}
		$can_preview_draft = is_user_logged_in() && ( current_user_can( 'manage_options' ) || Workspaces::can( (int) $landing['workspaceId'], get_current_user_id(), 'viewer' ) );
		if ( 'published' !== $landing['status'] && ! $can_preview_draft ) {
			status_header( 404 );
			wp_die( '该落地页尚未发布。', '页面未发布', array( 'response' => 404 ) );
		}
		if ( 'published' !== $landing['status'] ) {
			nocache_headers();
		}

		$req_lang = isset( $_GET['lang'] ) && is_string( $_GET['lang'] ) ? sanitize_text_field( wp_unslash( $_GET['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// Fast path: serve precompiled static release directly (including A/B split, promoted winners, and multi-locale).
		if ( 'published' === $landing['status'] ) {
			$release = StaticCompiler::release_manifest( $landing );
			$locales = is_array( $release['manifest']['locales'] ?? null ) ? $release['manifest']['locales'] : array();
			if ( $release && ! empty( $locales ) ) {
				$default_locale = (string) ( $release['manifest']['defaultLocale'] ?? $landing['defaultLocale'] );
				$locale         = self::resolve_locale( $req_lang, array_keys( $locales ), $default_locale );
				$raw_variants   = is_array( $locales[ $locale ]['variants'] ?? null ) ? $locales[ $locale ]['variants'] : array();
				if ( ! empty( $raw_variants ) ) {
					$chosen = self::pick_variant( $landing, $raw_variants );
					$static = StaticCompiler::release_file( $release, (string) ( $chosen['path'] ?? '' ) );
					if ( $static ) {
						status_header( 200 );
						header( 'Content-Type: text/html; charset=utf-8' );
						header( 'X-Litheme-Static: HIT' );
						header( 'X-Litheme-Release: ' . (int) $release['versionNo'] );
						header( 'X-Litheme-Locale: ' . $locale );
						header( 'X-Litheme-Variant: ' . (string) $chosen['key'] );
						if ( ! empty( $chosen['splitting'] ) ) {
							nocache_headers();
							header( 'Vary: Cookie' );
						}
						if ( ! empty( $chosen['setCookie'] ) && ! empty( $chosen['cookieName'] ) ) {
							self::set_ab_cookie( (string) $chosen['cookieName'], (string) $chosen['key'] );
						}
						readfile( $static ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
						return;
					}
				}
			}
		}

		// A missing release must not expose an editable, possibly rejected tree.
		if ( 'published' === $landing['status'] && $landing['activeReleaseId'] ) {
			nocache_headers();
			wp_die( '已发布的页面暂时不可用，请稍后重试。', '页面暂时不可用', array( 'response' => 503 ) );
		}

		// Dynamic fallback path (draft preview or uncompiled release): resolve locale & variant identically.
		$by_locale = array();
		foreach ( $landing['variants'] as $v ) {
			if ( 'active' !== ( $v['status'] ?? 'active' ) ) {
				continue;
			}
			$by_locale[ (string) $v['locale'] ][] = array(
				'key'       => (string) $v['variantKey'],
				'weight'    => (int) $v['trafficWeight'],
				'isControl' => ! empty( $v['isControl'] ),
				'wpPostId'  => (int) $v['wpPostId'],
			);
		}
		if ( empty( $by_locale ) ) {
			foreach ( $landing['variants'] as $v ) {
				$by_locale[ (string) $v['locale'] ][] = array(
					'key'       => (string) $v['variantKey'],
					'weight'    => (int) $v['trafficWeight'],
					'isControl' => ! empty( $v['isControl'] ),
					'wpPostId'  => (int) $v['wpPostId'],
				);
			}
		}

		$locale         = ! empty( $by_locale )
			? self::resolve_locale( $req_lang, array_keys( $by_locale ), (string) $landing['defaultLocale'] )
			: (string) $landing['defaultLocale'];
		$chosen         = ! empty( $by_locale[ $locale ] )
			? self::pick_variant( $landing, $by_locale[ $locale ] )
			: array( 'key' => 'A', 'wpPostId' => (int) $landing['primaryPostId'], 'setCookie' => false, 'splitting' => false );
		$lt_landing     = $landing;
		$lt_post_id     = (int) ( $chosen['wpPostId'] ?: $landing['primaryPostId'] );
		$lt_locale      = $locale;
		$lt_variant_key = (string) ( $chosen['key'] ?: 'A' );
		$lt_is_preview  = false;

		status_header( 200 );
		header( 'X-Litheme-Static: MISS' );
		header( 'X-Litheme-Locale: ' . $lt_locale );
		header( 'X-Litheme-Variant: ' . $lt_variant_key );
		if ( 'published' === $landing['status'] && ! empty( $chosen['splitting'] ) ) {
			nocache_headers();
			header( 'Vary: Cookie' );
			if ( ! empty( $chosen['setCookie'] ) && ! empty( $chosen['cookieName'] ) ) {
				self::set_ab_cookie( (string) $chosen['cookieName'], $lt_variant_key );
			}
		}
		Context::run(
			(int) $landing['workspaceId'],
			true,
			static function () use ( $lt_landing, $lt_post_id, $lt_locale, $lt_variant_key, $lt_is_preview ): void {
				require LITHEME_DIR . '/templates/landing-standalone.php';
			}
		);
	}

	private static function resolve_locale( string $requested, array $available, string $default ): string {
		if ( empty( $available ) ) {
			return '' !== $default ? $default : 'zh-CN';
		}
		if ( '' !== $requested ) {
			if ( in_array( $requested, $available, true ) ) {
				return $requested;
			}
			$needle = strtolower( str_replace( '_', '-', $requested ) );
			foreach ( $available as $loc ) {
				if ( strtolower( (string) $loc ) === $needle ) {
					return (string) $loc;
				}
			}
			$prefix = explode( '-', $needle )[0];
			if ( '' !== $prefix ) {
				foreach ( $available as $loc ) {
					if ( str_starts_with( strtolower( (string) $loc ), $prefix . '-' ) || strtolower( (string) $loc ) === $prefix ) {
						return (string) $loc;
					}
				}
			}
		}
		return in_array( $default, $available, true ) ? $default : (string) $available[0];
	}

	/**
	 * Select an active variant with bot pinning, sticky cookie and weighted random split.
	 *
	 * @param array<int,array> $variants
	 */
	private static function pick_variant( array $landing, array $variants ): array {
		$control = $variants[0];
		foreach ( $variants as $v ) {
			if ( ! empty( $v['isControl'] ) ) {
				$control = $v;
				break;
			}
		}

		$cookie_name = '__lt_ab_' . substr( str_replace( '-', '', (string) ( $landing['uuid'] ?? '' ) ), 0, 12 );

		// Optional explicit preview override (?lt_variant=B) without mutating visitor stickiness.
		$override = isset( $_GET['lt_variant'] ) && is_string( $_GET['lt_variant'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_GET['lt_variant'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $override ) {
			foreach ( $variants as $v ) {
				if ( strtoupper( (string) ( $v['key'] ?? '' ) ) === $override ) {
					return $v + array( 'setCookie' => false, 'splitting' => count( $variants ) > 1, 'cookieName' => $cookie_name );
				}
			}
		}

		if ( count( $variants ) <= 1 ) {
			return $control + array( 'setCookie' => false, 'splitting' => false, 'cookieName' => $cookie_name );
		}

		$ua = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' );
		if ( '' !== $ua && preg_match( self::BOT_UA, $ua ) ) {
			return $control + array( 'setCookie' => false, 'splitting' => true, 'cookieName' => $cookie_name );
		}

		$existing = isset( $_COOKIE[ $cookie_name ] ) && is_string( $_COOKIE[ $cookie_name ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $cookie_name ] ) ) : '';
		if ( '' !== $existing ) {
			foreach ( $variants as $v ) {
				if ( (string) ( $v['key'] ?? '' ) === $existing ) {
					return $v + array( 'setCookie' => false, 'splitting' => true, 'cookieName' => $cookie_name );
				}
			}
		}

		$total = 0;
		foreach ( $variants as $v ) {
			$total += max( 0, (int) ( $v['weight'] ?? 0 ) );
		}
		if ( $total <= 0 ) {
			return $control + array( 'setCookie' => true, 'splitting' => true, 'cookieName' => $cookie_name );
		}

		$roll = random_int( 1, $total );
		foreach ( $variants as $v ) {
			$roll -= max( 0, (int) ( $v['weight'] ?? 0 ) );
			if ( $roll <= 0 ) {
				return $v + array( 'setCookie' => true, 'splitting' => true, 'cookieName' => $cookie_name );
			}
		}

		return $control + array( 'setCookie' => true, 'splitting' => true, 'cookieName' => $cookie_name );
	}

	private static function set_ab_cookie( string $name, string $value ): void {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			$name,
			$value,
			array(
				'expires'  => time() + 30 * DAY_IN_SECONDS,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			)
		);
	}
}
