<?php
namespace Litheme\Commerce;

use Litheme\Saas\Workspaces;

use Litheme\Commerce\Orders\Creation;
use Litheme\Commerce\Orders\Fulfillment;
use Litheme\Commerce\Orders\OrderRepository;
use Litheme\Commerce\Orders\Support;

defined( 'ABSPATH' ) || exit;

/** 内部错误包装器，用于在保留 WP_Error 的同时回滚事务。 */
final class OrdersRollback extends \RuntimeException {
	public \WP_Error $error;

	public function __construct( \WP_Error $error ) {
		parent::__construct( $error->get_error_message() );
		$this->error = $error;
	}
}

/** 订单：创建、支付履约、取消与过期处理。 */
final class Orders {
	private const ENTITLEMENT_TYPES = [ 'read', 'copy', 'download', 'block' ];

	private const ORDER_FORMATS = [
		'order_no'        => '%s',
		'user_id'         => '%d',
		'access_key'      => '%s',
		'buyer_name'      => '%s',
		'buyer_email'     => '%s',
		'buyer_phone'     => '%s',
		'item_type'       => '%s',
		'item_id'         => '%d',
		'item_key'        => '%s',
		'title'           => '%s',
		'quantity'        => '%d',
		'unit_amount'     => '%d',
		'amount'          => '%d',
		'discount_amount' => '%d',
		'payable_amount'  => '%d',
		'paid_amount'     => '%d',
		'currency'        => '%s',
		'status'          => '%s',
		'fulfillment'     => '%s',
		'gateway'         => '%s',
		'gateway_txn'     => '%s',
		'meta'            => '%s',
		'ip'              => '%s',
		'created_at'      => '%s',
		'expires_at'      => '%s',
		'updated_at'      => '%s',
	];

	private static bool $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		add_action( 'init', [ self::class, 'maybe_expire_pending' ], 20 );
	}

	public static function maybe_expire_pending(): void {
		if ( get_transient( 'lt_orders_expire_lock' ) ) {
			return;
		}
		set_transient( 'lt_orders_expire_lock', 1, 60 );
		self::expire_pending();
	}

	public static function expire_pending(): int {
		global $wpdb;
		$ids = OrderRepository::expired_pending_ids( Db::now() );
		$count = 0;
		foreach ( $ids ?: [] as $id ) {
			$result = Fulfillment::cancel( (int) $id, 0 );
			if ( ! is_wp_error( $result ) ) {
				++$count;
			}
		}
		return $count;
	}

	public static function expire_pending_now(): int {
		return self::expire_pending();
	}

	public static function get( int $id ): ?array {
		return OrderRepository::find( $id );
	}

	public static function get_by_no( string $order_no ): ?array {
		return OrderRepository::find_by_no( $order_no );
	}

	public static function find_for_user( string $order_no, int $user_id ): ?array {
		return OrderRepository::find_for_user( $order_no, $user_id );
	}

	public static function for_user( int $user_id, int $limit = 10, int $offset = 0 ): array {
		return OrderRepository::for_user( $user_id, $limit, $offset );
	}

	public static function count_for_user( int $user_id ): int {
		return OrderRepository::count_for_user( $user_id );
	}

	public static function recent( int $limit = 20, int $offset = 0, string $status = '', string $search = '' ): array {
		return OrderRepository::recent( $limit, $offset, $status, $search );
	}

	public static function count_recent( string $status = '', string $search = '' ): array {
		return OrderRepository::count_recent( $status, $search );
	}

	public static function delivered_cards( int $order_id ): array {
		return OrderRepository::delivered_cards( $order_id );
	}

	public static function checkout_url( array $order ): string {
		return add_query_arg(
			[
				'lt_checkout' => isset( $order['order_no'] ) ? (string) $order['order_no'] : '',
				'key'         => isset( $order['access_key'] ) ? (string) $order['access_key'] : '',
			],
			home_url( '/' )
		);
	}

	public static function success_url( array $order ): string {
		return add_query_arg(
			[
				'lt_order' => isset( $order['order_no'] ) ? (string) $order['order_no'] : '',
				'key'      => isset( $order['access_key'] ) ? (string) $order['access_key'] : '',
			],
			home_url( '/' )
		);
	}

	public static function status_label( string $status ): string {
		$labels = [
			'pending'   => '待支付',
			'paid'      => '已支付',
			'cancelled' => '已取消',
			'refunded'  => '已退款',
		];
		return $labels[ $status ] ?? '未知状态';
	}

	public static function fulfillment_label( string $fulfillment ): string {
		$labels = [
			'none'    => '未履约',
			'pending' => '待履约',
			'done'    => '已履约',
			'failed'  => '履约失败',
		];
		return $labels[ $fulfillment ] ?? '未知状态';
	}


	public static function create_card_order( int $product_id, int $quantity, array $buyer = [], string $gateway = '' ): array|\WP_Error {
		return Creation::create_card_order( $product_id, $quantity, $buyer, $gateway );
	}

	public static function create_membership_order( int $plan_id, array $buyer = [], string $gateway = '' ): array|\WP_Error {
		return Creation::create_membership_order( $plan_id, $buyer, $gateway );
	}

	public static function create_entitlement_order( string $type, int $post_id, string $item_key, string $title, int $unit_amount, array $buyer = [], string $gateway = '' ): array|\WP_Error {
		return Creation::create_entitlement_order( $type, $post_id, $item_key, $title, $unit_amount, $buyer, $gateway );
	}

	public static function create_landing_order( int $landing_id, string $node_id, string $title, int $unit_amount, int $quantity = 1, array $buyer = [], array $meta = [], string $currency = 'CNY' ): array|\WP_Error {
		return Creation::create_landing_order( $landing_id, $node_id, $title, $unit_amount, $quantity, $buyer, $meta, $currency );
	}

	public static function mark_paid( string $order_no, string $gateway, string $txn_id, int $paid_amount, array $meta = [] ): array|\WP_Error {
		return Fulfillment::mark_paid( $order_no, $gateway, $txn_id, $paid_amount, $meta );
	}

	public static function cancel( int $id_or_no, int $user_id = 0 ): array|\WP_Error {
		return Fulfillment::cancel( $id_or_no, $user_id );
	}

	public static function mark_refunded( int $order_id, string $reason = '' ): array|\WP_Error {
		return Fulfillment::mark_refunded( $order_id, $reason );
	}

	public static function refresh_meta( int $order_id, array $meta ): void {
		Fulfillment::refresh_meta( $order_id, $meta );
	}

	public static function deliver_pack( int $id, array $paid ): void {
		Fulfillment::deliver_pack( $id, $paid );
	}

}
