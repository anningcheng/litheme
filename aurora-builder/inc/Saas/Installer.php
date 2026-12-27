<?php
/**
 * SaaS Landing Page Platform database schema installer & tenant role manager.
 *
 * Slice 1 installs the 5 core multi-tenant tables ({prefix}lt_s_*):
 *  - workspaces
 *  - workspace_members
 *  - landings
 *  - variants
 *  - media
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

defined( 'ABSPATH' ) || exit;

final class Installer {

	public const VERSION = '1.8.0';
	private const OPTION = 'lt_saas_db_version';

	public static function boot(): void {
		// Always watch Theme Settings so enabling SaaS on a fresh site installs tables & flushes rewrites immediately.
		add_action( 'lt_settings_updated', array( self::class, 'on_settings_updated' ), 10, 1 );
		if ( ! Config::enabled() ) {
			return;
		}
		add_action( 'init', array( self::class, 'maybe_install' ), 1 );
		add_action( 'after_switch_theme', array( self::class, 'maybe_install' ), 7 );
	}

	public static function on_settings_updated( array $clean ): void {
		if ( '1' !== (string) ( $clean['saas_enabled'] ?? '0' ) ) {
			return;
		}
		if ( ! self::ready() ) {
			self::install();
		}
		Templates::maybe_seed();
		Router::register_rewrites();
		flush_rewrite_rules( false );
	}

	public static function ready(): bool {
		return get_option( self::OPTION ) === self::VERSION;
	}

	/**
	 * Active SaaS tables (retired legacy domains/plan_quotas/workspace_subs/tenant_payments removed for fresh installs).
	 *
	 * @return array<int,string>
	 */
	public static function tables(): array {
		return array( 'workspaces', 'workspace_members', 'landings', 'variants', 'media', 'templates', 'releases', 'ai_ledger', 'leads', 'webhooks', 'webhook_logs', 'events', 'reviews', 'settlements' );
	}

	public static function maybe_install(): void {
		if ( ! Config::enabled() || self::ready() ) {
			return;
		}
		self::install();
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$t       = static fn( string $name ): string => Config::table( $name );
		$sql     = array();

		$sql[] = "CREATE TABLE {$t('workspaces')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uuid char(36) NOT NULL,
			owner_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			name varchar(120) NOT NULL DEFAULT '',
			slug varchar(80) NOT NULL DEFAULT '',
			default_locale varchar(16) NOT NULL DEFAULT 'zh-CN',
			region varchar(16) NOT NULL DEFAULT 'global',
			brand_json longtext NULL,
			storage_used_bytes bigint(20) unsigned NOT NULL DEFAULT 0,
			ai_credits_balance bigint(20) NOT NULL DEFAULT 20,
			ai_month char(7) NOT NULL DEFAULT '',
			ai_month_quota int(10) unsigned NOT NULL DEFAULT 0,
			ai_pack_balance bigint(20) NOT NULL DEFAULT 0,
			page_bonus bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uuid (uuid),
			UNIQUE KEY slug (slug),
			KEY owner_user (owner_user_id),
			KEY status_idx (status)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('workspace_members')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			workspace_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			invite_email varchar(190) NOT NULL DEFAULT '',
			role varchar(20) NOT NULL DEFAULT 'editor',
			status varchar(20) NOT NULL DEFAULT 'active',
			invite_token varchar(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			joined_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY ws_user (workspace_id,user_id),
			KEY user_status (user_id,status),
			KEY invite_email (workspace_id,invite_email)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('landings')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uuid char(36) NOT NULL,
			workspace_id bigint(20) unsigned NOT NULL,
			name varchar(160) NOT NULL DEFAULT '',
			slug varchar(100) NOT NULL DEFAULT '',
			default_locale varchar(16) NOT NULL DEFAULT 'zh-CN',
			status varchar(20) NOT NULL DEFAULT 'draft',
			review_status varchar(20) NOT NULL DEFAULT 'none',
			review_note varchar(500) NOT NULL DEFAULT '',
			submitted_at datetime DEFAULT NULL,
			reviewed_by bigint(20) unsigned NOT NULL DEFAULT 0,
			reviewed_at datetime DEFAULT NULL,
			active_release_id bigint(20) unsigned NOT NULL DEFAULT 0,
			publish_at datetime DEFAULT NULL,
			expire_at datetime DEFAULT NULL,
			ab_enabled tinyint(1) unsigned NOT NULL DEFAULT 0,
			ab_goal_type varchar(24) NOT NULL DEFAULT 'form_submit',
			ab_goal_target varchar(120) NOT NULL DEFAULT '',
			seo_json longtext NULL,
			tokens_json longtext NULL,
			chrome_json longtext NULL,
			pixels_json longtext NULL,
			custom_code_json longtext NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uuid (uuid),
			UNIQUE KEY slug (slug),
			KEY workspace_status (workspace_id,status),
			KEY workspace_updated (workspace_id,updated_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('variants')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			landing_id bigint(20) unsigned NOT NULL,
			wp_post_id bigint(20) unsigned NOT NULL,
			locale varchar(16) NOT NULL DEFAULT 'zh-CN',
			variant_key varchar(16) NOT NULL DEFAULT 'A',
			label varchar(80) NOT NULL DEFAULT '默认版本',
			traffic_weight tinyint(3) unsigned NOT NULL DEFAULT 100,
			is_control tinyint(1) unsigned NOT NULL DEFAULT 1,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY wp_post_id (wp_post_id),
			UNIQUE KEY landing_locale_variant (landing_id,locale,variant_key),
			KEY landing_status (landing_id,status)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('media')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			workspace_id bigint(20) unsigned NOT NULL,
			uploader_id bigint(20) unsigned NOT NULL DEFAULT 0,
			storage_driver varchar(24) NOT NULL DEFAULT 'local',
			storage_key varchar(255) NOT NULL DEFAULT '',
			public_url varchar(500) NOT NULL DEFAULT '',
			filename varchar(190) NOT NULL DEFAULT '',
			mime_type varchar(80) NOT NULL DEFAULT '',
			size_bytes bigint(20) unsigned NOT NULL DEFAULT 0,
			width int(10) unsigned NOT NULL DEFAULT 0,
			height int(10) unsigned NOT NULL DEFAULT 0,
			sha256 char(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY ws_created (workspace_id,created_at),
			KEY ws_sha (workspace_id,sha256)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('templates')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			slug varchar(100) NOT NULL,
			title varchar(160) NOT NULL DEFAULT '',
			summary varchar(320) NOT NULL DEFAULT '',
			category varchar(40) NOT NULL DEFAULT 'saas',
			industry varchar(80) NOT NULL DEFAULT '',
			locale varchar(16) NOT NULL DEFAULT 'zh-CN',
			tier varchar(20) NOT NULL DEFAULT 'free',
			cover_url varchar(500) NOT NULL DEFAULT '',
			demo_url varchar(500) NOT NULL DEFAULT '',
			tree_json longtext NULL,
			tokens_json longtext NULL,
			chrome_json longtext NULL,
			tags_json text NULL,
			uses_count int(10) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			sort_order int(11) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY cat_status (status,category,sort_order)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('releases')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			landing_id bigint(20) unsigned NOT NULL,
			version_no int(10) unsigned NOT NULL DEFAULT 1,
			content_hash char(64) NOT NULL DEFAULT '',
			artifact_prefix varchar(255) NOT NULL DEFAULT '',
			manifest_json longtext NULL,
			private_trees_json longtext NULL,
			edge_status varchar(20) NOT NULL DEFAULT 'live',
			published_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY landing_ver (landing_id,version_no)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('ai_ledger')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			workspace_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			landing_id bigint(20) unsigned NOT NULL DEFAULT 0,
			action varchar(32) NOT NULL DEFAULT '',
			model varchar(64) NOT NULL DEFAULT '',
			prompt_tokens int(10) unsigned NOT NULL DEFAULT 0,
			completion_tokens int(10) unsigned NOT NULL DEFAULT 0,
			credits_delta int(11) NOT NULL DEFAULT 0,
			order_id bigint(20) unsigned DEFAULT NULL,
			status varchar(20) NOT NULL DEFAULT 'ok',
			error_code varchar(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY order_action (order_id,action),
			KEY ws_created (workspace_id,created_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('leads')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			workspace_id bigint(20) unsigned NOT NULL,
			landing_id bigint(20) unsigned NOT NULL,
			locale varchar(16) NOT NULL DEFAULT 'zh-CN',
			variant_key varchar(16) NOT NULL DEFAULT 'A',
			form_node_id varchar(64) NOT NULL DEFAULT '',
			contact_name varchar(120) NOT NULL DEFAULT '',
			contact_email varchar(190) NOT NULL DEFAULT '',
			contact_phone varchar(40) NOT NULL DEFAULT '',
			fields_json longtext NULL,
			utm_json text NULL,
			referrer varchar(500) NOT NULL DEFAULT '',
			device varchar(32) NOT NULL DEFAULT 'desktop',
			country varchar(32) NOT NULL DEFAULT '',
			ip_hash char(64) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'new',
			notes text NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY ws_created (workspace_id,created_at),
			KEY ws_landing (workspace_id,landing_id),
			KEY ws_status (workspace_id,status),
			KEY contact_email (contact_email)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('webhooks')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			workspace_id bigint(20) unsigned NOT NULL,
			landing_id bigint(20) unsigned NOT NULL DEFAULT 0,
			channel varchar(24) NOT NULL DEFAULT 'webhook',
			name varchar(100) NOT NULL DEFAULT '',
			config_encrypted longtext NULL,
			events_json text NULL,
			is_active tinyint(1) unsigned NOT NULL DEFAULT 1,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY ws_active (workspace_id,is_active)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('webhook_logs')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			webhook_id bigint(20) unsigned NOT NULL,
			event_type varchar(40) NOT NULL DEFAULT '',
			ref_id bigint(20) unsigned NOT NULL DEFAULT 0,
			http_status int(11) NOT NULL DEFAULT 0,
			response_snippet varchar(255) NOT NULL DEFAULT '',
			attempt tinyint(3) unsigned NOT NULL DEFAULT 1,
			next_retry_at datetime DEFAULT NULL,
			status varchar(20) NOT NULL DEFAULT 'ok',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY wh_created (webhook_id,created_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('events')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			workspace_id bigint(20) unsigned NOT NULL,
			landing_id bigint(20) unsigned NOT NULL,
			variant_key varchar(16) NOT NULL DEFAULT 'A',
			locale varchar(16) NOT NULL DEFAULT 'zh-CN',
			event_type varchar(24) NOT NULL DEFAULT 'pageview',
			target_label varchar(80) NOT NULL DEFAULT '',
			scroll_depth tinyint(3) unsigned NOT NULL DEFAULT 0,
			utm_source varchar(64) NOT NULL DEFAULT '',
			visitor_hash char(32) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY ws_time (workspace_id,created_at),
			KEY landing_event (landing_id,event_type,created_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('reviews')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			landing_id bigint(20) unsigned NOT NULL,
			workspace_id bigint(20) unsigned NOT NULL,
			submitter_id bigint(20) unsigned NOT NULL DEFAULT 0,
			mode varchar(24) NOT NULL DEFAULT 'manual',
			decision varchar(20) NOT NULL DEFAULT 'pending',
			risk_score tinyint(3) unsigned NOT NULL DEFAULT 0,
			reasons_json text NULL,
			reviewer_id bigint(20) unsigned NOT NULL DEFAULT 0,
			note varchar(500) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY landing_created (landing_id,created_at),
			KEY decision_idx (decision,created_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('settlements')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			order_id bigint(20) unsigned NOT NULL,
			order_no varchar(32) NOT NULL DEFAULT '',
			landing_id bigint(20) unsigned NOT NULL DEFAULT 0,
			workspace_id bigint(20) unsigned NOT NULL DEFAULT 0,
			creator_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			gross_amount bigint(20) NOT NULL DEFAULT 0,
			platform_fee bigint(20) NOT NULL DEFAULT 0,
			net_amount bigint(20) NOT NULL DEFAULT 0,
			commission_rate tinyint(3) unsigned NOT NULL DEFAULT 0,
			currency varchar(8) NOT NULL DEFAULT 'CNY',
			status varchar(20) NOT NULL DEFAULT 'pending',
			settle_at datetime NOT NULL,
			settled_at datetime DEFAULT NULL,
			refunded_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY order_id (order_id),
			KEY creator_status (creator_user_id,status),
			KEY ws_created (workspace_id,created_at),
			KEY settle_due (status,settle_at)
		) $charset;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
			if ( $wpdb->last_error ) {
				return;
			}
		}

		self::ensure_role();

		$all_exist = true;
		foreach ( self::tables() as $name ) {
			$table = $t( $name );
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
			if ( $found !== $table ) {
				$all_exist = false;
				break;
			}
		}

		// A populated table can survive a failed ALTER. Do not mark that upgrade complete.
		foreach ( array(
			'workspaces'  => array( 'ai_month', 'ai_month_quota', 'ai_pack_balance', 'page_bonus' ),
			'landings'    => array( 'publish_at', 'expire_at' ),
			'releases'    => array( 'private_trees_json' ),
			'ai_ledger'   => array( 'order_id' ),
			'settlements' => array( 'refunded_at' ),
		) as $name => $columns ) {
			if ( array_diff( $columns, $wpdb->get_col( "SHOW COLUMNS FROM {$t($name)}" ) ) ) {
				return;
			}
		}
		if ( $all_exist && $wpdb->get_var( "SHOW INDEX FROM {$t('ai_ledger')} WHERE Key_name = 'order_action' AND Non_unique = 0" ) ) {
			update_option( self::OPTION, self::VERSION, false );
		}
	}

	/**
	 * Register the locked-down SaaS tenant role (no wp-admin, no unfiltered_html).
	 */
	public static function ensure_role(): void {
		if ( ! get_role( Config::ROLE_USER ) ) {
			add_role(
				Config::ROLE_USER,
				'SaaS 创作者',
				array(
					'read' => true,
				)
			);
		}
	}
}
