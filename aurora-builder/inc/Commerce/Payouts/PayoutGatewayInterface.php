<?php
namespace Litheme\Commerce\Payouts;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/Gateways/Gateway.php';

/**
 * 一笔提现对应一个不可变的渠道业务单号。
 * 只有确认的终态结果才能扣减冻结金额或将其退回钱包。
 */
interface PayoutGatewayInterface {
	public function merchant(): string;

	/** 经校验的收款目标快照；返回空字符串表示转人工审核。 */
	public function destination( int $user_id, string $account, int $cents ): string;

	/** @return array{status:'processing'|'paid'|'failed',ref?:string} */
	public function submit( array $row ): array;

	/** @return array{status:'processing'|'paid'|'failed',ref?:string} */
	public function query( array $row ): array;
}
