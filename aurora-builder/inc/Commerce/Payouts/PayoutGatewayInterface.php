<?php
namespace Litheme\Commerce\Payouts;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/Gateways/Gateway.php';

/**
 * One withdrawal maps to one immutable provider business number.
 * Only confirmed terminal outcomes may debit the hold or return it to the wallet.
 */
interface PayoutGatewayInterface {
	public function merchant(): string;

	/** Validated destination snapshot, or an empty string for manual review. */
	public function destination( int $user_id, string $account, int $cents ): string;

	/** @return array{status:'processing'|'paid'|'failed',ref?:string} */
	public function submit( array $row ): array;

	/** @return array{status:'processing'|'paid'|'failed',ref?:string} */
	public function query( array $row ): array;
}
