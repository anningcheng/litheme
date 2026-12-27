<?php
defined('ABSPATH') || exit;

spl_autoload_register(static function(string $class): void {
	if (!str_starts_with($class, 'Litheme\\')) return;
	$file = __DIR__.'/'.str_replace('\\','/',substr($class,8)).'.php';
	if (is_file($file)) require_once $file;
});
require_once __DIR__.'/Support/TemplateTags.php';
add_action('wp_footer', [\Litheme\Support\Icons::class,'sprite'], 100);
foreach (['Theme','Products','Docs','Inquiries','PostFilters','SavedBlocks','MenuMeta','Assets','Account','Favorites','Avatars','Notifications','Preview','Rest','Admin','Installer','Updater'] as $service) {
	('Litheme\\Core\\'.$service)::boot();
}
// Commerce and social services are loaded lazily so partial deployments never
// take the whole site down while an optional feature file is being updated.
foreach ([
	'Commerce\\Installer',
	'Commerce\\Orders',
	'Commerce\\Wallet',
	'Commerce\\Payouts\\PayoutQueue',
	'Commerce\\Shop',
	'Commerce\\Memberships',
	'Commerce\\Points',
	'Commerce\\Referrals',
	'Commerce\\Entitlements',
	'Commerce\\PaymentRouter',
	'Commerce\\Sms',
	'Commerce\\PhoneAuth',
	'Commerce\\QrLogin',
	'Commerce\\WeChat',
	'Commerce\\Messages',
	'Commerce\\Follows',
	'Commerce\\Groups',
	'Commerce\\Content',
	'Commerce\\Admin',
	'Commerce\\Storefront',
	'Saas\\Installer',
	'Saas\\Workspaces',
	'Saas\\Landings',
	'Saas\\Templates',
	'Saas\\AiService',
	'Saas\\Leads',
	'Saas\\Webhooks',
	'Saas\\Analytics',
	'Saas\\QuotaGuard',
	'Saas\\Moderation',
	'Saas\\Settlements',
	'Saas\\Variants',
	'Saas\\MediaVault',
	'Saas\\Router',
	'Saas\\Rest',
] as $service) {
	$class = 'Litheme\\'.$service;
	if ( class_exists( $class ) && method_exists( $class, 'boot' ) ) {
		$class::boot();
	}
}
// 彩虹易支付等部分服务商使用 GET 异步通知；仅对 epay 放行，其余网关仍要求 POST。
add_filter(
	'lt_payment_allow_get_notify',
	static function ( bool $allow, string $gateway ): bool {
		return 'epay' === $gateway ? true : $allow;
	},
	10,
	2
);
