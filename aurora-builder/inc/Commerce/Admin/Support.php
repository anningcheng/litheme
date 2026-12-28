<?php
namespace Litheme\Commerce\Admin;

use Litheme\Commerce\Db;
use Litheme\Commerce\Orders;

defined( 'ABSPATH' ) || exit;

/** 商城运营后台共享的查询、格式化与表单辅助方法。 */
final class Support {
	public static function page_url( string $page, array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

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

	public static function badge( string $label, string $tone = 'neutral' ): string {
		$allowed = array( 'neutral', 'success', 'warning', 'danger', 'info', 'violet', 'teal' );
		if ( ! in_array( $tone, $allowed, true ) ) {
			$tone = 'neutral';
		}
		return '<span class="lt-badge lt-badge--' . esc_attr( $tone ) . '">' . esc_html( $label ) . '</span>';
	}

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

	public static function query_scalar( string $key ): string {
		if ( ! isset( $_GET[ $key ] ) || ! is_scalar( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '';
		}
		return wp_unslash( (string) $_GET[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- 由调用方负责清理。
	}

	public static function query_text( string $key ): string {
		return trim( sanitize_text_field( self::query_scalar( $key ) ) );
	}

	public static function query_key( string $key ): string {
		return sanitize_key( self::query_scalar( $key ) );
	}

	public static function query_absint( string $key ): int {
		return absint( self::query_scalar( $key ) );
	}

	public static function fallback_target( string $action, array $input ): array {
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

	public static function copy_filters( array $input, array $keys ): array {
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

	public static function in_str( array $input, string $key ): string {
		$value = $input[ $key ] ?? '';
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	public static function in_text( array $input, string $key ): string {
		return sanitize_text_field( self::in_str( $input, $key ) );
	}

	public static function parse_int( string $raw, int $min, int $max, ?int $default = null ): ?int {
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

	public static function too_long( string $value, int $max ): bool {
		return mb_strlen( $value ) > $max;
	}

	public static function missing_service( string $label ): \WP_Error {
		return new \WP_Error( 'service_missing', $label . '尚未加载，请稍后重试。' );
	}

	public static function db_var( string $sql, array $params = array() ): int {
		global $wpdb;
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, ...$params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- 占位符由调用方提供。
		}
		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- 查询由内部表名和已预处理的值构建。
	}

	public static function db_rows( string $sql, array $params = array() ): array {
		global $wpdb;
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, ...$params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- 占位符由调用方提供。
		}
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- 查询由内部表名和已预处理的值构建。
		return is_array( $rows ) ? $rows : array();
	}

	public static function voucher_where( string $status, string $search ): array {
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

	public static function all_groups(): array {
		$table = Db::table( 'groups' );
		$rows  = self::db_rows( "SELECT * FROM {$table} ORDER BY is_default DESC, sort_order ASC, id ASC" );
		return array_map( array( self::class, 'cast_group' ), $rows );
	}

	public static function get_group( int $id ): ?array {
		if ( $id < 1 ) {
			return null;
		}
		$table = Db::table( 'groups' );
		$rows  = self::db_rows( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", array( $id ) );
		return $rows ? self::cast_group( $rows[0] ) : null;
	}

	public static function group_member_count( int $id ): int {
		global $wpdb;
		return self::db_var(
			"SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s",
			array( '_lt_group_id', (string) $id )
		);
	}

	public static function cast_group( array $group ): array {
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
}
