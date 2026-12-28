<?php
/**
 * 支付网关注册表与支付启动器。
 *
 * @package Litheme\Commerce
 */

namespace Litheme\Commerce\Gateways;

use Litheme\Commerce\Db;
use Litheme\Commerce\Orders;
use Litheme\Commerce\Wallet;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Manager {
	/**
	 * 按展示顺序排列的外部支付网关：id => [ class, channel（可选）, icon ]。
	 *
	 * @return array<string,array{class:class-string<Gateway>,channel?:string,icon:string}>
	 */
	private static function definitions(): array {
		return [
			'wechat'           => [ 'class' => WechatPayGateway::class, 'icon' => 'wechat' ],
			'alipay'           => [ 'class' => AlipayGateway::class, 'icon' => 'alipay' ],
			'hupijiao_wechat'  => [ 'class' => HupijiaoGateway::class, 'channel' => 'wechat', 'icon' => 'wechat' ],
			'hupijiao_alipay'  => [ 'class' => HupijiaoGateway::class, 'channel' => 'alipay', 'icon' => 'alipay' ],
			'epay'             => [ 'class' => EpayGateway::class, 'icon' => 'epay' ],
			'paypal'           => [ 'class' => PaypalGateway::class, 'icon' => 'paypal' ],
			'stripe'           => [ 'class' => StripeGateway::class, 'icon' => 'stripe' ],
		];
	}

	/**
	 * 供收银台界面使用的已启用支付网关。
	 *
	 * @param bool $include_wallet 当 pay_wallet 开启时包含钱包支付项。
	 * @return array<int,array{id:string,label:string,description:string,type:string,icon:?string}>
	 */
	public static function available( bool $include_wallet = true ): array {
		$items = [];
		if ( $include_wallet ) {
			$wallet = new WalletGateway();
			if ( $wallet->enabled() ) {
				$items[] = [
					'id'          => $wallet->id(),
					'label'       => $wallet->label(),
					'description' => $wallet->description(),
					'type'        => 'wallet',
					'icon'        => 'wallet',
				];
			}
		}
		foreach ( self::definitions() as $id => $def ) {
			$gateway = self::get( $id );
			if ( $gateway && $gateway->enabled() ) {
				$items[] = [
					'id'          => $gateway->id(),
					'label'       => $gateway->label(),
					'description' => $gateway->description(),
					'type'        => 'external',
					'icon'        => $def['icon'],
				];
			}
		}
		return $items;
	}

	/**
	 * 按 ID 获取支付网关适配器（包括 'wallet'）；未知 ID 返回 null。
	 * 调用方必须检查 enabled()，展示时应使用 available()。
	 *
	 * @param string $id 支付网关 ID。
	 */
	public static function get( string $id ): ?Gateway {
		$id = strtolower( trim( $id ) );
		if ( 'wallet' === $id ) {
			return new WalletGateway();
		}
		$defs = self::definitions();
		if ( ! isset( $defs[ $id ] ) ) {
			return null;
		}
		$def  = $defs[ $id ];
		$args = isset( $def['channel'] ) ? [ $def['channel'] ] : [];
		try {
			$gateway = new $def['class']( ...$args );
		} catch ( \Throwable $e ) {
			return null;
		}
		return $gateway instanceof Gateway ? $gateway : null;
	}

	/**
	 * 为订单发起支付。
	 *
	 * @param array  $order      订单行数据（会根据 id/order_no 从数据库重新读取）。
	 * @param string $gateway_id 支付网关 ID。
	 * @param string $return_url 可选的浏览器回跳 URL（默认为 Orders::success_url）。
	 * @return array|WP_Error
	 *         wallet: ['type'=>'completed','redirect'=>success_url,'gateway'=>'wallet','order_no'=>...]（钱包支付）
	 *         external: gateway create() 返回值 + ['gateway'=>id,'order_no'=>...]（外部网关）
	 */
	public static function start( array $order, string $gateway_id, string $return_url = '' ): array|WP_Error {
		$fresh = self::fresh_order( $order );
		if ( ! $fresh ) {
			return new WP_Error( 'order_not_found', '订单不存在。' );
		}
		$status = (string) ( $fresh['status'] ?? '' );
		if ( 'paid' === $status ) {
			return new WP_Error( 'already_paid', '订单已支付，无需重复支付。' );
		}
		if ( 'pending' !== $status ) {
			return new WP_Error( 'invalid_status', '订单当前状态不可支付。' );
		}
		if ( self::is_expired( $fresh ) ) {
			return new WP_Error( 'order_expired', '订单已过期，请重新下单。' );
		}
		$payable = (int) ( $fresh['payable_amount'] ?? 0 );
		if ( $payable <= 0 ) {
			return new WP_Error( 'invalid_amount', '订单应付金额异常，无法发起支付。' );
		}
		$gateway_id = strtolower( trim( $gateway_id ) );
		$gateway    = self::get( $gateway_id );
		if ( ! $gateway || $gateway->id() !== $gateway_id ) {
			return new WP_Error( 'gateway_not_found', '不支持的支付方式。' );
		}
		if ( ! $gateway->enabled() ) {
			return new WP_Error( 'gateway_disabled', '该支付方式未启用或配置不完整。' );
		}
		if ( 'wallet' === $gateway_id ) {
			if ( (int) ( $fresh['user_id'] ?? 0 ) <= 0 ) {
				return new WP_Error( 'login_required', '请先登录后再使用余额支付。' );
			}
			return self::pay_with_wallet( $fresh );
		}
		$default_return = Orders::success_url( $fresh );
		$return_url     = trim( $return_url );
		if ( '' === $return_url || ! wp_http_validate_url( $return_url ) ) {
			$return_url = $default_return;
		}
		$notify_url = add_query_arg(
			[
				'lt_payment' => 'notify',
				'gateway'    => $gateway_id,
			],
			home_url( '/' )
		);
		try {
			$result = $gateway->create( $fresh, $return_url, $notify_url );
		} catch ( \Throwable $e ) {
			self::safe_log( $gateway_id, (string) ( $fresh['order_no'] ?? '' ), 'create_exception', [ 'message' => self::snippet( $e->getMessage() ) ] );
			return new WP_Error( 'gateway_error', '支付网关暂时不可用，请稍后重试或选择其他支付方式。' );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! is_array( $result ) || empty( $result['type'] ) || ! is_string( $result['type'] ) ) {
			return new WP_Error( 'gateway_error', '支付网关返回结果异常，请稍后重试。' );
		}
		if ( 'redirect' === $result['type'] ) {
			$url = isset( $result['url'] ) && is_string( $result['url'] ) ? trim( $result['url'] ) : '';
			if ( '' === $url || ! self::is_http_url( $url ) ) {
				return new WP_Error( 'gateway_error', '支付网关返回的支付地址无效。' );
			}
			$result['url'] = $url;
		} elseif ( 'qr' === $result['type'] ) {
			$qr = isset( $result['qr'] ) && is_string( $result['qr'] ) ? trim( $result['qr'] ) : '';
			if ( '' === $qr ) {
				return new WP_Error( 'gateway_error', '支付网关未返回有效的支付二维码。' );
			}
			$result['qr']   = $qr;
			$result['hint'] = isset( $result['hint'] ) && is_string( $result['hint'] ) ? $result['hint'] : '请使用对应应用扫码完成支付';
		} else {
			return new WP_Error( 'gateway_error', '支付网关返回的支付方式不受支持。' );
		}
		$result['gateway']  = $gateway_id;
		$result['order_no'] = (string) ( $fresh['order_no'] ?? '' );
		return $result;
	}

	/**
	 * 重新读取权威的订单行数据。
	 *
	 * @param array $order 可能已过期的订单数据。
	 * @return array|null
	 */
	private static function fresh_order( array $order ): ?array {
		try {
			$fresh = null;
			if ( ! empty( $order['id'] ) ) {
				$fresh = Orders::get( (int) $order['id'] );
			}
			if ( ! is_array( $fresh ) && ! empty( $order['order_no'] ) && is_string( $order['order_no'] ) ) {
				$fresh = Orders::get_by_no( (string) $order['order_no'] );
			}
			return is_array( $fresh ) ? $fresh : null;
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/** 待支付订单行是否已超过 expires_at（UTC 日期时间）。 */
	private static function is_expired( array $order ): bool {
		$expires = isset( $order['expires_at'] ) ? (string) $order['expires_at'] : '';
		if ( '' === $expires ) {
			return false;
		}
		$ts = strtotime( $expires . ' UTC' );
		if ( false === $ts ) {
			$ts = strtotime( $expires );
		}
		return false !== $ts && $ts <= time();
	}

	/**
	 * 使用钱包余额支付：扣款 -> mark_paid，失败时退款。
	 * 订单必须已通过校验（待支付、未过期、存在所属用户）。
	 *
	 * @param array $order 最新的订单行数据。
	 * @return array|WP_Error
	 */
	private static function pay_with_wallet( array $order ): array|WP_Error {
		$uid      = (int) ( $order['user_id'] ?? 0 );
		$order_id = (int) ( $order['id'] ?? 0 );
		$order_no = (string) ( $order['order_no'] ?? '' );
		$payable  = (int) ( $order['payable_amount'] ?? 0 );
		if ( $uid <= 0 || $order_id <= 0 || '' === $order_no || $payable <= 0 ) {
			return new WP_Error( 'invalid_order', '订单信息不完整，无法使用余额支付。' );
		}
		// 在一次已退款的失败尝试之后，固定幂等键
		// 已存在（扣款会直接返回而不实际扣减）。统计该订单的退款日志数量，
		// 并使用后缀 _N，使重试时能真正再次发生资金变动。
		$attempt    = self::wallet_attempt( $order_id, $order_no );
		$suffix     = $attempt > 0 ? '_' . $attempt : '';
		$pay_key    = 'order_pay_' . $order_no . $suffix;
		$refund_key = 'order_refund_' . $order_no . $suffix;
		$txn_id     = 'wallet:' . $order_no;
		try {
			$debit = Wallet::debit( $uid, $payable, 'order_pay', 'order', $order_id, '订单 ' . $order_no . ' 支付', $pay_key );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'wallet_error', '余额支付失败，请稍后重试。' );
		}
		if ( is_wp_error( $debit ) ) {
			return $debit;
		}
		try {
			$paid = Orders::mark_paid( $order_no, 'wallet', $txn_id, $payable );
		} catch ( \Throwable $e ) {
			$paid = new WP_Error( 'mark_paid_failed', '订单状态更新失败，请稍后重试。' );
		}
		if ( is_wp_error( $paid ) ) {
			$refund = self::refund_wallet( $uid, $payable, $order_id, $refund_key );
			if ( is_wp_error( $refund ) ) {
				self::safe_log(
					'wallet',
					$order_no,
					'wallet_refund_failed',
					[
						'error'       => $refund->get_error_message(),
						'mark_error'  => $paid->get_error_message(),
						'pay_key'     => $pay_key,
						'refund_key'  => $refund_key,
					]
				);
				return new WP_Error( 'wallet_refund_failed', '余额支付失败，且余额退回异常，请联系管理员处理。' );
			}
			$code = $paid->get_error_code();
			return new WP_Error( $code ? $code : 'wallet_pay_failed', $paid->get_error_message() . '（已退回余额）' );
		}
		// 另一个支付网关并发结算了该订单（钱包的 mark_paid 是
		// 幂等的，会返回已有的已支付订单）-> 退回本次扣款。
		if ( is_array( $paid ) && ! empty( $paid['gateway_txn'] ) && (string) $paid['gateway_txn'] !== $txn_id ) {
			$refund = self::refund_wallet( $uid, $payable, $order_id, $refund_key );
			if ( is_wp_error( $refund ) ) {
				self::safe_log(
					'wallet',
					$order_no,
					'wallet_refund_failed',
					[
						'error'      => $refund->get_error_message(),
						'refund_key' => $refund_key,
					]
				);
			}
			$fresh = null;
			try {
				$fresh = Orders::get( $order_id );
			} catch ( \Throwable $e ) {
				$fresh = null;
			}
			if ( ! is_array( $fresh ) ) {
				$fresh = $paid;
			}
			return [
				'type'     => 'completed',
				'redirect' => Orders::success_url( $fresh ),
				'gateway'  => (string) ( $fresh['gateway'] ?? '' ),
				'order_no' => $order_no,
			];
		}
		$fresh = null;
		try {
			$fresh = Orders::get( $order_id );
		} catch ( \Throwable $e ) {
			$fresh = null;
		}
		if ( ! is_array( $fresh ) ) {
			$fresh = is_array( $paid ) ? $paid : $order;
		}
		return [
			'type'     => 'completed',
			'redirect' => Orders::success_url( $fresh ),
			'gateway'  => 'wallet',
			'order_no' => $order_no,
		];
	}

	/**
	 * 该订单已记录的退款钱包尝试次数。
	 * 只读查询；数据表不可用时回退为 0。
	 */
	private static function wallet_attempt( int $order_id, string $order_no ): int {
		global $wpdb;
		try {
			$table = Db::table( 'wallet_log' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- 对钱包日志幂等键的关键支付读取。
			$count = $wpdb->get_var(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 表名由 WP 前缀拼接而成。
					"SELECT COUNT(*) FROM {$table} WHERE type = %s AND ref_type = %s AND ref_id = %d AND idempotency LIKE %s",
					'order_refund',
					'order',
					$order_id,
					$wpdb->esc_like( 'order_refund_' . $order_no ) . '%'
				)
			);
			return is_numeric( $count ) ? (int) $count : 0;
		} catch ( \Throwable $e ) {
			return 0;
		}
	}

	/**
	 * 退回钱包扣款（通过退款键保证幂等）。
	 *
	 * @return bool|WP_Error 成功时返回 true（包括幂等重放）。
	 */
	private static function refund_wallet( int $uid, int $cents, int $order_id, string $refund_key ): bool|WP_Error {
		try {
			$res = Wallet::credit( $uid, $cents, 'order_refund', 'order', $order_id, '支付失败退回', $refund_key );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'wallet_refund_failed', '余额退回失败。' );
		}
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return true;
	}

	/** 检查是否为绝对的 http(s) URL。 */
	private static function is_http_url( string $url ): bool {
		if ( '' === $url ) {
			return false;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}
		return in_array( strtolower( (string) $parts['scheme'] ), [ 'http', 'https' ], true );
	}

	/** 截断异常消息以供支付日志记录。 */
	private static function snippet( string $text ): string {
		$text = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $text ) ?? $text;
		return substr( trim( $text ), 0, 160 );
	}

	/** 尽力写入支付日志；绝不抛出异常。 */
	private static function safe_log( string $gateway, string $order_no, string $event_type, array $payload ): void {
		try {
			if ( class_exists( '\Litheme\Commerce\PaymentRouter' ) ) {
				\Litheme\Commerce\PaymentRouter::log( $gateway, $order_no, $event_type, $payload );
			}
		} catch ( \Throwable $e ) {
			// 日志记录绝不能中断收银台流程。
		}
	}
}
