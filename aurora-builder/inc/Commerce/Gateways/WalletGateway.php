<?php
/**
 * 钱包余额“支付网关”描述符。实际的扣款与入账逻辑位于
 * Manager::start()/pay_with_wallet()，以便在资金变动前重新读取
 * 并校验订单行数据。
 *
 * @package Litheme\Commerce
 */

namespace Litheme\Commerce\Gateways;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class WalletGateway implements Gateway {
	public function id(): string {
		return 'wallet';
	}

	public function label(): string {
		return '余额支付';
	}

	public function description(): string {
		return '使用账户余额直接支付，即时到账。';
	}

	public function enabled(): bool {
		return GatewaySupport::flag( 'pay_wallet', '1' );
	}

	/**
	 * 委托给 Manager::start()，由其再次校验订单，并执行
	 * 原子性的扣款 + mark_paid（失败时退款）。
	 *
	 * @param array  $order      订单行数据。
	 * @param string $return_url 钱包支付不使用。
	 * @param string $notify_url 钱包支付不使用。
	 * @return array|WP_Error
	 */
	public function create( array $order, string $return_url, string $notify_url ): array|WP_Error {
		return Manager::start( $order, 'wallet', $return_url );
	}

	public function verify_notify(): array|WP_Error {
		return new WP_Error( 'wallet_unsupported', '余额支付不支持异步回调。' );
	}

	public function verify_return( array $query ): array|WP_Error {
		return new WP_Error( 'wallet_unsupported', '余额支付不支持同步回调。' );
	}

	public function notify_reply( bool $ok ): void {
		// 无需确认应答。
	}
}
