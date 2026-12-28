<?php
/**
 * SaaS 落地页平台配置与 URL 辅助方法。
 *
 * 双模式架构：同一主题既可作为经典 WordPress
 * 主题，也可作为多租户落地页 SaaS 控制平面。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

defined( 'ABSPATH' ) || exit;

final class Config {

	public const ROLE_USER     = 'lt_saas_user';
	public const CPT_LANDING   = 'lt_landing';
	public const QUERY_APP     = 'lt_app';
	public const QUERY_LANDING = 'lt_lp';
	public const QUERY_PREVIEW = 'lt_lp_preview';

	/**
	 * SaaS 落地页模式是否启用。
	 *
	 * 定义 LITHEME_SAAS_MODE 常量时由其控制。否则读取
	 * 主题设置开关 `saas_enabled`（全新安装默认为关闭，使
	 * 宿主主题保持纯净直至显式启用；已有
	 * `lt_saas_db_version` 的升级站点则无缝保持启用）。
	 */
	public static function enabled(): bool {
		if ( defined( 'LITHEME_SAAS_MODE' ) ) {
			return (bool) LITHEME_SAAS_MODE;
		}
		$saved = get_option( \Litheme\Core\Settings::OPTION, array() );
		if ( is_array( $saved ) && array_key_exists( 'saas_enabled', $saved ) ) {
			return '1' === (string) $saved['saas_enabled'];
		}
		$legacy = get_option( 'lt_saas_enabled', null );
		if ( null !== $legacy && false !== $legacy ) {
			return '0' !== (string) $legacy;
		}
		return false !== get_option( 'lt_saas_db_version', false );
	}

	public static function setting( string $key, mixed $default = '' ): mixed {
		return \Litheme\Core\Settings::get( $key, $default );
	}

	public static function access_mode(): string {
		$mode = (string) self::setting( 'saas_access_mode', 'all' );
		return in_array( $mode, array( 'all', 'membership' ), true ) ? $mode : 'all';
	}

	public static function review_mode(): string {
		$mode = (string) self::setting( 'saas_review_mode', 'ai_then_manual' );
		return in_array( $mode, array( 'manual', 'ai_then_manual', 'ai_auto', 'off' ), true ) ? $mode : 'ai_then_manual';
	}

	/** 即使在启用 SaaS 之前，也使用与收银台相同的已配置支付网关。 */
	public static function readiness(): array {
		$gateways = \Litheme\Commerce\Gateways\Manager::available();
		return array(
			'enabled'           => self::enabled(),
			'paymentsEnabled'   => self::payments_enabled(),
			'gatewayCount'      => count( $gateways ),
			'guestGatewayCount' => count( array_filter( $gateways, static fn( array $gateway ): bool => 'external' === $gateway['type'] ) ),
			'reviewMode'        => self::review_mode(),
			'aiConfigured'      => AiService::configured(),
			'prettyPermalinks'  => self::has_pretty_permalinks(),
		);
	}

	public static function payments_enabled(): bool {
		return '1' === (string) self::setting( 'saas_payments_enabled', '1' );
	}

	public static function withdraw_enabled(): bool {
		return '1' === (string) self::setting( 'saas_withdraw_enabled', '1' );
	}

	public static function allow_zip_export(): bool {
		return '1' === (string) self::setting( 'saas_allow_zip_export', '0' );
	}

	/**
	 * 当 access_mode 为 `membership` 时允许访问的用户分组 ID。
	 *
	 * @return array<int,int>
	 */
	public static function allowed_group_ids(): array {
		$raw = trim( (string) self::setting( 'saas_allowed_groups', '' ) );
		if ( '' === $raw ) {
			return array();
		}
		$ids = array();
		foreach ( explode( ',', $raw ) as $part ) {
			$id = absint( trim( $part ) );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * 带表前缀的 SaaS 数据库表名（{prefix}lt_s_{name}）。
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'lt_s_' . $name;
	}

	/**
	 * 当前 UTC 日期时间，采用 MySQL 格式。
	 */
	public static function now(): string {
		return current_time( 'mysql', true );
	}

	/**
	 * 使用 CSPRNG 生成符合 RFC 4122 v4 的 UUID。
	 */
	public static function uuid(): string {
		$bytes    = random_bytes( 16 );
		$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
		$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
		return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $bytes ), 4 ) );
	}

	/**
	 * WordPress 是否启用了美化固定链接。
	 */
	public static function has_pretty_permalinks(): bool {
		return '' !== (string) get_option( 'permalink_structure', '' );
	}

	/**
	 * 独立白标 SaaS 工作空间的入口 URL。
	 */
	public static function app_url( string $hash_route = '' ): string {
		$base = self::has_pretty_permalinks()
			? home_url( '/app' )
			: add_query_arg( self::QUERY_APP, '1', home_url( '/' ) );
		if ( '' !== $hash_route ) {
			return $base . '#/' . ltrim( $hash_route, '/' );
		}
		return $base;
	}

	/**
	 * 按 slug 获取落地页的公开 URL。
	 */
	public static function landing_url( string $slug ): string {
		$slug = sanitize_title( $slug );
		if ( '' === $slug ) {
			return home_url( '/' );
		}
		if ( self::has_pretty_permalinks() ) {
			return home_url( '/p/' . rawurlencode( $slug ) );
		}
		return add_query_arg( self::QUERY_LANDING, $slug, home_url( '/' ) );
	}

	/**
	 * 每个工作空间默认的媒体存储配额，单位为字节（200 MB）。
	 */
	public static function default_storage_quota_bytes(): int {
		return 200 * 1024 * 1024;
	}

	/**
	 * 第 6 阶段 QuotaGuard 覆盖前，每个工作空间默认的落地页数量上限。
	 */
	public static function default_max_landings(): int {
		return 50;
	}

	/**
	 * 新建工作空间默认赠送的初始 AI 点数。
	 */
	public static function default_ai_credits(): int {
		return 20;
	}
}
