<?php
namespace Litheme\Core;

defined( 'ABSPATH' ) || exit;

/** Site-local inbox. Each row belongs to one recipient. */
final class Notifications {
	private const VERSION = '1';
	private const OPTION = 'lt_notifications_schema';

	public static function boot(): void {
		add_action( 'after_switch_theme', [ self::class, 'install' ], 5 );
		add_action( 'admin_notices', [ self::class, 'notice' ] );
		add_action( 'admin_post_lt_install_notifications', [ self::class, 'setup' ] );
		add_action( 'register_new_user', [ self::class, 'welcome' ] );
		add_action( 'after_password_reset', [ self::class, 'password_reset' ] );
		add_action( 'deleted_user', [ self::class, 'remove_user' ] );
		add_action( 'remove_user_from_blog', [ self::class, 'remove_member' ], 10, 2 );
	}

	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'lt_notifications';
	}

	public static function ready(): bool {
		return get_option( self::OPTION ) === self::VERSION;
	}

	public static function enabled(): bool {
		return Account::enabled() && Settings::get( 'account_notifications' ) === '1';
	}

	public static function install(): void {
		if ( self::ready() || ! self::enabled() ) return;
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			title varchar(160) NOT NULL,
			message text NOT NULL,
			created_at datetime NOT NULL,
			read_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY inbox (user_id,id),
			KEY unread (user_id,read_at)
		) $charset;" );
		// dbDelta reports planned changes, including statements that may have failed.
		$columns = $wpdb->get_col( "SHOW COLUMNS FROM $table" );
		if ( ! array_diff( [ 'id', 'user_id', 'title', 'message', 'created_at', 'read_at' ], $columns ) ) {
			update_option( self::OPTION, self::VERSION, false );
		}
	}

	public static function notice(): void {
		if ( ! current_user_can( 'manage_options' ) || ! self::enabled() || self::ready() ) return;
		echo '<div class="notice notice-warning lt-build-notice"><p>系统通知需要初始化本站的通知表，已有账号和文章不受影响。</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="lt_install_notifications">';
		wp_nonce_field( 'lt_install_notifications' );
		submit_button( '初始化系统通知', 'secondary', 'submit', true );
		echo '</form></div>';
	}

	public static function setup(): void {
		if ( ! current_user_can( 'manage_options' ) || $_SERVER['REQUEST_METHOD'] !== 'POST' ) wp_die( '无权执行此操作。', '', [ 'response' => 403 ] );
		check_admin_referer( 'lt_install_notifications' );
		self::install();
		if ( ! self::ready() ) wp_die( '通知表未能初始化，请检查数据库建表权限。' );
		wp_safe_redirect( admin_url() );
		exit;
	}

	public static function send( int $user_id, string $title, string $message ): bool {
		if ( ! self::enabled() || ! self::ready() || $user_id <= 0 || ! get_userdata( $user_id ) ) return false;
		if ( is_multisite() && ! is_user_member_of_blog( $user_id ) ) return false;
		$title = sanitize_text_field( $title );
		$message = sanitize_textarea_field( $message );
		if ( $title === '' || $message === '' || mb_strlen( $title ) > 160 || strlen( $message ) > 65535 ) return false;
		global $wpdb;
		return false !== $wpdb->insert( self::table(), [
			'user_id' => $user_id, 'title' => $title, 'message' => $message, 'created_at' => current_time( 'mysql', true ),
		], [ '%d', '%s', '%s', '%s' ] );
	}

	public static function welcome( int $user_id ): void {
		self::send( $user_id, '欢迎加入', '账号已创建。你可以在个人资料中设置公开显示名和简介。' );
	}

	public static function password_reset( \WP_User $user ): void {
		self::send( $user->ID, '登录密码已重置', '如果不是你本人操作，请立即联系站点管理员。' );
	}

	public static function unread(): int {
		if ( ! self::enabled() || ! self::ready() || ! is_user_logged_in() ) return 0;
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE user_id = %d AND read_at IS NULL", get_current_user_id() ) );
	}

	public static function inbox( int $page ): array {
		if ( ! self::enabled() || ! self::ready() || ! is_user_logged_in() ) return [];
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT id, title, message, created_at, read_at FROM $table WHERE user_id = %d ORDER BY id DESC LIMIT 11 OFFSET %d",
			get_current_user_id(), ( $page - 1 ) * 10
		) );
	}

	/** An explicit all action is required. A malformed id must never mark every row. */
	public static function mark_read( string $target ): bool {
		if ( ! self::enabled() || ! self::ready() || ! is_user_logged_in() ) return false;
		$where = [ 'user_id' => get_current_user_id(), 'read_at' => null ];
		if ( $target !== 'all' ) {
			if ( ! ctype_digit( $target ) || (int) $target < 1 ) return false;
			$where['id'] = (int) $target;
		}
		global $wpdb;
		return false !== $wpdb->update( self::table(), [ 'read_at' => current_time( 'mysql', true ) ], $where );
	}

	public static function remove_user( int $user_id ): void {
		global $wpdb;
		if ( self::ready() ) $wpdb->delete( self::table(), [ 'user_id' => $user_id ], [ '%d' ] );
	}

	public static function remove_member( int $user_id, int $blog_id ): void {
		if ( $blog_id === get_current_blog_id() ) self::remove_user( $user_id );
	}
}
