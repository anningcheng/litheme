<?php
/**
 * Multi-tenant Lead Capture & CRM Service (Slice 5).
 *
 * Handles public cross-origin form submissions (Honeypot + IP-hash rate limit +
 * UTM attribution), CRM queries, status transitions, CSV export and webhook dispatch.
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use Litheme\Core\Tree;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Leads {

	private const VALID_STATUSES = array( 'new', 'contacted', 'qualified', 'won', 'lost', 'spam' );

	public static function boot(): void {
		// Ready for public & workspace REST calls.
	}

	/**
	 * Process a public lead form submission.
	 *
	 * @return array|WP_Error
	 */
	public static function submit_public( array $payload ): array|WP_Error {
		global $wpdb;
		$landing_id = filter_var( $payload['landingId'] ?? 0, FILTER_VALIDATE_INT );
		if ( $landing_id <= 0 ) {
			return new WP_Error( 'lt_invalid_landing', '无效的落地页标识。', array( 'status' => 400 ) );
		}

		// Silent honeypot drop for bots.
		if ( ! is_string( $payload['_lt_hp'] ?? '' ) || '' !== trim( $payload['_lt_hp'] ?? '' ) ) {
			return array( 'ok' => true, 'id' => 0 );
		}

		$landing = Landings::get( $landing_id );
		if ( ! $landing || ! Landings::is_live( $landing ) ) {
			return new WP_Error( 'lt_landing_unavailable', '该落地页暂不接收提交。', array( 'status' => 404 ) );
		}

		$ip_hash = hash( 'sha256', wp_salt( 'nonce' ) . '|' . (string) ( $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0' ) );
		$rl_key  = 'lt_lead_rl_' . substr( $ip_hash, 0, 16 ) . '_' . $landing_id;
		$hits    = (int) get_transient( $rl_key );
		if ( $hits >= 10 ) {
			return new WP_Error( 'lt_rate_limited', '提交过于频繁，请稍后再试。', array( 'status' => 429 ) );
		}

		$raw_fields = is_array( $payload['fields'] ?? null ) ? $payload['fields'] : array();
		$clean      = array();
		foreach ( array_slice( $raw_fields, 0, 30, true ) as $k => $v ) {
			$key = sanitize_key( (string) $k );
			if ( '' === $key || '_lt_hp' === $key ) {
				continue;
			}
			$clean[ $key ] = mb_substr( sanitize_textarea_field( is_scalar( $v ) ? (string) $v : '' ), 0, 1000 );
		}
		if ( empty( array_filter( $clean, static fn( string $v ): bool => '' !== trim( $v ) ) ) ) {
			return new WP_Error( 'lt_empty_lead', '请填写至少一项有效信息后再提交。', array( 'status' => 400 ) );
		}

		$name  = '';
		$email = '';
		$phone = '';
		foreach ( $clean as $k => $v ) {
			if ( '' === $email && strlen( $v ) <= 190 && is_email( $v ) ) {
				$email = $v;
			} elseif ( '' === $phone && ( str_contains( $k, 'phone' ) || str_contains( $k, 'tel' ) || str_contains( $k, 'mobile' ) ) ) {
				$phone = mb_substr( sanitize_text_field( $v ), 0, 40 );
			} elseif ( '' === $name && ( str_contains( $k, 'name' ) || 'contact' === $k ) ) {
				$name = mb_substr( sanitize_text_field( $v ), 0, 120 );
			}
		}

		$utm_raw = is_array( $payload['utm'] ?? null ) ? $payload['utm'] : array();
		$utm     = array();
		foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid' ) as $uk ) {
			if ( ! empty( $utm_raw[ $uk ] ) && is_scalar( $utm_raw[ $uk ] ) ) {
				$utm[ $uk ] = mb_substr( sanitize_text_field( (string) $utm_raw[ $uk ] ), 0, 120 );
			}
		}

		$locale      = $payload['locale'] ?? $landing['defaultLocale'];
		$variant_key = $payload['variantKey'] ?? 'A';
		$form_node   = $payload['formNodeId'] ?? '';
		if ( ! is_string( $locale ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,16}$/D', $locale )
			|| ! is_string( $variant_key ) || ! preg_match( '/^[a-zA-Z0-9_-]{1,16}$/D', $variant_key )
			|| ! is_string( $form_node ) || ! preg_match( '/^[a-zA-Z0-9_-]{0,80}$/D', $form_node ) ) {
			return new WP_Error( 'lt_invalid_form', '无效的表单标识。', array( 'status' => 400 ) );
		}
		$referrer    = is_string( $payload['referrer'] ?? null ) ? mb_substr( esc_url_raw( $payload['referrer'] ), 0, 500 ) : '';
		$ua          = strtolower( (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) );
		$device      = str_contains( $ua, 'mobile' ) ? 'mobile' : ( str_contains( $ua, 'tablet' ) ? 'tablet' : 'desktop' );
		$now         = Config::now();

		$table    = Config::table( 'leads' );
		$inserted = $wpdb->insert(
			$table,
			array(
				'workspace_id'  => (int) $landing['workspaceId'],
				'landing_id'    => $landing_id,
				'locale'        => $locale,
				'variant_key'   => $variant_key,
				'form_node_id'  => substr( $form_node, 0, 64 ),
				'contact_name'  => $name,
				'contact_email' => $email,
				'contact_phone' => $phone,
				'fields_json'   => wp_json_encode( $clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'utm_json'      => wp_json_encode( $utm, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'referrer'      => $referrer,
				'device'        => $device,
				'country'       => '',
				'ip_hash'       => $ip_hash,
				'status'        => 'new',
				'notes'         => '',
				'created_at'    => $now,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'lt_db_error', '保存提交信息失败，请稍后重试。', array( 'status' => 500 ) );
		}

		$lead_id = (int) $wpdb->insert_id;
		set_transient( $rl_key, $hits + 1, MINUTE_IN_SECONDS );
		if ( '' !== $email && '' !== $form_node ) {
			self::send_reply( $landing, $locale, $variant_key, $form_node, $raw_fields, $lead_id );
		}

		Analytics::record_beacon(
			array(
				'landingId'  => $landing_id,
				'variantKey' => $variant_key,
				'locale'     => $locale,
				'event'      => 'conversion',
				'target'     => 'lead-form',
				'utm'        => $utm,
			)
		);

		$lead = self::get( (int) $landing['workspaceId'], $lead_id );
		if ( $lead ) {
			Webhooks::dispatch_lead( (int) $landing['workspaceId'], $landing_id, $landing['name'], $lead );
		}

		return array(
			'ok' => true,
			'id' => $lead_id,
		);
	}

	/** Only an email field and message from the live release may trigger mail. */
	private static function send_reply( array $landing, string $locale, string $variant_key, string $form_node, array $fields, int $lead_id ): void {
		$tree = StaticCompiler::published_tree( $landing, $locale, $variant_key );
		$node = $tree ? ( Tree::find_node( $tree, $form_node )['node'] ?? null ) : null;
		if ( 'lead-form' !== ( $node['type'] ?? '' ) || '1' !== ( $node['settings']['autoReply'] ?? '0' ) ) {
			return;
		}
		$settings = $node['settings'];
		$email    = '';
		foreach ( $settings['fields'] as $field ) {
			if ( 'email' !== $field['fieldType'] ) {
				continue;
			}
			$name = sanitize_key( $field['name'] );
			$value = $fields[ $name ] ?? null;
			if ( '' !== $name && is_string( $value ) && strlen( $value ) <= 190 && is_email( $value ) ) {
				$email = $value;
				break;
			}
		}
		if ( '' === $email ) {
			return;
		}

		// The IP submission limit alone cannot prevent repeated mail to one recipient.
		$key = 'lt_lead_reply_' . wp_hash( $landing['id'] . '|' . $form_node . '|' . strtolower( $email ) );
		if ( get_transient( $key ) ) {
			return;
		}
		$english = str_starts_with( $locale, 'en' );
		$subject = $english ? 'Submission received' : '提交确认';
		$body    = trim( $settings['replyMessage'] ?? '' ) ?: trim( $settings['successMessage'] ?? '' );
		$body    = mb_substr( $body ?: $subject, 0, 1000 );
		$url     = $settings['downloadUrl'] ?? '';
		if ( str_starts_with( $url, '/' ) ) {
			$url = home_url( $url );
		}
		if ( preg_match( '~^https?://~i', $url ) ) {
			$body .= "\n\n" . ( $english ? 'Download: ' : '资料下载：' ) . $url;
		}
		set_transient( $key, 1, 5 * MINUTE_IN_SECONDS );
		if ( ! wp_mail( $email, $subject, $body ) ) {
			error_log( 'Litheme: failed to send confirmation for lead #' . $lead_id );
		}
	}

	public static function get( int $workspace_id, int $lead_id ): ?array {
		global $wpdb;
		$tbl = Config::table( 'leads' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE id = %d AND workspace_id = %d LIMIT 1", $lead_id, $workspace_id ) );
		return $row ? self::format( $row ) : null;
	}

	private static function filter_query( int $workspace_id, array $filters ): array {
		global $wpdb;
		$where  = array( 'workspace_id = %d' );
		$params = array( $workspace_id );

		$lid = absint( $filters['landingId'] ?? 0 );
		if ( $lid > 0 ) {
			$where[]  = 'landing_id = %d';
			$params[] = $lid;
		}
		$status = (string) ( $filters['status'] ?? '' );
		if ( '' !== $status && in_array( $status, self::VALID_STATUSES, true ) ) {
			$where[]  = 'status = %s';
			$params[] = $status;
		}
		$search = trim( (string) ( $filters['search'] ?? '' ) );
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(contact_name LIKE %s OR contact_email LIKE %s OR contact_phone LIKE %s OR fields_json LIKE %s OR notes LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		return array( implode( ' AND ', $where ), $params );
	}

	/**
	 * @return array{items:array<int,array>,total:int}
	 */
	public static function list_for_workspace( int $workspace_id, array $filters = array() ): array {
		global $wpdb;
		$tbl    = Config::table( 'leads' );
		$limit  = max( 1, min( 200, (int) ( $filters['limit'] ?? 50 ) ) );
		$offset = max( 0, (int) ( $filters['offset'] ?? 0 ) );
		list( $where_sql, $params ) = self::filter_query( $workspace_id, $filters );

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tbl} WHERE {$where_sql}", $params ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$tbl} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d",
				array_merge( $params, array( $limit, $offset ) )
			)
		);

		return array(
			'items' => array_map( array( self::class, 'format' ), $rows ?: array() ),
			'total' => $total,
		);
	}

	/**
	 * @return array|WP_Error
	 */
	public static function update( int $workspace_id, int $lead_id, array $data ): array|WP_Error {
		global $wpdb;
		$existing = self::get( $workspace_id, $lead_id );
		if ( ! $existing ) {
			return new WP_Error( 'lt_lead_not_found', '线索不存在。', array( 'status' => 404 ) );
		}
		$fields  = array();
		$formats = array();
		if ( isset( $data['status'] ) && in_array( (string) $data['status'], self::VALID_STATUSES, true ) ) {
			$fields['status'] = (string) $data['status'];
			$formats[]        = '%s';
		}
		if ( array_key_exists( 'notes', $data ) ) {
			$fields['notes'] = mb_substr( sanitize_textarea_field( (string) $data['notes'] ), 0, 2000 );
			$formats[]       = '%s';
		}
		if ( ! empty( $fields ) ) {
			$saved = $wpdb->update(
				Config::table( 'leads' ),
				$fields,
				array( 'id' => $lead_id, 'workspace_id' => $workspace_id ),
				$formats,
				array( '%d', '%d' )
			);
			if ( false === $saved ) {
				return new WP_Error( 'lt_lead_update_failed', '保存跟进记录失败，请稍后重试。', array( 'status' => 500 ) );
			}
		}
		return self::get( $workspace_id, $lead_id ) ?: new WP_Error( 'lt_lead_not_found', '线索不存在。', array( 'status' => 404 ) );
	}

	public static function delete( int $workspace_id, int $lead_id ): bool {
		global $wpdb;
		return $wpdb->delete( Config::table( 'leads' ), array( 'id' => $lead_id, 'workspace_id' => $workspace_id ), array( '%d', '%d' ) ) > 0;
	}

	/** Stream in descending ID order so new submissions cannot shift subsequent batches. */
	public static function download_csv( int $workspace_id, array $filters ): void {
		global $wpdb;
		list( $where, $params ) = self::filter_query( $workspace_id, $filters );
		$tbl = Config::table( 'leads' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 BOM for Excel CN compatibility
		fputcsv( $out, array( 'ID', '时间 (UTC)', '状态', '姓名', '邮箱', '电话', '变体', 'UTM来源', '表单详情', '备注', '落地页 ID', 'UTM活动' ), ',', '"', '' );
		$before = 0;
		do {
			$cursor = $before ? ' AND id < %d' : '';
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT * FROM {$tbl} WHERE {$where}{$cursor} ORDER BY id DESC LIMIT 200",
				$before ? array_merge( $params, array( $before ) ) : $params
			) );
			foreach ( $rows as $row ) {
				$item = self::format( $row );
				$before = $item['id'];
				$cells = array(
					$item['id'], $item['createdAt'], $item['status'], $item['contactName'],
					$item['contactEmail'], $item['contactPhone'], $item['variantKey'],
					$item['utm']['utm_source'] ?? '', wp_json_encode( $item['fields'], JSON_UNESCAPED_UNICODE ),
					$item['notes'], $item['landingId'], $item['utm']['utm_campaign'] ?? '',
				);
				// Spreadsheet applications can interpret visitor input as a formula.
				foreach ( $cells as $i => $value ) {
					if ( is_string( $value ) && preg_match( '/^\s*[=+@\-]/u', $value ) ) {
						$cells[ $i ] = "'" . $value;
					}
				}
				fputcsv( $out, $cells, ',', '"', '' );
			}
		} while ( count( $rows ) === 200 );
		fclose( $out );
	}

	private static function format( object $row ): array {
		$fields = json_decode( (string) ( $row->fields_json ?? '{}' ), true );
		$utm    = json_decode( (string) ( $row->utm_json ?? '{}' ), true );
		return array(
			'id'           => (int) $row->id,
			'workspaceId'  => (int) $row->workspace_id,
			'landingId'    => (int) $row->landing_id,
			'locale'       => (string) $row->locale,
			'variantKey'   => (string) $row->variant_key,
			'contactName'  => (string) $row->contact_name,
			'contactEmail' => (string) $row->contact_email,
			'contactPhone' => (string) $row->contact_phone,
			'fields'       => is_array( $fields ) ? $fields : array(),
			'utm'          => is_array( $utm ) ? $utm : array(),
			'referrer'     => (string) $row->referrer,
			'device'       => (string) $row->device,
			'status'       => (string) $row->status,
			'notes'        => (string) $row->notes,
			'createdAt'    => (string) $row->created_at,
		);
	}
}
