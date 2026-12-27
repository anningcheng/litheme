<?php
namespace Litheme\Core;

defined( 'ABSPATH' ) || exit;

final class PostFilters {
	public const SORTS = [
		'latest'   => [ '最新发布', 'date', 'DESC' ],
		'oldest'   => [ '最早发布', 'date', 'ASC' ],
		'updated'  => [ '最近更新', 'modified', 'DESC' ],
		'comments' => [ '评论最多', 'comment_count', 'DESC' ],
	];

	public static function boot(): void {
		add_action( 'pre_get_posts', [ self::class, 'apply' ] );
	}

	private static function types(): array {
		$types = get_post_types( [ 'public' => true, 'exclude_from_search' => false ], 'objects' );
		unset( $types['attachment'] );
		return array_filter( $types, 'is_post_type_viewable' );
	}

	/** The header, builder module and result list offer the same searchable types. */
	public static function type_options( string $selected = '' ): string {
		$html = '<option value="">全部内容</option>';
		foreach ( self::types() as $key => $type ) {
			$html .= '<option value="' . esc_attr( $key ) . '"' . selected( $selected, $key, false ) . '>' . esc_html( $type->labels->name ) . '</option>';
		}
		return $html;
	}

	private static function field( string $name ): string {
		return is_string( $_GET[ $name ] ?? null ) ? trim( wp_unslash( $_GET[ $name ] ) ) : '';
	}

	public static function apply( \WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() || $query->is_feed() || $query->is_preview() ||
			( defined( 'REST_REQUEST' ) && REST_REQUEST ) || isset( $_GET['lt_account'] ) ) return;
		$catalog = ! $query->is_search() && ( $query->is_post_type_archive( Products::TYPE ) || $query->is_tax( Products::TAXONOMY ) );
		$docs = ! $query->is_search() && $query->is_post_type_archive( Docs::TYPE );
		if ( ! ( $docs || $catalog || $query->is_search() || $query->is_home() || $query->is_category() || $query->is_tag() ) ) return;

		$scope = self::field( 'lt_scope' );
		if ( $catalog || $docs ) {
			$query->set( 'post_type', $docs ? Docs::TYPE : Products::TYPE );
			$query->set( 'post_status', 'publish' );
			$query->set( 'has_password', false );
			if ( $catalog ) $query->set( 'orderby', [ 'menu_order' => 'ASC', 'date' => 'DESC', 'ID' => 'DESC' ] );
		} elseif ( $query->is_search() && isset( self::types()[ $scope ] ) ) {
			$query->set( 'post_type', $scope );
			$query->set( 'lt_scope', $scope );
		} elseif ( ! $query->is_category() && preg_match( '/^category:([1-9][0-9]*)$/D', $scope, $match )
			&& get_category( (int) $match[1] ) instanceof \WP_Term ) {
			$query->set( 'cat', (int) $match[1] );
			$query->set( 'post_type', 'post' );
			$query->set( 'lt_scope', $scope );
			$query->set( 'ignore_sticky_posts', true );
		}

		// Set s after WP has identified the archive so its template and term are preserved.
		if ( ! $query->is_search() ) {
			$keyword = mb_substr( self::field( 'lt_keyword' ), 0, 100 );
			if ( $keyword !== '' ) {
				// WP_Query URL-decodes the main query when there is no native ?s= argument.
				$query->set( 's', rawurlencode( $keyword ) );
				$query->set( 'ignore_sticky_posts', true );
			} elseif ( $docs ) {
				$query->set( 'orderby', [ 'modified' => 'DESC', 'ID' => 'DESC' ] );
			}
		}
		if ( $docs ) return;
		$sort = self::field( 'lt_sort' );
		if ( isset( self::SORTS[ $sort ] ) && ( ! $catalog || $sort !== 'comments' ) ) {
			[, $field, $direction] = self::SORTS[ $sort ];
			$query->set( 'lt_sort', $sort );
			$query->set( 'orderby', [ $field => $direction, 'ID' => $direction ] );
			$query->set( 'ignore_sticky_posts', true );
		}
	}
}
