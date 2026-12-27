<?php
/**
 * WordPress administration for the Litheme commerce suite.
 *
 * @package Litheme
 */

namespace Litheme\Commerce;

use Litheme\Commerce\Payouts\PayoutQueue;
use Litheme\Saas\Config as SaasConfig;
use Litheme\Saas\Settlements;

defined( 'ABSPATH' ) || exit;

/**
 * Commerce operations screens, mutations, exports and user profile hooks.
 */
final class Admin {

	public const CAP         = 'manage_options';
	public const NONCE       = 'lt_commerce_admin';
	public const NONCE_FIELD = 'lt_commerce_nonce';
	public const MENU        = 'lt-commerce';

	private const NOTICE_KEY = 'lt_commerce_notice_';

	private static bool $booted = false;
	private static bool $installed = false;

	/** Register all hooks. Safe to call more than once. */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'admin_post_lt_commerce_action', array( self::class, 'handle_post' ) );
		add_action( 'admin_notices', array( self::class, 'render_notices' ) );

		add_action( 'show_user_profile', array( self::class, 'profile_group_field' ) );
		add_action( 'edit_user_profile', array( self::class, 'profile_group_field' ) );
		add_action( 'user_new_form', array( self::class, 'new_user_group_field' ) );
		add_action( 'personal_options_update', array( self::class, 'save_profile_group' ) );
		add_action( 'edit_user_profile_update', array( self::class, 'save_profile_group' ) );
		// Runs after Groups::assign_default() on user_register (priority 20).
		add_action( 'user_register', array( self::class, 'save_new_user_group' ), 30 );
		add_filter( 'manage_users_columns', array( self::class, 'user_columns' ) );
		add_filter( 'manage_users_custom_column', array( self::class, 'user_column_value' ), 10, 3 );
	}

	/** Register the top-level menu and its screens. */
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

	/** Load the standalone admin assets only on commerce screens. */
	public static function enqueue( string $hook_suffix = '' ): void {
		$page = self::query_key( 'page' );
		if ( ! str_starts_with( $page, self::MENU ) ) {
			return;
		}

		$css = LITHEME_DIR . '/assets/css/admin-commerce.css';
		if ( is_file( $css ) ) {
			wp_enqueue_style( 'dashicons' );
			wp_enqueue_style( 'lt-commerce-admin', LITHEME_URI . 'assets/css/admin-commerce.css', array( 'dashicons' ), (string) filemtime( $css ) );
		}

		$js = LITHEME_DIR . '/assets/js/admin-commerce.js';
		if ( is_file( $js ) ) {
			wp_enqueue_script( 'lt-commerce-admin', LITHEME_URI . 'assets/js/admin-commerce.js', array(), (string) filemtime( $js ), true );
			$strings = array(
				'copy'       => '复制',
				'copied'     => '已复制',
				'copyFailed' => '复制失败',
			);
			wp_add_inline_script(
				'lt-commerce-admin',
				'window.LtCommerceAdmin = ' . wp_json_encode( $strings, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
				'before'
			);
		}
	}

	/* ---------------------------------------------------------------------
	 * Page callbacks
	 * ------------------------------------------------------------------ */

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
			'installed'   => false,
			'page_title'  => self::view_title( $view ),
			'fatal_error' => '',
		);

		if ( self::ensure_installed() ) {
			$data['installed'] = true;
			try {
				$data = array_merge( $data, self::build_data( $view ) );
			} catch ( \Throwable $e ) {
				error_log( 'Litheme commerce admin render: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				$message = '加载页面数据时发生错误，请稍后重试。';
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					$message .= ' ' . $e->getMessage();
				}
				$data['fatal_error'] = $message;
			}
		}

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

	/* ---------------------------------------------------------------------
	 * Shared helpers
	 * ------------------------------------------------------------------ */

	/** Make sure the commerce schema exists before any screen or action runs. */
	private static function ensure_installed(): bool {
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

	/** Admin URL for one of our screens. */
	public static function page_url( string $page, array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/** Convert a UTC DB datetime to the site's local timezone. */
	public static function format_dt( ?string $utc, string $format = 'Y-m-d H:i' ): string {
		if ( ! $utc || '0000-00-00 00:00:00' === $utc ) {
			return '—';
		}
		$timestamp = strtotime( $utc . ' UTC' );
		if ( false === $timestamp ) {
			return (string) $utc;
		}
		return (string) get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $timestamp ), $format );
	}

	/** Escaped badge markup for templates. */
	public static function badge( string $label, string $tone = 'neutral' ): string {
		$allowed = array( 'neutral', 'success', 'warning', 'danger', 'info', 'violet', 'teal' );
		if ( ! in_array( $tone, $allowed, true ) ) {
			$tone = 'neutral';
		}
		return '<span class="lt-badge lt-badge--' . esc_attr( $tone ) . '">' . esc_html( $label ) . '</span>';
	}

	/** Self-drawn pagination so filters in the base URL are preserved. */
	public static function pagination( int $total, int $per_page, int $current, string $base_url, string $page_var = 'paged' ): string {
		$pages = (int) ceil( $total / max( 1, $per_page ) );
		if ( $pages <= 1 ) {
			return '';
		}
		$current = max( 1, min( $current, $pages ) );

		$html  = '<nav class="lt-pagination" aria-label="列表分页">';
		$html .= '<span class="lt-pagination__info">共 ' . esc_html( number_format_i18n( $total ) ) . ' 条 · 第 ' . (int) $current . ' / ' . (int) $pages . ' 页</span>';
		$html .= '<span class="lt-pagination__links">';
		if ( $current > 1 ) {
			$html .= '<a class="lt-page lt-page--nav" href="' . esc_url( add_query_arg( $page_var, $current - 1, $base_url ) ) . '" rel="prev">‹ 上一页</a>';
		}
		$start = max( 1, $current - 2 );
		$end   = min( $pages, $current + 2 );
		if ( $start > 1 ) {
			$html .= '<a class="lt-page" href="' . esc_url( add_query_arg( $page_var, 1, $base_url ) ) . '">1</a>';
			if ( $start > 2 ) {
				$html .= '<span class="lt-page lt-page--gap">…</span>';
			}
		}
		for ( $i = $start; $i <= $end; $i++ ) {
			if ( $i === $current ) {
				$html .= '<span class="lt-page is-current" aria-current="page">' . (int) $i . '</span>';
			} else {
				$html .= '<a class="lt-page" href="' . esc_url( add_query_arg( $page_var, $i, $base_url ) ) . '">' . (int) $i . '</a>';
			}
		}
		if ( $end < $pages ) {
			if ( $end < $pages - 1 ) {
				$html .= '<span class="lt-page lt-page--gap">…</span>';
			}
			$html .= '<a class="lt-page" href="' . esc_url( add_query_arg( $page_var, $pages, $base_url ) ) . '">' . (int) $pages . '</a>';
		}
		if ( $current < $pages ) {
			$html .= '<a class="lt-page lt-page--nav" href="' . esc_url( add_query_arg( $page_var, $current + 1, $base_url ) ) . '" rel="next">下一页 ›</a>';
		}
		$html .= '</span></nav>';
		return $html;
	}

	/** Default status labels when the order service has not supplied one. */
	public static function order_status_label( string $status ): string {
		if ( class_exists( Orders::class ) && method_exists( Orders::class, 'status_label' ) ) {
			$label = Orders::status_label( $status );
			if ( is_string( $label ) && '' !== $label ) {
				return $label;
			}
		}
		$labels = array(
			'pending'   => '待支付',
			'paid'      => '已支付',
			'cancelled' => '已取消',
			'refunded'  => '已退款',
		);
		return $labels[ $status ] ?? $status;
	}

	/** Order fulfillment label with a safe fallback. */
	public static function fulfillment_label( string $status ): string {
		if ( class_exists( Orders::class ) && method_exists( Orders::class, 'fulfillment_label' ) ) {
			$label = Orders::fulfillment_label( $status );
			if ( is_string( $label ) && '' !== $label ) {
				return $label;
			}
		}
		$labels = array(
			'none'    => '无需履约',
			'pending' => '待履约',
			'done'    => '已完成',
			'failed'  => '履约失败',
		);
		return $labels[ $status ] ?? $status;
	}

	public static function voucher_status_label( string $status ): string {
		$labels = array(
			'available' => '可使用',
			'used'      => '已使用',
			'disabled'  => '已禁用',
		);
		return $labels[ $status ] ?? $status;
	}

	public static function withdraw_status_label( string $status ): string {
		$labels = array(
			'pending'  => '待人工审核',
			'queued'   => '待自动打款',
			'processing' => '渠道对账中',
			'paid'     => '已打款',
			'rejected' => '已退回',
		);
		return $labels[ $status ] ?? $status;
	}

	public static function withdraw_method_label( string $method ): string {
		$labels = array(
			'wechat' => '微信',
			'alipay' => '支付宝',
			'bank'   => '银行卡',
			'paypal' => 'PayPal',
		);
		return $labels[ $method ] ?? $method;
	}

	public static function item_type_label( string $type ): string {
		$labels = array(
			'card'       => '卡密商品',
			'workspace_pack' => '工作空间权益包',
			'membership' => '会员方案',
			'landing'    => '落地页商品',
			'read'       => '全文阅读',
			'copy'       => '复制权限',
			'download'   => '付费下载',
			'block'      => '付费区块',
		);
		return $labels[ $type ] ?? $type;
	}

	/** Append a one-time notice for the current administrator. */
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

	/** Redirect to one of our screens with an optional mapped notice code. */
	private static function redirect( string $page, array $args = array(), string $notice = '' ): void {
		$args = array_merge( array( 'page' => $page ), $args );
		if ( '' !== $notice ) {
			$args['lt_notice'] = $notice;
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ), 303 );
		exit;
	}

	private static function is_commerce_request(): bool {
		$page = self::query_key( 'page' );
		return str_starts_with( $page, self::MENU ) && current_user_can( self::CAP );
	}

	/** Read a scalar query argument without trusting its type. */
	private static function query_scalar( string $key ): string {
		if ( ! isset( $_GET[ $key ] ) || ! is_scalar( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '';
		}
		return wp_unslash( (string) $_GET[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by callers.
	}

	private static function query_text( string $key ): string {
		return trim( sanitize_text_field( self::query_scalar( $key ) ) );
	}

	private static function query_key( string $key ): string {
		return sanitize_key( self::query_scalar( $key ) );
	}

	private static function query_absint( string $key ): int {
		return absint( self::query_scalar( $key ) );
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

	/** Render mapped PRG notices and one-time dynamic messages. */
	public static function render_notices(): void {
		if ( ! self::is_commerce_request() ) {
			return;
		}

		$definitions = self::notice_definitions();
		$code        = self::query_key( 'lt_notice' );
		if ( '' !== $code && isset( $definitions[ $code ] ) ) {
			$message = str_replace(
				array( '{a}', '{b}' ),
				array(
					(string) self::query_absint( 'a' ),
					(string) self::query_absint( 'b' ),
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

	/* ---------------------------------------------------------------------
	 * POST dispatcher and action routing
	 * ------------------------------------------------------------------ */

	/** admin_post_lt_commerce_action callback. */
	public static function handle_post(): void {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			wp_die( '请求方式不正确。', '', array( 'response' => 405 ) );
		}
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( '你没有权限执行此操作。', '', array( 'response' => 403 ) );
		}

		$input = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field in actions.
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
			$target = self::fallback_target( $action, $input );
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

	/**
	 * Execute a validated commerce action without redirecting or exiting.
	 *
	 * @param string $action Action name.
	 * @param array  $input  Unslashed request data.
	 * @return array|\WP_Error Redirect descriptor or error.
	 */
	public static function process_action( string $action, array $input ): array|\WP_Error {
		switch ( $action ) {
			case 'save_product':
				return self::action_save_product( $input );
			case 'delete_product':
				return self::action_delete_product( $input );
			case 'import_cards':
				return self::action_import_cards( $input );
			case 'disable_card':
				return self::action_disable_card( $input );
			case 'save_plan':
				return self::action_save_plan( $input );
			case 'delete_plan':
				return self::action_delete_plan( $input );
			case 'generate_vouchers':
				return self::action_generate_vouchers( $input );
			case 'disable_voucher':
				return self::action_disable_voucher( $input );
			case 'cancel_order':
				return self::action_cancel_order( $input );
			case 'refund_order':
			case 'retry_clawback':
				return self::action_refund_order( $input, 'retry_clawback' === $action );
			case 'reconcile_payout':
				$result = PayoutQueue::reconcile(
					self::parse_int( self::in_str( $input, 'withdrawal_id' ), 1, PHP_INT_MAX ) ?? 0,
					self::in_text( $input, 'payout_no' ),
					self::in_text( $input, 'payout_result' ),
					self::in_text( $input, 'payout_ref' )
				);
				return is_wp_error( $result ) ? $result : self::fallback_target( $action, $input ) + array( 'notice' => 'payout_reconciled' );
			case 'mark_withdraw_paid':
				return self::action_mark_withdraw_paid( $input );
			case 'reject_withdraw':
				return self::action_reject_withdraw( $input );
			case 'save_group':
				return self::action_save_group( $input );
			case 'delete_group':
				return self::action_delete_group( $input );
			case 'seed_demo':
				return self::action_seed_demo();
			default:
				return new \WP_Error( 'unknown_action', '未知的操作请求。' );
		}
	}

	private static function fallback_target( string $action, array $input ): array {
		switch ( $action ) {
			case 'save_product':
				$id = absint( $input['product_id'] ?? 0 );
				return $id > 0
					? array( 'page' => 'lt-commerce-products', 'args' => array( 'view' => 'edit', 'product_id' => $id ) )
					: array( 'page' => 'lt-commerce-products', 'args' => array( 'view' => 'new' ) );
			case 'delete_product':
				return array( 'page' => 'lt-commerce-products', 'args' => self::copy_filters( $input, array( 'status', 'type', 'q', 'paged' ) ) );
			case 'import_cards':
			case 'disable_card':
				$id   = absint( $input['product_id'] ?? 0 );
				$args = array_merge(
					array( 'view' => 'inventory', 'product_id' => $id ),
					self::copy_filters( $input, array( 'status', 'q', 'paged' ) )
				);
				return array( 'page' => 'lt-commerce-products', 'args' => $args );
			case 'save_plan':
				$id = absint( $input['plan_id'] ?? 0 );
				return $id > 0
					? array( 'page' => 'lt-commerce-plans', 'args' => array( 'view' => 'edit', 'plan_id' => $id ) )
					: array( 'page' => 'lt-commerce-plans', 'args' => array( 'view' => 'new' ) );
			case 'delete_plan':
				return array( 'page' => 'lt-commerce-plans', 'args' => self::copy_filters( $input, array( 'status', 'q', 'paged' ) ) );
			case 'generate_vouchers':
			case 'disable_voucher':
				return array( 'page' => 'lt-commerce-vouchers', 'args' => self::copy_filters( $input, array( 'status', 'q', 'paged' ) ) );
			case 'refund_order':
			case 'retry_clawback':
			case 'cancel_order':
				if ( 'list' === self::in_str( $input, 'from' ) ) {
					return array( 'page' => 'lt-commerce-orders', 'args' => self::copy_filters( $input, array( 'status', 'q', 'paged' ) ) );
				}
				$order_no = sanitize_text_field( self::in_str( $input, 'order_no' ) );
				return '' !== $order_no
					? array( 'page' => 'lt-commerce-orders', 'args' => array( 'order_no' => $order_no ) )
					: array( 'page' => 'lt-commerce-orders', 'args' => array() );
			case 'reconcile_payout':
			case 'mark_withdraw_paid':
			case 'reject_withdraw':
				return array(
					'page' => 'lt-commerce-affiliates',
					'args' => self::copy_filters( $input, array( 'wd_status', 'wd_q', 'wd_paged', 'ref_status', 'ref_q', 'ref_paged' ) ),
				);
			case 'save_group':
				$id = absint( $input['group_id'] ?? 0 );
				return $id > 0
					? array( 'page' => 'lt-commerce-groups', 'args' => array( 'view' => 'edit', 'group_id' => $id ) )
					: array( 'page' => 'lt-commerce-groups', 'args' => array( 'view' => 'new' ) );
			case 'delete_group':
				return array( 'page' => 'lt-commerce-groups', 'args' => self::copy_filters( $input, array( 'q', 'default_group', 'paged' ) ) );
			case 'seed_demo':
			default:
				return array( 'page' => self::MENU, 'args' => array() );
		}
	}

	private static function copy_filters( array $input, array $keys ): array {
		$out = array();
		foreach ( $keys as $key ) {
			$value = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? trim( (string) $input[ $key ] ) : '';
			if ( '' === $value ) {
				continue;
			}
			if ( 'paged' === $key || str_ends_with( $key, '_paged' ) ) {
				$number = (int) $value;
				if ( $number > 1 ) {
					$out[ $key ] = $number;
				}
				continue;
			}
			if ( in_array( $key, array( 'status', 'type', 'wd_status', 'ref_status', 'default_group' ), true ) ) {
				$value = sanitize_key( $value );
				if ( '' !== $value ) {
					$out[ $key ] = $value;
				}
				continue;
			}
			$value = sanitize_text_field( $value );
			if ( mb_strlen( $value ) > 100 ) {
				$value = mb_substr( $value, 0, 100 );
			}
			if ( '' !== $value ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Input helpers
	 * ------------------------------------------------------------------ */

	private static function in_str( array $input, string $key ): string {
		$value = $input[ $key ] ?? '';
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	private static function in_text( array $input, string $key ): string {
		return sanitize_text_field( self::in_str( $input, $key ) );
	}

	private static function parse_int( string $raw, int $min, int $max, ?int $default = null ): ?int {
		if ( '' === $raw ) {
			return $default;
		}
		if ( ! preg_match( '/^[+-]?\d+$/D', $raw ) ) {
			return null;
		}
		$value = (int) $raw;
		if ( $value < $min || $value > $max ) {
			return null;
		}
		return $value;
	}

	private static function too_long( string $value, int $max ): bool {
		return mb_strlen( $value ) > $max;
	}

	private static function missing_service( string $label ): \WP_Error {
		return new \WP_Error( 'service_missing', $label . '尚未加载，请稍后重试。' );
	}

	private static function db_var( string $sql, array $params = array() ): int {
		global $wpdb;
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, ...$params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders are supplied by the caller.
		}
		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- query is built from internal table names and prepared values.
	}

	private static function db_rows( string $sql, array $params = array() ): array {
		global $wpdb;
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, ...$params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders are supplied by the caller.
		}
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- query is built from internal table names and prepared values.
		return is_array( $rows ) ? $rows : array();
	}

	/* ---------------------------------------------------------------------
	 * Screen data builders
	 * ------------------------------------------------------------------ */

	private static function build_data( string $view ): array {
		switch ( $view ) {
			case 'orders':
				return self::build_orders_data();
			case 'products':
				return self::build_products_data();
			case 'plans':
				return self::build_plans_data();
			case 'vouchers':
				return self::build_vouchers_data();
			case 'affiliates':
				return self::build_affiliates_data();
			case 'groups':
				return self::build_groups_data();
			case 'overview':
			default:
				return self::build_overview_data();
		}
	}

	private static function overview_stats(): array {
		global $wpdb;
		$orders_t    = Db::table( 'orders' );
		$products_t  = Db::table( 'products' );
		$plans_t     = Db::table( 'plans' );
		$vouchers_t  = Db::table( 'vouchers' );
		$withdrawals = Db::table( 'withdrawals' );

		$counts = array(
			'all'       => 0,
			'pending'   => 0,
			'paid'      => 0,
			'cancelled' => 0,
			'refunded'  => 0,
		);
		foreach ( self::db_rows( "SELECT status, COUNT(*) AS total FROM {$orders_t} GROUP BY status" ) as $row ) {
			$status = (string) $row['status'];
			$total  = (int) $row['total'];
			$counts['all'] += $total;
			if ( array_key_exists( $status, $counts ) ) {
				$counts[ $status ] = $total;
			}
		}

		$today_utc = get_gmt_from_date( current_time( 'Y-m-d 00:00:00' ) );

		return array_merge(
			$counts,
			array(
				'revenue'                  => self::db_var( "SELECT COALESCE(SUM(paid_amount), 0) FROM {$orders_t} WHERE status = 'paid'" ),
				'today_revenue'            => self::db_var( "SELECT COALESCE(SUM(paid_amount), 0) FROM {$orders_t} WHERE status = 'paid' AND paid_at >= %s", array( $today_utc ) ),
				'today_orders'             => self::db_var( "SELECT COUNT(*) FROM {$orders_t} WHERE status = 'paid' AND paid_at >= %s", array( $today_utc ) ),
				'products_total'           => self::db_var( "SELECT COUNT(*) FROM {$products_t}" ),
				'products_active'          => self::db_var( "SELECT COUNT(*) FROM {$products_t} WHERE status = 'active'" ),
				'plans_total'              => self::db_var( "SELECT COUNT(*) FROM {$plans_t}" ),
				'plans_active'             => self::db_var( "SELECT COUNT(*) FROM {$plans_t} WHERE status = 'active'" ),
				'vouchers_available_count' => self::db_var( "SELECT COUNT(*) FROM {$vouchers_t} WHERE status = 'available'" ),
				'vouchers_available_amount' => self::db_var( "SELECT COALESCE(SUM(amount), 0) FROM {$vouchers_t} WHERE status = 'available'" ),
				'withdraw_pending_count'   => self::db_var( "SELECT COUNT(*) FROM {$withdrawals} WHERE status = 'pending'" ),
				'withdraw_pending_amount'  => self::db_var( "SELECT COALESCE(SUM(amount), 0) FROM {$withdrawals} WHERE status = 'pending'" ),
			)
		);
	}

	private static function landing_finances(): ?array {
		if ( ! get_option( 'lt_saas_db_version' ) ) {
			return null;
		}
		$tbl = SaasConfig::table( 'settlements' );
		$wd  = Db::table( 'withdrawals' );
		$sums = self::db_rows(
			"SELECT SUM(CASE WHEN status IN ('pending','settled') THEN gross_amount ELSE 0 END) AS gross,
			        SUM(CASE WHEN status IN ('pending','settled') THEN platform_fee ELSE 0 END) AS fee,
			        SUM(CASE WHEN status = 'pending' THEN net_amount ELSE 0 END) AS pending,
			        SUM(CASE WHEN status = 'clawback_pending' THEN net_amount ELSE 0 END) AS debt,
			        COUNT(CASE WHEN status = 'clawback_pending' THEN 1 END) AS unresolved
			 FROM {$tbl}"
		);
		// A shared wallet does not track which income source funded each withdrawal.
		$withdrawn = self::db_rows(
			"SELECT SUM(CASE WHEN w.status = 'paid' THEN w.amount ELSE 0 END) AS paid,
			        SUM(CASE WHEN w.status = 'pending' THEN w.amount ELSE 0 END) AS review,
			        SUM(CASE WHEN w.status IN ('queued','processing') THEN w.amount ELSE 0 END) AS processing
			 FROM {$wd} w WHERE EXISTS (SELECT 1 FROM {$tbl} s WHERE s.creator_user_id = w.user_id)"
		);
		if ( ! $sums || ! $withdrawn ) {
			throw new \RuntimeException( '落地页资金汇总查询失败。' );
		}
		$data = array_map( 'intval', $sums[0] + $withdrawn[0] );
		$data['page'] = max( 1, min( self::query_absint( 'debt_page' ), (int) ceil( $data['unresolved'] / 10 ) ) );
		$data['items'] = self::db_rows(
			"SELECT order_no, creator_user_id, net_amount FROM {$tbl}
			 WHERE status = 'clawback_pending' ORDER BY id DESC LIMIT 10 OFFSET %d",
			array( ( $data['page'] - 1 ) * 10 )
		);
		return $data;
	}

	private static function build_overview_data(): array {
		$data = array(
			'stats'         => self::overview_stats(),
			'landing_finances' => self::landing_finances(),
			'recent_orders' => array(),
			'orders_error'  => '',
		);
		if ( class_exists( Orders::class ) ) {
			try {
				$recent = Orders::recent( 6, 0, '', '' );
				if ( is_wp_error( $recent ) ) {
					$data['orders_error'] = $recent->get_error_message();
				} elseif ( is_array( $recent ) ) {
					$data['recent_orders'] = $recent;
				}
			} catch ( \Throwable $e ) {
				error_log( 'Litheme commerce admin recent orders: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				$data['orders_error'] = '最近订单暂时无法加载。';
			}
		} else {
			$data['orders_error'] = '订单服务尚未加载，最近订单暂时不可用。';
		}
		return $data;
	}

	private static function build_orders_data(): array {
		$order_no = self::query_text( 'order_no' );
		if ( '' !== $order_no ) {
			return self::build_order_detail_data( $order_no );
		}

		$status = self::query_key( 'status' );
		if ( ! in_array( $status, array( 'pending', 'paid', 'cancelled', 'refunded' ), true ) ) {
			$status = '';
		}
		$search = self::query_text( 'q' );
		if ( mb_strlen( $search ) > 100 ) {
			$search = mb_substr( $search, 0, 100 );
		}
		$paged = max( 1, self::query_absint( 'paged' ) );
		$per   = 20;
		$base  = self::page_url( 'lt-commerce-orders', array_filter( array( 'status' => $status, 'q' => $search ), static fn( $value ) => '' !== $value ) );
		$data  = array(
			'mode'            => 'list',
			'status'          => $status,
			'search'          => $search,
			'paged'           => 1,
			'per_page'        => $per,
			'total'           => 0,
			'base_url'        => $base,
			'orders'          => array(),
			'counts'          => array( 'all' => 0, 'pending' => 0, 'paid' => 0, 'cancelled' => 0, 'refunded' => 0 ),
			'missing_service' => '',
			'error'           => '',
		);

		if ( ! class_exists( Orders::class ) ) {
			$data['missing_service'] = '订单服务';
			return $data;
		}

		$counts = Orders::count_recent( '', $search );
		if ( is_wp_error( $counts ) ) {
			$data['error'] = $counts->get_error_message();
			return $data;
		}
		$counts = wp_parse_args(
			is_array( $counts ) ? $counts : array(),
			array( 'all' => 0, 'pending' => 0, 'paid' => 0, 'cancelled' => 0, 'refunded' => 0 )
		);
		foreach ( $counts as $key => $value ) {
			$counts[ $key ] = (int) $value;
		}

		$total = '' !== $status ? (int) ( $counts[ $status ] ?? 0 ) : (int) $counts['all'];
		$pages = max( 1, (int) ceil( $total / $per ) );
		if ( $paged > $pages ) {
			$paged = $pages;
		}
		$orders = Orders::recent( $per, ( $paged - 1 ) * $per, $status, $search );
		if ( is_wp_error( $orders ) ) {
			$data['error'] = $orders->get_error_message();
			$orders        = array();
		}

		$data['orders']   = is_array( $orders ) ? $orders : array();
		$data['counts']   = $counts;
		$data['total']    = $total;
		$data['paged']    = $paged;
		return $data;
	}

	private static function build_order_detail_data( string $order_no ): array {
		global $wpdb;
		$data = array(
			'mode'            => 'detail',
			'order_no'        => $order_no,
			'order'           => null,
			'order_missing'   => false,
			'missing_service' => '',
			'error'           => '',
			'cards'           => array(),
			'entitlements'    => array(),
			'subs'            => array(),
			'product'         => null,
			'user'            => null,
		);
		if ( ! class_exists( Orders::class ) ) {
			$data['missing_service'] = '订单服务';
			return $data;
		}

		$order = Orders::get_by_no( $order_no );
		if ( ! $order || ! is_array( $order ) ) {
			$data['order_missing'] = true;
			return $data;
		}
		$data['order'] = $order;
		$id            = (int) $order['id'];
		if ( 'landing' === $order['item_type'] && 'refunded' === $order['status'] ) {
			$tbl = SaasConfig::table( 'settlements' );
			$data['settlement_status'] = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$tbl} WHERE order_id = %d", $id ) );
		}

		try {
			$cards = Orders::delivered_cards( $id );
			if ( is_array( $cards ) ) {
				$data['cards'] = $cards;
			}
		} catch ( \Throwable $e ) {
			error_log( 'Litheme commerce admin cards: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}

		$entitlements_t = Db::table( 'entitlements' );
		$data['entitlements'] = self::db_rows( "SELECT * FROM {$entitlements_t} WHERE order_id = %d ORDER BY id ASC", array( $id ) );

		$subs_t  = Db::table( 'subs' );
		$plans_t = Db::table( 'plans' );
		$data['subs'] = self::db_rows(
			"SELECT s.*, p.title AS plan_title FROM {$subs_t} s LEFT JOIN {$plans_t} p ON p.id = s.plan_id WHERE s.order_id = %d ORDER BY s.id ASC",
			array( $id )
		);

		if ( 'card' === ( $order['item_type'] ?? '' ) && (int) ( $order['item_id'] ?? 0 ) > 0 && class_exists( Shop::class ) ) {
			try {
				$data['product'] = Shop::product( (int) $order['item_id'] );
			} catch ( \Throwable $e ) {
				error_log( 'Litheme commerce admin order product: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}

		$user_id = (int) ( $order['user_id'] ?? 0 );
		if ( $user_id > 0 ) {
			$user = get_userdata( $user_id );
			if ( $user ) {
				$data['user'] = array(
					'id'       => (int) $user->ID,
					'name'     => (string) $user->display_name,
					'email'    => (string) $user->user_email,
					'edit_url' => (string) get_edit_user_link( $user->ID ),
				);
			}
		}
		return $data;
	}

	private static function build_products_data(): array {
		$sub = self::query_key( 'view' );
		$id  = self::query_absint( 'product_id' );

		if ( 'new' === $sub || 'edit' === $sub ) {
			return self::build_product_form_data( 'edit' === $sub ? $id : 0 );
		}
		if ( $id > 0 || in_array( $sub, array( 'inventory', 'stock' ), true ) ) {
			return self::build_product_inventory_data( $id );
		}

		$status = self::query_key( 'status' );
		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			$status = '';
		}
		$type = self::query_key( 'type' );
		if ( ! in_array( $type, Shop::DELIVERY_TYPES, true ) ) {
			$type = '';
		}
		$search = self::query_text( 'q' );
		if ( mb_strlen( $search ) > 100 ) {
			$search = mb_substr( $search, 0, 100 );
		}
		$paged = max( 1, self::query_absint( 'paged' ) );
		$per   = 20;
		global $wpdb;
		$table  = Db::table( 'products' );
		$where  = array( '1=1' );
		$params = array();
		if ( '' !== $status ) {
			$where[]  = 'status = %s';
			$params[] = $status;
		}
		if ( '' !== $type ) {
			$where[]  = 'delivery_type = %s';
			$params[] = $type;
		}
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(title LIKE %s OR subtitle LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}
		$where_sql = implode( ' AND ', $where );
		$total     = self::db_var( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $params );
		$pages     = max( 1, (int) ceil( $total / $per ) );
		if ( $paged > $pages ) {
			$paged = $pages;
		}
		$rows = self::db_rows(
			"SELECT * FROM {$table} WHERE {$where_sql} ORDER BY sort_order ASC, id DESC LIMIT %d OFFSET %d",
			array_merge( $params, array( $per, ( $paged - 1 ) * $per ) )
		);

		$shop_ready = class_exists( Shop::class );
		foreach ( $rows as &$row ) {
			foreach ( array( 'id', 'price', 'original_price', 'stock_limit', 'max_per_order', 'sort_order', 'sales' ) as $key ) {
				$row[ $key ] = (int) ( $row[ $key ] ?? 0 );
			}
			$row['stock'] = null;
			if ( $shop_ready ) {
				try {
					$row['stock'] = (int) Shop::stock( $row['id'] );
				} catch ( \Throwable $e ) {
					error_log( 'Litheme commerce admin stock: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}
			}
		}
		unset( $row );

		return array(
			'mode'            => 'list',
			'status'          => $status,
			'type'            => $type,
			'search'          => $search,
			'paged'           => $paged,
			'per_page'        => $per,
			'total'           => $total,
			'base_url'        => self::page_url( 'lt-commerce-products', array_filter( array( 'status' => $status, 'type' => $type, 'q' => $search ), static fn( $value ) => '' !== $value ) ),
			'products'        => $rows,
			'shop_ready'      => $shop_ready,
		);
	}

	private static function build_product_form_data( int $id ): array {
		$defaults = array(
			'id'               => 0,
			'title'            => '',
			'subtitle'         => '',
			'description'      => '',
			'cover'            => '',
			'price'            => 0,
			'original_price'   => 0,
			'delivery_type'    => 'cards',
			'delivery_content' => '',
			'stock_limit'      => -1,
			'max_per_order'    => 10,
			'status'           => 'active',
			'sort_order'       => 0,
			'sales'            => 0,
		);
		$data = array(
			'mode'            => 'form',
			'is_new'          => $id < 1,
			'product'         => $defaults,
			'missing'         => false,
			'missing_service' => '',
		);
		if ( ! class_exists( Shop::class ) ) {
			$data['missing_service'] = '商品服务';
			return $data;
		}
		if ( $id > 0 ) {
			$product = Shop::product( $id );
			if ( ! $product || ! is_array( $product ) ) {
				$data['missing'] = true;
				return $data;
			}
			$data['product'] = array_merge( $defaults, $product );
			foreach ( array( 'id', 'price', 'original_price', 'stock_limit', 'max_per_order', 'sort_order', 'sales' ) as $key ) {
				$data['product'][ $key ] = (int) $data['product'][ $key ];
			}
		}
		return $data;
	}

	private static function build_product_inventory_data( int $id ): array {
		global $wpdb;
		$status = self::query_key( 'status' );
		if ( ! in_array( $status, array( 'available', 'reserved', 'sold', 'disabled' ), true ) ) {
			$status = '';
		}
		$search = self::query_text( 'q' );
		if ( mb_strlen( $search ) > 100 ) {
			$search = mb_substr( $search, 0, 100 );
		}
		$paged = max( 1, self::query_absint( 'paged' ) );
		$per   = 30;
		$data  = array(
			'mode'            => 'inventory',
			'product'         => null,
			'missing'         => false,
			'missing_service' => '',
			'card_status'     => $status,
			'card_search'     => $search,
			'paged'           => 1,
			'per_page'        => $per,
			'total'           => 0,
			'cards'           => array(),
			'card_stats'      => array( 'all' => 0, 'available' => 0, 'reserved' => 0, 'sold' => 0, 'disabled' => 0 ),
			'stock'           => null,
			'base_url'        => self::page_url(
				'lt-commerce-products',
				array_filter(
					array(
						'view'       => 'inventory',
						'product_id' => $id,
						'status'     => $status,
						'q'          => $search,
					),
					static fn( $value ) => '' !== $value && 0 !== $value
				)
			),
		);
		if ( $id < 1 ) {
			$data['missing'] = true;
			return $data;
		}
		if ( ! class_exists( Shop::class ) ) {
			$data['missing_service'] = '商品服务';
			return $data;
		}
		$product = Shop::product( $id );
		if ( ! $product || ! is_array( $product ) ) {
			$data['missing'] = true;
			return $data;
		}
		$data['product'] = $product;
		foreach ( array( 'id', 'price', 'original_price', 'stock_limit', 'max_per_order', 'sort_order', 'sales' ) as $key ) {
			$data['product'][ $key ] = (int) ( $data['product'][ $key ] ?? 0 );
		}

		try {
			$data['stock'] = (int) Shop::stock( $id );
			foreach ( array_keys( $data['card_stats'] ) as $key ) {
				$data['card_stats'][ $key ] = $key === 'all' ? (int) Shop::count_cards( $id, '' ) : (int) Shop::count_cards( $id, $key );
			}
		} catch ( \Throwable $e ) {
			error_log( 'Litheme commerce admin inventory stats: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}

		if ( 'cards' !== ( $product['delivery_type'] ?? '' ) ) {
			return $data;
		}

		if ( '' !== $search ) {
			$cards_t = Db::table( 'cards' );
			$where   = array( 'product_id = %d' );
			$params  = array( $id );
			if ( '' !== $status ) {
				$where[]  = 'status = %s';
				$params[] = $status;
			}
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(card_no LIKE %s OR batch_no LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$where_sql = implode( ' AND ', $where );
			$total     = self::db_var( "SELECT COUNT(*) FROM {$cards_t} WHERE {$where_sql}", $params );
			$pages     = max( 1, (int) ceil( $total / $per ) );
			if ( $paged > $pages ) {
				$paged = $pages;
			}
			$rows = self::db_rows(
				"SELECT * FROM {$cards_t} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d",
				array_merge( $params, array( $per, ( $paged - 1 ) * $per ) )
			);
		} else {
			$total = (int) Shop::count_cards( $id, $status );
			$pages = max( 1, (int) ceil( $total / $per ) );
			if ( $paged > $pages ) {
				$paged = $pages;
			}
			$rows = Shop::cards( $id, $status, $per, ( $paged - 1 ) * $per );
			$rows = is_array( $rows ) ? $rows : array();
		}

		foreach ( $rows as &$row ) {
			foreach ( array( 'id', 'product_id', 'order_id' ) as $key ) {
				$row[ $key ] = (int) ( $row[ $key ] ?? 0 );
			}
		}
		unset( $row );

		$data['cards'] = $rows;
		$data['total'] = $total;
		$data['paged'] = $paged;
		return $data;
	}

	private static function build_plans_data(): array {
		$sub = self::query_key( 'view' );
		$id  = self::query_absint( 'plan_id' );
		if ( 'new' === $sub || 'edit' === $sub ) {
			return self::build_plan_form_data( 'edit' === $sub ? $id : 0 );
		}

		$status = self::query_key( 'status' );
		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			$status = '';
		}
		$search = self::query_text( 'q' );
		if ( mb_strlen( $search ) > 100 ) {
			$search = mb_substr( $search, 0, 100 );
		}
		$paged = max( 1, self::query_absint( 'paged' ) );
		$per   = 20;
		$data  = array(
			'mode'            => 'list',
			'status'          => $status,
			'search'          => $search,
			'paged'           => 1,
			'per_page'        => $per,
			'total'           => 0,
			'base_url'        => self::page_url( 'lt-commerce-plans', array_filter( array( 'status' => $status, 'q' => $search ), static fn( $value ) => '' !== $value ) ),
			'plans'           => array(),
			'groups'          => self::all_groups(),
			'sub_counts'      => array(),
			'missing_service' => '',
			'error'           => '',
		);
		if ( ! class_exists( Memberships::class ) ) {
			$data['missing_service'] = '会员服务';
			return $data;
		}
		$all = Memberships::plans( false );
		if ( is_wp_error( $all ) ) {
			$data['error'] = $all->get_error_message();
			return $data;
		}
		$all = is_array( $all ) ? $all : array();

		$filtered = array_values(
			array_filter(
				$all,
				static function ( $plan ) use ( $status, $search ) {
					if ( '' !== $status && (string) ( $plan['status'] ?? '' ) !== $status ) {
						return false;
					}
					if ( '' !== $search ) {
						$haystack = (string) ( $plan['title'] ?? '' ) . ' ' . (string) ( $plan['subtitle'] ?? '' );
						if ( false === mb_stripos( $haystack, $search ) ) {
							return false;
						}
					}
					return true;
				}
			)
		);
		$total = count( $filtered );
		$pages = max( 1, (int) ceil( $total / $per ) );
		if ( $paged > $pages ) {
			$paged = $pages;
		}
		$data['plans'] = array_slice( $filtered, ( $paged - 1 ) * $per, $per );
		$data['total'] = $total;
		$data['paged'] = $paged;

		$subs_t = Db::table( 'subs' );
		$rows   = self::db_rows(
			"SELECT plan_id, COUNT(*) AS total, SUM(CASE WHEN status = 'active' AND expires_at > %s THEN 1 ELSE 0 END) AS active FROM {$subs_t} GROUP BY plan_id",
			array( Db::now() )
		);
		foreach ( $rows as $row ) {
			$data['sub_counts'][ (int) $row['plan_id'] ] = array(
				'total'  => (int) $row['total'],
				'active' => (int) $row['active'],
			);
		}
		return $data;
	}

	private static function build_plan_form_data( int $id ): array {
		$defaults = array(
			'id'             => 0,
			'title'          => '',
			'subtitle'       => '',
			'description'    => '',
			'price'          => 0,
			'original_price' => 0,
			'duration_days'  => 30,
			'group_id'       => 0,
			'badge'          => '',
			'features'       => '',
			'features_text'  => '',
			'saas_meta'      => array(),
			'discount_rate'  => 100,
			'status'         => 'active',
			'sort_order'     => 0,
		);
		$data = array(
			'mode'            => 'form',
			'is_new'          => $id < 1,
			'plan'            => $defaults,
			'groups'          => self::all_groups(),
			'missing'         => false,
			'missing_service' => '',
		);
		if ( ! class_exists( Memberships::class ) ) {
			$data['missing_service'] = '会员服务';
			return $data;
		}
		if ( $id > 0 ) {
			$plan = Memberships::plan( $id );
			if ( ! $plan || ! is_array( $plan ) ) {
				$data['missing'] = true;
				return $data;
			}
			$plan = array_merge( $defaults, $plan );
			foreach ( array( 'id', 'price', 'original_price', 'duration_days', 'group_id', 'discount_rate', 'sort_order' ) as $key ) {
				$plan[ $key ] = (int) ( $plan[ $key ] ?? 0 );
			}
			if ( ! empty( $plan['feature_list'] ) && is_array( $plan['feature_list'] ) ) {
				$plan['features_text'] = implode( "\n", array_map( 'strval', $plan['feature_list'] ) );
			} elseif ( is_string( $plan['features'] ?? null ) ) {
				$plan['features_text'] = $plan['features'];
			}
			$data['plan'] = $plan;
		}
		return $data;
	}

	private static function voucher_where( string $status, string $search ): array {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array();
		if ( '' !== $status ) {
			$where[]  = 'status = %s';
			$params[] = $status;
		}
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(code LIKE %s OR title LIKE %s OR batch_no LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		return array( implode( ' AND ', $where ), $params );
	}

	private static function build_vouchers_data(): array {
		global $wpdb;
		$status = self::query_key( 'status' );
		if ( ! in_array( $status, array( 'available', 'used', 'disabled' ), true ) ) {
			$status = '';
		}
		$search = self::query_text( 'q' );
		if ( mb_strlen( $search ) > 100 ) {
			$search = mb_substr( $search, 0, 100 );
		}
		$paged = max( 1, self::query_absint( 'paged' ) );
		$per   = 30;
		$table = Db::table( 'vouchers' );
		[ $where_sql, $params ] = self::voucher_where( $status, $search );
		$total = self::db_var( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $params );
		$pages = max( 1, (int) ceil( $total / $per ) );
		if ( $paged > $pages ) {
			$paged = $pages;
		}
		$rows = self::db_rows(
			"SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d",
			array_merge( $params, array( $per, ( $paged - 1 ) * $per ) )
		);

		$users = array();
		foreach ( $rows as &$row ) {
			$row['id']        = (int) $row['id'];
			$row['amount']    = (int) $row['amount'];
			$row['used_by']   = (int) $row['used_by'];
			$row['user_name'] = '';
			if ( $row['used_by'] > 0 ) {
				if ( ! isset( $users[ $row['used_by'] ] ) ) {
					$user                         = get_userdata( $row['used_by'] );
					$users[ $row['used_by'] ]     = $user ? (string) $user->display_name : '';
				}
				$row['user_name'] = $users[ $row['used_by'] ];
			}
		}
		unset( $row );

		$status_counts = array(
			'available' => array( 'count' => 0, 'amount' => 0 ),
			'used'      => array( 'count' => 0, 'amount' => 0 ),
			'disabled'  => array( 'count' => 0, 'amount' => 0 ),
		);
		foreach ( self::db_rows( "SELECT status, COUNT(*) AS total, COALESCE(SUM(amount), 0) AS amount FROM {$table} GROUP BY status" ) as $row ) {
			$key = (string) $row['status'];
			if ( isset( $status_counts[ $key ] ) ) {
				$status_counts[ $key ] = array(
					'count'  => (int) $row['total'],
					'amount' => (int) $row['amount'],
				);
			}
		}

		return array(
			'status'        => $status,
			'search'        => $search,
			'paged'         => $paged,
			'per_page'      => $per,
			'total'         => $total,
			'base_url'      => self::page_url( 'lt-commerce-vouchers', array_filter( array( 'status' => $status, 'q' => $search ), static fn( $value ) => '' !== $value ) ),
			'vouchers'      => $rows,
			'status_counts' => $status_counts,
		);
	}

	private static function build_affiliates_data(): array {
		global $wpdb;
		$wd_status = self::query_key( 'wd_status' );
		if ( ! in_array( $wd_status, array( 'pending', 'queued', 'processing', 'paid', 'rejected' ), true ) ) {
			$wd_status = '';
		}
		$wd_search = self::query_text( 'wd_q' );
		if ( mb_strlen( $wd_search ) > 100 ) {
			$wd_search = mb_substr( $wd_search, 0, 100 );
		}
		$wd_paged = max( 1, self::query_absint( 'wd_paged' ) );

		$ref_status = self::query_key( 'ref_status' );
		if ( ! in_array( $ref_status, array( 'available', 'pending', 'paid', 'rejected' ), true ) ) {
			$ref_status = '';
		}
		$ref_search = self::query_text( 'ref_q' );
		if ( mb_strlen( $ref_search ) > 100 ) {
			$ref_search = mb_substr( $ref_search, 0, 100 );
		}
		$ref_paged = max( 1, self::query_absint( 'ref_paged' ) );
		$per       = 20;

		$referrals_t = Db::table( 'referrals' );
		$orders_t    = Db::table( 'orders' );
		$wd_t        = Db::table( 'withdrawals' );

		$summary = array(
			'referral_rows'            => self::db_var( "SELECT COUNT(*) FROM {$referrals_t}" ),
			'relations'                => self::db_var( "SELECT COUNT(DISTINCT invitee_id) FROM {$referrals_t}" ),
			'commission_total'         => self::db_var( "SELECT COALESCE(SUM(commission), 0) FROM {$referrals_t}" ),
			'withdraw_pending_count'   => 0,
			'withdraw_pending_amount'  => 0,
			'withdraw_paid_count'      => 0,
			'withdraw_paid_amount'     => 0,
			'withdraw_rejected_count'  => 0,
			'withdraw_queued_count'    => 0,
			'withdraw_processing_count' => 0,
		);
		foreach ( self::db_rows( "SELECT status, COUNT(*) AS total, COALESCE(SUM(amount), 0) AS amount FROM {$wd_t} GROUP BY status" ) as $row ) {
			$key = (string) $row['status'];
			if ( in_array( $key, array( 'pending', 'queued', 'processing', 'paid', 'rejected' ), true ) ) {
				$summary[ 'withdraw_' . $key . '_count' ] = (int) $row['total'];
				if ( 'rejected' !== $key ) {
					$summary[ 'withdraw_' . $key . '_amount' ] = (int) $row['amount'];
				}
			}
		}

		$base_args = array();
		foreach ( array(
			'wd_status'  => $wd_status,
			'wd_q'       => $wd_search,
			'ref_status' => $ref_status,
			'ref_q'      => $ref_search,
		) as $key => $value ) {
			if ( '' !== $value ) {
				$base_args[ $key ] = $value;
			}
		}
		$base = self::page_url( 'lt-commerce-affiliates', $base_args );

		/* Withdrawals. */
		$from      = "FROM {$wd_t} w LEFT JOIN {$wpdb->users} u ON u.ID = w.user_id LEFT JOIN {$wpdb->users} hu ON hu.ID = w.handled_by";
		$where     = array( '1=1' );
		$params    = array();
		if ( '' !== $wd_status ) {
			$where[]  = 'w.status = %s';
			$params[] = $wd_status;
		}
		if ( '' !== $wd_search ) {
			$like     = '%' . $wpdb->esc_like( $wd_search ) . '%';
			$clause   = '(u.display_name LIKE %s OR u.user_email LIKE %s OR w.account_info LIKE %s';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			if ( ctype_digit( $wd_search ) ) {
				$clause   .= ' OR w.id = %d';
				$params[] = (int) $wd_search;
			}
			$where[] = $clause . ')';
		}
		$where_sql = implode( ' AND ', $where );
		$wd_total  = self::db_var( "SELECT COUNT(*) {$from} WHERE {$where_sql}", $params );
		$wd_pages  = max( 1, (int) ceil( $wd_total / $per ) );
		if ( $wd_paged > $wd_pages ) {
			$wd_paged = $wd_pages;
		}
		$withdrawals = self::db_rows(
			"SELECT w.*, u.display_name AS user_name, u.user_email AS user_email, hu.display_name AS handler_name {$from} WHERE {$where_sql} ORDER BY w.id DESC LIMIT %d OFFSET %d",
			array_merge( $params, array( $per, ( $wd_paged - 1 ) * $per ) )
		);
		foreach ( $withdrawals as &$row ) {
			foreach ( array( 'id', 'user_id', 'amount', 'handled_by' ) as $key ) {
				$row[ $key ] = (int) ( $row[ $key ] ?? 0 );
			}
		}
		unset( $row );

		/* Commission records. */
		$ref_from   = "FROM {$referrals_t} r LEFT JOIN {$wpdb->users} iu ON iu.ID = r.inviter_id LEFT JOIN {$wpdb->users} eu ON eu.ID = r.invitee_id LEFT JOIN {$orders_t} o ON o.id = r.order_id";
		$where      = array( '1=1' );
		$params     = array();
		if ( '' !== $ref_status ) {
			$where[]  = 'r.status = %s';
			$params[] = $ref_status;
		}
		if ( '' !== $ref_search ) {
			$like     = '%' . $wpdb->esc_like( $ref_search ) . '%';
			$where[]  = '(o.order_no LIKE %s OR o.title LIKE %s OR iu.display_name LIKE %s OR iu.user_email LIKE %s OR eu.display_name LIKE %s OR eu.user_email LIKE %s OR r.note LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		$ref_where_sql = implode( ' AND ', $where );
		$ref_total     = self::db_var( "SELECT COUNT(*) {$ref_from} WHERE {$ref_where_sql}", $params );
		$ref_pages     = max( 1, (int) ceil( $ref_total / $per ) );
		if ( $ref_paged > $ref_pages ) {
			$ref_paged = $ref_pages;
		}
		$commissions = self::db_rows(
			"SELECT r.*, iu.display_name AS inviter_name, iu.user_email AS inviter_email, eu.display_name AS invitee_name, eu.user_email AS invitee_email, o.order_no, o.title AS order_title {$ref_from} WHERE {$ref_where_sql} ORDER BY r.id DESC LIMIT %d OFFSET %d",
			array_merge( $params, array( $per, ( $ref_paged - 1 ) * $per ) )
		);
		foreach ( $commissions as &$row ) {
			foreach ( array( 'id', 'inviter_id', 'invitee_id', 'order_id', 'order_amount', 'rate', 'commission' ) as $key ) {
				$row[ $key ] = (int) ( $row[ $key ] ?? 0 );
			}
		}
		unset( $row );

		return array(
			'summary'           => $summary,
			'wd_status'         => $wd_status,
			'wd_search'         => $wd_search,
			'wd_paged'          => $wd_paged,
			'wd_per_page'       => $per,
			'withdraw_total'    => $wd_total,
			'withdrawals'       => $withdrawals,
			'ref_status'        => $ref_status,
			'ref_search'        => $ref_search,
			'ref_paged'         => $ref_paged,
			'ref_per_page'      => $per,
			'commission_total'  => $ref_total,
			'commissions'       => $commissions,
			'base_url'          => $base,
			'wallet_ready'      => class_exists( Wallet::class ),
		);
	}

	private static function all_groups(): array {
		$table = Db::table( 'groups' );
		$rows  = self::db_rows( "SELECT * FROM {$table} ORDER BY is_default DESC, sort_order ASC, id ASC" );
		return array_map( array( self::class, 'cast_group' ), $rows );
	}

	private static function get_group( int $id ): ?array {
		if ( $id < 1 ) {
			return null;
		}
		$table = Db::table( 'groups' );
		$rows  = self::db_rows( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", array( $id ) );
		return $rows ? self::cast_group( $rows[0] ) : null;
	}

	private static function group_member_count( int $id ): int {
		global $wpdb;
		return self::db_var(
			"SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s",
			array( '_lt_group_id', (string) $id )
		);
	}

	private static function cast_group( array $group ): array {
		$group['id']            = (int) ( $group['id'] ?? 0 );
		$group['discount_rate'] = (int) ( $group['discount_rate'] ?? 100 );
		$group['is_default']    = (int) ( $group['is_default'] ?? 0 );
		$group['sort_order']    = (int) ( $group['sort_order'] ?? 0 );
		$group['name']          = (string) ( $group['name'] ?? $group['title'] ?? '' );
		$group['slug']          = (string) ( $group['slug'] ?? '' );
		$group['description']   = (string) ( $group['description'] ?? '' );
		$group['badge_color']   = (string) ( $group['badge_color'] ?? '#2563eb' );
		return $group;
	}

	private static function build_groups_data(): array {
		$sub = self::query_key( 'view' );
		$id  = self::query_absint( 'group_id' );
		if ( 'new' === $sub || 'edit' === $sub ) {
			return self::build_group_form_data( 'edit' === $sub ? $id : 0 );
		}

		$search = self::query_text( 'q' );
		if ( mb_strlen( $search ) > 100 ) {
			$search = mb_substr( $search, 0, 100 );
		}
		$default_filter = self::query_key( 'default_group' );
		if ( ! in_array( $default_filter, array( '1', '0' ), true ) ) {
			$default_filter = '';
		}
		$paged = max( 1, self::query_absint( 'paged' ) );
		$per   = 20;
		global $wpdb;
		$table  = Db::table( 'groups' );
		$where  = array( '1=1' );
		$params = array();
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(name LIKE %s OR slug LIKE %s OR description LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		if ( '' !== $default_filter ) {
			$where[]  = 'is_default = %d';
			$params[] = (int) $default_filter;
		}
		$where_sql = implode( ' AND ', $where );
		$total     = self::db_var( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $params );
		$pages     = max( 1, (int) ceil( $total / $per ) );
		if ( $paged > $pages ) {
			$paged = $pages;
		}
		$rows = self::db_rows(
			"SELECT * FROM {$table} WHERE {$where_sql} ORDER BY is_default DESC, sort_order ASC, id ASC LIMIT %d OFFSET %d",
			array_merge( $params, array( $per, ( $paged - 1 ) * $per ) )
		);
		$counts = array();
		foreach ( self::db_rows( "SELECT meta_value, COUNT(*) AS members FROM {$wpdb->usermeta} WHERE meta_key = '_lt_group_id' GROUP BY meta_value" ) as $row ) {
			$value = (string) $row['meta_value'];
			if ( ctype_digit( $value ) ) {
				$counts[ (int) $value ] = (int) $row['members'];
			}
		}
		$groups = array();
		foreach ( $rows as $row ) {
			$group             = self::cast_group( $row );
			$group['members']  = $counts[ $group['id'] ] ?? 0;
			$groups[]          = $group;
		}

		return array(
			'mode'           => 'list',
			'search'         => $search,
			'default_filter' => $default_filter,
			'paged'          => $paged,
			'per_page'       => $per,
			'total'          => $total,
			'base_url'       => self::page_url( 'lt-commerce-groups', array_filter( array( 'q' => $search, 'default_group' => $default_filter ), static fn( $value ) => '' !== $value ) ),
			'groups'         => $groups,
		);
	}

	private static function build_group_form_data( int $id ): array {
		$defaults = array(
			'id'            => 0,
			'name'          => '',
			'slug'          => '',
			'description'   => '',
			'badge_color'   => '#2563eb',
			'discount_rate' => 100,
			'is_default'    => 0,
			'sort_order'    => 0,
		);
		$data = array(
			'mode'    => 'form',
			'is_new'  => $id < 1,
			'group'   => $defaults,
			'missing' => false,
		);
		if ( $id > 0 ) {
			$group = self::get_group( $id );
			if ( ! $group ) {
				$data['missing'] = true;
				return $data;
			}
			$group['members'] = self::group_member_count( $id );
			$data['group']    = array_merge( $defaults, $group );
		}
		return $data;
	}

	/* ---------------------------------------------------------------------
	 * Mutations
	 * ------------------------------------------------------------------ */

	private static function action_save_product( array $input ): array|\WP_Error {
		if ( ! class_exists( Shop::class ) ) {
			return self::missing_service( '商品服务' );
		}
		$id = absint( $input['product_id'] ?? 0 );
		if ( $id > 0 && ! Shop::product( $id ) ) {
			return new \WP_Error( 'product_not_found', '商品不存在或已被删除。' );
		}

		$title = self::in_text( $input, 'title' );
		if ( '' === $title || self::too_long( $title, 190 ) ) {
			return new \WP_Error( 'invalid_title', '请填写商品名称（最多 190 个字符）。' );
		}
		$subtitle = self::in_text( $input, 'subtitle' );
		if ( self::too_long( $subtitle, 190 ) ) {
			return new \WP_Error( 'invalid_subtitle', '商品副标题最多 190 个字符。' );
		}
		$description = wp_kses_post( self::in_str( $input, 'description' ) );
		if ( self::too_long( $description, 50000 ) ) {
			return new \WP_Error( 'invalid_description', '商品描述内容过长，请精简后重试。' );
		}

		$cover_raw = self::in_str( $input, 'cover' );
		$cover     = '';
		if ( '' !== $cover_raw ) {
			$cover = esc_url_raw( $cover_raw, array( 'http', 'https' ) );
			if ( '' === $cover || strlen( $cover ) > 500 ) {
				return new \WP_Error( 'invalid_cover', '封面地址需为有效的 http(s) URL，且不超过 500 个字符。' );
			}
		}

		$price = Money::parse( self::in_str( $input, 'price' ) );
		if ( null === $price ) {
			return new \WP_Error( 'invalid_price', '商品售价格式不正确，请输入非负金额（最多两位小数）。' );
		}
		$original_raw = self::in_str( $input, 'original_price' );
		$original     = '' === $original_raw ? 0 : Money::parse( $original_raw );
		if ( null === $original ) {
			return new \WP_Error( 'invalid_original_price', '商品原价格式不正确，请输入非负金额（最多两位小数）。' );
		}

		$delivery_type = self::in_str( $input, 'delivery_type' );
		if ( ! in_array( $delivery_type, Shop::DELIVERY_TYPES, true ) ) {
			return new \WP_Error( 'invalid_delivery_type', '请选择有效的交付方式。' );
		}
		$delivery_content = isset( Shop::PACK_TYPES[ $delivery_type ] )
			? self::in_str( $input, $delivery_type )
			: sanitize_textarea_field( self::in_str( $input, 'delivery_content' ) );
		if ( self::too_long( $delivery_content, 50000 ) ) {
			return new \WP_Error( 'invalid_delivery_content', '交付内容过长，请精简后重试。' );
		}
		if ( 'content' === $delivery_type && '' === trim( $delivery_content ) ) {
			return new \WP_Error( 'missing_delivery_content', '内容交付模式需要填写交付内容。' );
		}

		$stock_limit = self::parse_int( self::in_str( $input, 'stock_limit' ), -1, 1000000000, -1 );
		if ( null === $stock_limit ) {
			return new \WP_Error( 'invalid_stock_limit', '库存上限需为不小于 -1 的整数（-1 表示不限）。' );
		}
		$max_per_order = self::parse_int( self::in_str( $input, 'max_per_order' ), 1, 1000, 10 );
		if ( null === $max_per_order ) {
			return new \WP_Error( 'invalid_max_per_order', '每单限购数量需为 1–1000 的整数。' );
		}
		$status = self::in_str( $input, 'status' );
		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			return new \WP_Error( 'invalid_status', '请选择有效的商品状态。' );
		}
		$sort_order = self::parse_int( self::in_str( $input, 'sort_order' ), -100000, 100000, 0 );
		if ( null === $sort_order ) {
			return new \WP_Error( 'invalid_sort_order', '排序值需为 -100000 到 100000 的整数。' );
		}

		$data = array(
			'title'            => $title,
			'subtitle'         => $subtitle,
			'description'      => $description,
			'cover'            => $cover,
			'price'            => $price,
			'original_price'   => $original,
			'delivery_type'    => $delivery_type,
			'delivery_content' => $delivery_content,
			'stock_limit'      => $stock_limit,
			'max_per_order'    => $max_per_order,
			'status'           => $status,
			'sort_order'       => $sort_order,
		);
		if ( $id > 0 ) {
			$data['id'] = $id;
		}
		$saved = Shop::save_product( $data );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$saved_id = (int) $saved;
		if ( $saved_id < 1 ) {
			return new \WP_Error( 'product_save_failed', '保存商品失败，请稍后重试。' );
		}
		return array(
			'page'   => 'lt-commerce-products',
			'args'   => array( 'view' => 'edit', 'product_id' => $saved_id ),
			'notice' => 'product_saved',
		);
	}

	private static function action_delete_product( array $input ): array|\WP_Error {
		if ( ! class_exists( Shop::class ) ) {
			return self::missing_service( '商品服务' );
		}
		$id = absint( $input['product_id'] ?? 0 );
		if ( $id < 1 || ! Shop::product( $id ) ) {
			return new \WP_Error( 'product_not_found', '商品不存在或已被删除。' );
		}
		$deleted = Shop::delete_product( $id );
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
		if ( ! $deleted ) {
			return new \WP_Error( 'product_delete_failed', '删除商品失败，请稍后重试。' );
		}
		return array(
			'page'   => 'lt-commerce-products',
			'args'   => self::copy_filters( $input, array( 'status', 'type', 'q', 'paged' ) ),
			'notice' => 'product_deleted',
		);
	}

	private static function action_import_cards( array $input ): array|\WP_Error {
		if ( ! class_exists( Shop::class ) ) {
			return self::missing_service( '商品服务' );
		}
		$id = absint( $input['product_id'] ?? 0 );
		$product = $id > 0 ? Shop::product( $id ) : null;
		if ( ! $product ) {
			return new \WP_Error( 'product_not_found', '商品不存在或已被删除。' );
		}
		if ( 'cards' !== ( $product['delivery_type'] ?? '' ) ) {
			return new \WP_Error( 'not_cards_product', '仅卡密交付商品可以导入卡密。' );
		}
		$raw = isset( $input['cards'] ) && is_string( $input['cards'] ) ? $input['cards'] : '';
		if ( strlen( $raw ) > 2000000 ) {
			return new \WP_Error( 'cards_too_large', '本次导入内容过大，请分批导入。' );
		}
		$lines = sanitize_textarea_field( $raw );
		if ( '' === trim( $lines ) ) {
			return new \WP_Error( 'cards_empty', '请至少输入一条卡密。' );
		}
		$batch_no = self::in_text( $input, 'batch_no' );
		if ( self::too_long( $batch_no, 64 ) ) {
			return new \WP_Error( 'invalid_batch_no', '批次号最多 64 个字符。' );
		}
		$result = Shop::import_cards( $id, $lines, $batch_no );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! is_array( $result ) ) {
			return new \WP_Error( 'cards_import_failed', '导入卡密失败，请稍后重试。' );
		}
		$added   = (int) ( $result['added'] ?? 0 );
		$dupes   = (int) ( $result['duplicates'] ?? 0 );
		$errors  = isset( $result['errors'] ) && is_array( $result['errors'] ) ? $result['errors'] : array();
		$args    = array_merge(
			array( 'view' => 'inventory', 'product_id' => $id ),
			self::copy_filters( $input, array( 'status', 'q', 'paged' ) )
		);
		if ( $errors ) {
			$details = array();
			foreach ( array_slice( $errors, 0, 3 ) as $error ) {
				if ( is_scalar( $error ) && '' !== trim( (string) $error ) ) {
					$details[] = (string) $error;
				}
			}
			$message = sprintf( '卡密导入完成：新增 %d 张，跳过重复 %d 张，失败 %d 条。', $added, $dupes, count( $errors ) );
			if ( $details ) {
				$message .= ' ' . implode( '；', $details );
			}
			if ( mb_strlen( $message ) > 360 ) {
				$message = mb_substr( $message, 0, 357 ) . '…';
			}
			return array(
				'page'  => 'lt-commerce-products',
				'args'  => $args,
				'flash' => array( 'type' => 'warning', 'message' => $message ),
			);
		}
		return array(
			'page'        => 'lt-commerce-products',
			'args'        => $args,
			'notice'      => 'cards_imported',
			'notice_args' => array( 'a' => $added, 'b' => $dupes ),
		);
	}

	private static function action_disable_card( array $input ): array|\WP_Error {
		global $wpdb;
		$product_id = absint( $input['product_id'] ?? 0 );
		$card_id    = absint( $input['card_id'] ?? 0 );
		if ( $product_id < 1 || $card_id < 1 ) {
			return new \WP_Error( 'invalid_card', '卡密不存在或参数不完整。' );
		}
		if ( ! class_exists( Shop::class ) || ! Shop::product( $product_id ) ) {
			return new \WP_Error( 'product_not_found', '商品不存在或已被删除。' );
		}
		$table = Db::table( 'cards' );
		$card  = $wpdb->get_row( $wpdb->prepare( "SELECT id, product_id, status FROM {$table} WHERE id = %d", $card_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
		if ( ! $card || (int) $card['product_id'] !== $product_id ) {
			return new \WP_Error( 'card_not_found', '卡密不存在或不属于该商品。' );
		}
		if ( 'available' !== $card['status'] ) {
			$message = 'disabled' === $card['status'] ? '该卡密已禁用。' : '仅未售出且未锁定的卡密可以禁用。';
			return new \WP_Error( 'card_not_available', $message );
		}
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'disabled' WHERE id = %d AND product_id = %d AND status = 'available'", $card_id, $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
		if ( 1 !== (int) $updated ) {
			return new \WP_Error( 'card_disable_failed', '卡密状态已变化，请刷新后重试。' );
		}
		return array(
			'page'   => 'lt-commerce-products',
			'args'   => array_merge(
				array( 'view' => 'inventory', 'product_id' => $product_id ),
				self::copy_filters( $input, array( 'status', 'q', 'paged' ) )
			),
			'notice' => 'card_disabled',
		);
	}

	private static function action_save_plan( array $input ): array|\WP_Error {
		if ( ! class_exists( Memberships::class ) ) {
			return self::missing_service( '会员服务' );
		}
		$id = absint( $input['plan_id'] ?? 0 );
		if ( $id > 0 && ! Memberships::plan( $id ) ) {
			return new \WP_Error( 'plan_not_found', '会员方案不存在或已被删除。' );
		}

		$title = self::in_text( $input, 'title' );
		if ( '' === $title || self::too_long( $title, 120 ) ) {
			return new \WP_Error( 'invalid_title', '请填写方案名称（最多 120 个字符）。' );
		}
		$subtitle = self::in_text( $input, 'subtitle' );
		if ( self::too_long( $subtitle, 190 ) ) {
			return new \WP_Error( 'invalid_subtitle', '方案副标题最多 190 个字符。' );
		}
		$description = wp_kses_post( self::in_str( $input, 'description' ) );
		if ( self::too_long( $description, 5000 ) ) {
			return new \WP_Error( 'invalid_description', '方案说明最多 5000 个字符。' );
		}
		$price = Money::parse( self::in_str( $input, 'price' ) );
		if ( null === $price ) {
			return new \WP_Error( 'invalid_price', '方案售价格式不正确，请输入非负金额（最多两位小数）。' );
		}
		$original_raw = self::in_str( $input, 'original_price' );
		$original     = '' === $original_raw ? 0 : Money::parse( $original_raw );
		if ( null === $original ) {
			return new \WP_Error( 'invalid_original_price', '方案原价格式不正确，请输入非负金额（最多两位小数）。' );
		}
		$duration = self::parse_int( self::in_str( $input, 'duration_days' ), 1, 36500 );
		if ( null === $duration ) {
			return new \WP_Error( 'invalid_duration', '会员时长需为 1–36500 天的整数。' );
		}
		$group_id = absint( $input['group_id'] ?? 0 );
		if ( $group_id > 0 && ! self::get_group( $group_id ) ) {
			return new \WP_Error( 'invalid_group', '所选会员组不存在，请重新选择。' );
		}
		$badge = self::in_text( $input, 'badge' );
		if ( self::too_long( $badge, 32 ) ) {
			return new \WP_Error( 'invalid_badge', '方案角标最多 32 个字符。' );
		}
		$features_raw = sanitize_textarea_field( self::in_str( $input, 'features' ) );
		$features     = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $features_raw ) ?: array() as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( self::too_long( $line, 190 ) ) {
				return new \WP_Error( 'invalid_features', '每条权益说明最多 190 个字符。' );
			}
			$features[] = $line;
			if ( count( $features ) >= 50 ) {
				break;
			}
		}
		$discount = self::parse_int( self::in_str( $input, 'discount_rate' ), 1, 100 );
		if ( null === $discount ) {
			return new \WP_Error( 'invalid_discount', '会员折扣需为 1–100 的整数（100 表示无折扣）。' );
		}
		$status = self::in_str( $input, 'status' );
		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			return new \WP_Error( 'invalid_status', '请选择有效的方案状态。' );
		}
		$sort_order = self::parse_int( self::in_str( $input, 'sort_order' ), -100000, 100000, 0 );
		if ( null === $sort_order ) {
			return new \WP_Error( 'invalid_sort_order', '排序值需为 -100000 到 100000 的整数。' );
		}

		$data = array(
			'title'          => $title,
			'subtitle'       => $subtitle,
			'description'    => $description,
			'price'          => $price,
			'original_price' => $original,
			'duration_days'  => $duration,
			'group_id'       => $group_id,
			'badge'          => $badge,
			'features'       => $features,
			'discount_rate'  => $discount,
			'status'         => $status,
			'sort_order'     => $sort_order,
		);
		if ( $id > 0 ) {
			$data['id'] = $id;
		}
		if ( array_key_exists( 'saas_meta', $input ) ) {
			$data['saas_meta'] = $input['saas_meta'];
		}
		$saved = Memberships::save_plan( $data );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$saved_id = (int) $saved;
		if ( $saved_id < 1 ) {
			return new \WP_Error( 'plan_save_failed', '保存会员方案失败，请稍后重试。' );
		}
		return array(
			'page'   => 'lt-commerce-plans',
			'args'   => array( 'view' => 'edit', 'plan_id' => $saved_id ),
			'notice' => 'plan_saved',
		);
	}

	private static function action_delete_plan( array $input ): array|\WP_Error {
		if ( ! class_exists( Memberships::class ) ) {
			return self::missing_service( '会员服务' );
		}
		$id = absint( $input['plan_id'] ?? 0 );
		if ( $id < 1 || ! Memberships::plan( $id ) ) {
			return new \WP_Error( 'plan_not_found', '会员方案不存在或已被删除。' );
		}
		$deleted = Memberships::delete_plan( $id );
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
		$args = self::copy_filters( $input, array( 'status', 'q', 'paged' ) );
		if ( $deleted ) {
			return array( 'page' => 'lt-commerce-plans', 'args' => $args, 'notice' => 'plan_deleted' );
		}
		return array( 'page' => 'lt-commerce-plans', 'args' => $args, 'notice' => 'plan_inactive' );
	}

	private static function insert_voucher_batch( int $amount, int $qty, string $prefix, string $title, ?string $expires_at ): array|\WP_Error {
		global $wpdb;
		$table    = Db::table( 'vouchers' );
		$batch_no = 'V' . gmdate( 'YmdHis' ) . '-' . strtoupper( Db::random( 2 ) );

		try {
			$codes = Db::tx(
				static function () use ( $wpdb, $table, $batch_no, $amount, $qty, $prefix, $title, $expires_at ) {
					$generated = array();
					$now       = Db::now();
					for ( $i = 0; $i < $qty; $i++ ) {
						$code = '';
						for ( $try = 0; $try < 15; $try++ ) {
							$candidate = ( '' !== $prefix ? $prefix . '-' : '' ) . strtoupper( Db::random( 8 ) );
							$exists    = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE code = %s", $candidate ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
							if ( ! $exists && ! in_array( $candidate, $generated, true ) ) {
								$code = $candidate;
								break;
							}
						}
						if ( '' === $code ) {
							throw new \RuntimeException( '无法生成唯一券码。' );
						}
						$inserted = $wpdb->insert(
							$table,
							array(
								'code'       => $code,
								'batch_no'   => $batch_no,
								'title'      => $title,
								'amount'     => $amount,
								'status'     => 'available',
								'expires_at' => $expires_at,
								'created_at' => $now,
							),
							array( '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
						);
						if ( ! $inserted ) {
							throw new \RuntimeException( '写入代金券失败。' );
						}
						$generated[] = $code;
					}
					return $generated;
				}
			);
		} catch ( \Throwable $e ) {
			error_log( 'Litheme commerce admin vouchers: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return new \WP_Error( 'voucher_create_failed', '生成代金券失败，请稍后重试。' );
		}

		return array(
			'batch_no' => $batch_no,
			'codes'    => is_array( $codes ) ? $codes : array(),
		);
	}

	private static function action_generate_vouchers( array $input ): array|\WP_Error {
		$amount = Money::parse( self::in_str( $input, 'amount' ) );
		if ( null === $amount || $amount <= 0 ) {
			return new \WP_Error( 'invalid_amount', '代金券面额需为大于 0 的金额（最多两位小数）。' );
		}
		$quantity = self::parse_int( self::in_str( $input, 'quantity' ), 1, 200 );
		if ( null === $quantity ) {
			return new \WP_Error( 'invalid_quantity', '生成数量需为 1–200 的整数。' );
		}
		$prefix_raw = sanitize_text_field( self::in_str( $input, 'prefix' ) );
		$prefix     = '';
		if ( '' !== $prefix_raw ) {
			if ( ! preg_match( '/^[A-Za-z0-9]{1,12}$/D', $prefix_raw ) ) {
				return new \WP_Error( 'invalid_prefix', '券码前缀仅支持 1–12 位字母或数字。' );
			}
			$prefix = strtoupper( $prefix_raw );
		}
		$title = self::in_text( $input, 'title' );
		if ( '' === $title || self::too_long( $title, 160 ) ) {
			return new \WP_Error( 'invalid_title', '请填写代金券标题（最多 160 个字符）。' );
		}
		$expires_utc = null;
		$expires_raw = self::in_str( $input, 'expires_at' );
		if ( '' !== $expires_raw ) {
			if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $expires_raw, $matches ) || ! checkdate( (int) $matches[2], (int) $matches[3], (int) $matches[1] ) ) {
				return new \WP_Error( 'invalid_expiry', '过期日期格式不正确，请使用有效的日期。' );
			}
			try {
				$local = new \DateTimeImmutable( $expires_raw . ' 23:59:59', wp_timezone() );
				$utc   = $local->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
			} catch ( \Throwable $e ) {
				return new \WP_Error( 'invalid_expiry', '过期日期无法识别，请重新选择。' );
			}
			if ( strtotime( $utc . ' UTC' ) <= time() ) {
				return new \WP_Error( 'expired_date', '过期日期必须晚于当前时间。' );
			}
			$expires_utc = $utc;
		}

		$batch = self::insert_voucher_batch( $amount, $quantity, $prefix, $title, $expires_utc );
		if ( is_wp_error( $batch ) ) {
			return $batch;
		}
		return array(
			'page'  => 'lt-commerce-vouchers',
			'args'  => array(),
			'flash' => array(
				'type'    => 'success',
				'message' => sprintf( '已生成 %d 张面额 %s 的代金券，批次号 %s，可在下方列表查看。', $quantity, Money::format( $amount ), $batch['batch_no'] ),
			),
		);
	}

	private static function action_disable_voucher( array $input ): array|\WP_Error {
		global $wpdb;
		$id = absint( $input['voucher_id'] ?? 0 );
		if ( $id < 1 ) {
			return new \WP_Error( 'voucher_not_found', '代金券不存在。' );
		}
		$table = Db::table( 'vouchers' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT id, status FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
		if ( ! $row ) {
			return new \WP_Error( 'voucher_not_found', '代金券不存在或已被删除。' );
		}
		if ( 'available' !== $row['status'] ) {
			$message = 'used' === $row['status'] ? '已使用的代金券不可禁用。' : '该代金券已经处于禁用状态。';
			return new \WP_Error( 'voucher_not_available', $message );
		}
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'disabled' WHERE id = %d AND status = 'available'", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
		if ( 1 !== (int) $updated ) {
			return new \WP_Error( 'voucher_disable_failed', '代金券状态已变化，请刷新后重试。' );
		}
		return array(
			'page'   => 'lt-commerce-vouchers',
			'args'   => self::copy_filters( $input, array( 'status', 'q', 'paged' ) ),
			'notice' => 'voucher_disabled',
		);
	}

	/** CSV export handler. Streams the current filter and exits. */
	private static function export_vouchers( array $input ): void {
		global $wpdb;
		$status = sanitize_key( self::in_str( $input, 'status' ) );
		if ( ! in_array( $status, array( 'available', 'used', 'disabled' ), true ) ) {
			$status = '';
		}
		$search = self::in_text( $input, 'q' );
		if ( mb_strlen( $search ) > 100 ) {
			$search = mb_substr( $search, 0, 100 );
		}
		$args = self::copy_filters( $input, array( 'status', 'q', 'paged' ) );

		$table = Db::table( 'vouchers' );
		[ $where_sql, $params ] = self::voucher_where( $status, $search );
		$base_sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC";
		$chunk    = 500;
		$offset   = 0;
		$first    = self::db_rows( $base_sql . ' LIMIT %d OFFSET %d', array_merge( $params, array( $chunk, $offset ) ) );
		if ( ! $first ) {
			self::flash( 'info', '当前筛选条件下没有可导出的代金券。' );
			self::redirect( 'lt-commerce-vouchers', $args );
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="litheme-vouchers-' . gmdate( 'Ymd-His' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo "\xEF\xBB\xBF"; // UTF-8 BOM for spreadsheet applications.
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
					self::voucher_status_label( (string) ( $row['status'] ?? '' ) ),
					(string) ( $row['batch_no'] ?? '' ),
					$used_by > 0 ? (string) $used_by : '',
					$used_by > 0 ? ( $user ? (string) $user->display_name : '' ) : '',
					$used_by > 0 ? self::format_dt( isset( $row['used_at'] ) ? (string) $row['used_at'] : null ) : '',
					self::format_dt( isset( $row['expires_at'] ) ? (string) $row['expires_at'] : null ),
					self::format_dt( isset( $row['created_at'] ) ? (string) $row['created_at'] : null ),
				);
				fputcsv( $output, array_map( array( self::class, 'csv_safe' ), $cells ), ',', '"', '\\', "\r\n" );
			}
			$offset += $chunk;
			$rows    = self::db_rows( $base_sql . ' LIMIT %d OFFSET %d', array_merge( $params, array( $chunk, $offset ) ) );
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

	private static function action_refund_order( array $input, bool $retry ): array|\WP_Error {
		$id = self::parse_int( self::in_str( $input, 'order_id' ), 1, PHP_INT_MAX );
		$order = $id ? Orders::get( $id ) : null;
		if ( ! $order || $order['order_no'] !== self::in_text( $input, 'order_no' ) ) {
			return new \WP_Error( 'order_not_found', '订单号与订单不匹配，请刷新页面。' );
		}
		if ( $retry ) {
			if ( 'landing' !== $order['item_type'] || 'refunded' !== $order['status'] ) {
				return new \WP_Error( 'lt_not_refunded', '仅已退款落地页订单可重试冲正。' );
			}
			$result = Settlements::reverse_settlement( $id, (string) ( $order['meta']['refund_reason'] ?? '' ) );
			if ( 'clawback_pending' === $result ) {
				return new \WP_Error( 'lt_pending', '扣回未完成，请核对钱包余额及流水。' );
			}
		} else {
			$reason = trim( self::in_text( $input, 'refund_reason' ) );
			if ( '' === $reason || self::too_long( $reason, 300 ) || '1' !== self::in_str( $input, 'refund_confirmed' ) ) {
				return new \WP_Error( 'refund_reason_required', '请确认已向买家全额退款并填写退款原因，最多 300 字。' );
			}
			$result = Orders::mark_refunded( $id, $reason );
		}
		return is_wp_error( $result ) ? $result : array(
			'page'   => 'lt-commerce-orders',
			'args'   => array( 'order_no' => $order['order_no'] ),
			'notice' => $retry ? 'clawback_done' : 'order_refunded',
		);
	}

	private static function action_cancel_order( array $input ): array|\WP_Error {
		if ( ! class_exists( Orders::class ) ) {
			return self::missing_service( '订单服务' );
		}
		$id    = absint( $input['order_id'] ?? 0 );
		$order = $id > 0 ? Orders::get( $id ) : null;
		if ( ! $order ) {
			return new \WP_Error( 'order_not_found', '订单不存在或已被删除。' );
		}
		$result = Orders::cancel( $id, 0 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( 'list' === self::in_str( $input, 'from' ) ) {
			return array(
				'page'   => 'lt-commerce-orders',
				'args'   => self::copy_filters( $input, array( 'status', 'q', 'paged' ) ),
				'notice' => 'order_cancelled',
			);
		}
		return array(
			'page'   => 'lt-commerce-orders',
			'args'   => array( 'order_no' => (string) $order['order_no'] ),
			'notice' => 'order_cancelled',
		);
	}

	private static function action_mark_withdraw_paid( array $input ): array|\WP_Error {
		global $wpdb;
		$id = absint( $input['withdrawal_id'] ?? 0 );
		if ( $id < 1 ) {
			return new \WP_Error( 'withdraw_not_found', '提现申请不存在。' );
		}
		$table = Db::table( 'withdrawals' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
		if ( ! $row ) {
			return new \WP_Error( 'withdraw_not_found', '提现申请不存在或已被删除。' );
		}
		if ( 'pending' !== $row['status'] ) {
			return new \WP_Error( 'withdraw_not_pending', '仅待处理的提现申请可标记为已打款（当前状态：' . self::withdraw_status_label( (string) $row['status'] ) . '）。' );
		}
		$now     = Db::now();
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'paid', handled_at = %s, handled_by = %d WHERE id = %d AND status = 'pending'", $now, get_current_user_id(), $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
		if ( 1 !== (int) $updated ) {
			return new \WP_Error( 'withdraw_state_changed', '提现状态已变化，请刷新后重试。' );
		}
		return array(
			'page'   => 'lt-commerce-affiliates',
			'args'   => self::copy_filters( $input, array( 'wd_status', 'wd_q', 'wd_paged', 'ref_status', 'ref_q', 'ref_paged' ) ),
			'notice' => 'withdrawal_paid',
		);
	}

	private static function action_reject_withdraw( array $input ): array|\WP_Error {
		global $wpdb;
		if ( ! class_exists( Wallet::class ) ) {
			return self::missing_service( '钱包服务' );
		}
		$id = absint( $input['withdrawal_id'] ?? 0 );
		if ( $id < 1 ) {
			return new \WP_Error( 'withdraw_not_found', '提现申请不存在。' );
		}
		$table = Db::table( 'withdrawals' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
		if ( ! $row ) {
			return new \WP_Error( 'withdraw_not_found', '提现申请不存在或已被删除。' );
		}
		if ( 'pending' !== $row['status'] ) {
			return new \WP_Error( 'withdraw_not_pending', '仅待处理的提现申请可拒绝（当前状态：' . self::withdraw_status_label( (string) $row['status'] ) . '）。' );
		}
		$amount  = (int) $row['amount'];
		$user_id = (int) $row['user_id'];
		if ( $amount <= 0 || $user_id <= 0 ) {
			return new \WP_Error( 'withdraw_invalid', '提现申请数据异常，无法退回钱包，请人工核查。' );
		}

		$now   = Db::now();
		$admin = get_current_user_id();
		try {
			Db::tx(
				static function () use ( $wpdb, $table, $id, $user_id, $amount, $now, $admin ) {
					$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'rejected', handled_at = %s, handled_by = %d WHERE id = %d AND status = 'pending'", $now, $admin, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
					if ( 1 !== (int) $updated ) {
						throw new \RuntimeException( '提现状态已变化，请刷新后重试。' );
					}
					$credit = Wallet::credit(
						$user_id,
						$amount,
						'withdraw_refund',
						'withdrawal',
						$id,
						'提现被拒绝，退回余额',
						'withdraw_refund_' . $id
					);
					if ( is_wp_error( $credit ) ) {
						throw new \RuntimeException( $credit->get_error_message() );
					}
				}
			);
		} catch ( \RuntimeException $e ) {
			return new \WP_Error( 'withdraw_reject_failed', $e->getMessage() );
		} catch ( \Throwable $e ) {
			error_log( 'Litheme commerce admin reject withdraw: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return new \WP_Error( 'withdraw_reject_failed', '拒绝提现失败，请稍后重试。' );
		}
		return array(
			'page'   => 'lt-commerce-affiliates',
			'args'   => self::copy_filters( $input, array( 'wd_status', 'wd_q', 'wd_paged', 'ref_status', 'ref_q', 'ref_paged' ) ),
			'notice' => 'withdrawal_rejected',
		);
	}

	private static function action_save_group( array $input ): array|\WP_Error {
		if ( ! class_exists( Groups::class ) ) {
			return self::missing_service( '用户分组服务' );
		}
		$id = absint( $input['group_id'] ?? 0 );
		$existing = $id > 0 ? self::get_group( $id ) : null;
		if ( $id > 0 && ! $existing ) {
			return new \WP_Error( 'group_not_found', '用户分组不存在或已被删除。' );
		}
		$name = self::in_text( $input, 'name' );
		if ( '' === $name || self::too_long( $name, 80 ) ) {
			return new \WP_Error( 'invalid_name', '请填写分组名称（最多 80 个字符）。' );
		}
		$slug_raw = self::in_text( $input, 'slug' );
		if ( '' === $slug_raw && $existing ) {
			$slug = (string) $existing['slug'];
		} else {
			$slug = $slug_raw;
		}
		if ( '' !== $slug && self::too_long( $slug, 80 ) ) {
			return new \WP_Error( 'invalid_slug', '分组别名最多 80 个字符。' );
		}
		$description = sanitize_textarea_field( self::in_str( $input, 'description' ) );
		if ( self::too_long( $description, 2000 ) ) {
			return new \WP_Error( 'invalid_description', '分组说明最多 2000 个字符。' );
		}
		$color_raw = self::in_str( $input, 'badge_color' );
		$color     = '' === $color_raw ? '#2563eb' : sanitize_hex_color( $color_raw );
		if ( ! $color ) {
			return new \WP_Error( 'invalid_color', '徽标颜色需为有效的十六进制颜色（如 #2563eb）。' );
		}
		$discount_raw = self::in_str( $input, 'discount_rate' );
		$discount     = self::parse_int( '' === $discount_raw ? '100' : $discount_raw, 1, 100 );
		if ( null === $discount ) {
			return new \WP_Error( 'invalid_discount', '分组折扣需为 1–100 的整数（100 表示无折扣）。' );
		}
		$default_raw = $input['is_default'] ?? '0';
		$is_default  = in_array( strtolower( is_scalar( $default_raw ) ? (string) $default_raw : '0' ), array( '1', 'on', 'true' ), true ) ? 1 : 0;
		$sort_order  = self::parse_int( self::in_str( $input, 'sort_order' ), -100000, 100000, 0 );
		if ( null === $sort_order ) {
			return new \WP_Error( 'invalid_sort_order', '排序值需为 -100000 到 100000 的整数。' );
		}

		$data = array(
			'name'          => $name,
			'title'         => $name,
			'slug'          => $slug,
			'description'   => $description,
			'badge_color'   => $color,
			'discount_rate' => $discount,
			'is_default'    => $is_default,
			'sort_order'    => $sort_order,
		);
		if ( $id > 0 ) {
			$data['id'] = $id;
		}
		$saved = Groups::save( $data );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$saved_id = (int) $saved;
		if ( $saved_id < 1 ) {
			return new \WP_Error( 'group_save_failed', '保存用户分组失败，请稍后重试。' );
		}
		return array(
			'page'   => 'lt-commerce-groups',
			'args'   => array( 'view' => 'edit', 'group_id' => $saved_id ),
			'notice' => 'group_saved',
		);
	}

	private static function action_delete_group( array $input ): array|\WP_Error {
		if ( ! class_exists( Groups::class ) ) {
			return self::missing_service( '用户分组服务' );
		}
		$id = absint( $input['group_id'] ?? 0 );
		if ( $id < 1 || ! self::get_group( $id ) ) {
			return new \WP_Error( 'group_not_found', '用户分组不存在或已被删除。' );
		}
		$deleted = Groups::delete( $id );
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
		if ( ! $deleted ) {
			return new \WP_Error( 'group_delete_failed', '该用户组为默认组或删除失败，请先将其他分组设为默认组后再试。' );
		}
		return array(
			'page'   => 'lt-commerce-groups',
			'args'   => self::copy_filters( $input, array( 'q', 'default_group', 'paged' ) ),
			'notice' => 'group_deleted',
		);
	}

	private static function action_seed_demo(): array|\WP_Error {
		global $wpdb;
		foreach ( array( Groups::class, Memberships::class, Shop::class, Wallet::class ) as $service ) {
			if ( ! class_exists( $service ) ) {
				return self::missing_service( '商城核心服务' );
			}
		}
		$groups_t   = Db::table( 'groups' );
		$plans_t    = Db::table( 'plans' );
		$products_t = Db::table( 'products' );
		$cards_t    = Db::table( 'cards' );
		$vouchers_t = Db::table( 'vouchers' );

		try {
			$added = Db::tx(
				static function () use ( $wpdb, $groups_t, $plans_t, $products_t, $cards_t, $vouchers_t ) {
					$added = array(
						'groups'   => 0,
						'plans'    => 0,
						'products' => 0,
						'cards'    => 0,
						'vouchers' => 0,
					);
					$groups_empty   = 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$groups_t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
					$plans_empty    = 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$plans_t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
					$products_empty = 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$products_t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
					$cards_empty    = 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$cards_t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
					$vouchers_empty = 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$vouchers_t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.

					if ( $groups_empty ) {
						$normal = Groups::save(
							array(
								'name'          => '普通会员',
								'title'         => '普通会员',
								'slug'          => 'member',
								'description'   => '新用户默认加入的用户组，可参与基础会员权益。',
								'badge_color'   => '#64748b',
								'discount_rate' => 100,
								'is_default'    => 1,
								'sort_order'    => 0,
							)
						);
						if ( is_wp_error( $normal ) ) {
							throw new \RuntimeException( $normal->get_error_message() );
						}
						$vip = Groups::save(
							array(
								'name'          => 'VIP会员',
								'title'         => 'VIP会员',
								'slug'          => 'vip',
								'description'   => '付费会员与高价值用户组，享受更优折扣与权益。',
								'badge_color'   => '#7c3aed',
								'discount_rate' => 90,
								'is_default'    => 0,
								'sort_order'    => 1,
							)
						);
						if ( is_wp_error( $vip ) ) {
							throw new \RuntimeException( $vip->get_error_message() );
						}
						$added['groups'] = 2;
					}

					if ( $plans_empty ) {
						$vip_id = 0;
						foreach ( self::all_groups() as $group ) {
							if ( 'vip' === $group['slug'] || 'VIP会员' === $group['name'] ) {
								$vip_id = (int) $group['id'];
								break;
							}
						}
						$demo_plans = array(
							array(
								'title'          => '月度会员',
								'subtitle'       => '灵活体验，按月畅享会员权益',
								'description'    => '适合短期体验，开通后立即生效。',
								'price'          => 2900,
								'original_price' => 3900,
								'duration_days'  => 30,
								'group_id'       => $vip_id,
								'badge'          => '月卡',
								'features'       => array( '享受 VIP 会员组专属折扣', '会员专属身份标识', '优先客服支持' ),
								'discount_rate'  => 95,
								'status'         => 'active',
								'sort_order'     => 1,
							),
							array(
								'title'          => '年度会员',
								'subtitle'       => '全年畅享，性价比之选',
								'description'    => '一次开通全年有效，续费自动顺延有效期。',
								'price'          => 29900,
								'original_price' => 39900,
								'duration_days'  => 365,
								'group_id'       => $vip_id,
								'badge'          => '超值推荐',
								'features'       => array( '全年 VIP 会员组专属折扣', '会员专属身份标识', '优先客服支持', '续费自动延长有效期' ),
								'discount_rate'  => 90,
								'status'         => 'active',
								'sort_order'     => 2,
							),
						);
						foreach ( $demo_plans as $plan ) {
							$saved = Memberships::save_plan( $plan );
							if ( is_wp_error( $saved ) ) {
								throw new \RuntimeException( $saved->get_error_message() );
							}
							++$added['plans'];
						}
					}

					$demo_product_id = 0;
					if ( $products_empty ) {
						$saved = Shop::save_product(
							array(
								'title'            => 'Litheme 专业版授权',
								'subtitle'         => '正版授权 · 即买即发',
								'description'      => "适用于个人站点的 Litheme 专业版授权。\n示例商品：购买后系统自动发放卡密，可在订单详情中查看。",
								'cover'            => '',
								'price'            => 9900,
								'original_price'   => 12900,
								'delivery_type'    => 'cards',
								'delivery_content' => '',
								'stock_limit'      => -1,
								'max_per_order'    => 5,
								'status'           => 'active',
								'sort_order'       => 1,
							)
						);
						if ( is_wp_error( $saved ) ) {
							throw new \RuntimeException( $saved->get_error_message() );
						}
						$demo_product_id = (int) $saved;
						if ( $demo_product_id < 1 ) {
							throw new \RuntimeException( '示例商品保存失败。' );
						}
						++$added['products'];
					}

					if ( $cards_empty && $demo_product_id > 0 ) {
						$lines = array();
						for ( $i = 1; $i <= 10; $i++ ) {
							$lines[] = sprintf( 'LT-DEMO-%04d----DEMO-KEY-%04d-8F3A', $i, $i );
						}
						$imported = Shop::import_cards( $demo_product_id, implode( "\n", $lines ), 'DEMO-' . gmdate( 'Ymd' ) );
						if ( is_wp_error( $imported ) ) {
							throw new \RuntimeException( $imported->get_error_message() );
						}
						if ( ! is_array( $imported ) || ! empty( $imported['errors'] ) ) {
							$detail = is_array( $imported ) && ! empty( $imported['errors'] ) && is_array( $imported['errors'] ) ? (string) reset( $imported['errors'] ) : '返回数据异常';
							throw new \RuntimeException( '示例卡密导入失败：' . $detail );
						}
						$added['cards'] = (int) ( $imported['added'] ?? 0 );
					}

					if ( $vouchers_empty ) {
						$batch = self::insert_voucher_batch(
							2000,
							5,
							'DEMO',
							'新用户体验券',
							gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS )
						);
						if ( is_wp_error( $batch ) ) {
							throw new \RuntimeException( $batch->get_error_message() );
						}
						$added['vouchers'] = count( $batch['codes'] ?? array() );
					}
					return $added;
				}
			);
		} catch ( \RuntimeException $e ) {
			return new \WP_Error( 'seed_demo_failed', '示例数据补齐失败，未写入任何更改：' . $e->getMessage() );
		} catch ( \Throwable $e ) {
			error_log( 'Litheme commerce admin seed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return new \WP_Error( 'seed_demo_failed', '示例数据补齐失败，未写入任何更改，请稍后重试。' );
		}

		$added = is_array( $added ) ? $added : array();
		$total = array_sum( array_map( 'intval', $added ) );
		if ( 0 === $total ) {
			return array(
				'page'  => self::MENU,
				'args'  => array(),
				'flash' => array( 'type' => 'info', 'message' => '所有示例数据表均已有内容，没有需要补齐的数据，未做任何更改。' ),
			);
		}
		$parts = array();
		if ( ! empty( $added['groups'] ) ) {
			$parts[] = '用户组 ' . (int) $added['groups'] . ' 个';
		}
		if ( ! empty( $added['plans'] ) ) {
			$parts[] = '会员方案 ' . (int) $added['plans'] . ' 个';
		}
		if ( ! empty( $added['products'] ) ) {
			$parts[] = '商品 ' . (int) $added['products'] . ' 个';
		}
		if ( ! empty( $added['cards'] ) ) {
			$parts[] = '示例卡密 ' . (int) $added['cards'] . ' 张';
		}
		if ( ! empty( $added['vouchers'] ) ) {
			$parts[] = '代金券 ' . (int) $added['vouchers'] . ' 张';
		}
		return array(
			'page'  => self::MENU,
			'args'  => array(),
			'flash' => array(
				'type'    => 'success',
				'message' => '示例数据已补齐：' . implode( '、', $parts ) . '。已有数据的表未被修改。',
			),
		);
	}

	/* ---------------------------------------------------------------------
	 * User profile group and users list columns
	 * ------------------------------------------------------------------ */

	/** Render the explicit group dropdown on profile / user-edit screens. */
	public static function profile_group_field( $user ): void {
		if ( ! current_user_can( self::CAP ) || ! class_exists( Groups::class ) ) {
			return;
		}
		$user_id = (int) ( $user->ID ?? 0 );
		if ( $user_id < 1 ) {
			return;
		}
		$groups  = self::all_groups();
		$current = (int) get_user_meta( $user_id, '_lt_group_id', true );
		$ids     = array_map( static fn( $group ) => (int) $group['id'], $groups );
		if ( $current > 0 && ! in_array( $current, $ids, true ) ) {
			$current = 0;
		}
		wp_nonce_field( 'lt_commerce_user_group_' . $user_id, 'lt_commerce_user_group_nonce' );
		?>
		<h2>商城用户分组</h2>
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="lt-commerce-group-id">用户分组</label></th>
				<td>
					<select name="lt_commerce_group_id" id="lt-commerce-group-id">
						<option value="0" <?php selected( $current, 0 ); ?>>不指定（跟随默认组与会员方案）</option>
						<?php foreach ( $groups as $group ) : ?>
							<option value="<?php echo (int) $group['id']; ?>" <?php selected( $current, (int) $group['id'] ); ?>>
								<?php echo esc_html( $group['name'] . ( $group['is_default'] ? '（默认组）' : '' ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="description">显式分组优先于默认组；会员方案带来的分组权益仍然生效。选择“不指定”会清空该用户的显式分组。</p>
				</td>
			</tr>
		</table>
		<?php
	}

	/** Render the same dropdown on the Add New User screen. */
	public static function new_user_group_field( $type = 'add-new-user' ): void {
		if ( 'add-new-user' !== $type || ! current_user_can( self::CAP ) || ! class_exists( Groups::class ) ) {
			return;
		}
		$groups = self::all_groups();
		wp_nonce_field( 'lt_commerce_user_group_new', 'lt_commerce_user_group_nonce' );
		?>
		<h2>商城用户分组</h2>
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="lt-commerce-group-id">用户分组</label></th>
				<td>
					<select name="lt_commerce_group_id" id="lt-commerce-group-id">
						<option value="0" selected>不指定（跟随默认组）</option>
						<?php foreach ( $groups as $group ) : ?>
							<option value="<?php echo (int) $group['id']; ?>">
								<?php echo esc_html( $group['name'] . ( $group['is_default'] ? '（默认组）' : '' ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="description">可在此直接为新用户指定商城分组，留空则跟随默认组。</p>
				</td>
			</tr>
		</table>
		<?php
	}

	/** Persist the profile / user-edit group selection. */
	public static function save_profile_group( $user_id ): void {
		$user_id = (int) $user_id;
		if ( $user_id < 1 || ! current_user_can( self::CAP ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		if ( ! isset( $_POST['lt_commerce_user_group_nonce'], $_POST['lt_commerce_group_id'] ) || ! is_string( $_POST['lt_commerce_user_group_nonce'] ) || ! is_scalar( $_POST['lt_commerce_group_id'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['lt_commerce_user_group_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'lt_commerce_user_group_' . $user_id ) ) {
			return;
		}
		if ( ! class_exists( Groups::class ) ) {
			return;
		}
		$group_id = absint( wp_unslash( (string) $_POST['lt_commerce_group_id'] ) );
		if ( $group_id > 0 && ! self::get_group( $group_id ) ) {
			return;
		}
		Groups::assign( $user_id, $group_id );
	}

	/** Persist the group chosen while creating a new user. */
	public static function save_new_user_group( $user_id ): void {
		$user_id = (int) $user_id;
		if ( $user_id < 1 || ! current_user_can( self::CAP ) ) {
			return;
		}
		if ( ! isset( $_POST['lt_commerce_user_group_nonce'], $_POST['lt_commerce_group_id'] ) || ! is_string( $_POST['lt_commerce_user_group_nonce'] ) || ! is_scalar( $_POST['lt_commerce_group_id'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['lt_commerce_user_group_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'lt_commerce_user_group_new' ) ) {
			return;
		}
		if ( ! class_exists( Groups::class ) ) {
			return;
		}
		$group_id = absint( wp_unslash( (string) $_POST['lt_commerce_group_id'] ) );
		if ( $group_id > 0 && self::get_group( $group_id ) ) {
			Groups::assign( $user_id, $group_id );
		}
	}

	/** Add commerce columns to the WordPress users list. */
	public static function user_columns( array $columns ): array {
		if ( current_user_can( self::CAP ) ) {
			$columns['lt_group']  = '用户分组';
			$columns['lt_wallet'] = '钱包余额';
			$columns['lt_points'] = '积分';
		}
		return $columns;
	}

	/** Render commerce columns on the WordPress users list. */
	public static function user_column_value( string $value, string $column, int $user_id ): string {
		if ( ! in_array( $column, array( 'lt_group', 'lt_wallet', 'lt_points' ), true ) || ! current_user_can( self::CAP ) ) {
			return $value;
		}
		if ( ! self::ensure_installed() ) {
			return '—';
		}
		$user_id = (int) $user_id;

		if ( 'lt_group' === $column ) {
			static $groups_cache = null;
			if ( null === $groups_cache ) {
				$groups_cache = self::all_groups();
			}
			$explicit = (int) get_user_meta( $user_id, '_lt_group_id', true );
			$group    = null;
			foreach ( $groups_cache as $candidate ) {
				if ( (int) $candidate['id'] === $explicit ) {
					$group = $candidate;
					break;
				}
			}
			$is_default = false;
			if ( ! $group ) {
				foreach ( $groups_cache as $candidate ) {
					if ( ! empty( $candidate['is_default'] ) ) {
						$group      = $candidate;
						$is_default = true;
						break;
					}
				}
			}
			if ( ! $group ) {
				return '—';
			}
			$color = sanitize_hex_color( (string) $group['badge_color'] ) ?: '#64748b';
			$label = (string) $group['name'] . ( $is_default ? '（默认）' : '' );
			return '<span style="display:inline-flex;align-items:center;gap:5px;white-space:nowrap"><span aria-hidden="true" style="width:8px;height:8px;border-radius:50%;background:' . esc_attr( $color ) . '"></span>' . esc_html( $label ) . '</span>';
		}

		global $wpdb;
		$wallets = Db::table( 'wallets' );
		$points  = Db::table( 'point_accounts' );
		$row     = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT (SELECT balance FROM {$wallets} WHERE user_id = %d) AS wallet_balance, (SELECT balance FROM {$points} WHERE user_id = %d) AS point_balance",
				$user_id,
				$user_id
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table names, values prepared.
		$balances = array(
			'wallet' => (int) ( $row['wallet_balance'] ?? 0 ),
			'points' => (int) ( $row['point_balance'] ?? 0 ),
		);
		if ( 'lt_wallet' === $column ) {
			return esc_html( Money::format( $balances['wallet'] ) );
		}
		return esc_html( number_format_i18n( $balances['points'] ) );
	}
}
