<?php
namespace Litheme\Commerce;

use Litheme\Core\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * SMS delivery adapters: test (non-production only), Aliyun RPC and Tencent Cloud TC3.
 *
 * Only PhoneAuth decides when a code should be sent; this class only talks to the
 * configured provider and never stores or verifies codes.
 */
final class Sms {
	public const PROVIDERS = [ 'test', 'aliyun', 'tencent' ];

	private const ALIYUN_ENDPOINT = 'https://dysmsapi.aliyuncs.com/';
	private const TENCENT_HOST    = 'sms.tencentcloudapi.com';
	private const HTTP_TIMEOUT    = 10;

	/** Boot hook kept for a uniform service lifecycle; no hooks are needed. */
	public static function boot(): void {}

	public static function provider(): string {
		$provider = strtolower( trim( (string) Settings::get( 'sms_provider', 'test' ) ) );
		return $provider === '' ? 'test' : $provider;
	}

	/**
	 * Deliver a verification code through the configured provider.
	 *
	 * @param string $phone Normalized 11-digit mainland China phone number.
	 * @param string $code  6-digit verification code.
	 * @param string $scene register|login|bind (for provider-side context only).
	 * @return array{ok:bool,debug_code?:string}|WP_Error
	 */
	public static function send( string $phone, string $code, string $scene = 'login' ): array|WP_Error {
		switch ( self::provider() ) {
			case 'test':
				if ( wp_get_environment_type() === 'production' ) {
					return new WP_Error( 'sms_not_configured', '短信服务尚未配置，请联系站点管理员。' );
				}
				return [
					'ok'         => true,
					'debug_code' => $code,
				];

			case 'aliyun':
				return self::send_aliyun( $phone, $code, $scene );

			case 'tencent':
				return self::send_tencent( $phone, $code, $scene );

			default:
				return new WP_Error( 'sms_not_configured', '未知的短信服务商，请检查站点设置。' );
		}
	}

	/**
	 * Aliyun RPC style percent encoding (RFC 3986 with the RPC tweaks).
	 */
	public static function percent_encode( string $value ): string {
		return str_replace( [ '+', '*', '%7E' ], [ '%20', '%2A', '~' ], rawurlencode( $value ) );
	}

	/**
	 * Build the Aliyun RPC HMAC-SHA1 signature for a flat parameter array.
	 *
	 * @param array<string,string> $params Parameters excluding Signature.
	 */
	public static function aliyun_signature( array $params, string $access_secret, string $method = 'GET' ): string {
		unset( $params['Signature'] );
		ksort( $params, SORT_STRING );
		$pairs = [];
		foreach ( $params as $key => $value ) {
			$pairs[] = self::percent_encode( (string) $key ) . '=' . self::percent_encode( (string) $value );
		}
		$canonical = implode( '&', $pairs );
		$string    = strtoupper( $method ) . '&' . self::percent_encode( '/' ) . '&' . self::percent_encode( $canonical );
		return base64_encode( hash_hmac( 'sha1', $string, $access_secret . '&', true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- API signature encoding.
	}

	/**
	 * Build the Tencent Cloud TC3-HMAC-SHA256 Authorization header for SMS.
	 */
	public static function tencent_authorization(
		string $secret_id,
		string $secret_key,
		string $payload,
		int $timestamp,
		string $service = 'sms',
		string $host = self::TENCENT_HOST,
		string $content_type = 'application/json; charset=utf-8'
	): string {
		$date              = gmdate( 'Y-m-d', $timestamp );
		$canonical_headers = 'content-type:' . strtolower( $content_type ) . "\n" . 'host:' . strtolower( $host ) . "\n";
		$signed_headers    = 'content-type;host';
		$canonical_request = "POST\n/\n\n" . $canonical_headers . "\n" . $signed_headers . "\n" . hash( 'sha256', $payload );
		$scope             = $date . '/' . $service . '/tc3_request';
		$string_to_sign    = "TC3-HMAC-SHA256\n" . $timestamp . "\n" . $scope . "\n" . hash( 'sha256', $canonical_request );
		$secret_date       = hash_hmac( 'sha256', $date, 'TC3' . $secret_key, true );
		$secret_service    = hash_hmac( 'sha256', $service, $secret_date, true );
		$secret_signing    = hash_hmac( 'sha256', 'tc3_request', $secret_service, true );
		$signature         = hash_hmac( 'sha256', $string_to_sign, $secret_signing );
		return 'TC3-HMAC-SHA256 Credential=' . $secret_id . '/' . $scope . ', SignedHeaders=' . $signed_headers . ', Signature=' . $signature;
	}

	/** @return array{ok:bool}|WP_Error */
	private static function send_aliyun( string $phone, string $code, string $scene ): array|WP_Error {
		$key    = trim( (string) Settings::get( 'sms_aliyun_key', '' ) );
		$secret = trim( (string) Settings::get( 'sms_aliyun_secret', '' ) );
		$sign   = trim( (string) Settings::get( 'sms_sign_name', '' ) );
		$tpl    = trim( (string) Settings::get( 'sms_template_code', '' ) );
		if ( $key === '' || $secret === '' || $sign === '' || $tpl === '' ) {
			return new WP_Error( 'sms_not_configured', '阿里云短信服务未配置完整：请填写 AccessKey ID、AccessKey Secret、短信签名和模板 Code。' );
		}

		$params = [
			'AccessKeyId'      => $key,
			'Action'           => 'SendSms',
			'Format'           => 'JSON',
			'PhoneNumbers'     => $phone,
			'RegionId'         => 'cn-hangzhou',
			'SignName'         => $sign,
			'SignatureMethod'  => 'HMAC-SHA1',
			'SignatureNonce'   => Db::random( 16 ),
			'SignatureVersion' => '1.0',
			'TemplateCode'     => $tpl,
			'TemplateParam'    => (string) wp_json_encode( [ 'code' => $code ] ),
			'Timestamp'        => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'Version'          => '2017-05-25',
		];
		$params['Signature'] = self::aliyun_signature( $params, $secret, 'GET' );

		$url      = self::ALIYUN_ENDPOINT . '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
		$response = wp_remote_get(
			$url,
			[
				'timeout'     => self::HTTP_TIMEOUT,
				'redirection' => 0,
				'headers'     => [ 'Accept' => 'application/json' ],
			]
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'sms_network', '短信服务网络异常，请稍后重试。', [ 'provider' => 'aliyun' ] );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $status !== 200 || ! is_array( $body ) ) {
			return new WP_Error( 'sms_failed', '短信服务返回异常，请稍后重试。', [ 'provider' => 'aliyun', 'http_status' => $status ] );
		}
		if ( (string) ( $body['Code'] ?? '' ) === 'OK' ) {
			return [ 'ok' => true ];
		}
		$message = isset( $body['Message'] ) && is_string( $body['Message'] ) && $body['Message'] !== '' ? $body['Message'] : '未知错误';
		return new WP_Error(
			'sms_failed',
			'短信发送失败：' . $message,
			[ 'provider' => 'aliyun', 'provider_code' => (string) ( $body['Code'] ?? '' ) ]
		);
	}

	/** @return array{ok:bool}|WP_Error */
	private static function send_tencent( string $phone, string $code, string $scene ): array|WP_Error {
		$secret_id  = trim( (string) Settings::get( 'sms_tencent_secret_id', '' ) );
		$secret_key = trim( (string) Settings::get( 'sms_tencent_secret_key', '' ) );
		$sdk_app_id = trim( (string) Settings::get( 'sms_tencent_sdk_app_id', '' ) );
		$sign       = trim( (string) Settings::get( 'sms_sign_name', '' ) );
		$tpl        = trim( (string) Settings::get( 'sms_template_code', '' ) );
		$region     = trim( (string) Settings::get( 'sms_tencent_region', 'ap-guangzhou' ) );
		if ( $secret_id === '' || $secret_key === '' || $sdk_app_id === '' || $sign === '' || $tpl === '' ) {
			return new WP_Error( 'sms_not_configured', '腾讯云短信服务未配置完整：请填写 SecretId、SecretKey、SdkAppId、短信签名和模板 ID。' );
		}
		$region = $region !== '' ? $region : 'ap-guangzhou';

		$payload = (string) wp_json_encode(
			[
				'PhoneNumberSet'   => [ '+86' . $phone ],
				'SmsSdkAppId'      => $sdk_app_id,
				'SignName'         => $sign,
				'TemplateId'       => $tpl,
				'TemplateParamSet' => [ $code ],
			]
		);
		$timestamp     = time();
		$authorization = self::tencent_authorization( $secret_id, $secret_key, $payload, $timestamp );

		$response = wp_remote_post(
			'https://' . self::TENCENT_HOST . '/',
			[
				'timeout'     => self::HTTP_TIMEOUT,
				'redirection' => 0,
				'headers'     => [
					'Authorization'  => $authorization,
					'Content-Type'   => 'application/json; charset=utf-8',
					'X-TC-Action'    => 'SendSms',
					'X-TC-Version'   => '2021-01-11',
					'X-TC-Timestamp' => (string) $timestamp,
					'X-TC-Region'    => $region,
				],
				'body'        => $payload,
			]
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'sms_network', '短信服务网络异常，请稍后重试。', [ 'provider' => 'tencent' ] );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$result = is_array( $data ) && isset( $data['Response'] ) && is_array( $data['Response'] ) ? $data['Response'] : null;
		if ( $status !== 200 || ! is_array( $result ) ) {
			return new WP_Error( 'sms_failed', '短信服务返回异常，请稍后重试。', [ 'provider' => 'tencent', 'http_status' => $status ] );
		}
		if ( ! empty( $result['Error'] ) && is_array( $result['Error'] ) ) {
			$message = isset( $result['Error']['Message'] ) && is_string( $result['Error']['Message'] ) && $result['Error']['Message'] !== '' ? $result['Error']['Message'] : '未知错误';
			return new WP_Error(
				'sms_failed',
				'短信发送失败：' . $message,
				[ 'provider' => 'tencent', 'provider_code' => (string) ( $result['Error']['Code'] ?? '' ) ]
			);
		}
		$first = isset( $result['SendStatusSet'][0] ) && is_array( $result['SendStatusSet'][0] ) ? $result['SendStatusSet'][0] : null;
		if ( null === $first ) {
			return new WP_Error( 'sms_failed', '短信服务未返回发送状态，请稍后重试。', [ 'provider' => 'tencent' ] );
		}
		if ( (string) ( $first['Code'] ?? '' ) === 'Ok' ) {
			return [ 'ok' => true ];
		}
		$message = isset( $first['Message'] ) && is_string( $first['Message'] ) && $first['Message'] !== '' ? $first['Message'] : '未知错误';
		return new WP_Error(
			'sms_failed',
			'短信发送失败：' . $message,
			[ 'provider' => 'tencent', 'provider_code' => (string) ( $first['Code'] ?? '' ) ]
		);
	}
}
