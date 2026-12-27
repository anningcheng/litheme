<?php
/**
 * REST API for the builder and theme settings.
 *
 * Namespace: litheme/v1
 * Auth: standard WordPress cookie auth + X-WP-Nonce, with object-level
 * capability checks in each permission callback.
 *
 * @package Litheme
 */

namespace Litheme\Core;
use Litheme\Support\Sanitizer;

use InvalidArgumentException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class Rest {

	public const NS = 'litheme/v1';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * Register all routes.
	 *
	 * @return void
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::NS,
			'/pages/(?P<id>\d+)/builder',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( self::class, 'can_edit_page' ),
				'callback'            => array( self::class, 'get_builder' ),
			)
		);

		register_rest_route(
			self::NS,
			'/pages/(?P<id>\d+)/preview',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( self::class, 'can_edit_page' ),
				'callback'            => array( self::class, 'preview' ),
			)
		);

		register_rest_route(
			self::NS,
			'/pages/(?P<id>\d+)/publish',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( self::class, 'can_edit_page' ),
				'callback'            => array( self::class, 'publish' ),
			)
		);

		register_rest_route(
			self::NS,
			'/pages/(?P<id>\d+)/history',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( self::class, 'can_edit_page' ),
				'callback'            => array( self::class, 'list_history' ),
			)
		);

		register_rest_route(
			self::NS,
			'/pages/(?P<id>\d+)/history/(?P<sid>[A-Za-z0-9_\-]+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( self::class, 'can_edit_page' ),
				'callback'            => array( self::class, 'get_history_snapshot' ),
			)
		);

		register_rest_route(
			self::NS,
			'/pages/(?P<id>\d+)/chrome',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function ( WP_REST_Request $request ) {
					$page = self::can_edit_page( $request );
					return true === $page ? self::can_edit_theme_options() : $page;
				},
				'callback'            => array( self::class, 'preview_chrome' ),
			)
		);

		register_rest_route(
			self::NS,
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => array( self::class, 'can_edit_theme_options' ),
					'callback'            => array( self::class, 'get_settings' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => array( self::class, 'can_edit_theme_options' ),
					'callback'            => array( self::class, 'save_settings' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/settings/reset',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( self::class, 'can_edit_theme_options' ),
				'callback'            => array( self::class, 'reset_settings' ),
			)
		);

		register_rest_route(
			self::NS,
			'/my-modules',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => array( self::class, 'can_edit_pages' ),
					'callback'            => array( self::class, 'list_saved_modules' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => array( self::class, 'can_edit_pages' ),
					'callback'            => array( self::class, 'create_saved_module' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/my-modules/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'PATCH',
					'permission_callback' => array( self::class, 'can_rename_saved_module' ),
					'callback'            => array( self::class, 'rename_saved_module' ),
				),
				array(
					'methods'             => 'DELETE',
					'permission_callback' => array( self::class, 'can_delete_saved_module' ),
					'callback'            => array( self::class, 'delete_saved_module' ),
				),
			)
		);
	}

	/**
	 * Resolve optional SaaS workspace ID from request header or param.
	 */
	private static function request_workspace_id( ?WP_REST_Request $request = null ): int {
		if ( ! $request ) {
			return 0;
		}
		$header = $request->get_header( 'X-LT-Workspace' );
		if ( is_string( $header ) && ctype_digit( $header ) ) {
			return (int) $header;
		}
		$param = $request->get_param( 'workspaceId' );
		if ( is_scalar( $param ) && ctype_digit( (string) $param ) ) {
			return (int) $param;
		}
		return 0;
	}

	/**
	 * Permission callback for listing / creating "My Modules".
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public static function can_edit_pages( ?WP_REST_Request $request = null ) {
		$ws_id = self::request_workspace_id( $request );
		if ( $ws_id > 0 ) {
			if ( ! is_user_logged_in() || ! class_exists( \Litheme\Saas\Workspaces::class ) || ! \Litheme\Saas\Workspaces::can( $ws_id, get_current_user_id(), 'editor' ) ) {
				return new WP_Error( 'lt_forbidden', '你没有权限管理该工作空间的已保存模块。', array( 'status' => 403 ) );
			}
			\Litheme\Saas\Context::set_workspace( $ws_id );
			\Litheme\Saas\Context::set_landing_mode( true );
			return true;
		}
		return current_user_can( 'edit_pages' );
	}

	/**
	 * Object-level permission callback for renaming a saved module.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function can_rename_saved_module( WP_REST_Request $request ) {
		return self::check_saved_module_permission( (int) $request['id'], 'edit', $request );
	}

	/**
	 * Object-level permission callback for deleting a saved module.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function can_delete_saved_module( WP_REST_Request $request ) {
		return self::check_saved_module_permission( (int) $request['id'], 'delete', $request );
	}

	/**
	 * Enforce ownership / workspace RBAC / *_others_pages capability on a saved module record.
	 *
	 * @param int                  $post_id Saved module post ID.
	 * @param string               $action  'edit' or 'delete'.
	 * @param WP_REST_Request|null $request Request.
	 * @return true|WP_Error
	 */
	private static function check_saved_module_permission( int $post_id, string $action, ?WP_REST_Request $request = null ) {
		$post = get_post( $post_id );
		if ( ! $post || SavedBlocks::POST_TYPE !== $post->post_type ) {
			return new WP_Error( 'lt_saved_module_not_found', '未找到已保存的模块。', array( 'status' => 404 ) );
		}
		$post_ws_id = (int) get_post_meta( $post_id, SavedBlocks::META_WORKSPACE, true );
		$req_ws_id  = self::request_workspace_id( $request );
		if ( $post_ws_id > 0 ) {
			if ( $req_ws_id > 0 && $req_ws_id !== $post_ws_id ) {
				return new WP_Error( 'lt_forbidden', '该模块不属于当前工作空间。', array( 'status' => 403 ) );
			}
			if ( ! is_user_logged_in() || ! class_exists( \Litheme\Saas\Workspaces::class ) || ! \Litheme\Saas\Workspaces::can( $post_ws_id, get_current_user_id(), 'editor' ) ) {
				return new WP_Error( 'lt_forbidden', '你没有权限管理该工作空间的已保存模块。', array( 'status' => 403 ) );
			}
			\Litheme\Saas\Context::set_workspace( $post_ws_id );
			\Litheme\Saas\Context::set_landing_mode( true );
			return true;
		}
		if ( $req_ws_id > 0 ) {
			return new WP_Error( 'lt_forbidden', '不能在工作空间中修改平台级模块。', array( 'status' => 403 ) );
		}
		if ( ! current_user_can( 'edit_pages' ) ) {
			return new WP_Error( 'lt_forbidden', '你没有权限管理已保存模块。', array( 'status' => 403 ) );
		}
		$allowed = 'delete' === $action
			? SavedBlocks::user_can_delete( $post )
			: SavedBlocks::user_can_edit( $post );
		if ( ! $allowed ) {
			return new WP_Error(
				'lt_forbidden',
				'delete' === $action ? '你没有权限删除他人的已保存模块。' : '你没有权限修改他人的已保存模块。',
				array( 'status' => 403 )
			);
		}
		return true;
	}

	/**
	 * Permission callback: current user may edit this builder page OR SaaS landing variant.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function can_edit_page( WP_REST_Request $request ) {
		$post_id = (int) $request['id'];
		$post    = get_post( $post_id );

		if ( ! $post ) {
			return new WP_Error( 'lt_page_not_found', '页面不存在。', array( 'status' => 404 ) );
		}

		// Multi-tenant SaaS landing variant path (lt_landing CPT)
		if ( class_exists( \Litheme\Saas\Config::class ) && \Litheme\Saas\Config::CPT_LANDING === $post->post_type ) {
			if ( ! is_user_logged_in() || ! \Litheme\Saas\Landings::can_edit_post( $post_id, get_current_user_id() ) ) {
				return new WP_Error( 'lt_forbidden', '你没有权限编辑这个落地页。', array( 'status' => 403 ) );
			}
			$info = \Litheme\Saas\Landings::find_by_post_id( $post_id );
			\Litheme\Saas\Context::set_workspace( (int) ( $info['workspaceId'] ?? 0 ) );
			\Litheme\Saas\Context::set_landing_mode( true );
			return true;
		}

		if ( 'page' !== $post->post_type ) {
			return new WP_Error( 'lt_page_not_found', '页面不存在。', array( 'status' => 404 ) );
		}
		if ( 'page-builder.php' !== get_page_template_slug( $post_id ) ) {
			return new WP_Error( 'lt_not_builder_page', '该页面未使用「可视化页面搭建」模板。', array( 'status' => 400 ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'lt_forbidden', '你没有权限编辑这个页面。', array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Permission callback for theme settings.
	 *
	 * @return bool
	 */
	public static function can_edit_theme_options(): bool {
		return current_user_can( 'edit_theme_options' );
	}

	/**
	 * GET /pages/{id}/builder — initial editor payload.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_builder( WP_REST_Request $request ): WP_REST_Response {
		$post_id    = (int) $request['id'];
		$post       = get_post( $post_id );
		$is_landing = $post && class_exists( \Litheme\Saas\Config::class ) && \Litheme\Saas\Config::CPT_LANDING === $post->post_type;

		if ( $is_landing ) {
			$landing = \Litheme\Saas\Landings::find_by_post_id( $post_id );
			$ws_id   = (int) ( $landing['workspaceId'] ?? 0 );
			return new WP_REST_Response(
				array(
					'pageId'        => $post_id,
					'mode'          => 'landing',
					'workspaceId'   => $ws_id,
					'landingId'     => (int) ( $landing['id'] ?? 0 ),
					'landing'       => $landing,
					'revision'      => self::current_revision( $post_id ),
					'modules'       => Tree::load( $post_id ),
					'pageSettings'  => array(
						'title'      => $landing ? (string) $landing['name'] : (string) $post->post_title,
						'setAsFront' => false,
						'permalink'  => $landing ? (string) $landing['publicUrl'] : '',
						'editUrl'    => '',
						'slug'       => $landing ? (string) $landing['slug'] : '',
						'status'     => $landing ? (string) $landing['status'] : 'draft',
					),
					'modulesSchema' => ModuleRegistry::definitions( 'landing' ),
					'savedModules'  => SavedBlocks::all( $ws_id ),
				),
				200
			);
		}

		return new WP_REST_Response(
			array(
				'pageId'        => $post_id,
				'mode'          => 'site',
				'revision'      => self::current_revision( $post_id ),
				'modules'       => Tree::load( $post_id ),
				'pageSettings'  => array(
					'title'      => $post ? $post->post_title : '',
					'setAsFront' => self::is_front_page( $post_id ),
					'permalink'  => get_permalink( $post_id ),
					'editUrl'    => get_edit_post_link( $post_id, 'raw' ),
				),
				'modulesSchema' => ModuleRegistry::definitions( 'site' ),
				'savedModules'  => SavedBlocks::all( 0 ),
			),
			200
		);
	}

	/**
	 * POST /pages/{id}/preview — render full page or one node subtree.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function preview( WP_REST_Request $request ) {
		$params  = $request->get_json_params();
		$params  = is_array( $params ) ? $params : array();
		$modules = isset( $params['modules'] ) ? $params['modules'] : array();
		$target  = null;
		if ( array_key_exists( 'targetId', $params ) && null !== $params['targetId'] && '' !== $params['targetId'] ) {
			$target = (string) $params['targetId'];
		}

		try {
			if ( null !== $target && is_array( $modules ) ) {
				// Fast path: locate and validate ONLY the edited subtree so
				// typing in a 50-module page does not re-validate every sibling.
				$found = Tree::find_raw_node( $modules, $target );
				if ( ! $found ) {
					throw new InvalidArgumentException( '目标模块不存在，请刷新页面后重试。' );
				}
				$validated_node = Tree::validate_subtree( $found['node'], $found['depth'] );
				$result         = Renderer::preview_subtree( $validated_node, $found['depth'], $found['parent_id'], $modules );
			} else {
				$tree   = Tree::validate( $modules );
				$result = Renderer::preview( $tree, $target );
				if (!empty($params['includeTree'])) $result['modules'] = $tree;
			}
		} catch ( InvalidArgumentException $e ) {
			return new WP_Error( 'lt_invalid_tree', $e->getMessage(), array( 'status' => 422 ) );
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * POST /pages/{id}/publish — validate and persist the tree and page settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function publish( WP_REST_Request $request ) {
		$post_id  = (int) $request['id'];
		$post     = get_post( $post_id );
		$params   = $request->get_json_params();
		$params   = is_array( $params ) ? $params : array();
		if (!isset($params['modules']) || !is_array($params['modules'])) {
			return new WP_Error('lt_invalid_tree','缺少页面模块数据。',['status'=>422]);
		}
		$modules = $params['modules'];
		$settings = isset( $params['pageSettings'] ) && is_array( $params['pageSettings'] ) ? $params['pageSettings'] : array();
		$base     = isset( $params['baseRevision'] ) ? (int) $params['baseRevision'] : 0;
		$current  = self::current_revision( $post_id );

		if ( $base !== $current ) {
			return new WP_Error(
				'lt_revision_conflict',
				'这个页面已在其他会话中更新。请刷新编辑器后再提交，避免覆盖别人的改动。',
				array( 'status' => 409 )
			);
		}

		try {
			$tree = Tree::validate( $modules );
		} catch ( InvalidArgumentException $e ) {
			return new WP_Error( 'lt_invalid_tree', $e->getMessage(), array( 'status' => 422 ) );
		}

		$title = isset( $settings['title'] ) ? sanitize_text_field( (string) $settings['title'] ) : '';
		if ( '' === trim( $title ) ) {
			$title = $post ? $post->post_title : '未命名页面';
		}
		$is_landing = $post && class_exists( \Litheme\Saas\Config::class ) && \Litheme\Saas\Config::CPT_LANDING === $post->post_type;
		$set_front  = $is_landing ? false : ( isset( $settings['setAsFront'] ) ? Sanitizer::bool( $settings['setAsFront'] ) : self::is_front_page( $post_id ) );
		if ( $is_landing && ! $tree ) {
			return new WP_Error( 'lt_landing_empty', '请添加页面内容后再发布。', array( 'status' => 422 ) );
		}
		if ( ! $is_landing && $set_front !== self::is_front_page( $post_id ) && ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'lt_forbidden', '无权更改站点首页。', array( 'status' => 403 ) );
		}

		Tree::save( $post_id, $tree );
		update_post_meta( $post_id, '_lt_page_settings', array( 'title' => $title, 'setAsFront' => $set_front ) );

		if ( $post && $post->post_title !== $title ) {
			$updated = wp_update_post(
				array(
					'ID'         => $post_id,
					'post_title' => $title,
				),
				true
			);
			if ( is_wp_error( $updated ) ) {
				return new WP_Error( 'lt_title_update_failed', $updated->get_error_message(), array( 'status' => 500 ) );
			}
		}

		if ( $set_front ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $post_id );
		} elseif ( ! $is_landing && self::is_front_page( $post_id ) ) {
			update_option( 'show_on_front', 'posts' );
			update_option( 'page_on_front', 0 );
		}

		$new_revision = $current + 1;
		update_post_meta( $post_id, Tree::REVISION_KEY, $new_revision );
		Tree::push_snapshot( $post_id, $tree, $new_revision, $title );
		do_action( 'lt_page_published', $post_id, $tree );
		$publication = array();
		if ( $is_landing ) {
			// The revision is persisted even if compilation/moderation fails. Return it so a retry uses the correct base.
			$release = \Litheme\Saas\Landings::publish_post( $post_id, $title );
			if ( is_wp_error( $release ) ) {
				$publication['releaseError'] = $release->get_error_message();
			} else {
				$publication['publicUrl']          = $release['publicUrl'] ?? '';
				$publication['submittedForReview'] = ! empty( $release['submittedForReview'] );
				$publication['reviewStatus']       = (string) ( $release['reviewStatus'] ?? 'approved' );
				$publication['reviewMessage']      = (string) ( $release['reviewMessage'] ?? '' );
				if ( empty( $release['submittedForReview'] ) ) {
					do_action( 'lt_landing_published', $post_id, $tree );
				}
			}
		}

		return new WP_REST_Response(
			array(
				'revision'   => $new_revision,
				'savedAt'    => current_time( 'c' ),
				'title'      => $title,
				'setAsFront' => $is_landing ? false : self::is_front_page( $post_id ),
			) + $publication,
			200
		);
	}

	/**
	 * POST /pages/{id}/chrome — render header and footer with unsaved settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function preview_chrome( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params['values'] ?? null ) ) {
			return new WP_Error( 'lt_invalid_settings', '设置数据格式不正确。', array( 'status' => 400 ) );
		}
		// Menus and friend links depend on which page is being viewed.
		$id = (int) $request['id'];
		query_posts( array( 'page_id' => $id, 'post_status' => 'any' ) ); // phpcs:ignore WordPress.WP.DiscouragedFunctions.query_posts_query_posts -- a REST request has no main query.
		$_SERVER['REQUEST_URI'] = (string) wp_parse_url( get_permalink( $id ), PHP_URL_PATH );

		try {
			return new WP_REST_Response(
				Settings::with(
					$params['values'],
					static function (): array {
						$html = array();
						foreach ( array( 'header', 'footer' ) as $part ) {
							ob_start();
							litheme_chrome( $part );
							$html[ $part ] = ob_get_clean();
						}
						return $html + array( 'css' => Settings::css(), 'bodyClasses' => Theme::header_classes() );
					}
				),
				200
			);
		} catch ( InvalidArgumentException $error ) {
			return new WP_Error( 'lt_invalid_settings', $error->getMessage(), array( 'status' => 400 ) );
		}
	}

	/**
	 * GET /settings.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_settings(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'schema'   => Settings::schema(),
				'values'   => Settings::all(),
				'defaults' => Settings::defaults(),
			),
			200
		);
	}

	/**
	 * POST /settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_settings( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$values = is_array( $params ) && isset( $params['values'] ) && is_array( $params['values'] ) ? $params['values'] : null;
		if ( null === $values ) {
			return new WP_Error( 'lt_invalid_settings', '设置数据格式不正确。', array( 'status' => 400 ) );
		}

		$saved = Settings::save( $values );
		return new WP_REST_Response(
			array(
				'values'  => $saved,
				'savedAt' => current_time( 'c' ),
			),
			200
		);
	}

	/**
	 * POST /settings/reset.
	 *
	 * @return WP_REST_Response
	 */
	public static function reset_settings(): WP_REST_Response {
		$values = Settings::reset();
		return new WP_REST_Response(
			array(
				'values'  => $values,
				'savedAt' => current_time( 'c' ),
			),
			200
		);
	}

	/**
	 * GET /my-modules — list all database-saved reusable modules.
	 *
	 * @return WP_REST_Response
	 */
	public static function list_saved_modules( WP_REST_Request $request ): WP_REST_Response {
		$ws_id = self::request_workspace_id( $request );
		return new WP_REST_Response( array( 'items' => SavedBlocks::all( $ws_id ) ), 200 );
	}

	/**
	 * POST /my-modules — save a module snapshot to the database.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_saved_module( WP_REST_Request $request ) {
		$ws_id    = self::request_workspace_id( $request );
		$params   = $request->get_json_params();
		$params   = is_array( $params ) ? $params : array();
		$label    = isset( $params['label'] ) ? (string) $params['label'] : '';
		$type     = isset( $params['type'] ) ? (string) $params['type'] : '';
		$settings = isset( $params['settings'] ) && is_array( $params['settings'] ) ? $params['settings'] : array();

		if ( '' === $type ) {
			return new WP_Error( 'lt_invalid_module', '缺少模块类型。', array( 'status' => 400 ) );
		}

		try {
			$result = SavedBlocks::create_unique( $label, $type, $settings, $ws_id );
		} catch ( InvalidArgumentException $e ) {
			return new WP_Error( 'lt_save_module_failed', $e->getMessage(), array( 'status' => 422 ) );
		}

		if ( ! empty( $result['duplicate'] ) ) {
			return new WP_REST_Response(
				array(
					'item'      => $result['item'],
					'duplicate' => true,
					'message'   => '该模块配置已存在（我的模块：' . $result['item']['label'] . '），无需重复保存。',
				),
				200
			);
		}

		return new WP_REST_Response(
			array(
				'item'      => $result['item'],
				'duplicate' => false,
			),
			201
		);
	}

	/**
	 * PATCH /my-modules/{id} — rename a saved module.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rename_saved_module( WP_REST_Request $request ) {
		$id     = (int) $request['id'];
		$params = $request->get_json_params();
		$label  = is_array( $params ) && isset( $params['label'] ) ? (string) $params['label'] : '';
		$item   = SavedBlocks::rename( $id, $label );
		if ( ! $item ) {
			return new WP_Error( 'lt_saved_module_not_found', '未找到已保存的模块。', array( 'status' => 404 ) );
		}
		return new WP_REST_Response( array( 'item' => $item ), 200 );
	}

	/**
	 * DELETE /my-modules/{id} — remove a saved module from the database.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_saved_module( WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! SavedBlocks::delete( $id ) ) {
			return new WP_Error( 'lt_saved_module_not_found', '未找到要删除的模块。', array( 'status' => 404 ) );
		}
		return new WP_REST_Response( array( 'deleted' => true, 'dbId' => $id ), 200 );
	}

	/**
	 * GET /pages/{id}/history — list published snapshots (newest first).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function list_history( WP_REST_Request $request ): WP_REST_Response {
		$post_id = (int) $request['id'];
		return new WP_REST_Response( array( 'items' => Tree::list_snapshots( $post_id ) ), 200 );
	}

	/**
	 * GET /pages/{id}/history/{sid} — fetch one snapshot tree for rollback.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_history_snapshot( WP_REST_Request $request ) {
		$post_id = (int) $request['id'];
		$sid     = sanitize_key( (string) $request['sid'] );
		$item    = Tree::get_snapshot( $post_id, $sid );
		if ( ! $item ) {
			return new WP_Error( 'lt_snapshot_not_found', '未找到对应的历史版本快照。', array( 'status' => 404 ) );
		}
		return new WP_REST_Response( array( 'item' => $item ), 200 );
	}

	/**
	 * Current optimistic-lock revision. Missing meta reads as revision 1.
	 *
	 * @param int $post_id Page ID.
	 * @return int
	 */
	private static function current_revision( int $post_id ): int {
		$revision = (int) get_post_meta( $post_id, Tree::REVISION_KEY, true );
		return $revision > 0 ? $revision : 1;
	}

	/**
	 * Whether a page is currently the static front page.
	 *
	 * @param int $post_id Page ID.
	 * @return bool
	 */
	private static function is_front_page( int $post_id ): bool {
		return 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post_id;
	}
}
