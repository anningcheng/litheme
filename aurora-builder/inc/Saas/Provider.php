<?php
namespace Litheme\Saas;

defined( 'ABSPATH' ) || exit;

/** SaaS 域服务启动入口。 */
final class Provider {
	private const SERVICES = [
		'Installer',
		'Workspaces',
		'Landings',
		'Templates',
		'AiService',
		'Leads',
		'Webhooks',
		'Analytics',
		'QuotaGuard',
		'Moderation',
		'Settlements',
		'Variants',
		'MediaVault',
		'Router',
		'Rest',
	];

	public static function boot(): void {
		foreach ( self::SERVICES as $service ) {
			$class = 'Litheme\\Saas\\' . $service;
			if ( class_exists( $class ) && method_exists( $class, 'boot' ) ) {
				$class::boot();
			}
		}
		if ( class_exists( AccountSections::class ) ) {
			\Litheme\Core\Account::register_provider( new AccountSections() );
		}
	}
}
