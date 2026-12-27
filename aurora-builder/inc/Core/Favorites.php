<?php
namespace Litheme\Core;

defined( 'ABSPATH' ) || exit;

final class Favorites {
	private const PER_PAGE = 10;

	public static function boot(): void {
		add_action( 'template_redirect', [ self::class, 'submit' ], 1 );
	}

	public static function enabled(): bool {
		return Account::enabled() && Settings::get( 'account_favorites' ) === '1';
	}

	public static function available( \WP_Post $post ): bool {
		return $post->post_type === 'post' && $post->post_status === 'publish' && $post->post_password === '';
	}

	private static function key(): string {
		// User metadata is shared across sites, post IDs are not.
		return '_lt_favorite_' . get_current_blog_id();
	}

	private static function ids(): array {
		return get_user_meta( get_current_user_id(), self::key() );
	}

	public static function contains( int $id ): bool {
		return in_array( (string) $id, self::ids(), true );
	}

	public static function remove( string $id ): bool {
		if ( ! filter_var( $id, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] ) ) return false;
		return ! self::contains( (int) $id ) || delete_user_meta( get_current_user_id(), self::key(), (int) $id );
	}

	/** An explicit desired state keeps retried submissions from toggling the item twice. */
	public static function submit(): void {
		if ( ! isset( $_POST['lt_favorite'] ) || ! is_singular( 'post' ) || is_feed() || Preview::is_active() ) return;
		$post = get_queried_object();
		$nonce = $_POST['_lt_nonce'] ?? '';
		$state = $_POST['lt_favorite'];
		if ( ! self::enabled() || ! is_user_logged_in() || ! self::available( $post ) ||
			! is_string( $nonce ) || ! wp_verify_nonce( wp_unslash( $nonce ), 'lt_favorite_' . $post->ID ) ||
			! in_array( $state, [ '0', '1' ], true ) ) {
			self::error( '当前无法收藏，请刷新页面并确认登录状态。', 403 );
		}
		$saved = $state === '1';
		$ok = $saved
			? self::contains( $post->ID ) || add_user_meta( get_current_user_id(), self::key(), $post->ID )
			: self::remove( (string) $post->ID );
		if ( ! $ok ) self::error( '无法更新收藏，请稍后重试。', 500 );
		if ( wp_is_json_request() ) wp_send_json_success( [ 'saved' => $saved ] );
		wp_safe_redirect( wp_get_canonical_url( $post ) . '#lt-favorite', 303 );
		exit;
	}

	private static function error( string $message, int $status ): void {
		if ( wp_is_json_request() ) wp_send_json_error( $message, $status );
		wp_die( $message, '', [ 'response' => $status, 'back_link' => true ] );
	}

	/** Clamp the requested page after removing its last item, including for the form redirect. */
	public static function page(): array {
		$ids = array_unique( array_reverse( self::ids() ) );
		$pages = max( 1, (int) ceil( count( $ids ) / self::PER_PAGE ) );
		$page = min( $pages, max( 1, (int) filter_var( $_GET['favorites_page'] ?? 1, FILTER_VALIDATE_INT ) ) );
		return [
			'number' => $page, 'pages' => $pages,
			'ids' => array_slice( $ids, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE ),
		];
	}

	/** A removed or protected post can still be unfavorited without revealing its title. */
	public static function items( array $slice ): array {
		$posts = $slice ? get_posts( [
			'post__in' => $slice, 'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false,
			'numberposts' => self::PER_PAGE, 'suppress_filters' => false,
		] ) : [];
		$by_id = array_column( $posts, null, 'ID' );
		$items = [];
		foreach ( $slice as $id ) {
			$post = $by_id[ $id ] ?? null;
			if ( ! $post || ! self::available( $post ) ) {
				$items[] = [ 'id' => $id, 'title' => '文章已不可用', 'date' => '', 'url' => '' ];
				continue;
			}
			$items[] = [
				'id' => $id, 'title' => wp_specialchars_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES ) ?: '无标题文章',
				'date' => get_the_date( 'Y-m-d', $post ), 'url' => esc_url_raw( get_permalink( $post ) ),
			];
		}
		return $items;
	}
}
