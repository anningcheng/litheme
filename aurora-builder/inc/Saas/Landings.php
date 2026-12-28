<?php
/**
 * 多租户落地页与变体生命周期服务。
 *
 * 每个落地页拥有 1..N 个变体（语言区域 × A/B 键），每个变体
 * 与一个私有的 `lt_landing` WordPress 文章一一对应，该文章存储经过校验的
 * 模块树（`_lt_modules`）、编译后的 CSS、修订版本和快照。
 *
 * 本类保留公共门面与编排入口；按职责拆分的实现位于 Landings\* 子命名空间。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use Litheme\Saas\Landings\Presenter;
use Litheme\Saas\Landings\Query;
use Litheme\Saas\Landings\Slug;
use Litheme\Saas\Landings\StarterData;
use Litheme\Saas\Landings\Writer;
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
	 * 注册用于承载可编辑落地页树的私有 CPT。
	 * 绝不在公开查询、站内搜索、订阅源或 wp-admin 菜单中暴露。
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

	/* ---------- 设计令牌与起始内容：委托 StarterData ---------- */

	/** 委托至 StarterData：默认的页面级设计令牌。 */
	public static function default_tokens(): array {
		return StarterData::default_tokens();
	}

	/** 委托至 StarterData：默认的逐页独立页面外壳配置。 */
	public static function default_chrome(): array {
		return StarterData::default_chrome();
	}

	/** 委托至 StarterData：内置起始模块树。 */
	public static function starter_tree( string $preset = 'blank', string $title = '' ): array {
		return StarterData::starter_tree( $preset, $title );
	}

	/* ---------- 可用性与呈现：委托 Presenter ---------- */

	/** 委托至 Presenter：定时发布可用性状态。 */
	public static function availability( array $landing ): string {
		return Presenter::availability( $landing );
	}

	/** 委托至 Presenter：是否处于可访问的已发布状态。 */
	public static function is_live( array $landing ): bool {
		return Presenter::is_live( $landing );
	}

	/* ---------- 写入流程：委托 Writer ---------- */

	/** 委托至 Writer：创建新落地页、主变体及对应文章。 */
	public static function create( int $workspace_id, int $user_id, array $data ): array|WP_Error {
		return Writer::create( $workspace_id, $user_id, $data );
	}

	/* ---------- 查询与权限：委托 Query ---------- */

	/** 委托至 Query：列出工作空间内的落地页。 */
	public static function list_for_workspace( int $workspace_id, string $search = '', string $status = '', int $limit = 200, int $offset = 0 ): array {
		return Query::list_for_workspace( $workspace_id, $search, $status, $limit, $offset );
	}

	/** 委托至 Query：落地页下拉选项。 */
	public static function options( int $workspace_id ): array {
		return Query::options( $workspace_id );
	}

	/** 委托至 Query：按 ID 获取单个落地页。 */
	public static function get( int $landing_id, int $workspace_id = 0 ): ?array {
		return Query::get( $landing_id, $workspace_id );
	}

	/** 委托至 Query：按公开 slug 获取单个落地页。 */
	public static function get_by_slug( string $slug ): ?array {
		return Query::get_by_slug( $slug );
	}

	/** 委托至 Query：根据底层 lt_landing 文章 ID 解析落地页及变体记录。 */
	public static function find_by_post_id( int $wp_post_id ): ?array {
		return Query::find_by_post_id( $wp_post_id );
	}

	/** 委托至 Query：通过工作空间 RBAC 检查用户能否编辑指定文章。 */
	public static function can_edit_post( int $wp_post_id, int $user_id ): bool {
		return Query::can_edit_post( $wp_post_id, $user_id );
	}

	/** 委托至 Writer：更新落地页元数据、slug、状态、SEO、设计令牌或页面外壳配置。 */
	public static function update( int $workspace_id, int $landing_id, array $data ): array|WP_Error {
		return Writer::update( $workspace_id, $landing_id, $data );
	}

	/** 委托至 Writer：在同一工作空间内复制现有落地页。 */
	public static function duplicate( int $workspace_id, int $landing_id, int $user_id ): array|WP_Error {
		return Writer::duplicate( $workspace_id, $landing_id, $user_id );
	}

	/** 委托至 Writer：永久删除落地页、其变体与文章、发布记录以及静态文件。 */
	public static function delete( int $workspace_id, int $landing_id ): bool {
		return Writer::delete( $workspace_id, $landing_id );
	}

	/** 委托至 Writer：编译器写完全部文件后激活发布版本。 */
	public static function publish_post( int $wp_post_id, string $title ): array|WP_Error {
		return Writer::publish_post( $wp_post_id, $title );
	}

	/* ---------- 其余呈现辅助：委托 Presenter ---------- */

	/** 委托至 Presenter：带签名的预览 URL。 */
	public static function preview_url( int $wp_post_id ): string {
		return Presenter::preview_url( $wp_post_id );
	}

	/** 委托至 Presenter：W3C WCAG 相对亮度对比色选择器。 */
	public static function contrast_color( string $hex ): string {
		return Presenter::contrast_color( $hex );
	}

	/** 委托至 Presenter：将页面级设计令牌编译为 --lt-* CSS 变量。 */
	public static function compile_tokens_css( array $tokens, string $scene_asset_url = '' ): string {
		return Presenter::compile_tokens_css( $tokens, $scene_asset_url );
	}
}
