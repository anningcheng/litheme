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

	public static function boot(): void {
		if ( ! Config::enabled() ) {
			return;
		}
		add_action( 'init', array( self::class, 'register_rewrites' ), 8 );
		add_filter( 'query_vars', array( self::class, 'query_vars' ) );
		add_action( 'template_redirect', array( self::class, 'dispatch' ), -2 );
		add_action( 'admin_init', array( self::class, 'guard_wp_admin' ), 1 );
		add_filter( 'show_admin_bar', array( self::class, 'hide_admin_bar_for_tenants' ), 20 );
	}

	public static function register_rewrites(): void {
		add_rewrite_rule( '^app(?:/.*)?$', 'index.php?' . Config::QUERY_APP . '=1', 'top' );
		add_rewrite_rule( '^p/([a-zA-Z0-9_-]+)/?$', 'index.php?' . Config::QUERY_LANDING . '=$matches[1]', 'top' );
	}

	public static function query_vars( array $vars ): array {
		$vars[] = Config::QUERY_APP;
		$vars[] = Config::QUERY_LANDING;
		$vars[] = Config::QUERY_PREVIEW;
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
			wp_safe_redirect( Config::app_url() );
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

		// 3. Public Standalone Landing Page (/p/{slug} or ?lt_lp={slug})
		$slug = self::detect_landing_slug();
		if ( '' !== $slug ) {
			self::render_public_landing( $slug );
			exit;
		}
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

		$studio_config = array(
			'icons'             => \Litheme\Support\Icons::all(),
			'palette'           => Settings::palette(),
			'userId'            => $user_id,
			'screen'            => 'saas',
			'mode'              => 'landing',
			'themeName'         => get_bloginfo( 'name' ) ?: 'Litheme Studio',
			'logoUrl'           => esc_url_raw( LITHEME_URI . 'assets/images/litheme-logo.png' ),
			'brandUrl'          => esc_url_raw( Config::app_url() ),
			'restUrl'           => esc_url_raw( rest_url( CoreRest::NS . '/' ) ),
			'nonce'             => wp_create_nonce( 'wp_rest' ),
			'pageId'            => 0,
			'previewUrl'        => '',
			'siteUrl'           => esc_url_raw( home_url( '/' ) ),
			'appUrl'            => esc_url_raw( Config::app_url() ),
			'accountUrl'        => esc_url_raw( Account::url() ),
			'logoutUrl'         => esc_url_raw( wp_logout_url( home_url( '/' ) ) ),
			'settingsUrl'       => current_user_can( 'edit_theme_options' ) ? esc_url_raw( admin_url( 'admin.php?page=lt-settings' ) ) : '',
			'builderUrl'        => esc_url_raw( Config::app_url() ),
			'pagesUrl'          => esc_url_raw( Config::app_url() ),
			'menusUrl'          => '',
			'editUrl'           => '',
			'canEditTheme'      => false,
			'isPlatformAdmin'   => current_user_can( 'manage_options' ),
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
			|| ! Landings::can_edit_post( $post_id, get_current_user_id() )
		) {
			wp_die( '无权访问此落地页预览。', '预览不可用', array( 'response' => 403 ) );
		}

		$landing = Landings::find_by_post_id( $post_id );
		if ( ! $landing ) {
			wp_die( '落地页不存在。', '未找到', array( 'response' => 404 ) );
		}

		header( "Content-Security-Policy: frame-ancestors 'self'" );
		Preview::force_active( true );

		$lt_landing    = $landing;
		$lt_post_id    = $post_id;
		$lt_is_preview = true;

		status_header( 200 );
		Context::run(
			(int) $landing['workspaceId'],
			true,
			static function () use ( $lt_landing, $lt_post_id, $lt_is_preview ): void {
				require LITHEME_DIR . '/templates/landing-standalone.php';
			}
		);
	}

	private static function download_leads_csv(): void {
		$wid   = isset( $_GET['wid'] ) ? absint( $_GET['wid'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$lid   = isset( $_GET['lid'] ) ? absint( $_GET['lid'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! is_user_logged_in() || ! wp_verify_nonce( $nonce, 'wp_rest' ) || ! Workspaces::can( $wid, get_current_user_id(), 'viewer' ) ) {
			wp_die( '无权导出线索数据。', '禁止访问', array( 'response' => 403 ) );
		}
		$csv = Leads::build_csv( $wid, $lid );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="litheme-leads-' . gmdate( 'Ymd' ) . '.csv"' );
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download.
	}

	private static function download_static_export( int $landing_id ): void {
		$wid   = isset( $_GET['wid'] ) ? absint( $_GET['wid'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! is_user_logged_in() || ! wp_verify_nonce( $nonce, 'wp_rest' ) || ! Workspaces::can( $wid, get_current_user_id(), 'editor' ) ) {
			wp_die( '无权导出该落地页源码包。', '禁止访问', array( 'response' => 403 ) );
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

		$can_preview_draft = is_user_logged_in() && Workspaces::can( (int) $landing['workspaceId'], get_current_user_id(), 'viewer' );
		if ( 'published' !== $landing['status'] && ! $can_preview_draft ) {
			status_header( 404 );
			wp_die( '该落地页尚未发布。', '页面未发布', array( 'response' => 404 ) );
		}

		// Fast path: serve precompiled static release directly when published & no A/B split active.
		if ( 'published' === $landing['status'] && empty( $landing['abEnabled'] ) ) {
			$locale = isset( $_GET['lang'] ) && is_string( $_GET['lang'] ) ? sanitize_text_field( wp_unslash( $_GET['lang'] ) ) : (string) $landing['defaultLocale']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$static = StaticCompiler::local_static_file( $landing, $locale, 'A' );
			if ( $static ) {
				status_header( 200 );
				header( 'Content-Type: text/html; charset=utf-8' );
				header( 'X-Litheme-Static: HIT' );
				readfile( $static ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
				return;
			}
		}

		$lt_landing    = $landing;
		$lt_post_id    = (int) $landing['primaryPostId'];
		$lt_is_preview = false;

		status_header( 200 );
		Context::run(
			(int) $landing['workspaceId'],
			true,
			static function () use ( $lt_landing, $lt_post_id, $lt_is_preview ): void {
				require LITHEME_DIR . '/templates/landing-standalone.php';
			}
		);
	}
}
