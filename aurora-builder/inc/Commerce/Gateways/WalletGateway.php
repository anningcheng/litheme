<?php
/**
 * Wallet balance "gateway" descriptor. Actual debiting/crediting lives in
 * Manager::start()/pay_with_wallet() so that the order row is re-read and
 * validated before money moves.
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
	 * Delegates to Manager::start() which validates the order again and performs
	 * the atomic debit + mark_paid (with refund on failure).
	 *
	 * @param array  $order      Order row.
	 * @param string $return_url Unused for wallet payments.
	 * @param string $notify_url Unused for wallet payments.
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
		// Nothing to acknowledge.
	}
}
