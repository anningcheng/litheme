<?php
namespace Litheme\Commerce;

defined( 'ABSPATH' ) || exit;

/** 商城域服务启动入口。 */
final class Provider {
	private const SERVICES = [
		'Installer',
		'Orders',
		'Wallet',
		'Payouts\\PayoutQueue',
		'Shop',
		'Products\\ProductPostType',
		'Memberships',
		'Points',
		'Referrals',
		'Entitlements',
		'PaymentRouter',
		'Sms',
		'PhoneAuth',
		'QrLogin',
		'WeChat',
		'Messages',
		'Follows',
		'Groups',
		'Content',
		'Admin',
		'Storefront',
	];

	public static function boot(): void {
		foreach ( self::SERVICES as $service ) {
			$class = 'Litheme\\Commerce\\' . $service;
			if ( class_exists( $class ) && method_exists( $class, 'boot' ) ) {
				$class::boot();
			}
		}
		foreach ( [
			Account\AuthProvider::class,
			Account\WalletProvider::class,
			Account\OrdersProvider::class,
			Account\SocialProvider::class,
		] as $provider ) {
			if ( class_exists( $provider ) ) {
				\Litheme\Core\Account::register_provider( new $provider() );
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
	}
}
