<?php
namespace Litheme\Commerce\Admin\Data;

use Litheme\Commerce\Admin\Support;
use Litheme\Commerce\Db;
use Litheme\Commerce\Groups;
use Litheme\Commerce\Memberships;
use Litheme\Commerce\Money;
use Litheme\Commerce\Orders;
use Litheme\Commerce\Payouts\PayoutQueue;
use Litheme\Commerce\Shop;
use Litheme\Commerce\Wallet;
use Litheme\Saas\Config as SaasConfig;
use Litheme\Saas\Settlements;

defined( 'ABSPATH' ) || exit;

/** 推广提现与用户分组数据。 */
final class GrowthData {
	public static function build( string $view ): array {
		return match ( $view ) {
			'affiliates' => self::build_affiliates_data(),
			'groups' => self::build_groups_data(),
			default => array(),
		};
	}

	private static function build_affiliates_data(): array {
		global $wpdb;
		$wd_status = Support::query_key( 'wd_status' );
		if ( ! in_array( $wd_status, array( 'pending', 'queued', 'processing', 'paid', 'rejected' ), true ) ) {
			$wd_status = '';
		}
		$wd_search = Support::query_text( 'wd_q' );
		if ( mb_strlen( $wd_search ) > 100 ) {
			$wd_search = mb_substr( $wd_search, 0, 100 );
		}
		$wd_paged = max( 1, Support::query_absint( 'wd_paged' ) );

		$ref_status = Support::query_key( 'ref_status' );
		if ( ! in_array( $ref_status, array( 'available', 'pending', 'paid', 'rejected' ), true ) ) {
			$ref_status = '';
		}
		$ref_search = Support::query_text( 'ref_q' );
		if ( mb_strlen( $ref_search ) > 100 ) {
			$ref_search = mb_substr( $ref_search, 0, 100 );
		}
		$ref_paged = max( 1, Support::query_absint( 'ref_paged' ) );
		$per       = 20;

		$referrals_t = Db::table( 'referrals' );
		$orders_t    = Db::table( 'orders' );
		$wd_t        = Db::table( 'withdrawals' );

		$summary = array(
			'referral_rows'            => Support::db_var( "SELECT COUNT(*) FROM {$referrals_t}" ),
			'relations'                => Support::db_var( "SELECT COUNT(DISTINCT invitee_id) FROM {$referrals_t}" ),
			'commission_total'         => Support::db_var( "SELECT COALESCE(SUM(commission), 0) FROM {$referrals_t}" ),
			'withdraw_pending_count'   => 0,
			'withdraw_pending_amount'  => 0,
			'withdraw_paid_count'      => 0,
			'withdraw_paid_amount'     => 0,
			'withdraw_rejected_count'  => 0,
			'withdraw_queued_count'    => 0,
			'withdraw_processing_count' => 0,
		);
		foreach ( Support::db_rows( "SELECT status, COUNT(*) AS total, COALESCE(SUM(amount), 0) AS amount FROM {$wd_t} GROUP BY status" ) as $row ) {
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
		$base = Support::page_url( 'lt-commerce-affiliates', $base_args );

		/* 提现记录。 */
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
		$wd_total  = Support::db_var( "SELECT COUNT(*) {$from} WHERE {$where_sql}", $params );
		$wd_pages  = max( 1, (int) ceil( $wd_total / $per ) );
		if ( $wd_paged > $wd_pages ) {
			$wd_paged = $wd_pages;
		}
		$withdrawals = Support::db_rows(
			"SELECT w.*, u.display_name AS user_name, u.user_email AS user_email, hu.display_name AS handler_name {$from} WHERE {$where_sql} ORDER BY w.id DESC LIMIT %d OFFSET %d",
			array_merge( $params, array( $per, ( $wd_paged - 1 ) * $per ) )
		);
		foreach ( $withdrawals as &$row ) {
			foreach ( array( 'id', 'user_id', 'amount', 'handled_by' ) as $key ) {
				$row[ $key ] = (int) ( $row[ $key ] ?? 0 );
			}
		}
		unset( $row );

		/* 佣金记录。 */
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
		$ref_total     = Support::db_var( "SELECT COUNT(*) {$ref_from} WHERE {$ref_where_sql}", $params );
		$ref_pages     = max( 1, (int) ceil( $ref_total / $per ) );
		if ( $ref_paged > $ref_pages ) {
			$ref_paged = $ref_pages;
		}
		$commissions = Support::db_rows(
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

	private static function build_groups_data(): array {
		$sub = Support::query_key( 'view' );
		$id  = Support::query_absint( 'group_id' );
		if ( 'new' === $sub || 'edit' === $sub ) {
			return self::build_group_form_data( 'edit' === $sub ? $id : 0 );
		}

		$search = Support::query_text( 'q' );
		if ( mb_strlen( $search ) > 100 ) {
			$search = mb_substr( $search, 0, 100 );
		}
		$default_filter = Support::query_key( 'default_group' );
		if ( ! in_array( $default_filter, array( '1', '0' ), true ) ) {
			$default_filter = '';
		}
		$paged = max( 1, Support::query_absint( 'paged' ) );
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
		$total     = Support::db_var( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $params );
		$pages     = max( 1, (int) ceil( $total / $per ) );
		if ( $paged > $pages ) {
			$paged = $pages;
		}
		$rows = Support::db_rows(
			"SELECT * FROM {$table} WHERE {$where_sql} ORDER BY is_default DESC, sort_order ASC, id ASC LIMIT %d OFFSET %d",
			array_merge( $params, array( $per, ( $paged - 1 ) * $per ) )
		);
		$counts = array();
		foreach ( Support::db_rows( "SELECT meta_value, COUNT(*) AS members FROM {$wpdb->usermeta} WHERE meta_key = '_lt_group_id' GROUP BY meta_value" ) as $row ) {
			$value = (string) $row['meta_value'];
			if ( ctype_digit( $value ) ) {
				$counts[ (int) $value ] = (int) $row['members'];
			}
		}
		$groups = array();
		foreach ( $rows as $row ) {
			$group             = Support::cast_group( $row );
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
			'base_url'       => Support::page_url( 'lt-commerce-groups', array_filter( array( 'q' => $search, 'default_group' => $default_filter ), static fn( $value ) => '' !== $value ) ),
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
			$group = Support::get_group( $id );
			if ( ! $group ) {
				$data['missing'] = true;
				return $data;
			}
			$group['members'] = Support::group_member_count( $id );
			$data['group']    = array_merge( $defaults, $group );
		}
		return $data;
	}
}
