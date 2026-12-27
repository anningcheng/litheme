<?php
/**
 * Multi-tenant Landing Page & Variant lifecycle service.
 *
 * Each landing page owns 1..N variants (locale x A/B key), where each variant
 * maps 1:1 to a private `lt_landing` WordPress post storing the validated
 * module tree (`_lt_modules`), compiled CSS, revision and snapshots.
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use InvalidArgumentException;
use Litheme\Core\Tree;
use Litheme\Support\Sanitizer;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Landings {

	public const META_WORKSPACE = '_lt_workspace_id';
	public const META_LANDING   = '_lt_landing_id';
	public const META_VARIANT   = '_lt_variant_key';

	public static function boot(): void {
		if ( ! Config::enabled() ) {
			return;
		}
		add_action( 'init', array( self::class, 'register_post_type' ), 5 );
	}

	/**
	 * Register private CPT backing editable landing page trees.
	 * Never exposed in public queries, site search, feeds or wp-admin menus.
	 */
	public static function register_post_type(): void {
		register_post_type(
			Config::CPT_LANDING,
			array(
				'labels'              => array(
					'name'          => '落地页内容树',
					'singular_name' => '落地页内容树',
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'rewrite'             => false,
				'query_var'           => false,
				'can_export'          => false,
				'supports'            => array( 'title', 'author' ),
			)
		);
	}

	/**
	 * Default page-scoped Design Tokens (maps cleanly onto Litheme's --lt-* CSS vars).
	 */
	public static function default_tokens(): array {
		return array(
			'colorMode'      => 'light',
			'allowSwitch'    => false,
			'primary'        => '#2563eb',
			'primaryHover'   => '#1d4ed8',
			'accent'         => '#0ea5e9',
			'ink'            => '#0f172a',
			'canvas'         => '#ffffff',
			'containerWidth' => '1200px',
			'radiusM'        => '8px',
			'radiusL'        => '14px',
			'fontStyle'      => 'sans',
		);
	}

	/**
	 * Default per-page standalone Chrome config.
	 */
	public static function default_chrome(): array {
		return array(
			'headerMode'       => 'none',
			'brandName'        => '',
			'ctaLabel'         => '',
			'ctaUrl'           => '#contact',
			'footerMode'       => 'minimal',
			'footerText'       => '',
			'showBadge'        => true,
			'stickyCtaEnabled' => false,
			'stickyCtaText'    => '',
			'stickyCtaLabel'   => '立即咨询',
			'stickyCtaUrl'     => '#contact',
		);
	}

	/**
	 * Built-in starter module trees for quick landing page creation in Slice 1.
	 *
	 * @return array<int,array>
	 */
	public static function starter_tree( string $preset = 'blank', string $title = '' ): array {
		$headline = '' !== $title ? $title : '打造高转化的现代产品落地页';
		if ( 'saas-hero' === $preset ) {
			return array(
				array(
					'id'       => 'lp_hero',
					'type'     => 'section',
					'settings' => array(
						'background' => array(
							'mode'  => 'gradient',
							'color' => '#081a33',
							'from'  => '#071325',
							'to'    => '#0f3a6b',
							'angle' => 150,
						),
						'padding'    => array(
							'pc'     => array( 'top' => 96, 'right' => 0, 'bottom' => 96, 'left' => 0, 'unit' => 'px', 'linked' => false ),
							'tablet' => array( 'top' => 72, 'right' => 0, 'bottom' => 72, 'left' => 0, 'unit' => 'px', 'linked' => false ),
							'mobile' => array( 'top' => 56, 'right' => 0, 'bottom' => 56, 'left' => 0, 'unit' => 'px', 'linked' => false ),
						),
						'modules'    => array(
							array(
								'id'       => 'lp_hero_heading',
								'type'     => 'heading',
								'settings' => array(
									'title'         => $headline,
									'subtitle'      => '用一句话说清你能帮客户解决什么核心问题，让访客 3 秒看懂价值并立即行动。',
									'tag'           => 'h1',
									'align'         => array( 'pc' => 'center', 'tablet' => 'center', 'mobile' => 'center' ),
									'textColor'     => '#ffffff',
									'subtitleColor' => '#cbd5e1',
									'fontSize'      => array( 'pc' => 52, 'tablet' => 40, 'mobile' => 30 ),
								),
							),
							array(
								'id'       => 'lp_hero_btns',
								'type'     => 'button-group',
								'settings' => array(
									'align'  => array( 'pc' => 'center', 'tablet' => 'center', 'mobile' => 'center' ),
									'margin' => array(
										'pc'     => array( 'top' => 28, 'right' => 0, 'bottom' => 0, 'left' => 0, 'unit' => 'px', 'linked' => false ),
										'tablet' => array( 'top' => 24, 'right' => 0, 'bottom' => 0, 'left' => 0, 'unit' => 'px', 'linked' => false ),
										'mobile' => array( 'top' => 20, 'right' => 0, 'bottom' => 0, 'left' => 0, 'unit' => 'px', 'linked' => false ),
									),
									'items'  => array(
										array(
											'title'   => '立即免费体验',
											'link'    => array( 'url' => '#pricing', 'newTab' => false, 'nofollow' => false ),
											'variant' => 'fill',
										),
										array(
											'title'     => '了解核心优势',
											'link'      => array( 'url' => '#features', 'newTab' => false, 'nofollow' => false ),
											'textColor' => '#ffffff',
											'variant'   => 'outline',
										),
									),
								),
							),
						),
					),
				),
				array(
					'id'       => 'lp_features_sec',
					'type'     => 'section',
					'settings' => array(
						'anchor'     => 'features',
						'background' => '#ffffff',
						'padding'    => array(
							'pc'     => array( 'top' => 72, 'right' => 0, 'bottom' => 72, 'left' => 0, 'unit' => 'px', 'linked' => false ),
							'tablet' => array( 'top' => 52, 'right' => 0, 'bottom' => 52, 'left' => 0, 'unit' => 'px', 'linked' => false ),
							'mobile' => array( 'top' => 40, 'right' => 0, 'bottom' => 40, 'left' => 0, 'unit' => 'px', 'linked' => false ),
						),
						'modules'    => array(
							array(
								'id'       => 'lp_features',
								'type'     => 'feature-grid',
								'settings' => array(
									'title'   => '为什么选择我们',
									'align'   => array( 'pc' => 'center', 'tablet' => 'center', 'mobile' => 'center' ),
									'columns' => array( 'pc' => '3', 'tablet' => '2', 'mobile' => '1' ),
									'items'   => array(
										array( 'title' => '极速上线', 'desc' => '无需写代码，拖拽调整文案与视觉，5 分钟发布高颜值页面。', 'icon' => 'zap' ),
										array( 'title' => '转化导向', 'desc' => '从首屏到定价与 FAQ 全链路针对获客转化设计。', 'icon' => 'target' ),
										array( 'title' => '全端自适应', 'desc' => '桌面、平板与移动端独立精调，投流打开秒加载。', 'icon' => 'smartphone' ),
									),
								),
							),
						),
					),
				),
				array(
					'id'       => 'lp_pricing_sec',
					'type'     => 'section',
					'settings' => array(
						'anchor'     => 'pricing',
						'background' => '#f8fafc',
						'padding'    => array(
							'pc'     => array( 'top' => 72, 'right' => 0, 'bottom' => 72, 'left' => 0, 'unit' => 'px', 'linked' => false ),
							'tablet' => array( 'top' => 52, 'right' => 0, 'bottom' => 52, 'left' => 0, 'unit' => 'px', 'linked' => false ),
							'mobile' => array( 'top' => 40, 'right' => 0, 'bottom' => 40, 'left' => 0, 'unit' => 'px', 'linked' => false ),
						),
						'modules'    => array(
							array(
								'id'       => 'lp_pricing',
								'type'     => 'pricing',
								'settings' => array(
									'title' => '透明灵活的方案选择',
									'align' => array( 'pc' => 'center', 'tablet' => 'center', 'mobile' => 'center' ),
								),
							),
						),
					),
				),
			);
		}
		return array();
	}

	/**
	 * Create a new landing page + primary variant + backing lt_landing post.
	 *
	 * @return array|WP_Error
	 */
	public static function create( int $workspace_id, int $user_id, array $data ): array|WP_Error {
		global $wpdb;
		$ws = Workspaces::get( $workspace_id );
		if ( ! $ws ) {
			return new WP_Error( 'lt_workspace_not_found', '工作空间不存在。', array( 'status' => 404 ) );
		}
		$quota = QuotaGuard::check_limit( $workspace_id, 'landings', (int) $ws['landingCount'] );
		if ( is_wp_error( $quota ) ) {
			return $quota;
		}

		$name = trim( sanitize_text_field( (string) ( $data['name'] ?? '' ) ) );
		if ( '' === $name ) {
			return new WP_Error( 'lt_invalid_name', '请填写落地页名称。', array( 'status' => 400 ) );
		}
		$name   = mb_substr( $name, 0, 160 );
		$locale = ! empty( $data['locale'] ) && preg_match( '/^[a-z]{2}(?:-[A-Z]{2})?$/', (string) $data['locale'] )
			? (string) $data['locale']
			: $ws['defaultLocale'];
		$slug   = self::unique_slug( isset( $data['slug'] ) && '' !== trim( (string) $data['slug'] ) ? (string) $data['slug'] : $name );
		$preset = isset( $data['preset'] ) && is_string( $data['preset'] ) ? sanitize_key( $data['preset'] ) : 'saas-hero';
		$raw_modules = isset( $data['modules'] ) && is_array( $data['modules'] )
			? $data['modules']
			: self::starter_tree( $preset, $name );

		$now  = Config::now();
		$uuid = Config::uuid();

		$seo    = array( 'title' => $name, 'description' => '', 'ogImage' => '', 'noindex' => false );
		$tokens = self::default_tokens();
		$chrome = self::default_chrome();
		$chrome['brandName'] = $ws['name'];

		// Validate modules strictly in landing scope before inserting anything.
		try {
			$tree = Context::run(
				$workspace_id,
				true,
				static fn(): array => Tree::validate( $raw_modules, false )
			);
		} catch ( InvalidArgumentException $e ) {
			return new WP_Error( 'lt_invalid_tree', $e->getMessage(), array( 'status' => 422 ) );
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => Config::CPT_LANDING,
				'post_status' => 'publish',
				'post_title'  => $name,
				'post_author' => $user_id,
			),
			true
		);
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return new WP_Error( 'lt_post_create_failed', '创建落地页内容节点失败。', array( 'status' => 500 ) );
		}
		$post_id = (int) $post_id;

		$landings_tbl = Config::table( 'landings' );
		$inserted     = $wpdb->insert(
			$landings_tbl,
			array(
				'uuid'             => $uuid,
				'workspace_id'     => $workspace_id,
				'name'             => $name,
				'slug'             => $slug,
				'default_locale'   => $locale,
				'status'           => 'draft',
				'active_release_id' => 0,
				'ab_enabled'       => 0,
				'ab_goal_type'     => 'form_submit',
				'ab_goal_target'   => '',
				'seo_json'         => wp_json_encode( $seo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'tokens_json'      => wp_json_encode( $tokens, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'chrome_json'      => wp_json_encode( $chrome, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'pixels_json'      => '{}',
				'custom_code_json' => '{}',
				'created_by'       => $user_id,
				'created_at'       => $now,
				'updated_at'       => $now,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);

		if ( false === $inserted ) {
			wp_delete_post( $post_id, true );
			return new WP_Error( 'lt_db_error', '创建落地页失败，请稍后重试。', array( 'status' => 500 ) );
		}
		$landing_id = (int) $wpdb->insert_id;

		$variants_tbl = Config::table( 'variants' );
		$wpdb->insert(
			$variants_tbl,
			array(
				'landing_id'     => $landing_id,
				'wp_post_id'     => $post_id,
				'locale'         => $locale,
				'variant_key'    => 'A',
				'label'          => '默认版本',
				'traffic_weight' => 100,
				'is_control'     => 1,
				'status'         => 'active',
				'created_at'     => $now,
				'updated_at'     => $now,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
		);

		update_post_meta( $post_id, self::META_WORKSPACE, $workspace_id );
		update_post_meta( $post_id, self::META_LANDING, $landing_id );
		update_post_meta( $post_id, self::META_VARIANT, 'A' );
		update_post_meta( $post_id, Tree::REVISION_KEY, 1 );
		Context::run(
			$workspace_id,
			true,
			static function () use ( $post_id, $tree ): void {
				Tree::save( $post_id, $tree );
			}
		);

		return self::get( $landing_id ) ?: new WP_Error( 'lt_not_found', '读取新建落地页失败。', array( 'status' => 500 ) );
	}

	/**
	 * List landings inside a workspace.
	 *
	 * @return array<int,array>
	 */
	public static function list_for_workspace( int $workspace_id, string $search = '', string $status = '' ): array {
		global $wpdb;
		$landings_tbl = Config::table( 'landings' );
		$where        = array( 'workspace_id = %d' );
		$params       = array( $workspace_id );

		if ( '' !== $status && in_array( $status, array( 'draft', 'published', 'paused' ), true ) ) {
			$where[]  = 'status = %s';
			$params[] = $status;
		}
		$search = trim( $search );
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(name LIKE %s OR slug LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}

		$sql  = "SELECT * FROM {$landings_tbl} WHERE " . implode( ' AND ', $where ) . ' ORDER BY updated_at DESC, id DESC LIMIT 200';
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
		$out  = array();
		foreach ( $rows ?: array() as $row ) {
			$out[] = self::format( $row );
		}
		return $out;
	}

	/**
	 * Fetch one landing page by ID (optionally enforcing workspace ownership).
	 */
	public static function get( int $landing_id, int $workspace_id = 0 ): ?array {
		global $wpdb;
		if ( $landing_id <= 0 ) {
			return null;
		}
		$landings_tbl = Config::table( 'landings' );
		if ( $workspace_id > 0 ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$landings_tbl} WHERE id = %d AND workspace_id = %d LIMIT 1", $landing_id, $workspace_id ) );
		} else {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$landings_tbl} WHERE id = %d LIMIT 1", $landing_id ) );
		}
		return $row ? self::format( $row ) : null;
	}

	/**
	 * Fetch one landing page by public slug.
	 */
	public static function get_by_slug( string $slug ): ?array {
		global $wpdb;
		$slug = sanitize_title( $slug );
		if ( '' === $slug ) {
			return null;
		}
		$landings_tbl = Config::table( 'landings' );
		$row          = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$landings_tbl} WHERE slug = %s LIMIT 1", $slug ) );
		return $row ? self::format( $row ) : null;
	}

	/**
	 * Resolve a landing page + variant record from its backing lt_landing post ID.
	 */
	public static function find_by_post_id( int $wp_post_id ): ?array {
		global $wpdb;
		if ( $wp_post_id <= 0 ) {
			return null;
		}
		$variants_tbl = Config::table( 'variants' );
		$variant      = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$variants_tbl} WHERE wp_post_id = %d LIMIT 1", $wp_post_id ) );
		if ( ! $variant ) {
			return null;
		}
		$landing = self::get( (int) $variant->landing_id );
		if ( ! $landing ) {
			return null;
		}
		$landing['currentVariant'] = array(
			'id'         => (int) $variant->id,
			'wpPostId'   => (int) $variant->wp_post_id,
			'locale'     => (string) $variant->locale,
			'variantKey' => (string) $variant->variant_key,
			'label'      => (string) $variant->label,
		);
		return $landing;
	}

	/**
	 * Check whether a user can edit a given lt_landing WP post ID via workspace RBAC.
	 */
	public static function can_edit_post( int $wp_post_id, int $user_id ): bool {
		$post = get_post( $wp_post_id );
		if ( ! $post || Config::CPT_LANDING !== $post->post_type ) {
			return false;
		}
		$info = self::find_by_post_id( $wp_post_id );
		if ( ! $info ) {
			return false;
		}
		return Workspaces::can( (int) $info['workspaceId'], $user_id, 'editor' );
	}

	/**
	 * Update landing metadata, slug, status, SEO, tokens or chrome.
	 *
	 * @return array|WP_Error
	 */
	public static function update( int $workspace_id, int $landing_id, array $data ): array|WP_Error {
		global $wpdb;
		$existing = self::get( $landing_id, $workspace_id );
		if ( ! $existing ) {
			return new WP_Error( 'lt_landing_not_found', '落地页不存在。', array( 'status' => 404 ) );
		}

		$fields  = array();
		$formats = array();

		if ( array_key_exists( 'name', $data ) ) {
			$name = trim( sanitize_text_field( (string) $data['name'] ) );
			if ( '' === $name ) {
				return new WP_Error( 'lt_invalid_name', '落地页名称不能为空。', array( 'status' => 400 ) );
			}
			$fields['name'] = mb_substr( $name, 0, 160 );
			$formats[]      = '%s';
		}

		if ( array_key_exists( 'slug', $data ) ) {
			$slug = sanitize_title( (string) $data['slug'] );
			if ( '' === $slug || strlen( $slug ) < 2 || strlen( $slug ) > 80 ) {
				return new WP_Error( 'lt_invalid_slug', '访问路径需为 2-80 位字母、数字或短横线。', array( 'status' => 400 ) );
			}
			$landings_tbl = Config::table( 'landings' );
			$conflict     = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$landings_tbl} WHERE slug = %s AND id != %d LIMIT 1",
					$slug,
					$landing_id
				)
			);
			if ( $conflict ) {
				return new WP_Error( 'lt_slug_taken', '该访问路径已被占用，请更换一个。', array( 'status' => 409 ) );
			}
			$fields['slug'] = $slug;
			$formats[]      = '%s';
		}

		if ( array_key_exists( 'status', $data ) ) {
			$status = (string) $data['status'];
			if ( ! in_array( $status, array( 'draft', 'published', 'paused' ), true ) ) {
				return new WP_Error( 'lt_invalid_status', '无效的落地页状态。', array( 'status' => 400 ) );
			}
			$fields['status'] = $status;
			$formats[]        = '%s';
		}

		if ( array_key_exists( 'seo', $data ) && is_array( $data['seo'] ) ) {
			$seo                = array(
				'title'       => mb_substr( sanitize_text_field( (string) ( $data['seo']['title'] ?? $existing['name'] ) ), 0, 120 ),
				'description' => mb_substr( sanitize_textarea_field( (string) ( $data['seo']['description'] ?? '' ) ), 0, 300 ),
				'ogImage'     => Sanitizer::image_url( $data['seo']['ogImage'] ?? '' ),
				'noindex'     => ! empty( $data['seo']['noindex'] ),
			);
			$fields['seo_json'] = wp_json_encode( $seo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$formats[]          = '%s';
		}

		if ( array_key_exists( 'tokens', $data ) && is_array( $data['tokens'] ) ) {
			$merged                = array_merge( self::default_tokens(), $existing['tokens'], $data['tokens'] );
			$clean_tokens          = array(
				'colorMode'      => in_array( $merged['colorMode'], array( 'auto', 'light', 'dark' ), true ) ? $merged['colorMode'] : 'light',
				'allowSwitch'    => ! empty( $merged['allowSwitch'] ),
				'primary'        => Sanitizer::color( $merged['primary'], '#2563eb' ),
				'primaryHover'   => Sanitizer::color( $merged['primaryHover'], '#1d4ed8' ),
				'accent'         => Sanitizer::color( $merged['accent'], '#0ea5e9' ),
				'ink'            => Sanitizer::color( $merged['ink'], '#0f172a' ),
				'canvas'         => Sanitizer::color( $merged['canvas'], '#ffffff' ),
				'containerWidth' => Sanitizer::length( (string) $merged['containerWidth'], '1200px' ),
				'radiusM'        => Sanitizer::length( (string) $merged['radiusM'], '8px' ),
				'radiusL'        => Sanitizer::length( (string) $merged['radiusL'], '14px' ),
				'fontStyle'      => in_array( $merged['fontStyle'], array( 'sans', 'editorial' ), true ) ? $merged['fontStyle'] : 'sans',
			);
			$fields['tokens_json'] = wp_json_encode( $clean_tokens, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$formats[]             = '%s';
		}

		if ( array_key_exists( 'chrome', $data ) && is_array( $data['chrome'] ) ) {
			$merged                = array_merge( self::default_chrome(), $existing['chrome'], $data['chrome'] );
			$clean_chrome          = array(
				'headerMode'       => in_array( $merged['headerMode'], array( 'none', 'minimal' ), true ) ? $merged['headerMode'] : 'none',
				'brandName'        => mb_substr( sanitize_text_field( (string) $merged['brandName'] ), 0, 80 ),
				'ctaLabel'         => mb_substr( sanitize_text_field( (string) $merged['ctaLabel'] ), 0, 40 ),
				'ctaUrl'           => Sanitizer::url( (string) $merged['ctaUrl'] ),
				'footerMode'       => in_array( $merged['footerMode'], array( 'none', 'minimal' ), true ) ? $merged['footerMode'] : 'minimal',
				'footerText'       => mb_substr( sanitize_text_field( (string) $merged['footerText'] ), 0, 160 ),
				'showBadge'        => ! empty( $merged['showBadge'] ),
				'stickyCtaEnabled' => ! empty( $merged['stickyCtaEnabled'] ),
				'stickyCtaText'    => mb_substr( sanitize_text_field( (string) $merged['stickyCtaText'] ), 0, 120 ),
				'stickyCtaLabel'   => mb_substr( sanitize_text_field( (string) $merged['stickyCtaLabel'] ), 0, 40 ),
				'stickyCtaUrl'     => Sanitizer::url( (string) $merged['stickyCtaUrl'] ),
			);
			$fields['chrome_json'] = wp_json_encode( $clean_chrome, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$formats[]             = '%s';
		}

		if ( array_key_exists( 'pixels', $data ) && is_array( $data['pixels'] ) ) {
			$ga4  = isset( $data['pixels']['ga4Id'] ) ? strtoupper( trim( (string) $data['pixels']['ga4Id'] ) ) : '';
			$meta = isset( $data['pixels']['metaPixelId'] ) ? trim( (string) $data['pixels']['metaPixelId'] ) : '';
			$tt   = isset( $data['pixels']['tiktokPixelId'] ) ? trim( (string) $data['pixels']['tiktokPixelId'] ) : '';
			$clean_px = array(
				'ga4Id'         => preg_match( '/^G-[A-Z0-9]{4,20}$/', $ga4 ) ? $ga4 : '',
				'metaPixelId'   => preg_match( '/^\d{8,20}$/', $meta ) ? $meta : '',
				'tiktokPixelId' => preg_match( '/^[A-Za-z0-9]{8,30}$/', $tt ) ? $tt : '',
			);
			$fields['pixels_json'] = wp_json_encode( $clean_px, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$formats[]             = '%s';
		}

		if ( ! empty( $fields ) ) {
			$fields['updated_at'] = Config::now();
			$formats[]            = '%s';
			$wpdb->update(
				Config::table( 'landings' ),
				$fields,
				array( 'id' => $landing_id, 'workspace_id' => $workspace_id ),
				$formats,
				array( '%d', '%d' )
			);
		}

		if ( isset( $fields['name'] ) && ! empty( $existing['primaryPostId'] ) ) {
			wp_update_post(
				array(
					'ID'         => (int) $existing['primaryPostId'],
					'post_title' => $fields['name'],
				)
			);
		}

		return self::get( $landing_id, $workspace_id ) ?: $existing;
	}

	/**
	 * Duplicate an existing landing page within the same workspace.
	 *
	 * @return array|WP_Error
	 */
	public static function duplicate( int $workspace_id, int $landing_id, int $user_id ): array|WP_Error {
		$source = self::get( $landing_id, $workspace_id );
		if ( ! $source ) {
			return new WP_Error( 'lt_landing_not_found', '落地页不存在。', array( 'status' => 404 ) );
		}
		$modules = ! empty( $source['primaryPostId'] )
			? Context::run( $workspace_id, true, static fn(): array => Tree::load( (int) $source['primaryPostId'] ) )
			: array();

		$created = self::create(
			$workspace_id,
			$user_id,
			array(
				'name'    => $source['name'] . '（副本）',
				'locale'  => $source['defaultLocale'],
				'modules' => $modules,
			)
		);
		if ( is_wp_error( $created ) ) {
			return $created;
		}
		return self::update(
			$workspace_id,
			(int) $created['id'],
			array(
				'tokens' => $source['tokens'],
				'chrome' => $source['chrome'],
				'seo'    => array_merge( $source['seo'], array( 'title' => $created['name'] ) ),
			)
		);
	}

	/**
	 * Permanently delete a landing page and all of its variants/posts.
	 */
	public static function delete( int $workspace_id, int $landing_id ): bool {
		global $wpdb;
		$existing = self::get( $landing_id, $workspace_id );
		if ( ! $existing ) {
			return false;
		}
		$variants_tbl = Config::table( 'variants' );
		$post_ids     = $wpdb->get_col( $wpdb->prepare( "SELECT wp_post_id FROM {$variants_tbl} WHERE landing_id = %d", $landing_id ) );
		foreach ( $post_ids ?: array() as $pid ) {
			wp_delete_post( (int) $pid, true );
		}
		$wpdb->delete( $variants_tbl, array( 'landing_id' => $landing_id ), array( '%d' ) );
		$wpdb->delete(
			Config::table( 'landings' ),
			array( 'id' => $landing_id, 'workspace_id' => $workspace_id ),
			array( '%d', '%d' )
		);
		return true;
	}

	/**
	 * Mark landing published & touch updated_at when its editor publishes.
	 */
	public static function mark_published( int $wp_post_id, string $title = '' ): void {
		global $wpdb;
		$info = self::find_by_post_id( $wp_post_id );
		if ( ! $info ) {
			return;
		}
		$data    = array(
			'updated_at' => Config::now(),
		);
		$formats = array( '%s' );
		if ( 'draft' === $info['status'] ) {
			$data['status'] = 'published';
			$formats[]      = '%s';
		}
		if ( '' !== trim( $title ) ) {
			$data['name'] = mb_substr( sanitize_text_field( $title ), 0, 160 );
			$formats[]    = '%s';
		}
		$wpdb->update(
			Config::table( 'landings' ),
			$data,
			array( 'id' => (int) $info['id'] ),
			$formats,
			array( '%d' )
		);
	}

	/**
	 * Signed preview URL for embedding a landing variant inside aurora-studio iframe.
	 */
	public static function preview_url( int $wp_post_id ): string {
		return add_query_arg(
			array(
				Config::QUERY_PREVIEW => $wp_post_id,
				'_lt_nonce'           => wp_create_nonce( 'lt_preview_' . $wp_post_id ),
			),
			home_url( '/' )
		);
	}

	/**
	 * W3C WCAG relative luminance contrast picker (#ffffff or #0f172a).
	 */
	public static function contrast_color( string $hex ): string {
		$h = ltrim( Sanitizer::color( $hex, '#2563eb' ), '#' );
		if ( 3 === strlen( $h ) ) {
			$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}
		$rgb = array(
			hexdec( substr( $h, 0, 2 ) ) / 255,
			hexdec( substr( $h, 2, 2 ) ) / 255,
			hexdec( substr( $h, 4, 2 ) ) / 255,
		);
		$lin = array_map( static fn( float $c ): float => $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4, $rgb );
		$lum = 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
		$contrast_white = 1.05 / ( $lum + 0.05 );
		$contrast_dark  = ( $lum + 0.05 ) / 0.05;
		return $contrast_white >= $contrast_dark ? '#ffffff' : '#0f172a';
	}

	/**
	 * Compile page-scoped Design Tokens into Litheme's native --lt-* CSS variables.
	 */
	public static function compile_tokens_css( array $tokens, string $scene_asset_url = '' ): string {
		$t       = array_merge( self::default_tokens(), $tokens );
		$primary = Sanitizer::color( $t['primary'], '#2563eb' );
		$hover   = Sanitizer::color( $t['primaryHover'], '#1d4ed8' );
		$accent  = Sanitizer::color( $t['accent'], '#0ea5e9' );
		$ink     = Sanitizer::color( $t['ink'], '#0f172a' );
		$canvas  = Sanitizer::color( $t['canvas'], '#ffffff' );
		$width   = Sanitizer::length( (string) $t['containerWidth'], '1200px' );
		$rad_m   = Sanitizer::length( (string) $t['radiusM'], '8px' );
		$rad_l   = Sanitizer::length( (string) $t['radiusL'], '14px' );
		$on_pri  = self::contrast_color( $primary );
		$scene   = '' !== $scene_asset_url ? $scene_asset_url : ( LITHEME_URI . 'assets/images/blue-hour.webp' );

		$font_body = '-apple-system, BlinkMacSystemFont, "Segoe UI", "Helvetica Neue", Arial, "PingFang SC", "Hiragino Sans GB", "Microsoft YaHei", sans-serif';
		$font_head = 'editorial' === $t['fontStyle']
			? 'Georgia, "Noto Serif SC", "Songti SC", serif'
			: 'var(--lt-font-family)';

		$vars = array(
			'--lt-primary'          => $primary,
			'--lt-on-primary'       => $on_pri,
			'--lt-brand'            => $primary,
			'--lt-color'            => $primary,
			'--lt-primary-hover'    => $hover,
			'--lt-brand-hover'      => $hover,
			'--lt-hover'            => $hover,
			'--lt-accent'           => $accent,
			'--lt-ink'              => $ink,
			'--lt-canvas'           => $canvas,
			'--lt-container'        => $width,
			'--lt-container-width'  => $width,
			'--lt-font-family'      => $font_body,
			'--lt-title-font'       => $font_head,
			'--lt-border-radius-m'  => $rad_m,
			'--lt-btn-radius'       => $rad_m,
			'--lt-border-radius-l'  => $rad_l,
			'--lt-radius'           => $rad_l,
			'--lt-scene-image'      => 'url("' . esc_url_raw( $scene ) . '")',
		);

		$rules = '';
		foreach ( $vars as $k => $v ) {
			if ( '' !== $v ) {
				$rules .= $k . ':' . $v . ';';
			}
		}
		$css = ':root{' . $rules . '}';
		$css .= 'html[data-lt-theme="dark"]{--lt-canvas:#090d16;--lt-ink:#f8fafc;}';
		$css .= 'body.lt-landing-page{background-color:var(--lt-canvas);color:var(--lt-ink);}';
		$css .= '.lt-btn--primary,.lt-btn.is-primary{color:var(--lt-on-primary,#ffffff);}';
		return $css;
	}

	private static function format( object $row ): array {
		global $wpdb;
		$id           = (int) $row->id;
		$variants_tbl = Config::table( 'variants' );
		$variants     = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$variants_tbl} WHERE landing_id = %d ORDER BY is_control DESC, id ASC",
				$id
			)
		);

		$variant_list    = array();
		$primary_post_id = 0;
		foreach ( $variants ?: array() as $v ) {
			$pid = (int) $v->wp_post_id;
			if ( 0 === $primary_post_id ) {
				$primary_post_id = $pid;
			}
			$variant_list[] = array(
				'id'            => (int) $v->id,
				'wpPostId'      => $pid,
				'locale'        => (string) $v->locale,
				'variantKey'    => (string) $v->variant_key,
				'label'         => (string) $v->label,
				'trafficWeight' => (int) $v->traffic_weight,
				'isControl'     => (bool) $v->is_control,
				'status'        => (string) $v->status,
				'previewUrl'    => self::preview_url( $pid ),
			);
		}

		$decode = static function ( ?string $json, array $defaults ): array {
			$arr = is_string( $json ) && '' !== $json ? json_decode( $json, true ) : array();
			return is_array( $arr ) ? array_merge( $defaults, $arr ) : $defaults;
		};

		$slug     = (string) $row->slug;
		$revision = $primary_post_id > 0 ? max( 1, (int) get_post_meta( $primary_post_id, Tree::REVISION_KEY, true ) ) : 1;

		return array(
			'id'              => $id,
			'uuid'            => (string) $row->uuid,
			'workspaceId'     => (int) $row->workspace_id,
			'name'            => (string) $row->name,
			'slug'            => $slug,
			'publicUrl'       => Config::landing_url( $slug ),
			'defaultLocale'   => (string) $row->default_locale,
			'status'          => (string) $row->status,
			'activeReleaseId' => (int) ( $row->active_release_id ?? 0 ),
			'abEnabled'       => ! empty( $row->ab_enabled ),
			'primaryPostId'   => $primary_post_id,
			'previewUrl'      => $primary_post_id > 0 ? self::preview_url( $primary_post_id ) : '',
			'revision'        => $revision,
			'variants'        => $variant_list,
			'seo'             => $decode( $row->seo_json ?? null, array( 'title' => (string) $row->name, 'description' => '', 'ogImage' => '', 'noindex' => false ) ),
			'tokens'          => $decode( $row->tokens_json ?? null, self::default_tokens() ),
			'chrome'          => $decode( $row->chrome_json ?? null, self::default_chrome() ),
			'pixels'          => $decode( $row->pixels_json ?? null, array( 'ga4Id' => '', 'metaPixelId' => '', 'tiktokPixelId' => '' ) ),
			'createdAt'       => (string) $row->created_at,
			'updatedAt'       => (string) $row->updated_at,
		);
	}

	private static function unique_slug( string $source ): string {
		global $wpdb;
		// Strip percent-encoded UTF-8 sequences and non-ASCII chars so URLs stay clean & portable.
		$ascii = strtolower( trim( preg_replace( '/[^a-zA-Z0-9]+/', '-', remove_accents( $source ) ) ?? '' ) );
		$base  = trim( preg_replace( '/-+/', '-', $ascii ) ?? '', '-' );
		if ( '' === $base || strlen( $base ) < 3 ) {
			$base = 'lp-' . substr( bin2hex( random_bytes( 4 ) ), 0, 6 );
		}
		$base = substr( $base, 0, 56 );
		$tbl  = Config::table( 'landings' );
		$slug = $base;
		$i    = 0;
		while ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tbl} WHERE slug = %s LIMIT 1", $slug ) ) ) {
			$i++;
			$slug = substr( $base, 0, 48 ) . '-' . substr( bin2hex( random_bytes( 3 ) ), 0, 6 );
			if ( $i > 10 ) {
				$slug = 'lp-' . bin2hex( random_bytes( 6 ) );
				break;
			}
		}
		return $slug;
	}
}
