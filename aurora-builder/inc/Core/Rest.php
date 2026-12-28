<?php
/**
 * 搭建器和主题设置的 REST API。
 *
 * 命名空间：litheme/v1
 * 认证：标准 WordPress Cookie 认证 + X-WP-Nonce，
 * 并在每个权限回调中执行对象级权限检查。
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
	 * 注册钩子。
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * 注册所有路由。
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
			'/pages/(?P<id>\d+)/ai/generate',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( self::class, 'can_edit_page' ),
				'callback'            => array( self::class, 'ai_generate_page' ),
			)
		);

		register_rest_route(
			self::NS,
			'/pages/(?P<id>\d+)/ai/rewrite',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( self::class, 'can_edit_page' ),
				'callback'            => array( self::class, 'ai_rewrite_page' ),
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
	 * 从请求头或参数中解析可选的 SaaS 工作空间 ID。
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
	 * 列出 / 创建「我的模块」的权限回调。
	 *
	 * @param WP_REST_Request $request 请求对象。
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
	 * 重命名已保存模块的对象级权限回调。
	 *
	 * @param WP_REST_Request $request 请求对象。
	 * @return true|WP_Error
	 */
	public static function can_rename_saved_module( WP_REST_Request $request ) {
		return self::check_saved_module_permission( (int) $request['id'], 'edit', $request );
	}

	/**
	 * 删除已保存模块的对象级权限回调。
	 *
	 * @param WP_REST_Request $request 请求对象。
	 * @return true|WP_Error
	 */
	public static function can_delete_saved_module( WP_REST_Request $request ) {
		return self::check_saved_module_permission( (int) $request['id'], 'delete', $request );
	}

	/**
	 * 对已保存模块记录强制执行所有权 / 工作空间 RBAC / *_others_pages 权限检查。
	 *
	 * @param int                  $post_id 已保存模块的文章 ID。
	 * @param string               $action  'edit' 或 'delete'。
	 * @param WP_REST_Request|null $request 请求对象。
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
	 * 权限回调：当前用户可以编辑此搭建器页面或 SaaS 落地页变体。
	 *
	 * @param WP_REST_Request $request 请求对象。
	 * @return true|WP_Error
	 */
	public static function can_edit_page( WP_REST_Request $request ) {
		$post_id = (int) $request['id'];
		$post    = get_post( $post_id );

		if ( ! $post ) {
			return new WP_Error( 'lt_page_not_found', '页面不存在。', array( 'status' => 404 ) );
		}

		// 多租户 SaaS 落地页变体路径（lt_landing 自定义文章类型）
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
	 * 主题设置的权限回调。
	 *
	 * @return bool
	 */
	public static function can_edit_theme_options(): bool {
		return current_user_can( 'edit_theme_options' );
	}

	/**
	 * GET /pages/{id}/builder — 编辑器初始数据载荷。
	 *
	 * @param WP_REST_Request $request 请求对象。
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
	 * POST /pages/{id}/ai/generate — 为普通页面搭建器生成一份可编辑的模块树。
	 *
	 * @param WP_REST_Request $request 请求对象。
	 * @return WP_REST_Response|WP_Error
	 */
	public static function ai_generate_page( WP_REST_Request $request ) {
		$post_id = (int) $request['id'];
		$params  = $request->get_json_params();
		$params  = is_array( $params ) ? $params : array();
		$res     = \Litheme\Saas\AiService::generate_site_page(
			$post_id,
			get_current_user_id(),
			(string) ( $params['prompt'] ?? '' ),
			(string) ( $params['industry'] ?? 'website' ),
			(string) ( $params['locale'] ?? 'zh-CN' ),
			(string) ( $params['tone'] ?? 'professional' )
		);
		return is_wp_error( $res ) ? $res : new WP_REST_Response( $res, 200 );
	}

	/**
	 * POST /pages/{id}/ai/rewrite — 改写普通页面中的一个模块文案。
	 *
	 * @param WP_REST_Request $request 请求对象。
	 * @return WP_REST_Response|WP_Error
	 */
	public static function ai_rewrite_page( WP_REST_Request $request ) {
		$post_id = (int) $request['id'];
		$params  = $request->get_json_params();
		$params  = is_array( $params ) ? $params : array();
		$node    = is_array( $params['node'] ?? null ) ? $params['node'] : array();
		$res     = \Litheme\Saas\AiService::rewrite_site_node(
			$post_id,
			get_current_user_id(),
			$node,
			(string) ( $params['goal'] ?? 'more_conversion' ),
			(string) ( $params['locale'] ?? 'zh-CN' )
		);
		return is_wp_error( $res ) ? $res : new WP_REST_Response( $res, 200 );
	}

	/**
	 * POST /pages/{id}/preview — 渲染整页或单个节点子树。
	 *
	 * @param WP_REST_Request $request 请求对象。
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
				// 快速路径：只定位并校验被编辑的子树，这样在包含 50 个模块的页面中
				// 输入时不会重新校验每个兄弟节点。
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
	 * POST /pages/{id}/publish — 校验并持久化页面树和页面设置。
	 *
	 * @param WP_REST_Request $request 请求对象。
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
			// 即使编译/审核失败，修订版本也已持久化。将其返回，使重试时能使用正确的基准版本。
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
	 * POST /pages/{id}/chrome — 使用未保存的设置渲染页头和页脚。
	 *
	 * @param WP_REST_Request $request 请求对象。
	 * @return WP_REST_Response|WP_Error
	 */
	public static function preview_chrome( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params['values'] ?? null ) ) {
			return new WP_Error( 'lt_invalid_settings', '设置数据格式不正确。', array( 'status' => 400 ) );
		}
		// 菜单和友情链接取决于当前查看的是哪个页面。
		$id = (int) $request['id'];
		query_posts( array( 'page_id' => $id, 'post_status' => 'any' ) ); // phpcs:ignore WordPress.WP.DiscouragedFunctions.query_posts_query_posts -- REST 请求没有主查询。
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
	 * GET /settings — 读取设置。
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
	 * POST /settings — 保存设置。
	 *
	 * @param WP_REST_Request $request 请求对象。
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
	 * POST /settings/reset — 重置设置。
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
	 * GET /my-modules — 列出数据库中所有已保存的可复用模块。
	 *
	 * @return WP_REST_Response
	 */
	public static function list_saved_modules( WP_REST_Request $request ): WP_REST_Response {
		$ws_id = self::request_workspace_id( $request );
		return new WP_REST_Response( array( 'items' => SavedBlocks::all( $ws_id ) ), 200 );
	}

	/**
	 * POST /my-modules — 将模块快照保存到数据库。
	 *
	 * @param WP_REST_Request $request 请求对象。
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
	 * PATCH /my-modules/{id} — 重命名已保存模块。
	 *
	 * @param WP_REST_Request $request 请求对象。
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
	 * DELETE /my-modules/{id} — 从数据库中移除已保存模块。
	 *
	 * @param WP_REST_Request $request 请求对象。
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
	 * GET /pages/{id}/history — 列出已发布快照（最新的在前）。
	 *
	 * @param WP_REST_Request $request 请求对象。
	 * @return WP_REST_Response
	 */
	public static function list_history( WP_REST_Request $request ): WP_REST_Response {
		$post_id = (int) $request['id'];
		return new WP_REST_Response( array( 'items' => Tree::list_snapshots( $post_id ) ), 200 );
	}

	/**
	 * GET /pages/{id}/history/{sid} — 获取单个快照树用于回滚。
	 *
	 * @param WP_REST_Request $request 请求对象。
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
	 * 当前的乐观锁修订版本号。元数据缺失时按修订版本 1 读取。
	 *
	 * @param int $post_id 页面 ID。
	 * @return int
	 */
	private static function current_revision( int $post_id ): int {
		$revision = (int) get_post_meta( $post_id, Tree::REVISION_KEY, true );
		return $revision > 0 ? $revision : 1;
	}

	/**
	 * 页面当前是否为静态首页。
	 *
	 * @param int $post_id 页面 ID。
	 * @return bool
	 */
	private static function is_front_page( int $post_id ): bool {
		return 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post_id;
	}
}
