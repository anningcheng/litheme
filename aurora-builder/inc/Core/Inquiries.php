<?php
namespace Litheme\Core;

defined( 'ABSPATH' ) || exit;

/** Private product requests. Only the dedicated administrator screen displays contact details. */
final class Inquiries {
	private const TYPE = 'lt_inquiry';
	private const MENU = 'lt-inquiries';
	public static string $error = '';

	public static function boot(): void {
		add_action( 'init', [ self::class, 'register' ] );
		add_action( 'template_redirect', [ self::class, 'submit' ], 1 );
		add_action( 'admin_menu', [ self::class, 'menu' ] );
		add_action( 'admin_post_lt_handle_inquiry', [ self::class, 'handle' ] );
	}

	public static function register(): void {
		register_post_type( self::TYPE, [
			'label' => '产品询价', 'public' => false, 'publicly_queryable' => false,
			'show_ui' => false, 'show_in_rest' => false, 'exclude_from_search' => true,
			'can_export' => false, 'rewrite' => false, 'query_var' => false, 'supports' => false,
			'map_meta_cap' => false, 'capability_type' => 'lt_inquiry',
		] );
	}

	public static function enabled( \WP_Post $product ): bool {
		return Settings::get( 'product_inquiries' ) === '1' && $product->post_type === Products::TYPE &&
			$product->post_status === 'publish' && $product->post_password === '' && ! is_preview();
	}

	public static function field( string $name ): string {
		return is_string( $_POST[ $name ] ?? null ) ? trim( wp_unslash( $_POST[ $name ] ) ) : '';
	}

	public static function submit(): void {
		if ( ! isset( $_POST['lt_inquiry_nonce'] ) || ! is_singular( Products::TYPE ) || is_feed() ) return;
		nocache_headers();
		$product = get_queried_object();
		if ( ! self::enabled( $product ) || ! wp_verify_nonce( self::field( 'lt_inquiry_nonce' ), 'lt_inquire_' . $product->ID ) ) {
			wp_die( '此表单已失效，请刷新产品页后重试。', '', [ 'response' => 403, 'back_link' => true ] );
		}
		$name = sanitize_text_field( self::field( 'lt_name' ) );
		$contact = self::field( 'lt_contact' );
		$message = sanitize_textarea_field( self::field( 'lt_message' ) );
		if ( $name === '' || mb_strlen( $name ) > 60 || mb_strlen( $message ) > 1000 ) {
			self::$error = '请填写称呼（最多 60 字），留言不超过 1000 字。';
			return;
		}
		if ( strlen( $contact ) > 120 || ( ! is_email( $contact ) &&
			! ( preg_match( '/^\+?[0-9 ()-]+$/D', $contact ) && preg_match( '/^\d{6,20}$/D', preg_replace( '/\D/', '', $contact ) ) ) ) ) {
			self::$error = '请填写有效的邮箱或联系电话。';
			return;
		}
		if ( self::field( 'lt_consent' ) !== '1' || self::field( 'lt_website' ) !== '' ) {
			self::$error = '请确认同意本站使用你的联系方式回复本次询价。';
			return;
		}
		// Keep a short-lived, site-salted rate limit key. Never store the network address in the request.
		$key = 'lt_inquiry_' . wp_hash( $_SERVER['REMOTE_ADDR'] ?? '' );
		if ( get_transient( $key ) ) {
			self::$error = '刚刚已收到询价，请在一分钟后再提交。';
			return;
		}
		$sku = Products::data( $product->ID )['sku'];
		$record = wp_insert_post( wp_slash( [
			'post_type' => self::TYPE, 'post_status' => 'private', 'post_author' => 0,
			'post_parent' => $product->ID, 'post_title' => $product->post_title,
			'post_content' => wp_json_encode( compact( 'name', 'contact', 'message', 'sku' ), JSON_HEX_TAG | JSON_HEX_AMP ),
			'comment_status' => 'closed', 'ping_status' => 'closed',
		] ), true );
		if ( ! $record || is_wp_error( $record ) ) {
			self::$error = '暂时无法保存询价，请稍后重试。';
			return;
		}
		set_transient( $key, 1, MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'inquiry', 'sent', get_permalink( $product ) ) . '#lt-inquiry', 303 );
		exit;
	}

	public static function menu(): void {
		add_submenu_page( 'edit.php?post_type=' . Products::TYPE, '产品询价', '产品询价', 'manage_options', self::MENU, [ self::class, 'screen' ] );
	}

	private static function url( int $page = 1 ): string {
		return add_query_arg( [ 'post_type' => Products::TYPE, 'page' => self::MENU, 'paged' => $page ], admin_url( 'edit.php' ) );
	}

	public static function handle(): void {
		if ( ! current_user_can( 'manage_options' ) || $_SERVER['REQUEST_METHOD'] !== 'POST' ) wp_die( '无权处理询价。', '', [ 'response' => 403 ] );
		$id = (int) self::field( 'inquiry_id' );
		check_admin_referer( 'lt_handle_' . $id );
		if ( $id < 1 || get_post_type( $id ) !== self::TYPE || get_post_status( $id ) !== 'private' ) wp_die( '询价记录不存在。' );
		$ok = match ( self::field( 'operation' ) ) {
			'done' => update_post_meta( $id, '_lt_handled', '1' ) || get_post_meta( $id, '_lt_handled', true ) === '1',
			'reopen' => delete_post_meta( $id, '_lt_handled' ) || ! get_post_meta( $id, '_lt_handled', true ),
			'delete' => self::field( 'confirm' ) === '1' && wp_delete_post( $id, true ),
			default => false,
		};
		if ( ! $ok ) wp_die( '未能更新询价，请刷新列表后重试。' );
		wp_safe_redirect( self::url( max( 1, (int) self::field( 'paged' ) ) ), 303 );
		exit;
	}

	public static function screen(): void {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( '无权查看询价。', '', [ 'response' => 403 ] );
		$page = max( 1, (int) filter_var( $_GET['paged'] ?? 1, FILTER_VALIDATE_INT ) );
		$list = new \WP_Query( [
			'post_type' => self::TYPE, 'post_status' => 'private', 'posts_per_page' => 20,
			'paged' => $page, 'orderby' => [ 'date' => 'DESC', 'ID' => 'DESC' ],
		] );
		require LITHEME_DIR . '/templates/admin-inquiries.php';
	}
}
