<?php
/**
 * 商城运营后台的 REST API（Vue 3 管理界面使用）。
 *
 * 命名空间：litheme/v1，路由前缀：commerce-admin
 * 权限：manage_options（与商城运营菜单一致），并使用标准 WordPress Cookie + X-WP-Nonce 认证。
 *
 * @package Litheme
 */

namespace Litheme\Commerce\Admin;

use Litheme\Commerce\Admin;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/** 商城运营后台数据读取与写操作入口。 */
final class Rest {

	public const NS = 'litheme/v1';
	public const SCREENS = array( 'overview', 'orders', 'products', 'plans', 'vouchers', 'affiliates', 'groups' );

	public static function boot(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	public static function register_routes(): void {
		register_rest_route(
			self::NS,
			'/commerce-admin/data',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( self::class, 'can_manage' ),
				'callback'            => array( self::class, 'get_data' ),
			)
		);
		register_rest_route(
			self::NS,
			'/commerce-admin/action',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( self::class, 'can_manage' ),
				'callback'            => array( self::class, 'run_action' ),
			)
		);
		register_rest_route(
			self::NS,
			'/commerce-admin/voucher-export',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( self::class, 'can_manage' ),
				'callback'            => array( self::class, 'export_vouchers' ),
			)
		);
	}

	public static function can_manage(): bool {
		return current_user_can( Admin::CAP );
	}

	/** GET /commerce-admin/data?screen=overview&…（其余参数与旧后台 URL 的查询参数同名）。 */
	public static function get_data( WP_REST_Request $request ): WP_REST_Response {
		$screen = sanitize_key( (string) $request->get_param( 'screen' ) );
		if ( ! in_array( $screen, self::SCREENS, true ) ) {
			return new WP_REST_Response( array( 'code' => 'invalid_screen', 'message' => '未知的商城后台页面。' ), 400 );
		}

		// Data::build() 沿用旧后台的 $_GET 读取方式（Support::query_*），
		// 这里把 REST 查询参数同步过去，避免把大量数据函数改成双入口。
		$query = $request->get_query_params();
		foreach ( $query as $key => $value ) {
			if ( 'screen' !== $key && is_scalar( $value ) ) {
				$_GET[ $key ] = (string) $value; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- REST 权限回调已校验。
			}
		}
		try {
			$data = Data::build( $screen );
		} catch ( \Throwable $e ) {
			error_log( 'Litheme commerce admin rest: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return new WP_REST_Response( array( 'code' => 'load_failed', 'message' => '加载页面数据时发生错误，请稍后重试。' ), 500 );
		}
		return new WP_REST_Response( $data, 200 );
	}

	/** POST /commerce-admin/action  JSON: { action: 'save_product', ...fields }。 */
	public static function run_action( WP_REST_Request $request ): WP_REST_Response {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_body_params();
		}
		$action = isset( $params['action'] ) && is_string( $params['action'] ) ? sanitize_key( $params['action'] ) : '';
		if ( '' === $action ) {
			return new WP_REST_Response( array( 'code' => 'invalid_action', 'message' => '缺少操作参数。' ), 400 );
		}
		$input = $params;
		unset( $input['action'] );

		try {
			$result = Actions::process( $action, $input );
		} catch ( \Throwable $e ) {
			error_log( 'Litheme commerce admin action: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return new WP_REST_Response( array( 'code' => 'action_failed', 'message' => '操作失败，请稍后重试。' ), 500 );
		}

		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response(
				array(
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				),
				400
			);
		}

		$message = '';
		if ( ! empty( $result['notice'] ) && is_string( $result['notice'] ) ) {
			$args   = isset( $result['notice_args'] ) && is_array( $result['notice_args'] ) ? $result['notice_args'] : array();
			$message = Admin::notice_message( $result['notice'], (int) ( $args['a'] ?? 0 ), (int) ( $args['b'] ?? 0 ) );
		}
		if ( '' === $message && ! empty( $result['flash'] ) && is_array( $result['flash'] ) ) {
			$message = (string) ( $result['flash']['message'] ?? '' );
		}
		if ( '' === $message ) {
			$message = '操作成功。';
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => $message,
				'page'    => isset( $result['page'] ) ? (string) $result['page'] : '',
				'args'    => isset( $result['args'] ) && is_array( $result['args'] ) ? $result['args'] : array(),
			),
			200
		);
	}

	/**
	 * GET /commerce-admin/voucher-export?status=&q= —— 导出当前筛选条件下的代金券 CSV（UTF-8 BOM）。
	 */
	public static function export_vouchers( WP_REST_Request $request ): WP_REST_Response {
		$status = sanitize_key( (string) $request->get_param( 'status' ) );
		if ( ! in_array( $status, array( 'available', 'used', 'disabled' ), true ) ) {
			$status = '';
		}
		$search = trim( sanitize_text_field( (string) $request->get_param( 'q' ) ) );
		if ( mb_strlen( $search ) > 100 ) {
			$search = mb_substr( $search, 0, 100 );
		}
		[ $where_sql, $params ] = Support::voucher_where( $status, $search );
		$table = \Litheme\Commerce\Db::table( 'vouchers' );
		$rows  = Support::db_rows( "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC", $params );

		$safe = static function ( string $value ): string {
			if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
				return "'" . $value;
			}
			return $value;
		};
		$output = fopen( 'php://temp', 'w+' );
		if ( false === $output ) {
			return new WP_REST_Response( array( 'code' => 'export_failed', 'message' => '导出失败。' ), 500 );
		}
		fputcsv( $output, array( '券码', '标题', '面额(元)', '状态', '批次', '使用人ID', '使用人', '使用时间', '过期时间', '创建时间' ), ',', '"', '\\', "\r\n" );
		foreach ( $rows as $row ) {
			$used_by = (int) ( $row['used_by'] ?? 0 );
			$user    = $used_by > 0 ? get_userdata( $used_by ) : false;
			$cells   = array(
				(string) ( $row['code'] ?? '' ),
				(string) ( $row['title'] ?? '' ),
				\Litheme\Commerce\Money::plain( (int) ( $row['amount'] ?? 0 ) ),
				Admin::voucher_status_label( (string) ( $row['status'] ?? '' ) ),
				(string) ( $row['batch_no'] ?? '' ),
				$used_by > 0 ? (string) $used_by : '',
				$used_by > 0 && $user ? (string) $user->display_name : '',
				$used_by > 0 ? Admin::format_dt( isset( $row['used_at'] ) ? (string) $row['used_at'] : null ) : '',
				Admin::format_dt( isset( $row['expires_at'] ) ? (string) $row['expires_at'] : null ),
				Admin::format_dt( isset( $row['created_at'] ) ? (string) $row['created_at'] : null ),
			);
			fputcsv( $output, array_map( $safe, $cells ), ',', '"', '\\', "\r\n" );
		}
		rewind( $output );
		$csv = stream_get_contents( $output );
		fclose( $output );

		$response = new WP_REST_Response( "\xEF\xBB\xBF" . (string) $csv, 200 );
		$response->header( 'Content-Type', 'text/csv; charset=utf-8' );
		$response->header( 'Content-Disposition', 'attachment; filename="litheme-vouchers-' . gmdate( 'Ymd-His' ) . '.csv"' );
		$response->header( 'X-Content-Type-Options', 'nosniff' );
		return $response;
	}
}
