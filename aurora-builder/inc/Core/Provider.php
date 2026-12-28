<?php
namespace Litheme\Core;

use Litheme\Support\Icons;

defined( 'ABSPATH' ) || exit;

/** 核心域服务启动入口。 */
final class Provider {
	private const SERVICES = [
		'Theme',
		'Products',
		'Docs',
		'Inquiries',
		'PostFilters',
		'SavedBlocks',
		'MenuMeta',
		'Assets',
		'Account',
		'Favorites',
		'Avatars',
		'Notifications',
		'Preview',
		'Rest',
		'Admin',
		'Installer',
		'Updater',
	];

	public static function boot(): void {
		require_once __DIR__ . '/../Support/TemplateTags.php';
		add_action( 'wp_footer', [ Icons::class, 'sprite' ], 100 );
		foreach ( self::SERVICES as $service ) {
			( 'Litheme\\Core\\' . $service )::boot();
		}
	}
}
