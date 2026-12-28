<?php
namespace Litheme\Commerce;

use Litheme\Commerce\Products\ProductRepository;

defined( 'ABSPATH' ) || exit;

/** 创建并升级商城数据表。 */
final class Installer {
	public const VERSION = '1.2.0';
	private const OPTION = 'lt_commerce_db_version';

	public static function boot(): void {
		add_action( 'init', [ self::class, 'maybe_install' ], 1 );
		add_action( 'after_switch_theme', [ self::class, 'install' ], 6 );
	}

	public static function ready(): bool {
		return get_option( self::OPTION ) === self::VERSION;
	}

	public static function table( string $name ): string {
		return Db::table( $name );
	}

	public static function tables(): array {
		return [ 'orders', 'products', 'cards', 'plans', 'subs', 'wallets', 'wallet_log', 'vouchers', 'point_accounts', 'point_log', 'referrals', 'withdrawals', 'entitlements', 'messages', 'follows', 'groups', 'payment_log' ];
	}

	public static function maybe_install(): void {
		if ( self::ready() ) {
			return;
		}
		self::install();
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$t       = static fn( string $name ): string => Db::table( $name );
		$sql     = [];

		$sql[] = "CREATE TABLE {$t('orders')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			order_no varchar(32) NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			access_key varchar(64) NOT NULL DEFAULT '',
			buyer_name varchar(100) NOT NULL DEFAULT '',
			buyer_email varchar(190) NOT NULL DEFAULT '',
			buyer_phone varchar(32) NOT NULL DEFAULT '',
			item_type varchar(20) NOT NULL DEFAULT '',
			item_id bigint(20) unsigned NOT NULL DEFAULT 0,
			item_key varchar(191) NOT NULL DEFAULT '',
			title varchar(190) NOT NULL DEFAULT '',
			quantity int(10) unsigned NOT NULL DEFAULT 1,
			unit_amount bigint(20) NOT NULL DEFAULT 0,
			amount bigint(20) NOT NULL DEFAULT 0,
			discount_amount bigint(20) NOT NULL DEFAULT 0,
			payable_amount bigint(20) NOT NULL DEFAULT 0,
			paid_amount bigint(20) NOT NULL DEFAULT 0,
			currency varchar(8) NOT NULL DEFAULT 'CNY',
			status varchar(20) NOT NULL DEFAULT 'pending',
			fulfillment varchar(20) NOT NULL DEFAULT 'none',
			gateway varchar(32) NOT NULL DEFAULT '',
			gateway_txn varchar(191) NOT NULL DEFAULT '',
			meta longtext NULL,
			ip varchar(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			paid_at datetime DEFAULT NULL,
			expires_at datetime DEFAULT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY order_no (order_no),
			KEY user_orders (user_id,id),
			KEY pending (status,expires_at),
			KEY item_ref (item_type,item_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('products')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(190) NOT NULL DEFAULT '',
			subtitle varchar(190) NOT NULL DEFAULT '',
			description longtext NULL,
			cover varchar(500) NOT NULL DEFAULT '',
			price bigint(20) NOT NULL DEFAULT 0,
			original_price bigint(20) NOT NULL DEFAULT 0,
			delivery_type varchar(20) NOT NULL DEFAULT 'cards',
			delivery_content longtext NULL,
			stock_limit int(11) NOT NULL DEFAULT -1,
			max_per_order int(10) unsigned NOT NULL DEFAULT 10,
			status varchar(20) NOT NULL DEFAULT 'active',
			sort_order int(11) NOT NULL DEFAULT 0,
			sales int(10) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY shelf (status,sort_order)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('cards')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			product_id bigint(20) unsigned NOT NULL,
			batch_no varchar(64) NOT NULL DEFAULT '',
			card_no varchar(191) NOT NULL,
			card_secret varchar(255) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'available',
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			reserved_until datetime DEFAULT NULL,
			sold_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY card_no (card_no),
			KEY stock (product_id,status,order_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('plans')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(120) NOT NULL DEFAULT '',
			subtitle varchar(190) NOT NULL DEFAULT '',
			description text NULL,
			price bigint(20) NOT NULL DEFAULT 0,
			original_price bigint(20) NOT NULL DEFAULT 0,
			duration_days int(10) unsigned NOT NULL DEFAULT 30,
			group_id bigint(20) unsigned NOT NULL DEFAULT 0,
			badge varchar(32) NOT NULL DEFAULT '',
			features longtext NULL,
			saas_meta longtext NULL,
			discount_rate int(10) unsigned NOT NULL DEFAULT 100,
			status varchar(20) NOT NULL DEFAULT 'active',
			sort_order int(11) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY shelf (status,sort_order)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('subs')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			plan_id bigint(20) unsigned NOT NULL,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			starts_at datetime NOT NULL,
			expires_at datetime NOT NULL,
			reminder_notice tinyint(3) unsigned NOT NULL DEFAULT 0,
			reminder_email tinyint(3) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY user_active (user_id,status,expires_at),
			KEY due (status,expires_at),
			KEY plan_ref (plan_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('wallets')} (
			user_id bigint(20) unsigned NOT NULL,
			balance bigint(20) NOT NULL DEFAULT 0,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (user_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('wallet_log')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			type varchar(32) NOT NULL DEFAULT '',
			amount bigint(20) NOT NULL DEFAULT 0,
			balance_after bigint(20) NOT NULL DEFAULT 0,
			ref_type varchar(32) NOT NULL DEFAULT '',
			ref_id bigint(20) unsigned NOT NULL DEFAULT 0,
			note varchar(255) NOT NULL DEFAULT '',
			idempotency varchar(120) DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY idem (idempotency),
			KEY owner (user_id,id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('vouchers')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			code varchar(64) NOT NULL,
			batch_no varchar(64) NOT NULL DEFAULT '',
			title varchar(160) NOT NULL DEFAULT '',
			amount bigint(20) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'available',
			used_by bigint(20) unsigned NOT NULL DEFAULT 0,
			used_at datetime DEFAULT NULL,
			expires_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY code (code),
			KEY batch (batch_no)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('point_accounts')} (
			user_id bigint(20) unsigned NOT NULL,
			balance bigint(20) NOT NULL DEFAULT 0,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (user_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('point_log')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			type varchar(32) NOT NULL DEFAULT '',
			points bigint(20) NOT NULL DEFAULT 0,
			balance_after bigint(20) NOT NULL DEFAULT 0,
			ref_type varchar(32) NOT NULL DEFAULT '',
			ref_id bigint(20) unsigned NOT NULL DEFAULT 0,
			note varchar(255) NOT NULL DEFAULT '',
			idempotency varchar(120) DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY idem (idempotency),
			KEY owner (user_id,id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('referrals')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			inviter_id bigint(20) unsigned NOT NULL,
			invitee_id bigint(20) unsigned NOT NULL,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			order_amount bigint(20) NOT NULL DEFAULT 0,
			rate int(10) unsigned NOT NULL DEFAULT 0,
			commission bigint(20) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'available',
			note varchar(255) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY inviter (inviter_id,id),
			KEY invitee (invitee_id,id),
			KEY order_ref (order_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('withdrawals')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			amount bigint(20) NOT NULL DEFAULT 0,
			method varchar(32) NOT NULL DEFAULT '',
			account_info varchar(255) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'pending',
			note varchar(255) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			handled_at datetime DEFAULT NULL,
			handled_by bigint(20) unsigned NOT NULL DEFAULT 0,
			payout_no varchar(32) DEFAULT NULL,
			payout_merchant varchar(96) NOT NULL DEFAULT '',
			payout_ref varchar(80) NOT NULL DEFAULT '',
			payout_day date DEFAULT NULL,
			payout_check_at datetime DEFAULT NULL,
			payout_checks int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY payout_no (payout_no),
			KEY payout_day (payout_day),
			KEY payout_queue (status,payout_check_at),
			KEY owner (user_id,id),
			KEY status (status,id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('entitlements')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			guest_key varchar(64) NOT NULL DEFAULT '',
			item_type varchar(20) NOT NULL DEFAULT '',
			item_key varchar(191) NOT NULL DEFAULT '',
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			expires_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY owner (user_id,guest_key,item_type,item_key),
			KEY order_ref (order_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('messages')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			thread_id bigint(20) unsigned NOT NULL DEFAULT 0,
			sender_id bigint(20) unsigned NOT NULL,
			recipient_id bigint(20) unsigned NOT NULL,
			subject varchar(160) NOT NULL DEFAULT '',
			body text NOT NULL,
			read_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY thread_ref (thread_id,id),
			KEY inbox (recipient_id,read_at),
			KEY sent (sender_id,id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('follows')} (
			follower_id bigint(20) unsigned NOT NULL,
			following_id bigint(20) unsigned NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (follower_id,following_id),
			KEY following_ref (following_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('groups')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(80) NOT NULL DEFAULT '',
			slug varchar(80) NOT NULL DEFAULT '',
			description text NULL,
			badge_color varchar(16) NOT NULL DEFAULT '#2563eb',
			discount_rate int(10) unsigned NOT NULL DEFAULT 100,
			is_default tinyint(1) NOT NULL DEFAULT 0,
			sort_order int(11) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('payment_log')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			gateway varchar(32) NOT NULL DEFAULT '',
			order_no varchar(32) NOT NULL DEFAULT '',
			event_type varchar(32) NOT NULL DEFAULT '',
			payload longtext NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY order_ref (order_no,id)
		) $charset;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		$missing = [];
		foreach ( self::tables() as $name ) {
			$table = Db::table( $name );
			if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				$missing[] = $name;
			}
		}
		if ( $missing ) {
			return;
		}
		// dbDelta 可能使已存在的表仅完成部分升级。
		$required = [
			'plans'       => [ 'saas_meta' ],
			'subs'        => [ 'reminder_notice', 'reminder_email' ],
			'withdrawals' => [ 'payout_no', 'payout_merchant', 'payout_ref', 'payout_day', 'payout_check_at', 'payout_checks' ],
		];
		foreach ( $required as $name => $columns ) {
			if ( array_diff( $columns, $wpdb->get_col( "SHOW COLUMNS FROM {$t( $name )}" ) ) ) {
				return;
			}
		}
		if ( $wpdb->get_var( "SHOW INDEX FROM {$t('withdrawals')} WHERE Key_name = 'payout_no' AND Non_unique = 0" ) ) {
			// 1.2.0：把旧 lt_c_products 表中的商品迁入 lt_commerce_product 自定义文章类型。
			if ( ProductRepository::migrate_legacy() ) {
				update_option( self::OPTION, self::VERSION, false );
			}
		}
	}
}
