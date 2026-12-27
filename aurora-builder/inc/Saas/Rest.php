<?php
/**
 * REST API endpoints for the SaaS Landing Page Platform.
 *
 * Namespace: litheme/v1/saas/*
 * Every workspace-scoped route enforces Workspaces::can() RBAC before touching data.
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use Litheme\Core\Rest as CoreRest;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class Rest {

	public static function boot(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	public static function register_routes(): void {
		$ns = CoreRest::NS;
		register_rest_route(
			$ns,
			'/saas/admin/readiness',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( self::class, 'require_admin' ),
				'callback'            => array( Config::class, 'readiness' ),
			)
		);
		if ( ! Config::enabled() ) {
			return;
		}

		// Workspaces
		register_rest_route(
			$ns,
			'/saas/workspaces',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => array( self::class, 'require_login' ),
					'callback'            => array( self::class, 'list_workspaces' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => array( self::class, 'require_login' ),
					'callback'            => array( self::class, 'create_workspace' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => self::guard( 'viewer' ),
					'callback'            => array( self::class, 'get_workspace' ),
				),
				array(
					'methods'             => 'PATCH',
					'permission_callback' => self::guard( 'admin' ),
					'callback'            => array( self::class, 'update_workspace' ),
				),
			)
		);

		// Workspace members
		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/members',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => self::guard( 'viewer' ),
					'callback'            => array( self::class, 'list_members' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => self::guard( 'admin' ),
					'callback'            => array( self::class, 'add_member' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/members/(?P<mid>\d+)',
			array(
				'methods'             => 'DELETE',
				'permission_callback' => self::guard( 'admin' ),
				'callback'            => array( self::class, 'remove_member' ),
			)
		);

		// Landings
		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/landings',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => self::guard( 'viewer' ),
					'callback'            => array( self::class, 'list_landings' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => self::guard( 'editor' ),
					'callback'            => array( self::class, 'create_landing' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/landings/(?P<lid>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => self::guard( 'viewer' ),
					'callback'            => array( self::class, 'get_landing' ),
				),
				array(
					'methods'             => 'PATCH',
					'permission_callback' => self::guard( 'editor' ),
					'callback'            => array( self::class, 'update_landing' ),
				),
				array(
					'methods'             => 'DELETE',
					'permission_callback' => self::guard( 'editor' ),
					'callback'            => array( self::class, 'delete_landing' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/landings/(?P<lid>\d+)/duplicate',
			array(
				'methods'             => 'POST',
				'permission_callback' => self::guard( 'editor' ),
				'callback'            => array( self::class, 'duplicate_landing' ),
			)
		);

		// Static releases & rollback
		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/landings/(?P<lid>\d+)/releases',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => self::guard( 'viewer' ),
					'callback'            => array( self::class, 'list_releases' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => self::guard( 'editor' ),
					'callback'            => array( self::class, 'publish_release' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/landings/(?P<lid>\d+)/releases/(?P<rid>\d+)/rollback',
			array(
				'methods'             => 'POST',
				'permission_callback' => self::guard( 'editor' ),
				'callback'            => array( self::class, 'rollback_release' ),
			)
		);

		// AI Native Engine
		register_rest_route(
			$ns,
			'/saas/ai/catalog',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( self::class, 'require_login' ),
				'callback'            => array( self::class, 'ai_catalog' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/ai/generate',
			array(
				'methods'             => 'POST',
				'permission_callback' => self::guard( 'editor' ),
				'callback'            => array( self::class, 'ai_generate' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/ai/rewrite',
			array(
				'methods'             => 'POST',
				'permission_callback' => self::guard( 'editor' ),
				'callback'            => array( self::class, 'ai_rewrite' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/ai/tokens',
			array(
				'methods'             => 'POST',
				'permission_callback' => self::guard( 'editor' ),
				'callback'            => array( self::class, 'ai_tokens' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/ai/translate',
			array(
				'methods'             => 'POST',
				'permission_callback' => self::guard( 'editor' ),
				'callback'            => array( self::class, 'ai_translate' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/ai/ledger',
			array(
				'methods'             => 'GET',
				'permission_callback' => self::guard( 'viewer' ),
				'callback'            => array( self::class, 'ai_ledger' ),
			)
		);

		// Leads CRM & Webhooks
		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/leads',
			array(
				'methods'             => 'GET',
				'permission_callback' => self::guard( 'viewer' ),
				'callback'            => array( self::class, 'list_leads' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/leads/(?P<lead_id>\d+)',
			array(
				array(
					'methods'             => 'PATCH',
					'permission_callback' => self::guard( 'editor' ),
					'callback'            => array( self::class, 'update_lead' ),
				),
				array(
					'methods'             => 'DELETE',
					'permission_callback' => self::guard( 'editor' ),
					'callback'            => array( self::class, 'delete_lead' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/webhooks',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => self::guard( 'viewer' ),
					'callback'            => array( self::class, 'list_webhooks' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => self::guard( 'admin' ),
					'callback'            => array( self::class, 'create_webhook' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/webhooks/(?P<wh_id>\d+)',
			array(
				'methods'             => 'DELETE',
				'permission_callback' => self::guard( 'admin' ),
				'callback'            => array( self::class, 'delete_webhook' ),
			)
		);

		// First-party Growth Analytics
		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/analytics',
			array(
				'methods'             => 'GET',
				'permission_callback' => self::guard( 'viewer' ),
				'callback'            => array( self::class, 'get_analytics' ),
			)
		);

		// A/B Testing & Variants
		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/landings/(?P<lid>\d+)/ab',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => self::guard( 'viewer' ),
					'callback'            => array( self::class, 'get_ab_report' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => self::guard( 'editor' ),
					'callback'            => array( self::class, 'create_ab_variant' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/landings/(?P<lid>\d+)/ab/(?P<vid>\d+)/promote',
			array(
				'methods'             => 'POST',
				'permission_callback' => self::guard( 'editor' ),
				'callback'            => array( self::class, 'promote_ab_winner' ),
			)
		);

		// Creator Earnings & Settlements
		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/earnings',
			array(
				'methods'             => 'GET',
				'permission_callback' => self::guard( 'viewer' ),
				'callback'            => array( self::class, 'get_earnings' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/earnings/statement',
			array(
				'methods'             => 'GET',
				'permission_callback' => self::guard( 'owner' ),
				'callback'            => array( self::class, 'earnings_statement' ),
			)
		);

		// Platform Admin Moderation Queue
		register_rest_route(
			$ns,
			'/saas/admin/reviews',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( self::class, 'require_admin' ),
				'callback'            => array( self::class, 'admin_list_reviews' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/admin/reviews/(?P<lid>\d+)/(?P<decision>approve|reject|ban)',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( self::class, 'require_admin' ),
				'callback'            => array( self::class, 'admin_decide_review' ),
			)
		);

		// Public Lead Capture, In-Page Checkout & Beacon Telemetry
		register_rest_route(
			$ns,
			'/public/payment-methods',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( self::class, 'public_payment_methods' ),
			)
		);

		register_rest_route(
			$ns,
			'/public/landing-orders',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => array( self::class, 'public_create_landing_order' ),
			)
		);

		register_rest_route(
			$ns,
			'/public/leads',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => array( self::class, 'public_submit_lead' ),
			)
		);

		register_rest_route(
			$ns,
			'/public/beacon',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => array( self::class, 'public_beacon' ),
			)
		);

		// Template library
		register_rest_route(
			$ns,
			'/saas/templates/from-landing',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( self::class, 'require_admin' ),
				'callback'            => array( self::class, 'save_template' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/templates',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( self::class, 'require_login' ),
				'callback'            => array( self::class, 'list_templates' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/templates/(?P<tid>\d+)/preview',
			array(
				'methods'             => 'GET',
				'permission_callback' => self::guard( 'viewer' ),
				'callback'            => array( self::class, 'preview_template' ),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/landings/from-template',
			array(
				'methods'             => 'POST',
				'permission_callback' => self::guard( 'editor' ),
				'callback'            => array( self::class, 'clone_template' ),
			)
		);

		// Tenant-isolated Media Vault
		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/media',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => self::guard( 'viewer' ),
					'callback'            => array( self::class, 'list_media' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => self::guard( 'editor' ),
					'callback'            => array( self::class, 'upload_media' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/saas/workspaces/(?P<wid>\d+)/media/(?P<mid>\d+)',
			array(
				'methods'             => 'DELETE',
				'permission_callback' => self::guard( 'editor' ),
				'callback'            => array( self::class, 'delete_media' ),
			)
		);
	}

	public static function require_login(): true|WP_Error {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'lt_unauthorized', '请先登录。', array( 'status' => 401 ) );
		}
		return true;
	}

	public static function require_admin(): true|WP_Error {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'lt_unauthorized', '请先登录。', array( 'status' => 401 ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'lt_forbidden', '需要管理员权限。', array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Build a workspace RBAC permission callback.
	 *
	 * @return callable(WP_REST_Request): (true|WP_Error)
	 */
	private static function guard( string $min_role ): callable {
		return static function ( WP_REST_Request $request ) use ( $min_role ): true|WP_Error {
			if ( ! is_user_logged_in() ) {
				return new WP_Error( 'lt_unauthorized', '请先登录。', array( 'status' => 401 ) );
			}
			$wid = (int) $request['wid'];
			if ( $wid <= 0 || ! Workspaces::can( $wid, get_current_user_id(), $min_role ) ) {
				return new WP_Error( 'lt_workspace_forbidden', '你没有权限访问该工作空间。', array( 'status' => 403 ) );
			}
			Context::set_workspace( $wid );
			Context::set_landing_mode( true );
			return true;
		};
	}

	public static function list_workspaces(): WP_REST_Response {
		$uid = get_current_user_id();
		Workspaces::ensure_personal( $uid );
		return new WP_REST_Response( array( 'items' => Workspaces::for_user( $uid ) ), 200 );
	}

	public static function create_workspace( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();
		$res    = Workspaces::create(
			get_current_user_id(),
			(string) ( $params['name'] ?? '' ),
			(string) ( $params['defaultLocale'] ?? 'zh-CN' ),
			(string) ( $params['region'] ?? 'global' )
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( array( 'item' => $res ), 201 );
	}

	public static function get_workspace( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ws = Workspaces::get( (int) $request['wid'], get_current_user_id() );
		if ( ! $ws ) {
			return new WP_Error( 'lt_workspace_not_found', '工作空间不存在。', array( 'status' => 404 ) );
		}
		return new WP_REST_Response( array( 'item' => $ws ), 200 );
	}

	public static function update_workspace( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();
		$res    = Workspaces::update( (int) $request['wid'], $params, get_current_user_id() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( array( 'item' => $res ), 200 );
	}

	public static function list_members( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( array( 'items' => Workspaces::members( (int) $request['wid'] ) ), 200 );
	}

	public static function add_member( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();
		$res    = Workspaces::add_member(
			(int) $request['wid'],
			(string) ( $params['email'] ?? '' ),
			(string) ( $params['role'] ?? 'editor' )
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( $res, 201 );
	}

	public static function remove_member( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$res = Workspaces::remove_member( (int) $request['wid'], (int) $request['mid'] );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( array( 'deleted' => true ), 200 );
	}

	public static function list_landings( WP_REST_Request $request ): WP_REST_Response {
		$wid    = (int) $request['wid'];
		if ( 'options' === $request->get_param( 'fields' ) ) {
			return new WP_REST_Response( array( 'items' => Landings::options( $wid ) ), 200 );
		}
		$search = is_string( $request->get_param( 'search' ) ) ? (string) $request->get_param( 'search' ) : '';
		$status = is_string( $request->get_param( 'status' ) ) ? (string) $request->get_param( 'status' ) : '';
		return new WP_REST_Response(
			Landings::list_for_workspace( $wid, $search, $status, (int) ( $request->get_param( 'limit' ) ?? 200 ), (int) $request->get_param( 'offset' ) ),
			200
		);
	}

	public static function create_landing( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();
		$res    = Landings::create( (int) $request['wid'], get_current_user_id(), $params );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( array( 'item' => $res ), 201 );
	}

	public static function get_landing( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$item = Landings::get( (int) $request['lid'], (int) $request['wid'] );
		if ( ! $item ) {
			return new WP_Error( 'lt_landing_not_found', '落地页不存在。', array( 'status' => 404 ) );
		}
		return new WP_REST_Response( array( 'item' => $item ), 200 );
	}

	public static function update_landing( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();
		$res    = Landings::update( (int) $request['wid'], (int) $request['lid'], $params );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( array( 'item' => $res ), 200 );
	}

	public static function delete_landing( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ok = Landings::delete( (int) $request['wid'], (int) $request['lid'] );
		if ( ! $ok ) {
			return new WP_Error( 'lt_landing_not_found', '落地页不存在。', array( 'status' => 404 ) );
		}
		return new WP_REST_Response( array( 'deleted' => true ), 200 );
	}

	public static function duplicate_landing( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$res = Landings::duplicate( (int) $request['wid'], (int) $request['lid'], get_current_user_id() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( array( 'item' => $res ), 201 );
	}

	public static function list_releases( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response(
			array( 'items' => StaticCompiler::list_releases( (int) $request['wid'], (int) $request['lid'] ) ),
			200
		);
	}

	public static function publish_release( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$res = Moderation::submit_or_publish( (int) $request['wid'], (int) $request['lid'], get_current_user_id() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = ! empty( $res['submittedForReview'] ) ? 202 : 201;
		return new WP_REST_Response( array( 'item' => $res ), $code );
	}

	public static function rollback_release( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$res = StaticCompiler::rollback( (int) $request['wid'], (int) $request['lid'], (int) $request['rid'] );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( $res, 200 );
	}

	public static function ai_catalog(): WP_REST_Response {
		return new WP_REST_Response( array( 'items' => AiService::compact_catalog() ), 200 );
	}

	public static function ai_generate( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$p   = $request->get_json_params();
		$p   = is_array( $p ) ? $p : array();
		$res = AiService::generate_page(
			(int) $request['wid'],
			get_current_user_id(),
			(string) ( $p['prompt'] ?? '' ),
			(string) ( $p['industry'] ?? 'SaaS' ),
			(string) ( $p['locale'] ?? 'zh-CN' ),
			(string) ( $p['tone'] ?? 'professional' ),
			(int) ( $p['landingId'] ?? 0 )
		);
		return is_wp_error( $res ) ? $res : new WP_REST_Response( $res, 200 );
	}

	public static function ai_rewrite( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$p   = $request->get_json_params();
		$p   = is_array( $p ) ? $p : array();
		$res = AiService::rewrite_node(
			(int) $request['wid'],
			get_current_user_id(),
			is_array( $p['node'] ?? null ) ? $p['node'] : array(),
			(string) ( $p['goal'] ?? 'more_conversion' ),
			(string) ( $p['locale'] ?? 'zh-CN' ),
			(int) ( $p['landingId'] ?? 0 )
		);
		return is_wp_error( $res ) ? $res : new WP_REST_Response( $res, 200 );
	}

	public static function ai_tokens( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$p   = $request->get_json_params();
		$p   = is_array( $p ) ? $p : array();
		$res = AiService::generate_tokens(
			(int) $request['wid'],
			get_current_user_id(),
			(string) ( $p['brandDesc'] ?? '' ),
			(string) ( $p['baseColor'] ?? '' ),
			(int) ( $p['landingId'] ?? 0 )
		);
		return is_wp_error( $res ) ? $res : new WP_REST_Response( $res, 200 );
	}

	public static function ai_translate( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$p   = $request->get_json_params();
		$p   = is_array( $p ) ? $p : array();
		$res = AiService::translate_landing(
			(int) $request['wid'],
			get_current_user_id(),
			(int) ( $p['landingId'] ?? 0 ),
			(string) ( $p['targetLocale'] ?? 'en-US' )
		);
		return is_wp_error( $res ) ? $res : new WP_REST_Response( $res, 200 );
	}

	public static function ai_ledger( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( array( 'items' => AiService::ledger( (int) $request['wid'] ) ), 200 );
	}

	public static function list_leads( WP_REST_Request $request ): WP_REST_Response {
		$res = Leads::list_for_workspace(
			(int) $request['wid'],
			array(
				'landingId' => $request->get_param( 'landingId' ),
				'status'    => $request->get_param( 'status' ),
				'search'    => $request->get_param( 'search' ),
				'limit'     => $request->get_param( 'limit' ) ?: 50,
				'offset'    => $request->get_param( 'offset' ) ?: 0,
			)
		);
		return new WP_REST_Response( $res, 200 );
	}

	public static function update_lead( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$p   = $request->get_json_params();
		$res = Leads::update( (int) $request['wid'], (int) $request['lead_id'], is_array( $p ) ? $p : array() );
		return is_wp_error( $res ) ? $res : new WP_REST_Response( array( 'item' => $res ), 200 );
	}

	public static function delete_lead( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ok = Leads::delete( (int) $request['wid'], (int) $request['lead_id'] );
		return $ok ? new WP_REST_Response( array( 'deleted' => true ), 200 ) : new WP_Error( 'lt_lead_not_found', '线索不存在。', array( 'status' => 404 ) );
	}

	public static function list_webhooks( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( array( 'items' => Webhooks::list_for_workspace( (int) $request['wid'] ) ), 200 );
	}

	public static function create_webhook( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$p   = $request->get_json_params();
		$res = Webhooks::create( (int) $request['wid'], is_array( $p ) ? $p : array() );
		return is_wp_error( $res ) ? $res : new WP_REST_Response( array( 'item' => $res ), 201 );
	}

	public static function delete_webhook( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ok = Webhooks::delete( (int) $request['wid'], (int) $request['wh_id'] );
		return $ok ? new WP_REST_Response( array( 'deleted' => true ), 200 ) : new WP_Error( 'lt_webhook_not_found', '通知规则不存在。', array( 'status' => 404 ) );
	}

	public static function get_analytics( WP_REST_Request $request ): WP_REST_Response {
		$data = Analytics::summary(
			(int) $request['wid'],
			absint( $request->get_param( 'landingId' ) ?: 0 ),
			(int) ( $request->get_param( 'days' ) ?: 30 )
		);
		return new WP_REST_Response( $data, 200 );
	}

	public static function get_ab_report( WP_REST_Request $request ): WP_REST_Response {
		$days = (int) ( $request->get_param( 'days' ) ?: 30 );
		return new WP_REST_Response( Variants::ab_report( (int) $request['wid'], (int) $request['lid'], $days ), 200 );
	}

	public static function create_ab_variant( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$p   = $request->get_json_params();
		$p   = is_array( $p ) ? $p : array();
		$res = Variants::create_ab_variant(
			(int) $request['wid'],
			(int) $request['lid'],
			get_current_user_id(),
			(string) ( $p['locale'] ?? '' ),
			(string) ( $p['label'] ?? '' )
		);
		return is_wp_error( $res ) ? $res : new WP_REST_Response( $res, 201 );
	}

	public static function promote_ab_winner( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$res = Variants::promote_winner( (int) $request['wid'], (int) $request['lid'], (int) $request['vid'], get_current_user_id() );
		return is_wp_error( $res ) ? $res : new WP_REST_Response( $res, 200 );
	}

	public static function get_earnings( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( Settlements::overview( (int) $request['wid'], get_current_user_id() ), 200 );
	}

	public static function earnings_statement( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$month = $request->get_param( 'month' );
		if ( ! is_string( $month ) || ! preg_match( '/^20\d{2}-(0[1-9]|1[0-2])$/D', $month ) ) {
			return new WP_Error( 'lt_bad_month', '请按 YYYY-MM 选择对账月份。', array( 'status' => 400 ) );
		}
		$csv = Settlements::monthly_statement( (int) $request['wid'], $month );
		return is_wp_error( $csv ) ? $csv : new WP_REST_Response( array( 'csv' => $csv ), 200, array( 'Cache-Control' => 'private, no-store' ) );
	}

	public static function admin_list_reviews( WP_REST_Request $request ): WP_REST_Response {
		$filter = is_string( $request->get_param( 'filter' ) ) ? sanitize_key( (string) $request->get_param( 'filter' ) ) : 'pending';
		return new WP_REST_Response( array(
			'items'         => Moderation::list_queue( $filter ),
			'pendingCount'  => Moderation::pending_count(),
			'reasonOptions' => Moderation::REJECTION_REASONS,
		), 200 );
	}

	public static function admin_decide_review( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$p        = $request->get_json_params();
		$note     = is_string( $p['note'] ?? null ) ? $p['note'] : '';
		$lid      = (int) $request['lid'];
		$uid      = get_current_user_id();
		$decision = (string) $request['decision'];
		$res      = match ( $decision ) {
			'approve' => Moderation::approve( $lid, $uid, $note, $p['pendingReviewId'] ?? null ),
			'reject'  => Moderation::reject( $lid, $uid, $note ),
			'ban'     => Moderation::ban( $lid, $uid, $note ),
			default   => new WP_Error( 'invalid_decision', '无效操作。', array( 'status' => 400 ) ),
		};
		return is_wp_error( $res ) ? $res : new WP_REST_Response( $res, 200 );
	}

	public static function check_public_rate_limit( string $bucket, int $max_hits, int $window = 60 ): ?WP_Error {
		$ip  = (string) ( $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0' );
		$key = 'lt_pub_rl_' . $bucket . '_' . substr( hash( 'sha256', wp_salt( 'nonce' ) . '|' . $ip ), 0, 16 );
		$cnt = (int) get_transient( $key );
		if ( $cnt >= $max_hits ) {
			return new WP_Error( 'lt_rate_limited', '请求过于频繁，请稍后再试。', array( 'status' => 429 ) );
		}
		set_transient( $key, $cnt + 1, $window );
		return null;
	}

	public static function public_payment_methods(): WP_REST_Response {
		return new WP_REST_Response( Settlements::available_payment_methods(), 200 );
	}

	public static function public_create_landing_order( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limited = self::check_public_rate_limit( 'order', 15, 60 );
		if ( $limited ) {
			return $limited;
		}
		$p   = $request->get_json_params();
		$res = Settlements::create_public_order( is_array( $p ) ? $p : array() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( $res, 201 );
	}

	public static function public_submit_lead( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limited = self::check_public_rate_limit( 'lead', 20, 60 );
		if ( $limited ) {
			return $limited;
		}
		$p   = $request->get_json_params();
		$res = Leads::submit_public( is_array( $p ) ? $p : array() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$resp = new WP_REST_Response( $res, 201 );
		$resp->header( 'Access-Control-Allow-Origin', '*' );
		return $resp;
	}

	public static function public_beacon( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$limited = self::check_public_rate_limit( 'beacon', 120, 60 );
		if ( $limited ) {
			return $limited;
		}
		$p = $request->get_json_params();
		if ( ! is_array( $p ) ) {
			$p = json_decode( (string) $request->get_body(), true );
		}
		Analytics::record_beacon( is_array( $p ) ? $p : array() );
		$resp = new WP_REST_Response( array( 'ok' => true ), 202 );
		$resp->header( 'Access-Control-Allow-Origin', '*' );
		return $resp;
	}

	public static function save_template( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_json_params();
		$res    = Templates::save_from_landing( is_array( $params ) ? $params : array() );
		return is_wp_error( $res ) ? $res : new WP_REST_Response( array( 'item' => $res ), 201 );
	}

	public static function list_templates( WP_REST_Request $request ): WP_REST_Response {
		$category = is_string( $request->get_param( 'category' ) ) ? (string) $request->get_param( 'category' ) : '';
		$search   = is_string( $request->get_param( 'search' ) ) ? (string) $request->get_param( 'search' ) : '';
		return new WP_REST_Response( array( 'items' => Templates::list_all( $category, $search ) ), 200 );
	}

	public static function preview_template( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$res = Templates::preview( (int) $request['tid'], (int) $request['wid'] );
		return is_wp_error( $res ) ? $res : new WP_REST_Response( array( 'html' => $res ), 200 );
	}

	public static function clone_template( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();
		$tpl_id = (int) ( $params['templateId'] ?? 0 );
		$name   = isset( $params['name'] ) ? (string) $params['name'] : '';
		$slug   = trim( (string) ( $params['slug'] ?? '' ) );
		$brand  = sanitize_text_field( (string) ( $params['brandName'] ?? '' ) );
		$res    = Templates::clone_to_workspace( $tpl_id, (int) $request['wid'], get_current_user_id(), $name, $slug, $brand );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( array( 'item' => $res ), 201 );
	}

	public static function list_media( WP_REST_Request $request ): WP_REST_Response {
		$wid    = (int) $request['wid'];
		$limit  = (int) ( $request->get_param( 'limit' ) ?: 40 );
		$offset = (int) ( $request->get_param( 'offset' ) ?: 0 );
		$search = is_string( $request->get_param( 'search' ) ) ? (string) $request->get_param( 'search' ) : '';
		$res    = MediaVault::list_for_workspace( $wid, $limit, $offset, $search );
		$ws     = Workspaces::get( $wid );
		return new WP_REST_Response(
			array(
				'items'             => $res['items'],
				'total'             => $res['total'],
				'storageUsedBytes'  => $ws ? $ws['storageUsedBytes'] : 0,
				'storageLimitBytes' => $ws ? $ws['storageLimitBytes'] : Config::default_storage_quota_bytes(),
			),
			200
		);
	}

	public static function upload_media( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$files = $request->get_file_params();
		$file  = isset( $files['file'] ) && is_array( $files['file'] ) ? $files['file'] : array();
		$res   = MediaVault::upload( (int) $request['wid'], get_current_user_id(), $file );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$ws = Workspaces::get( (int) $request['wid'] );
		return new WP_REST_Response(
			array(
				'item'              => $res,
				'storageUsedBytes'  => $ws ? $ws['storageUsedBytes'] : 0,
				'storageLimitBytes' => $ws ? $ws['storageLimitBytes'] : Config::default_storage_quota_bytes(),
			),
			201
		);
	}

	public static function delete_media( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$res = MediaVault::delete( (int) $request['wid'], (int) $request['mid'] );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$ws = Workspaces::get( (int) $request['wid'] );
		return new WP_REST_Response(
			array(
				'deleted'           => true,
				'storageUsedBytes'  => $ws ? $ws['storageUsedBytes'] : 0,
				'storageLimitBytes' => $ws ? $ws['storageLimitBytes'] : Config::default_storage_quota_bytes(),
			),
			200
		);
	}
}
