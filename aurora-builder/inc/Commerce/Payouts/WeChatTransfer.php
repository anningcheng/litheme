<?php
namespace Litheme\Commerce\Payouts;

use Litheme\Commerce\Gateways\GatewaySupport;
use Litheme\Commerce\Gateways\WechatPayGateway;
use Litheme\Commerce\WeChat;

defined( 'ABSPATH' ) || exit;

/** One detail per WeChat Pay v3 merchant transfer batch. Acceptance is not settlement. */
final class WeChatTransfer implements PayoutGatewayInterface {
	public const ROUTE = 'litheme/v1/payouts/wechat';
	private const PATH = '/v3/transfer/batches';
	private const HEADERS = [ 'Wechatpay-Timestamp', 'Wechatpay-Nonce', 'Wechatpay-Signature', 'Wechatpay-Serial' ];

	public function merchant(): string {
		return GatewaySupport::setting( 'wechatpay_mchid' ) . ':' . GatewaySupport::setting( 'wechatpay_appid' );
	}

	public function destination( int $user_id, string $account, int $cents ): string {
		$appid  = GatewaySupport::setting( 'wechatpay_appid' );
		$openid = (string) get_user_meta( $user_id, '_lt_wechat_openid', true );
		// Never interpret a free-form WeChat ID or phone number as an OpenID.
		if ( ! GatewaySupport::flag( 'saas_withdraw_wechat' ) || $cents >= 200000
			|| ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/D', $openid )
			|| ( '本人绑定微信' !== $account && $openid !== $account )
			|| '' === $appid || WeChat::appid() !== $appid
			|| ! preg_match( '/^\d{1,32}$/D', GatewaySupport::setting( 'wechatpay_mchid' ) )
			|| ! preg_match( '/^[0-9]{0,36}$/D', GatewaySupport::setting( 'wechatpay_transfer_scene' ) )
			|| '' === GatewaySupport::setting( 'wechatpay_serial' ) || '' === GatewaySupport::setting( 'wechatpay_platform_serial' )
			|| 32 !== strlen( GatewaySupport::setting( 'wechatpay_v3_key' ) )
			|| ! GatewaySupport::load_private_key( GatewaySupport::setting( 'wechatpay_private_key' ) )
			|| ! GatewaySupport::load_certificate_public_key( GatewaySupport::setting( 'wechatpay_platform_cert' ) ) ) {
			return '';
		}
		return $openid;
	}

	public function submit( array $row ): array {
		$amount = (int) $row['amount'];
		$no     = $row['payout_no'];
		$body   = [
			'appid'               => GatewaySupport::setting( 'wechatpay_appid' ),
			'out_batch_no'        => $no,
			'batch_name'          => '钱包收益提现',
			'batch_remark'        => '钱包收益提现',
			'total_amount'        => $amount,
			'total_num'           => 1,
			'transfer_detail_list' => [ [
				'out_detail_no'   => $no,
				'transfer_amount' => $amount,
				'transfer_remark' => '钱包收益提现',
				'openid'          => $row['account_info'],
			] ],
		];
		$scene = GatewaySupport::setting( 'wechatpay_transfer_scene' );
		if ( '' !== $scene ) {
			$body['transfer_scene_id'] = $scene;
		}
		$url = rest_url( self::ROUTE );
		if ( str_starts_with( $url, 'https://' ) && ! str_contains( $url, '?' ) && strlen( $url ) <= 256 ) {
			$body['notify_url'] = $url;
		}
		$reply = $this->request( 'POST', self::PATH, $body );
		if ( in_array( $reply['code'] ?? '', [ 'PARAM_ERROR', 'APPID_MCHID_NOT_MATCH', 'NO_AUTH', 'ACCOUNTERROR' ], true ) ) {
			return [ 'status' => 'failed' ];
		}
		$result = [ 'status' => 'processing' ];
		if ( $no === ( $reply['out_batch_no'] ?? '' ) && self::valid_ref( $reply['batch_id'] ?? null ) ) {
			$result['ref'] = $reply['batch_id'];
		}
		return $result;
	}

	public function query( array $row ): array {
		$path  = self::PATH . '/out-batch-no/' . rawurlencode( $row['payout_no'] ) . '?need_query_detail=false';
		$reply = $this->request( 'GET', $path );
		$batch = $reply['transfer_batch'] ?? null;
		if ( is_array( $batch ) && ( $batch['appid'] ?? '' ) === GatewaySupport::setting( 'wechatpay_appid' ) ) {
			$result = $this->outcome( $batch, $row );
			if ( $result ) {
				return $result;
			}
		}
		return [ 'status' => 'processing' ];
	}

	private function request( string $method, string $path, array $payload = [] ): array {
		$gateway = new WechatPayGateway();
		$body    = $payload ? wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : '';
		if ( false === $body ) {
			return [];
		}
		$auth = $gateway->authorization( $method, $path, $body );
		if ( is_wp_error( $auth ) ) {
			return [];
		}
		$args = [
			'method' => $method, 'redirection' => 0, 'timeout' => 10, 'sslverify' => true,
			'headers' => [
				'Authorization' => $auth, 'Accept' => 'application/json', 'Content-Type' => 'application/json',
				'Wechatpay-Serial' => GatewaySupport::setting( 'wechatpay_platform_serial' ),
			],
		];
		if ( $payload ) {
			$args['body'] = $body;
		}
		$response = wp_remote_request( WechatPayGateway::API_BASE . $path, $args );
		if ( is_wp_error( $response ) ) {
			return [];
		}
		$raw     = wp_remote_retrieve_body( $response );
		$headers = [];
		foreach ( self::HEADERS as $name ) {
			$headers[ $name ] = wp_remote_retrieve_header( $response, $name );
		}
		if ( true !== $gateway->verify_signature( $raw, $headers ) ) {
			return [];
		}
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : [];
	}

	/** Authenticate before looking up a batch, including duplicate notifications. */
	public function notification( \WP_REST_Request $request ): ?array {
		$raw = $request->get_body();
		if ( '' === $raw || strlen( $raw ) > 16384 ) {
			return null;
		}
		$headers = [];
		foreach ( self::HEADERS as $name ) {
			$headers[ $name ] = $request->get_header( $name );
		}
		$gateway = new WechatPayGateway();
		if ( true !== $gateway->verify_signature( $raw, $headers ) ) {
			return null;
		}
		$event = json_decode( $raw, true );
		$state = match ( $event['event_type'] ?? '' ) {
			'MCHTRANSFER.BATCH.FINISHED' => 'FINISHED',
			'MCHTRANSFER.BATCH.CLOSED'   => 'CLOSED',
			default => '',
		};
		$resource = $event['resource'] ?? null;
		if ( '' === $state || 'encrypt-resource' !== ( $event['resource_type'] ?? '' )
			|| ! is_array( $resource ) || 'mch_payment' !== ( $resource['original_type'] ?? '' )
			|| ! is_string( $resource['nonce'] ?? null ) || ! is_string( $resource['ciphertext'] ?? null )
			|| ! is_string( $resource['associated_data'] ?? '' ) ) {
			return null;
		}
		$batch = $gateway->decrypt_resource( $event );
		if ( is_wp_error( $batch ) || ( $batch['batch_status'] ?? '' ) !== $state
			|| ! is_string( $batch['out_batch_no'] ?? null ) || ! preg_match( '/^LT[a-f0-9]{30}$/D', $batch['out_batch_no'] ) ) {
			return null;
		}
		return $batch;
	}

	private static function valid_ref( mixed $ref ): bool {
		return is_string( $ref ) && 1 === preg_match( '/^[a-z0-9]{1,64}$/iD', $ref );
	}

	/** Validate the same signed one-detail totals for both polling and callbacks. */
	public function outcome( array $batch, array $row ): ?array {
		$amount = (int) $row['amount'];
		if ( 'wechat' !== $row['method'] || $this->merchant() !== $row['payout_merchant']
			|| ( $batch['mchid'] ?? '' ) !== GatewaySupport::setting( 'wechatpay_mchid' )
			|| ( $batch['out_batch_no'] ?? '' ) !== $row['payout_no']
			|| 1 !== ( $batch['total_num'] ?? null ) || $amount !== ( $batch['total_amount'] ?? null )
			|| ! self::valid_ref( $batch['batch_id'] ?? null ) ) {
			return null;
		}
		$state = $batch['batch_status'] ?? '';
		$result = [ 'status' => 'processing', 'ref' => $batch['batch_id'] ];
		if ( 'CLOSED' === $state && 0 === ( $batch['success_num'] ?? 0 ) && 0 === ( $batch['success_amount'] ?? 0 ) ) {
			$result['status'] = 'failed';
		} elseif ( 'FINISHED' === $state ) {
			$totals = [ $batch['success_num'] ?? null, $batch['success_amount'] ?? null, $batch['fail_num'] ?? null, $batch['fail_amount'] ?? null ];
			$result['status'] = match ( $totals ) {
				[ 1, $amount, 0, 0 ] => 'paid',
				[ 0, 0, 1, $amount ] => 'failed',
				default => 'processing',
			};
		}
		return $result;
	}
}
