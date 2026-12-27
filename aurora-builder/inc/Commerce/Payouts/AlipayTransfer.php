<?php
namespace Litheme\Commerce\Payouts;

use Litheme\Commerce\Gateways\AlipayGateway;
use Litheme\Commerce\Gateways\GatewaySupport;
use Litheme\Commerce\Money;

defined( 'ABSPATH' ) || exit;

/** Alipay certificate-mode payouts to a verified login name and real name. */
final class AlipayTransfer implements PayoutGatewayInterface {
	public function merchant(): string {
		return 'live' === GatewaySupport::setting( 'alipay_mode' ) ? GatewaySupport::setting( 'alipay_app_id' ) : '';
	}

	public function destination( int $user_id, string $account, int $cents ): string {
		if ( ! GatewaySupport::flag( 'saas_withdraw_alipay' ) || $cents < 10
			|| ! preg_match( '/^\d{1,32}$/D', $this->merchant() )
			|| ! preg_match( '/^[a-f0-9]{32}$/iD', GatewaySupport::setting( 'alipay_app_cert_sn' ) )
			|| ! preg_match( '/^[a-f0-9]{32}(?:_[a-f0-9]{32})*$/iD', GatewaySupport::setting( 'alipay_root_cert_sn' ) )
			|| ! GatewaySupport::load_private_key( GatewaySupport::setting( 'alipay_private_key' ) )
			|| ! GatewaySupport::load_public_key( GatewaySupport::setting( 'alipay_public_key' ) ) ) {
			return '';
		}
		[ $login, $name ] = array_pad( explode( ' ', $account, 2 ), 2, '' );
		if ( ! preg_match( '/^1\d{10}$/D', $login ) && ! is_email( $login ) ) {
			return '';
		}
		$name = trim( $name );
		return preg_match( '/^[\p{L}· .-]{2,64}$/uD', $name ) ? $login . ' ' . $name : '';
	}

	public function submit( array $row ): array {
		return $this->request( $row, true );
	}

	public function query( array $row ): array {
		return $this->request( $row, false );
	}

	private function request( array $row, bool $submit ): array {
		$pending = [ 'status' => 'processing' ];
		if ( '' === $this->merchant() || $row['payout_merchant'] !== $this->merchant() ) {
			return $pending;
		}
		$biz = [
			'out_biz_no'   => $row['payout_no'],
			'product_code' => 'TRANS_ACCOUNT_NO_PWD',
			'biz_scene'    => 'DIRECT_TRANSFER',
		];
		if ( $submit ) {
			[ $login, $name ] = explode( ' ', $row['account_info'], 2 );
			$biz['trans_amount'] = Money::plain( (int) $row['amount'] );
			$biz['order_title']  = '钱包收益提现';
			$biz['payee_info']   = [ 'identity' => $login, 'identity_type' => 'ALIPAY_LOGON_ID', 'name' => $name ];
		}
		$method = $submit ? 'alipay.fund.trans.uni.transfer' : 'alipay.fund.trans.common.query';
		$reply  = ( new AlipayGateway() )->signed_request( $method, $biz, true );
		if ( is_wp_error( $reply ) || ( isset( $reply['out_biz_no'] ) && $row['payout_no'] !== $reply['out_biz_no'] ) ) {
			return $pending;
		}
		// A duplicate request, transport error or a failed query says nothing about the first transfer.
		if ( $submit && '40004' === ( $reply['code'] ?? '' ) && in_array( $reply['sub_code'] ?? '', [
			'PAYEE_NOT_EXIST', 'PAYEE_USERINFO_ERROR', 'PAYEE_NOT_RELNAME_CERTIFY',
			'PAYEE_USERINFO_STATUS_ERROR', 'PAYER_BALANCE_NOT_ENOUGH', 'PAYMENT_FAIL',
		], true ) ) {
			return [ 'status' => 'failed' ];
		}
		if ( '10000' !== ( $reply['code'] ?? '' ) || ( $reply['out_biz_no'] ?? '' ) !== $row['payout_no']
			|| ( isset( $reply['trans_amount'] ) && Money::parse( $reply['trans_amount'] ) !== (int) $row['amount'] ) ) {
			return $pending;
		}
		$ref = $reply['order_id'] ?? '';
		if ( ! is_string( $ref ) || ! preg_match( '/^[a-z0-9]{1,64}$/iD', $ref ) ) {
			return $pending;
		}
		$status = match ( $reply['status'] ?? '' ) {
			'SUCCESS' => isset( $reply['trans_amount'] ) ? 'paid' : 'processing',
			'FAIL', 'CLOSED', 'REFUND' => 'failed',
			default => 'processing',
		};
		return [ 'status' => $status, 'ref' => $ref ];
	}
}
