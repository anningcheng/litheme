<?php
/**
 * Litheme 商城套件的 WordPress 管理后台。
 *
 * @package Litheme
 */

namespace Litheme\Commerce;

use Litheme\Commerce\Admin\Actions;
use Litheme\Commerce\Admin\Data;
use Litheme\Commerce\Admin\Rest as AdminRest;
use Litheme\Commerce\Admin\Support;
use Litheme\Commerce\Admin\UserProfile;

defined( 'ABSPATH' ) || exit;

/**
 * 商城运营页面、变更操作、导出及用户资料钩子。
 */
final class Admin {

	public const CAP         = 'manage_options';
	public const NONCE       = 'lt_commerce_admin';
	public const NONCE_FIELD = 'lt_commerce_nonce';
	public const MENU        = 'lt-commerce';

	private const NOTICE_KEY = 'lt_commerce_notice_';

	private static bool $booted = false;
	private static bool $installed = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'admin_post_lt_commerce_action', array( self::class, 'handle_post' ) );
		add_action( 'admin_notices', array( self::class, 'render_notices' ) );
		add_action( 'rest_api_init', array( AdminRest::class, 'register_routes' ) );

		add_action( 'show_user_profile', array( self::class, 'profile_group_field' ) );
		add_action( 'edit_user_profile', array( self::class, 'profile_group_field' ) );
		add_action( 'user_new_form', array( self::class, 'new_user_group_field' ) );
		add_action( 'personal_options_update', array( self::class, 'save_profile_group' ) );
		add_action( 'edit_user_profile_update', array( self::class, 'save_profile_group' ) );
		// 在 user_register 上运行于 Groups::assign_default()（优先级 20）之后。
		add_action( 'user_register', array( self::class, 'save_new_user_group' ), 30 );
		add_filter( 'manage_users_columns', array( self::class, 'user_columns' ) );
		add_filter( 'manage_users_custom_column', array( self::class, 'user_column_value' ), 10, 3 );
	}

	public static function menu(): void {
		add_menu_page(
			'商城运营',
			'商城运营',
			self::CAP,
			self::MENU,
			array( self::class, 'render_overview' ),
			'dashicons-cart',
			58
		);

		add_submenu_page( self::MENU, '概览', '概览', self::CAP, self::MENU, array( self::class, 'render_overview' ) );
		add_submenu_page( self::MENU, '订单', '订单', self::CAP, 'lt-commerce-orders', array( self::class, 'render_orders' ) );
		add_submenu_page( self::MENU, '商品与卡密', '商品与卡密', self::CAP, 'lt-commerce-products', array( self::class, 'render_products' ) );
		add_submenu_page( self::MENU, '会员方案', '会员方案', self::CAP, 'lt-commerce-plans', array( self::class, 'render_plans' ) );
		add_submenu_page( self::MENU, '代金券', '代金券', self::CAP, 'lt-commerce-vouchers', array( self::class, 'render_vouchers' ) );
		add_submenu_page( self::MENU, '推广与提现', '推广与提现', self::CAP, 'lt-commerce-affiliates', array( self::class, 'render_affiliates' ) );
		add_submenu_page( self::MENU, '用户分组', '用户分组', self::CAP, 'lt-commerce-groups', array( self::class, 'render_groups' ) );
	}

	public static function enqueue( string $hook_suffix = '' ): void {
		$page = Support::query_key( 'page' );
		if ( ! str_starts_with( $page, self::MENU ) ) {
			return;
		}

		$entry = \Litheme\Core\Assets::manifest_entry( 'src/main.ts' );
		if ( ! $entry || empty( $entry['file'] ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					echo '<div class="notice notice-error"><p>Litheme 商城后台资源尚未构建。请在 <code>aurora-studio</code> 目录执行 <code>npm run build</code>。</p></div>';
				}
			);
			return;
		}
		wp_enqueue_script( 'lt-admin', LITHEME_URI . 'assets/build/' . $entry['file'], array(), LITHEME_VERSION, true );
		$css_files = isset( $entry['css'] ) && is_array( $entry['css'] ) ? $entry['css'] : array();
		$screen_entry = \Litheme\Core\Assets::manifest_entry( 'src/views/commerce/CommerceApp.vue' );
		if ( $screen_entry && ! empty( $screen_entry['css'] ) && is_array( $screen_entry['css'] ) ) {
			$css_files = array_values( array_unique( array_merge( $css_files, $screen_entry['css'] ) ) );
		}
		foreach ( $css_files as $index => $css ) {
			wp_enqueue_style( 'lt-admin-' . $index, LITHEME_URI . 'assets/build/' . $css, array(), LITHEME_VERSION );
		}

		$views = array(
			'lt-commerce'            => 'overview',
			'lt-commerce-orders'     => 'orders',
			'lt-commerce-products'   => 'products',
			'lt-commerce-plans'      => 'plans',
			'lt-commerce-vouchers'   => 'vouchers',
			'lt-commerce-affiliates' => 'affiliates',
			'lt-commerce-groups'     => 'groups',
		);
		$config = array(
			'icons'        => array(),
			'palette'      => array(),
			'userId'       => get_current_user_id(),
			'screen'       => 'commerce',
			'commerceView' => $views[ $page ] ?? 'overview',
			'restUrl'      => esc_url_raw( rest_url( \Litheme\Core\Rest::NS . '/' ) ),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'pageId'       => 0,
			'previewUrl'   => '',
			'siteUrl'      => esc_url_raw( home_url( '/' ) ),
			'settingsUrl'  => esc_url_raw( admin_url( 'admin.php?page=lt-settings' ) ),
			'builderUrl'   => esc_url_raw( admin_url( 'edit.php?post_type=page&page=lt-builder' ) ),
			'pagesUrl'     => esc_url_raw( admin_url( 'edit.php?post_type=page' ) ),
			'menusUrl'     => esc_url_raw( admin_url( 'nav-menus.php' ) ),
			'canEditTheme' => current_user_can( 'edit_theme_options' ),
			'editUrl'      => '',
			'version'      => LITHEME_VERSION,
			'productAdminUrl' => esc_url_raw( admin_url( 'edit.php?post_type=' . \Litheme\Commerce\Products\ProductRepository::TYPE ) ),
			'productNewUrl'   => esc_url_raw( admin_url( 'post-new.php?post_type=' . \Litheme\Commerce\Products\ProductRepository::TYPE ) ),
		);
		wp_add_inline_script(
			'lt-admin',
			'window.LithemeStudio = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);
	}

	public static function render_overview(): void {
		self::render_view( 'overview' );
	}

	public static function render_orders(): void {
		self::render_view( 'orders' );
	}

	public static function render_products(): void {
		self::render_view( 'products' );
	}

	public static function render_plans(): void {
		self::render_view( 'plans' );
	}

	public static function render_vouchers(): void {
		self::render_view( 'vouchers' );
	}

	public static function render_affiliates(): void {
		self::render_view( 'affiliates' );
	}

	public static function render_groups(): void {
		self::render_view( 'groups' );
	}

	private static function render_view( string $view ): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( '你没有权限访问商城运营。', '', array( 'response' => 403 ) );
		}

		$data = array(
			'view'        => $view,
			'installed'   => self::ensure_installed(),
			'page_title'  => self::view_title( $view ),
			'fatal_error' => '',
		);

		require LITHEME_DIR . '/templates/admin-commerce.php';
	}

	private static function view_title( string $view ): string {
		$titles = array(
			'overview'   => '商城运营概览',
			'orders'     => '订单管理',
			'products'   => '商品与卡密',
			'plans'      => '会员方案',
			'vouchers'   => '代金券',
			'affiliates' => '推广与提现',
			'groups'     => '用户分组',
		);
		return $titles[ $view ] ?? '商城运营';
	}

	public static function ensure_installed(): bool {
		if ( self::$installed ) {
			return true;
		}
		global $wpdb;
		try {
			$orders = Db::table( 'orders' );
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $orders ) ) ) === $orders;
			if ( ! $exists || ! Installer::ready() ) {
				Installer::install();
			}
			$exists            = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $orders ) ) ) === $orders;
			self::$installed = $exists && Installer::ready();
		} catch ( \Throwable $e ) {
			error_log( 'Litheme commerce admin install: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			self::$installed = false;
		}
		return self::$installed;
	}

	private static function flash( string $type, string $message ): void {
		$allowed = array( 'success', 'error', 'warning', 'info' );
		if ( ! in_array( $type, $allowed, true ) ) {
			$type = 'info';
		}
		set_transient(
			self::NOTICE_KEY . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => (string) $message,
			),
			180
		);
	}

	private static function pull_flash(): ?array {
		$key   = self::NOTICE_KEY . get_current_user_id();
		$flash = get_transient( $key );
		if ( false !== $flash ) {
			delete_transient( $key );
		}
		if ( ! is_array( $flash ) || empty( $flash['message'] ) || ! is_string( $flash['message'] ) ) {
			return null;
		}
		$type = isset( $flash['type'] ) && is_string( $flash['type'] ) ? $flash['type'] : 'info';
		if ( ! in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) ) {
			$type = 'info';
		}
		return array(
			'type'    => $type,
			'message' => $flash['message'],
		);
	}

	private static function redirect( string $page, array $args = array(), string $notice = '' ): void {
		$args = array_merge( array( 'page' => $page ), $args );
		if ( '' !== $notice ) {
			$args['lt_notice'] = $notice;
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ), 303 );
		exit;
	}

	private static function is_commerce_request(): bool {
		$page = Support::query_key( 'page' );
		return str_starts_with( $page, self::MENU ) && current_user_can( self::CAP );
	}

	private static function notice_definitions(): array {
		return array(
			'product_saved'      => array( 'success', '商品已保存。' ),
			'product_deleted'    => array( 'success', '商品已删除，相关未售卡密已清理，历史订单不受影响。' ),
			'cards_imported'     => array( 'success', '卡密导入完成：新增 {a} 张，跳过重复 {b} 张。' ),
			'card_disabled'      => array( 'success', '卡密已禁用，不可再售出或使用。' ),
			'plan_saved'         => array( 'success', '会员方案已保存。' ),
			'plan_deleted'       => array( 'success', '会员方案已删除。' ),
			'plan_inactive'      => array( 'warning', '该方案已有订阅记录，已改为下架并保留历史订阅，未删除方案。' ),
			'voucher_disabled'   => array( 'success', '代金券已禁用。' ),
			'order_cancelled'    => array( 'success', '待支付订单已取消，预留卡密已释放；未发生扣款或退款。' ),
			'order_refunded'     => array( 'success', '已标记退款。此操作只记录退款，不会向买家打款。' ),
			'clawback_done'      => array( 'success', '分账冲正已完成。' ),
			'payout_reconciled'  => array( 'success', '已根据原渠道凭证完成对账。' ),
			'withdrawal_paid'    => array( 'success', '提现申请已标记为已打款，请确认已线下完成打款。' ),
			'withdrawal_rejected' => array( 'success', '提现申请已拒绝，冻结金额已退回用户钱包余额。' ),
			'group_saved'        => array( 'success', '用户分组已保存。' ),
			'group_deleted'      => array( 'success', '用户分组已删除，相关用户的显式分组与方案关联已同步清理。' ),
		);
	}

	/** 把通知码转换为面向用户的文字，供 REST 响应使用。 */
	public static function notice_message( string $code, int $a = 0, int $b = 0 ): string {
		$definitions = self::notice_definitions();
		if ( ! isset( $definitions[ $code ] ) ) {
			return '';
		}
		return str_replace( array( '{a}', '{b}' ), array( (string) $a, (string) $b ), (string) $definitions[ $code ][1] );
	}

	public static function render_notices(): void {
		if ( ! self::is_commerce_request() ) {
			return;
		}

		$definitions = self::notice_definitions();
		$code        = Support::query_key( 'lt_notice' );
		if ( '' !== $code && isset( $definitions[ $code ] ) ) {
			$message = str_replace(
				array( '{a}', '{b}' ),
				array(
					(string) Support::query_absint( 'a' ),
					(string) Support::query_absint( 'b' ),
				),
				$definitions[ $code ][1]
			);
			self::print_notice( $definitions[ $code ][0], $message );
		}

		$flash = self::pull_flash();
		if ( $flash ) {
			self::print_notice( $flash['type'], $flash['message'] );
		}
	}

	private static function print_notice( string $type, string $message ): void {
		$classes = array(
			'success' => 'notice-success',
			'error'   => 'notice-error',
			'warning' => 'notice-warning',
			'info'    => 'notice-info',
		);
		$class = $classes[ $type ] ?? 'notice-info';
		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible lt-commerce-notice"><p>' . esc_html( $message ) . '</p></div>';
	}

	public static function handle_post(): void {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			wp_die( '请求方式不正确。', '', array( 'response' => 405 ) );
		}
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( '你没有权限执行此操作。', '', array( 'response' => 403 ) );
		}

		$input = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- 在各动作中按字段分别清理。
		$nonce = isset( $input[ self::NONCE_FIELD ] ) && is_string( $input[ self::NONCE_FIELD ] ) ? sanitize_text_field( $input[ self::NONCE_FIELD ] ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			wp_die( '安全校验失败，请刷新页面后重试。', '', array( 'response' => 403 ) );
		}

		if ( ! self::ensure_installed() ) {
			self::flash( 'error', '商城数据表尚未初始化，请检查数据库权限后重试。' );
			self::redirect( self::MENU );
		}

		$action = isset( $input['lt_action'] ) && is_string( $input['lt_action'] ) ? sanitize_key( $input['lt_action'] ) : '';
		if ( 'export_vouchers' === $action ) {
			self::export_vouchers( $input );
		}

		try {
			$result = self::process_action( $action, $input );
		} catch ( \Throwable $e ) {
			error_log( 'Litheme commerce admin action: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			$result = new \WP_Error( 'lt_admin_exception', '操作失败，请稍后重试。' );
		}

		if ( is_wp_error( $result ) ) {
			self::flash( 'error', $result->get_error_message() );
			$target = Support::fallback_target( $action, $input );
			self::redirect( $target['page'], $target['args'] ?? array() );
		}

		$args = isset( $result['args'] ) && is_array( $result['args'] ) ? $result['args'] : array();
		if ( ! empty( $result['notice_args'] ) && is_array( $result['notice_args'] ) ) {
			foreach ( $result['notice_args'] as $key => $value ) {
				if ( in_array( $key, array( 'a', 'b' ), true ) ) {
					$args[ $key ] = absint( $value );
				}
			}
		}
		if ( ! empty( $result['flash'] ) && is_array( $result['flash'] ) ) {
			self::flash( (string) ( $result['flash']['type'] ?? 'info' ), (string) ( $result['flash']['message'] ?? '' ) );
		}
		self::redirect( (string) $result['page'], $args, (string) ( $result['notice'] ?? '' ) );
	}

	private static function export_vouchers( array $input ): void {
		global $wpdb;
		$status = sanitize_key( Support::in_str( $input, 'status' ) );
		if ( ! in_array( $status, array( 'available', 'used', 'disabled' ), true ) ) {
			$status = '';
		}
		$search = Support::in_text( $input, 'q' );
		if ( mb_strlen( $search ) > 100 ) {
			$search = mb_substr( $search, 0, 100 );
		}
		$args = Support::copy_filters( $input, array( 'status', 'q', 'paged' ) );

		$table = Db::table( 'vouchers' );
		[ $where_sql, $params ] = Support::voucher_where( $status, $search );
		$base_sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC";
		$chunk    = 500;
		$offset   = 0;
		$first    = Support::db_rows( $base_sql . ' LIMIT %d OFFSET %d', array_merge( $params, array( $chunk, $offset ) ) );
		if ( ! $first ) {
			self::flash( 'info', '当前筛选条件下没有可导出的代金券。' );
			self::redirect( 'lt-commerce-vouchers', $args );
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="litheme-vouchers-' . gmdate( 'Ymd-His' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo "\xEF\xBB\xBF"; // 供电子表格应用识别编码的 UTF-8 BOM。
		$output = fopen( 'php://output', 'w' );
		if ( false === $output ) {
			exit;
		}
		fputcsv( $output, array( '券码', '标题', '面额(元)', '状态', '批次', '使用人ID', '使用人', '使用时间', '过期时间', '创建时间' ), ',', '"', '\\', "\r\n" );
		$rows = $first;
		while ( $rows ) {
			foreach ( $rows as $row ) {
				$used_by = (int) ( $row['used_by'] ?? 0 );
				$user    = $used_by > 0 ? get_userdata( $used_by ) : false;
				$cells   = array(
					(string) ( $row['code'] ?? '' ),
					(string) ( $row['title'] ?? '' ),
					Money::plain( (int) ( $row['amount'] ?? 0 ) ),
					Support::voucher_status_label( (string) ( $row['status'] ?? '' ) ),
					(string) ( $row['batch_no'] ?? '' ),
					$used_by > 0 ? (string) $used_by : '',
					$used_by > 0 ? ( $user ? (string) $user->display_name : '' ) : '',
					$used_by > 0 ? Support::format_dt( isset( $row['used_at'] ) ? (string) $row['used_at'] : null ) : '',
					Support::format_dt( isset( $row['expires_at'] ) ? (string) $row['expires_at'] : null ),
					Support::format_dt( isset( $row['created_at'] ) ? (string) $row['created_at'] : null ),
				);
				fputcsv( $output, array_map( array( self::class, 'csv_safe' ), $cells ), ',', '"', '\\', "\r\n" );
			}
			$offset += $chunk;
			$rows    = Support::db_rows( $base_sql . ' LIMIT %d OFFSET %d', array_merge( $params, array( $chunk, $offset ) ) );
		}
		fclose( $output );
		exit;
	}

	private static function csv_safe( string $value ): string {
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}

	public static function page_url( string $page, array $args = array() ): string {
		return Support::page_url( $page, $args );
	}

	public static function format_dt( ?string $utc, string $format = 'Y-m-d H:i' ): string {
		return Support::format_dt( $utc, $format );
	}

	public static function badge( string $label, string $tone = 'neutral' ): string {
		return Support::badge( $label, $tone );
	}

	public static function pagination( int $total, int $per_page, int $current, string $base_url, string $page_var = 'paged' ): string {
		return Support::pagination( $total, $per_page, $current, $base_url, $page_var );
	}

	public static function order_status_label( string $status ): string {
		return Support::order_status_label( $status );
	}

	public static function fulfillment_label( string $status ): string {
		return Support::fulfillment_label( $status );
	}

	public static function voucher_status_label( string $status ): string {
		return Support::voucher_status_label( $status );
	}

	public static function withdraw_status_label( string $status ): string {
		return Support::withdraw_status_label( $status );
	}

	public static function withdraw_method_label( string $method ): string {
		return Support::withdraw_method_label( $method );
	}

	public static function item_type_label( string $type ): string {
		return Support::item_type_label( $type );
	}

	public static function process_action( string $action, array $input ): array|\WP_Error {
		return Actions::process( $action, $input );
	}

	public static function profile_group_field( $user ): void {
		UserProfile::profile_group_field( $user );
	}

	public static function new_user_group_field( $type = 'add-new-user' ): void {
		UserProfile::new_user_group_field( $type );
	}

	public static function save_profile_group( $user_id ): void {
		UserProfile::save_profile_group( $user_id );
	}

	public static function save_new_user_group( $user_id ): void {
		UserProfile::save_new_user_group( $user_id );
	}

	public static function user_columns( array $columns ): array {
		return UserProfile::user_columns( $columns );
	}

	public static function user_column_value( string $value, string $column, int $user_id ): string {
		return UserProfile::user_column_value( $value, $column, $user_id );
	}
}
