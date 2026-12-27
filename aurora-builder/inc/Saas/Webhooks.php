<?php
/**
 * Encrypted Multi-Channel Notification & Webhook Dispatcher (Slice 5).
 *
 * Channels: webhook (HMAC-SHA256), wecom (企业微信), feishu (飞书),
 * dingtalk (钉钉), slack, email.
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Webhooks {

	private const CHANNELS = array( 'webhook', 'wecom', 'feishu', 'dingtalk', 'slack', 'email' );

	public static function boot(): void {
		// Ready for workspace CRUD & lead dispatch.
	}

	/**
	 * @return array<int,array>
	 */
	public static function list_for_workspace( int $workspace_id ): array {
		global $wpdb;
		$tbl  = Config::table( 'webhooks' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE workspace_id = %d ORDER BY id DESC", $workspace_id ) );
		return array_map( array( self::class, 'format' ), $rows ?: array() );
	}

	/**
	 * @return array|WP_Error
	 */
	public static function create( int $workspace_id, array $data ): array|WP_Error {
		global $wpdb;
		$channel = sanitize_key( (string) ( $data['channel'] ?? 'webhook' ) );
		if ( ! in_array( $channel, self::CHANNELS, true ) ) {
			return new WP_Error( 'lt_invalid_channel', '不支持的通知渠道。', array( 'status' => 400 ) );
		}
		$name   = mb_substr( trim( sanitize_text_field( (string) ( $data['name'] ?? '' ) ) ), 0, 100 );
		$target = trim( (string) ( $data['target'] ?? '' ) );
		if ( '' === $name || '' === $target ) {
			return new WP_Error( 'lt_invalid_webhook', '请填写规则名称与目标地址/邮箱。', array( 'status' => 400 ) );
		}
		if ( 'email' === $channel ) {
			if ( ! is_email( $target ) ) {
				return new WP_Error( 'lt_invalid_email', '请填写有效的通知接收邮箱。', array( 'status' => 400 ) );
			}
		} else {
			$safe = self::is_safe_webhook_url( $target );
			if ( is_wp_error( $safe ) ) {
				return $safe;
			}
		}

		$landing_id = absint( $data['landingId'] ?? 0 );
		if ( $landing_id && ! Landings::get( $landing_id, $workspace_id ) ) {
			return new WP_Error( 'lt_landing_not_found', '请选择当前空间的落地页。', array( 'status' => 404 ) );
		}
		$secret = isset( $data['secret'] ) && is_string( $data['secret'] ) ? trim( $data['secret'] ) : bin2hex( random_bytes( 16 ) );
		$cfg    = array(
			'target' => $target,
			'secret' => $secret,
		);

		$tbl = Config::table( 'webhooks' );
		$wpdb->insert(
			$tbl,
			array(
				'workspace_id'     => $workspace_id,
				'landing_id'       => $landing_id,
				'channel'          => $channel,
				'name'             => $name,
				'config_encrypted' => Crypto::encrypt( (string) wp_json_encode( $cfg, JSON_UNESCAPED_SLASHES ) ),
				'events_json'      => wp_json_encode( array( 'lead.created' ) ),
				'is_active'        => 1,
				'created_at'       => Config::now(),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s' )
		);

		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE id = %d", (int) $wpdb->insert_id ) );
		return $row ? self::format( $row ) : new WP_Error( 'lt_db_error', '创建通知规则失败。', array( 'status' => 500 ) );
	}

	public static function delete( int $workspace_id, int $webhook_id ): bool {
		global $wpdb;
		return $wpdb->delete( Config::table( 'webhooks' ), array( 'id' => $webhook_id, 'workspace_id' => $workspace_id ), array( '%d', '%d' ) ) > 0;
	}

	/**
	 * Dispatch a newly captured lead to all matching active workspace channels.
	 */
	public static function dispatch_lead( int $workspace_id, int $landing_id, string $landing_name, array $lead ): void {
		global $wpdb;
		$tbl  = Config::table( 'webhooks' );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$tbl} WHERE workspace_id = %d AND is_active = 1 AND (landing_id = 0 OR landing_id = %d)",
				$workspace_id,
				$landing_id
			)
		);
		if ( ! $rows ) {
			return;
		}

		$summary = sprintf(
			"【新落地页线索】%s\n姓名：%s\n邮箱：%s\n电话：%s\n来源：%s",
			$landing_name,
			$lead['contactName'] ?: '-',
			$lead['contactEmail'] ?: '-',
			$lead['contactPhone'] ?: '-',
			$lead['utm']['utm_source'] ?? '直接访问'
		);

		foreach ( $rows as $row ) {
			$cfg = json_decode( Crypto::decrypt( (string) $row->config_encrypted ), true );
			if ( ! is_array( $cfg ) || empty( $cfg['target'] ) ) {
				continue;
			}
			$target  = (string) $cfg['target'];
			$secret  = (string) ( $cfg['secret'] ?? '' );
			$channel = (string) $row->channel;
			$code    = 0;
			$status  = 'ok';
			$snippet = '';

			if ( 'email' === $channel ) {
				$sent    = wp_mail( $target, '[新线索] ' . $landing_name, $summary );
				$status  = $sent ? 'ok' : 'failed';
				$snippet = $sent ? 'mail_sent' : 'mail_failed';
			} else {
				$safe = self::is_safe_webhook_url( $target );
				if ( is_wp_error( $safe ) ) {
					$status  = 'failed';
					$snippet = mb_substr( $safe->get_error_message(), 0, 200 );
				} else {
					$allow_local = (bool) apply_filters( 'lt_saas_allow_local_webhooks', false, $target );
					$body        = match ( $channel ) {
						'wecom', 'dingtalk' => array( 'msgtype' => 'text', 'text' => array( 'content' => $summary ) ),
						'feishu'            => array( 'msg_type' => 'text', 'content' => array( 'text' => $summary ) ),
						'slack'             => array( 'text' => $summary ),
						default             => array( 'event' => 'lead.created', 'landingName' => $landing_name, 'lead' => $lead ),
					};
					$json = (string) wp_json_encode( $body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
					$sig  = hash_hmac( 'sha256', $json, $secret );
					$args = array(
						'timeout'            => 4,
						'redirection'        => 0,
						'reject_unsafe_urls' => ! $allow_local,
						'headers'            => array(
							'Content-Type'        => 'application/json',
							'X-Litheme-Event'     => 'lead.created',
							'X-Litheme-Signature' => 'sha256=' . $sig,
						),
						'body'               => $json,
					);
					$resp = $allow_local ? wp_remote_post( $target, $args ) : wp_safe_remote_post( $target, $args );
					if ( is_wp_error( $resp ) ) {
						$status  = 'failed';
						$snippet = mb_substr( $resp->get_error_message(), 0, 200 );
					} else {
						$code    = (int) wp_remote_retrieve_response_code( $resp );
						$status  = ( $code >= 200 && $code < 300 ) ? 'ok' : 'failed';
						$snippet = mb_substr( sanitize_text_field( (string) wp_remote_retrieve_body( $resp ) ), 0, 200 );
					}
				}
			}

			$wpdb->insert(
				Config::table( 'webhook_logs' ),
				array(
					'webhook_id'       => (int) $row->id,
					'event_type'       => 'lead.created',
					'ref_id'           => (int) ( $lead['id'] ?? 0 ),
					'http_status'      => $code,
					'response_snippet' => $snippet,
					'attempt'          => 1,
					'next_retry_at'    => null,
					'status'           => $status,
					'created_at'       => Config::now(),
				),
				array( '%d', '%s', '%d', '%d', '%s', '%d', '%s', '%s', '%s' )
			);
		}
	}

	/**
	 * Guard Webhook URLs against SSRF (blocks non-HTTP(S), credentials, loopback,
	 * link-local / cloud metadata, and private RFC1918/ULA ranges).
	 *
	 * @return true|WP_Error
	 */
	public static function is_safe_webhook_url( string $url ): true|WP_Error {
		$url   = trim( $url );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return new WP_Error( 'lt_invalid_url', 'Webhook 地址格式无效。', array( 'status' => 400 ) );
		}
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return new WP_Error( 'lt_invalid_url', 'Webhook 地址必须以 http:// 或 https:// 开头。', array( 'status' => 400 ) );
		}
		if ( ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) ) {
			return new WP_Error( 'lt_unsafe_url', 'Webhook 地址不允许携带内联认证信息。', array( 'status' => 400 ) );
		}
		$host = strtolower( trim( (string) ( $parts['host'] ?? '' ), '[]' ) );
		if ( '' === $host ) {
			return new WP_Error( 'lt_invalid_url', 'Webhook 地址缺少有效主机名。', array( 'status' => 400 ) );
		}
		if ( (bool) apply_filters( 'lt_saas_allow_local_webhooks', false, $url ) ) {
			return true;
		}
		if ( 'localhost' === $host || str_ends_with( $host, '.localhost' ) || str_ends_with( $host, '.local' ) || str_ends_with( $host, '.internal' ) ) {
			return new WP_Error( 'lt_unsafe_url', 'Webhook 不允许指向本机或内网域名。', array( 'status' => 400 ) );
		}
		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			if ( false === filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return new WP_Error( 'lt_unsafe_url', 'Webhook 不允许指向内网、保留或云元数据 IP 地址。', array( 'status' => 400 ) );
			}
			return true;
		}
		$resolved = @gethostbynamel( $host ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( is_array( $resolved ) && ! empty( $resolved ) ) {
			foreach ( $resolved as $ip ) {
				if ( false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
					return new WP_Error( 'lt_unsafe_url', 'Webhook 域名解析至内网或保留 IP，已拦截。', array( 'status' => 400 ) );
				}
			}
		}
		return true;
	}

	private static function format( object $row ): array {
		$cfg    = json_decode( Crypto::decrypt( (string) $row->config_encrypted ), true );
		$target = is_array( $cfg ) ? (string) ( $cfg['target'] ?? '' ) : '';
		$masked = strlen( $target ) > 24 ? substr( $target, 0, 18 ) . '…' . substr( $target, -6 ) : $target;
		return array(
			'id'            => (int) $row->id,
			'workspaceId'   => (int) $row->workspace_id,
			'landingId'     => (int) $row->landing_id,
			'channel'       => (string) $row->channel,
			'name'          => (string) $row->name,
			'targetPreview' => $masked,
			'isActive'      => (bool) $row->is_active,
			'createdAt'     => (string) $row->created_at,
		);
	}
}
