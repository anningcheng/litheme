<?php
/**
 * 落地页写入流程：创建、更新、复制、删除与发布提交。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Landings;

use InvalidArgumentException;
use Litheme\Core\Tree;
use Litheme\Saas\Config;
use Litheme\Saas\Context;
use Litheme\Saas\Landings;
use Litheme\Saas\Moderation;
use Litheme\Saas\QuotaGuard;
use Litheme\Saas\Workspaces;
use Litheme\Support\Sanitizer;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * 落地页写入与生命周期流程。
 */
final class Writer {

	public static function schedule( array $data, array $existing = array() ): array|WP_Error {
		$fields = array();
		foreach ( array( 'publishAt' => 'publish_at', 'expireAt' => 'expire_at' ) as $key => $column ) {
			$value = array_key_exists( $key, $data ) ? $data[ $key ] : ( $existing[ $key ] ?? null );
			if ( null === $value || '' === $value ) {
				$fields[ $column ] = null;
				continue;
			}
			if ( ! is_string( $value ) || ! preg_match( '/^([1-9]\d{3})-(\d{2})-(\d{2}) (?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D', $value, $parts )
				|| ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
				return new WP_Error( 'lt_invalid_schedule', '请填写有效的上线和下线时间。', array( 'status' => 400 ) );
			}
			$fields[ $column ] = $value;
		}
		if ( $fields['publish_at'] && $fields['expire_at'] && $fields['expire_at'] <= $fields['publish_at'] ) {
			return new WP_Error( 'lt_invalid_schedule', '下线时间必须晚于上线时间。', array( 'status' => 400 ) );
		}
		return $fields;
	}

	/**
	 * 创建新落地页、主变体及对应的 lt_landing 文章。
	 *
	 * @return array|WP_Error
	 */
	public static function create( int $workspace_id, int $user_id, array $data ): array|WP_Error {
		global $wpdb;
		$ws = Workspaces::get( $workspace_id );
		if ( ! $ws ) {
			return new WP_Error( 'lt_workspace_not_found', '工作空间不存在。', array( 'status' => 404 ) );
		}
		$access = QuotaGuard::can_create_landings( $user_id );
		if ( is_wp_error( $access ) ) {
			return $access;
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
		$schedule = self::schedule( $data );
		if ( is_wp_error( $schedule ) ) {
			return $schedule;
		}
		$locale = ! empty( $data['locale'] ) && preg_match( '/^[a-z]{2}(?:-[A-Z]{2})?$/', (string) $data['locale'] )
			? (string) $data['locale']
			: $ws['defaultLocale'];
		$requested = trim( (string) ( $data['slug'] ?? '' ) );
		$slug      = '' === $requested ? Slug::unique_slug( $name ) : Slug::check_slug( $requested );
		if ( is_wp_error( $slug ) ) {
			return $slug;
		}
		$preset = isset( $data['preset'] ) && is_string( $data['preset'] ) ? sanitize_key( $data['preset'] ) : 'saas-hero';
		$raw_modules = isset( $data['modules'] ) && is_array( $data['modules'] )
			? $data['modules']
			: StarterData::starter_tree( $preset, $name );

		$now  = Config::now();
		$uuid = Config::uuid();

		$seo    = array( 'title' => $name, 'description' => '', 'ogImage' => '', 'noindex' => false );
		$tokens = StarterData::default_tokens();
		$chrome = StarterData::default_chrome();
		$chrome['brandName'] = $ws['name'];

		// 在插入任何内容之前，先在落地页作用域内严格校验模块。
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

		$landings_tbl = LandingRepository::table( 'landings' );
		$inserted     = $wpdb->insert(
			$landings_tbl,
			array(
				'uuid'             => $uuid,
				'workspace_id'     => $workspace_id,
				'name'             => $name,
				'slug'             => $slug,
				'default_locale'   => $locale,
				'status'           => 'draft',
				'publish_at'       => $schedule['publish_at'],
				'expire_at'        => $schedule['expire_at'],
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
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);

		if ( false === $inserted ) {
			wp_delete_post( $post_id, true );
			return new WP_Error( 'lt_db_error', '创建落地页失败，请稍后重试。', array( 'status' => 500 ) );
		}
		$landing_id = (int) $wpdb->insert_id;

		$variants_tbl = LandingRepository::table( 'variants' );
		$variant_created = $wpdb->insert(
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
		if ( ! $variant_created ) {
			$wpdb->delete( $landings_tbl, array( 'id' => $landing_id, 'workspace_id' => $workspace_id ), array( '%d', '%d' ) );
			wp_delete_post( $post_id, true );
			return new WP_Error( 'lt_variant_create_failed', '创建默认页面失败，请稍后重试。', array( 'status' => 500 ) );
		}

		update_post_meta( $post_id, Landings::META_WORKSPACE, $workspace_id );
		update_post_meta( $post_id, Landings::META_LANDING, $landing_id );
		update_post_meta( $post_id, Landings::META_VARIANT, 'A' );
		update_post_meta( $post_id, Tree::REVISION_KEY, 1 );
		Context::run(
			$workspace_id,
			true,
			static function () use ( $post_id, $tree ): void {
				Tree::save( $post_id, $tree );
			}
		);

		return Query::get( $landing_id ) ?: new WP_Error( 'lt_not_found', '读取新建落地页失败。', array( 'status' => 500 ) );
	}

	/**
	 * 更新落地页元数据、slug、状态、SEO、设计令牌或页面外壳配置。
	 *
	 * @return array|WP_Error
	 */
	public static function update( int $workspace_id, int $landing_id, array $data ): array|WP_Error {
		global $wpdb;
		$existing = Query::get( $landing_id, $workspace_id );
		if ( ! $existing ) {
			return new WP_Error( 'lt_landing_not_found', '落地页不存在。', array( 'status' => 404 ) );
		}

		$fields  = array();
		$formats = array();
		if ( array_key_exists( 'publishAt', $data ) || array_key_exists( 'expireAt', $data ) ) {
			$fields = self::schedule( $data, $existing );
			if ( is_wp_error( $fields ) ) {
				return $fields;
			}
			$formats = array( '%s', '%s' );
		}

		if ( array_key_exists( 'name', $data ) ) {
			$name = trim( sanitize_text_field( (string) $data['name'] ) );
			if ( '' === $name ) {
				return new WP_Error( 'lt_invalid_name', '落地页名称不能为空。', array( 'status' => 400 ) );
			}
			$fields['name'] = mb_substr( $name, 0, 160 );
			$formats[]      = '%s';
		}

		if ( array_key_exists( 'slug', $data ) && $data['slug'] !== $existing['slug'] ) {
			$slug = Slug::check_slug( (string) $data['slug'], $landing_id );
			if ( is_wp_error( $slug ) ) {
				return $slug;
			}
			$fields['slug'] = $slug;
			$formats[]      = '%s';
		}

		if ( array_key_exists( 'status', $data ) ) {
			if ( 'banned' === $existing['status'] ) {
				return new WP_Error( 'lt_landing_banned', '该落地页已封禁，无法更改发布状态。', array( 'status' => 403 ) );
			}
			$status = (string) $data['status'];
			if ( ! in_array( $status, array( 'draft', 'paused' ), true ) ) {
				return new WP_Error( 'lt_invalid_status', '此处仅可暂停或转为草稿，请通过发布入口上线。', array( 'status' => 400 ) );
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
			$merged                = array_merge( StarterData::default_tokens(), $existing['tokens'], $data['tokens'] );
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
			$merged                = array_merge( StarterData::default_chrome(), $existing['chrome'], $data['chrome'] );
			$cta_url = Sanitizer::url( $merged['ctaUrl'] );
			if ( 'minimal' === $merged['headerMode'] && ! empty( $merged['ctaLabel'] ) && ! $cta_url ) {
				return new WP_Error( 'lt_invalid_cta', '请填写有效的页头按钮链接，例如 #contact 或完整网址。', array( 'status' => 400 ) );
			}
			$clean_chrome          = array(
				'headerMode'       => in_array( $merged['headerMode'], array( 'none', 'minimal' ), true ) ? $merged['headerMode'] : 'none',
				'brandName'        => mb_substr( sanitize_text_field( (string) $merged['brandName'] ), 0, 80 ),
				'ctaLabel'         => mb_substr( sanitize_text_field( (string) $merged['ctaLabel'] ), 0, 40 ),
				'ctaUrl'           => $cta_url,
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
			$saved = $wpdb->update(
				LandingRepository::table( 'landings' ),
				$fields,
				array( 'id' => $landing_id, 'workspace_id' => $workspace_id ),
				$formats,
				array( '%d', '%d' )
			);
			if ( false === $saved ) {
				return new WP_Error( 'lt_landing_update_failed', '保存落地页设置失败，请稍后重试。', array( 'status' => 500 ) );
			}
		}

		if ( isset( $fields['name'] ) && ! empty( $existing['primaryPostId'] ) ) {
			wp_update_post(
				array(
					'ID'         => (int) $existing['primaryPostId'],
					'post_title' => $fields['name'],
				)
			);
		}

		return Query::get( $landing_id, $workspace_id ) ?: $existing;
	}

	/**
	 * 在同一工作空间内复制现有落地页。
	 *
	 * @return array|WP_Error
	 */
	public static function duplicate( int $workspace_id, int $landing_id, int $user_id ): array|WP_Error {
		$source = Query::get( $landing_id, $workspace_id );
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
	 * 永久删除落地页、其变体与文章、发布记录以及磁盘上编译生成的静态文件。
	 */
	public static function delete( int $workspace_id, int $landing_id ): bool {
		global $wpdb;
		$existing = Query::get( $landing_id, $workspace_id );
		if ( ! $existing ) {
			return false;
		}
		$variants_tbl = LandingRepository::table( 'variants' );
		$post_ids     = $wpdb->get_col( $wpdb->prepare( "SELECT wp_post_id FROM {$variants_tbl} WHERE landing_id = %d", $landing_id ) );
		foreach ( $post_ids ?: array() as $pid ) {
			wp_delete_post( (int) $pid, true );
		}
		$wpdb->delete( $variants_tbl, array( 'landing_id' => $landing_id ), array( '%d' ) );
		$wpdb->delete( LandingRepository::table( 'releases' ), array( 'landing_id' => $landing_id ), array( '%d' ) );
		$wpdb->delete(
			LandingRepository::table( 'landings' ),
			array( 'id' => $landing_id, 'workspace_id' => $workspace_id ),
			array( '%d', '%d' )
		);

		// 清理磁盘上已编译的静态 HTML 发布快照，防止残留孤立文件。
		$uuid = sanitize_file_name( (string) ( $existing['uuid'] ?? '' ) );
		if ( '' !== $uuid ) {
			$uploads = wp_get_upload_dir();
			$base    = rtrim( (string) ( $uploads['basedir'] ?? '' ), '/\\' ) . '/lt-releases';
			$dir     = $base . '/' . $uuid;
			if ( is_dir( $dir ) && str_starts_with( (string) realpath( $dir ), (string) realpath( $base ) ) ) {
				$it = new \RecursiveIteratorIterator(
					new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
					\RecursiveIteratorIterator::CHILD_FIRST
				);
				foreach ( $it as $f ) {
					$f->isDir() ? @rmdir( $f->getPathname() ) : @unlink( $f->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
				@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
		return true;
	}

	/**
	 * 编译器仅在文件全部写入后才激活该发布版本。
	 */
	public static function publish_post( int $wp_post_id, string $title ): array|WP_Error {
		global $wpdb;
		$info = Query::find_by_post_id( $wp_post_id );
		if ( ! $info ) {
			return new WP_Error( 'lt_landing_not_found', '落地页不存在。', array( 'status' => 404 ) );
		}
		if ( (int) $info['primaryPostId'] === $wp_post_id && '' !== trim( $title ) && $info['name'] !== $title ) {
			$saved = $wpdb->update(
				LandingRepository::table( 'landings' ),
				array( 'name' => mb_substr( sanitize_text_field( $title ), 0, 160 ) ),
				array( 'id' => $info['id'], 'workspace_id' => $info['workspaceId'] ),
				array( '%s' ),
				array( '%d', '%d' )
			);
			if ( false === $saved ) {
				return new WP_Error( 'lt_landing_title_failed', '项目名称保存失败。', array( 'status' => 500 ) );
			}
		}
		return Moderation::submit_or_publish( $info['workspaceId'], $info['id'], get_current_user_id() );
	}
}
