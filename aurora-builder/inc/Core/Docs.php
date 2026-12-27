<?php
namespace Litheme\Core;

defined( 'ABSPATH' ) || exit;

final class Docs {
	public const TYPE = 'lt_doc';
	public const ORDER = [ 'menu_order' => 'ASC', 'title' => 'ASC', 'ID' => 'ASC' ];

	private static ?array $directory = null;
	private static array $children = [];

	public static function boot(): void {
		add_action( 'init', [ self::class, 'register' ] );
	}

	public static function register(): void {
		register_post_type( self::TYPE, [
			'labels' => [
				'name' => '文档', 'singular_name' => '文档', 'menu_name' => '文档中心',
				'archives' => '文档中心', 'all_items' => '所有文档', 'add_new' => '新建文档',
				'add_new_item' => '新建文档', 'edit_item' => '编辑文档', 'new_item' => '新文档',
				'view_item' => '查看文档', 'view_items' => '查看文档中心', 'search_items' => '搜索文档',
				'parent_item_colon' => '上级文档', 'not_found' => '没有找到文档',
				'not_found_in_trash' => '回收站中没有文档',
			],
			'public' => true, 'show_in_rest' => true, 'show_in_nav_menus' => true,
			'has_archive' => true, 'hierarchical' => true, 'menu_icon' => 'dashicons-book-alt',
			// ID links survive moves between chapters and work without rewriting site rules.
			'rewrite' => false, 'query_var' => false,
			'capability_type' => 'page', 'map_meta_cap' => true,
			'supports' => [ 'title', 'editor', 'excerpt', 'revisions', 'page-attributes' ],
		] );
	}

	public static function search_form( string $keyword = '' ): string {
		return '<form role="search" method="get" class="lt-doc-search" aria-label="搜索文档" action="' . esc_url( home_url( '/' ) ) . '">' .
			'<input type="hidden" name="post_type" value="' . self::TYPE . '">' .
			'<input type="search" name="lt_keyword" aria-label="文档关键词" placeholder="搜索文档" maxlength="100" value="' . esc_attr( $keyword ) . '">' .
			'<button type="submit" aria-label="搜索文档">' . \Litheme\Support\Icons::render( 'search' ) . '</button></form>';
	}

	/** Directory, section links and reading order share one query per request. */
	public static function directory(): array {
		if ( null !== self::$directory ) return self::$directory;
		$posts = get_posts( [
			'post_type' => self::TYPE, 'post_status' => 'publish', 'has_password' => false,
			'posts_per_page' => -1, 'suppress_filters' => false,
			'update_post_meta_cache' => false, 'update_post_term_cache' => false,
			'orderby' => self::ORDER,
		] );
		$by_id = array_column( $posts, null, 'ID' );
		$branches = [];
		foreach ( $posts as $post ) {
			$parent = isset( $by_id[ $post->post_parent ] ) ? $post->post_parent : 0;
			$branches[ $parent ][] = $post;
		}
		self::$directory = [];
		foreach ( $branches[0] ?? [] as $root ) self::index( $root, 0, $branches );
		// Imported hierarchies may contain a parent cycle with no reachable root.
		foreach ( $posts as $post ) {
			if ( ! isset( self::$directory[ $post->ID ] ) ) self::index( $post, 0, $branches );
		}
		return self::$directory;
	}

	private static function index( \WP_Post $doc, int $parent, array $branches ): void {
		if ( isset( self::$directory[ $doc->ID ] ) ) return;
		self::$directory[ $doc->ID ] = $doc;
		self::$children[ $parent ][ $doc->ID ] = $doc;
		foreach ( $branches[ $doc->ID ] ?? [] as $child ) self::index( $child, $doc->ID, $branches );
	}

	public static function children( int $parent = 0 ): array {
		self::directory();
		return self::$children[ $parent ] ?? [];
	}

	public static function adjacent( int $id ): array {
		$order = array_values( self::directory() );
		$position = array_search( $id, array_column( $order, 'ID' ), true );
		if ( false === $position ) return [];
		return array_filter( [ 'prev' => $order[ $position - 1 ] ?? null, 'next' => $order[ $position + 1 ] ?? null ] );
	}
}
