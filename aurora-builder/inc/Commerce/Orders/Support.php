<?php
namespace Litheme\Commerce\Orders;

use Litheme\Commerce\Money;
use Litheme\Commerce\Shop;
use Litheme\Commerce\Memberships;
use Litheme\Commerce\Entitlements;
use Litheme\Commerce\Points;
use Litheme\Commerce\Referrals;
use Litheme\Commerce\Wallet;
use Litheme\Commerce\Groups;
use Litheme\Commerce\OrdersRollback;
use Litheme\Core\Notifications;
use Litheme\Core\Settings;
use Litheme\Saas\Config;
use Litheme\Saas\Installer;
use Litheme\Saas\Landings;
use Litheme\Saas\QuotaGuard;
use Litheme\Saas\Workspaces;
use Litheme\Commerce\Orders as OrderService;

defined( 'ABSPATH' ) || exit;

/** 订单共享字段、格式与买家辅助。 */
final class Support {
	public static function table(): string {
		return OrderRepository::table();
	}

	public static function setting( string $key, string $default = '' ): string {
		$value = \Litheme\Core\Settings::get( $key, $default );
		return is_scalar( $value ) ? (string) $value : $default;
	}

	public static function format( $row ): array {
		$order = is_object( $row ) ? get_object_vars( $row ) : (array) $row;
		foreach ( [ 'id', 'user_id', 'item_id', 'quantity', 'unit_amount', 'amount', 'discount_amount', 'payable_amount', 'paid_amount' ] as $key ) {
			$order[ $key ] = (int) ( $order[ $key ] ?? 0 );
		}
		$meta = [];
		if ( isset( $order['meta'] ) && is_string( $order['meta'] ) && '' !== $order['meta'] ) {
			$decoded = json_decode( $order['meta'], true );
			if ( is_array( $decoded ) ) {
				$meta = $decoded;
			}
		} elseif ( isset( $order['meta'] ) && is_array( $order['meta'] ) ) {
			$meta = $order['meta'];
		}
		$order['meta'] = $meta;
		foreach ( [ 'order_no', 'access_key', 'buyer_name', 'buyer_email', 'buyer_phone', 'item_type', 'item_key', 'title', 'currency', 'status', 'fulfillment', 'gateway', 'gateway_txn', 'ip', 'created_at', 'updated_at' ] as $key ) {
			$order[ $key ] = (string) ( $order[ $key ] ?? '' );
		}
		if ( ! array_key_exists( 'paid_at', $order ) ) {
			$order['paid_at'] = null;
		}
		if ( ! array_key_exists( 'expires_at', $order ) ) {
			$order['expires_at'] = null;
		}
		return $order;
	}

	public static function encode_meta( array $meta ): string {
		$json = wp_json_encode( $meta, JSON_INVALID_UTF8_SUBSTITUTE );
		return is_string( $json ) ? $json : '{}';
	}

	public static function order_data( string $item_type, int $item_id, string $item_key, string $title, int $quantity, int $unit_amount, int $amount, int $discount_amount, int $payable_amount, array $buyer, string $gateway, string $expires_at ): array {
		$now = Db::now();
		return [
			'order_no'        => self::generate_order_no(),
			'user_id'         => (int) $buyer['user_id'],
			'access_key'      => Db::random( 24 ),
			'buyer_name'      => (string) $buyer['name'],
			'buyer_email'     => (string) $buyer['email'],
			'buyer_phone'     => (string) $buyer['phone'],
			'item_type'       => $item_type,
			'item_id'         => $item_id,
			'item_key'        => $item_key,
			'title'           => mb_substr( $title, 0, 190 ),
			'quantity'        => $quantity,
			'unit_amount'     => $unit_amount,
			'amount'          => $amount,
			'discount_amount' => $discount_amount,
			'payable_amount'  => $payable_amount,
			'paid_amount'     => 0,
			'currency'        => 'CNY',
			'status'          => 'pending',
			'fulfillment'     => 'pending',
			'gateway'         => $gateway,
			'gateway_txn'     => '',
			'meta'            => self::encode_meta( [] ),
			'ip'              => self::client_ip(),
			'created_at'      => $now,
			'expires_at'      => $expires_at,
			'updated_at'      => $now,
		];
	}

	public static function generate_order_no(): string {
		global $wpdb;
		$table    = self::table();
		$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		$max      = strlen( $alphabet ) - 1;
		for ( $attempt = 0; $attempt < 10; $attempt++ ) {
			$suffix = '';
			for ( $i = 0; $i < 6; $i++ ) {
				$suffix .= $alphabet[ random_int( 0, $max ) ];
			}
			$order_no = 'LT' . gmdate( 'ymdHis' ) . $suffix;
			$exists   = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE order_no = %s", $order_no ) );
			if ( ! $exists ) {
				return $order_no;
			}
		}
		return 'LT' . gmdate( 'ymdHis' ) . strtoupper( substr( bin2hex( random_bytes( 4 ) ), 0, 6 ) );
	}

	public static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? trim( $_SERVER['REMOTE_ADDR'] ) : '';
		if ( '' === $ip || false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		return mb_substr( $ip, 0, 64 );
	}

	public static function resolve_buyer( array $buyer ): array|\WP_Error {
		$current   = get_current_user_id();
		$requested = isset( $buyer['user_id'] ) ? (int) $buyer['user_id'] : 0;
		if ( $requested > 0 ) {
			if ( $current <= 0 || $requested !== $current ) {
				return new \WP_Error( 'invalid_user', '用户信息无效。' );
			}
			$uid = $current;
		} else {
			$uid = $current > 0 ? $current : 0;
		}
		$name  = isset( $buyer['name'] ) && is_scalar( $buyer['name'] ) ? sanitize_text_field( (string) $buyer['name'] ) : '';
		$email = isset( $buyer['email'] ) && is_scalar( $buyer['email'] ) ? sanitize_email( trim( (string) $buyer['email'] ) ) : '';
		$phone = isset( $buyer['phone'] ) && is_scalar( $buyer['phone'] ) ? sanitize_text_field( (string) $buyer['phone'] ) : '';
		if ( $uid > 0 ) {
			$user = get_userdata( $uid );
			if ( $user ) {
				if ( '' === $name ) {
					$name = (string) $user->display_name;
				}
				if ( '' === $email ) {
					$email = (string) $user->user_email;
				}
				if ( '' === $phone ) {
					$phone = (string) get_user_meta( $uid, 'lt_phone', true );
				}
			}
		}
		return [
			'user_id' => $uid,
			'name'    => mb_substr( $name, 0, 100 ),
			'email'   => mb_substr( $email, 0, 190 ),
			'phone'   => mb_substr( $phone, 0, 32 ),
		];
	}

	public static function anonymous_error( int $uid ): ?\WP_Error {
		if ( $uid <= 0 && '1' !== self::setting( 'commerce_anonymous', '1' ) ) {
			return new \WP_Error( 'login_required', '当前仅支持登录用户购买，请先登录。' );
		}
		return null;
	}

	public static function group_discount( int $user_id ): int {
		if ( class_exists( '\Litheme\Commerce\Groups' ) && is_callable( [ '\Litheme\Commerce\Groups', 'discount_rate' ] ) ) {
			return max( 1, min( 100, (int) \Litheme\Commerce\Groups::discount_rate( $user_id ) ) );
		}
		return 100;
	}

	public static function order_expiry(): string {
		$minutes = max( 1, (int) self::setting( 'commerce_order_expire', '30' ) );
		return gmdate( 'Y-m-d H:i:s', time() + $minutes * 60 );
	}

	public static function insert_order_data( array $data ): int {
		global $wpdb;
		$formats = [];
		foreach ( array_keys( $data ) as $key ) {
			$formats[] = self::ORDER_FORMATS[ $key ] ?? '%s';
		}
		$inserted = $wpdb->insert( self::table(), $data, $formats );
		if ( false === $inserted ) {
			throw new \RuntimeException( '订单写入失败。' );
		}
		return (int) $wpdb->insert_id;
	}
}
