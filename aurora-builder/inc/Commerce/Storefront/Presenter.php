<?php
namespace Litheme\Commerce\Storefront;

use Litheme\Commerce\Gateways\Manager;
use Litheme\Commerce\Money;
use Litheme\Commerce\Orders;

defined( 'ABSPATH' ) || exit;

/** 商城前台的纯呈现辅助：订单、商品、会员方案、导航与标签/图标/时间格式化。 */
final class Presenter {
	public static function present_order( array $order ): array {
		$num = static fn( string $key ): int => (int) ( $order[ $key ] ?? 0 );
		$o   = [
			'id'              => $num( 'id' ),
			'order_no'        => (string) ( $order['order_no'] ?? '' ),
			'access_key'      => (string) ( $order['access_key'] ?? '' ),
			'user_id'         => $num( 'user_id' ),
			'buyer_name'      => (string) ( $order['buyer_name'] ?? '' ),
			'buyer_email'     => (string) ( $order['buyer_email'] ?? '' ),
			'item_type'       => (string) ( $order['item_type'] ?? '' ),
			'item_id'         => $num( 'item_id' ),
			'item_key'        => (string) ( $order['item_key'] ?? '' ),
			'title'           => (string) ( $order['title'] ?? '' ),
			'quantity'        => max( 1, $num( 'quantity' ) ),
			'unit_amount'     => $num( 'unit_amount' ),
			'amount'          => $num( 'amount' ),
			'discount_amount' => $num( 'discount_amount' ),
			'payable_amount'  => $num( 'payable_amount' ),
			'paid_amount'     => $num( 'paid_amount' ),
			'status'          => (string) ( $order['status'] ?? 'pending' ),
			'fulfillment'     => (string) ( $order['fulfillment'] ?? 'none' ),
			'gateway'         => (string) ( $order['gateway'] ?? '' ),
			'created_at'      => (string) ( $order['created_at'] ?? '' ),
			'paid_at'         => (string) ( $order['paid_at'] ?? '' ),
			'expires_at'      => (string) ( $order['expires_at'] ?? '' ),
		];
		$o['unit_text']        = Money::format( $o['unit_amount'] );
		$o['amount_text']      = Money::format( $o['amount'] );
		$o['discount_text']    = Money::format( $o['discount_amount'] );
		$o['payable_text']     = Money::format( $o['payable_amount'] );
		$o['paid_text']        = Money::format( $o['paid_amount'] );
		$o['status_label']     = self::status_label( $o['status'] );
		$o['fulfillment_label'] = self::fulfillment_label( $o['fulfillment'] );
		$o['gateway_label']    = self::gateway_label( $o['gateway'] );
		$o['created_local']    = self::local_time( $o['created_at'] );
		$o['paid_local']       = self::local_time( $o['paid_at'] );
		$o['expires_local']    = self::local_time( $o['expires_at'] );
		$expires_ts            = $o['expires_at'] !== '' ? strtotime( $o['expires_at'] . ' UTC' ) : false;
		$o['expired']          = 'pending' === $o['status'] && $expires_ts && $expires_ts <= time();
		$o['is_guest']         = 0 === $o['user_id'];
		return $o;
	}

	public static function present_product( array $product, int $stock, bool $with_html ): array {
		$id          = (int) ( $product['id'] ?? 0 );
		$price       = (int) ( $product['price'] ?? 0 );
		$original    = (int) ( $product['original_price'] ?? 0 );
		$delivery    = (string) ( $product['delivery_type'] ?? 'cards' ) === 'content' ? 'content' : 'cards';
		$max         = max( 1, (int) ( $product['max_per_order'] ?? 10 ) );
		$description = (string) ( $product['description'] ?? '' );
		$excerpt     = wp_trim_words( wp_strip_all_tags( $description ), 30, '…' );
		if ( $excerpt === '' ) {
			$excerpt = (string) ( $product['subtitle'] ?? '' );
		}
		$sold_out  = 0 === $stock;
		$max_qty   = $stock > 0 ? min( $max, $stock ) : $max;
		return [
			'id'              => $id,
			'title'           => (string) ( $product['title'] ?? '未命名商品' ),
			'subtitle'        => (string) ( $product['subtitle'] ?? '' ),
			'excerpt'         => $excerpt,
			'cover'           => (string) ( $product['cover'] ?? '' ),
			'price'           => $price,
			'price_text'      => Money::format( $price ),
			'original_price'  => $original,
			'original_text'   => $original > $price ? Money::format( $original ) : '',
			'delivery_type'   => $delivery,
			'delivery_label'  => 'content' === $delivery ? '内容交付' : '自动发卡',
			'delivery_note'   => 'content' === $delivery
				? '付款成功后即可在订单页查看交付内容。'
				: '付款成功后系统自动发放卡密，可在订单页随时查看。',
			'stock'           => $stock,
			'stock_text'      => -1 === $stock ? '库存充足' : ( $stock > 0 ? '剩余 ' . $stock . ' 件' : '已售罄' ),
			'sales'           => (int) ( $product['sales'] ?? 0 ),
			'max_per_order'   => $max,
			'max_qty'         => max( 1, $max_qty ),
			'sold_out'        => $sold_out,
			'buyable'         => ! $sold_out,
			'url'             => Urls::product_url( $id ),
			'description_html' => $with_html ? wp_kses_post( wpautop( $description ) ) : '',
		];
	}

	public static function present_plan( array $plan ): array {
		$id       = (int) ( $plan['id'] ?? 0 );
		$price    = (int) ( $plan['price'] ?? 0 );
		$original = (int) ( $plan['original_price'] ?? 0 );
		$features = [];
		if ( isset( $plan['feature_list'] ) && is_array( $plan['feature_list'] ) ) {
			foreach ( $plan['feature_list'] as $line ) {
				if ( is_scalar( $line ) ) {
					$line = trim( sanitize_text_field( (string) $line ) );
					if ( $line !== '' ) {
						$features[] = $line;
					}
				}
			}
		}
		if ( ! $features && isset( $plan['features'] ) ) {
			$lines = is_array( $plan['features'] ) ? $plan['features'] : preg_split( '/\r\n|\r|\n/', (string) $plan['features'] );
			foreach ( (array) $lines as $line ) {
				if ( is_scalar( $line ) ) {
					$line = trim( sanitize_text_field( (string) $line ) );
					if ( $line !== '' ) {
						$features[] = $line;
					}
				}
			}
		}
		$rate     = max( 1, min( 100, (int) ( $plan['discount_rate'] ?? 100 ) ) );
		$discount = '';
		if ( $rate < 100 ) {
			$discount = rtrim( rtrim( number_format( $rate / 10, 1, '.', '' ), '0' ), '.' ) . ' 折';
		}
		$days = max( 1, (int) ( $plan['duration_days'] ?? 30 ) );
		return [
			'id'             => $id,
			'title'          => (string) ( $plan['title'] ?? '会员方案' ),
			'subtitle'       => (string) ( $plan['subtitle'] ?? '' ),
			'description'    => trim( wp_strip_all_tags( (string) ( $plan['description'] ?? '' ) ) ),
			'badge'          => trim( sanitize_text_field( (string) ( $plan['badge'] ?? '' ) ) ),
			'price'          => $price,
			'price_text'     => Money::format( $price ),
			'original_text'  => $original > $price ? Money::format( $original ) : '',
			'duration_days'  => $days,
			'duration_label' => $days . ' 天',
			'features'       => array_slice( $features, 0, 12 ),
			'discount_rate'  => $rate,
			'discount_label' => $discount,
		];
	}

	public static function shop_nav( string $active, string $return_url ): array {
		$logged      = is_user_logged_in();
		$orders_url  = $logged ? ( Urls::account_url( 'orders' ) ?: admin_url( 'profile.php' ) ) : Urls::lookup_url();
		$account_url = $logged ? ( Urls::account_url( 'profile' ) ?: admin_url( 'profile.php' ) ) : Urls::login_url( $return_url );
		return [
			'active'        => $active,
			'logged_in'     => $logged,
			'items'         => [
				[ 'key' => 'shop', 'label' => '全部商品', 'url' => Urls::shop_url(), 'current' => 'shop' === $active ],
				[ 'key' => 'orders', 'label' => '我的订单', 'url' => $orders_url, 'current' => 'orders' === $active ],
			],
			'account_url'   => $account_url,
			'account_label' => $logged ? '用户中心' : '登录 / 注册',
		];
	}

	public static function status_label( string $status ): string {
		if ( class_exists( Orders::class ) && method_exists( Orders::class, 'status_label' ) ) {
			try {
				$label = Orders::status_label( $status );
				if ( is_string( $label ) && $label !== '' ) {
					return $label;
				}
			} catch ( \Throwable $e ) {
				// 使用下方的内置回退值。
			}
		}
		$map = [ 'pending' => '待支付', 'paid' => '已支付', 'cancelled' => '已取消', 'refunded' => '已退款' ];
		return $map[ $status ] ?? $status;
	}

	public static function fulfillment_label( string $fulfillment ): string {
		if ( class_exists( Orders::class ) && method_exists( Orders::class, 'fulfillment_label' ) ) {
			try {
				$label = Orders::fulfillment_label( $fulfillment );
				if ( is_string( $label ) && $label !== '' ) {
					return $label;
				}
			} catch ( \Throwable $e ) {
				// 使用下方的内置回退值。
			}
		}
		$map = [ 'none' => '未开始', 'pending' => '待发放', 'done' => '已发放', 'failed' => '发放失败' ];
		return $map[ $fulfillment ] ?? $fulfillment;
	}

	public static function gateway_label( string $gateway ): string {
		if ( $gateway === '' ) {
			return '—';
		}
		// 优先使用支付网关自身的标签，以保证收银台和订单页显示一致。
		if ( class_exists( Manager::class ) && method_exists( Manager::class, 'get' ) ) {
			try {
				$gw = Manager::get( $gateway );
				if ( is_object( $gw ) && method_exists( $gw, 'label' ) ) {
					$label = $gw->label();
					if ( is_string( $label ) && $label !== '' ) {
						return $label;
					}
				}
			} catch ( \Throwable $e ) {
				// 回退到下方的内置标签映射。
			}
		}
		$map = [
			'wallet'          => '余额支付',
			'wechat'          => '微信支付',
			'alipay'          => '支付宝',
			'hupijiao_wechat' => '微信支付（虎皮椒）',
			'hupijiao_alipay' => '支付宝（虎皮椒）',
			'epay'            => '易支付',
			'paypal'          => 'PayPal',
		];
		return $map[ $gateway ] ?? $gateway;
	}

	public static function gateway_icon( string $id, string $type ): string {
		$map = [
			'wallet'          => 'wallet',
			'wechat'          => 'qr-code',
			'alipay'          => 'smartphone',
			'hupijiao_wechat' => 'qr-code',
			'hupijiao_alipay' => 'smartphone',
			'epay'            => 'credit-card',
			'paypal'          => 'globe',
		];
		return $map[ $id ] ?? ( 'wallet' === $type ? 'wallet' : 'credit-card' );
	}

	public static function local_time( string $utc ): string {
		if ( $utc === '' || str_starts_with( $utc, '0000-00-00' ) ) {
			return '';
		}
		$ts = strtotime( $utc . ' UTC' );
		if ( ! $ts ) {
			return '';
		}
		return wp_date( 'Y-m-d H:i', $ts );
	}
}
