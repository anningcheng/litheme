<?php
/**
 * Landing Page In-Page Checkout Orders & Creator Wallet Settlements.
 *
 * Bridges Landing Page CheckoutEmbed modules directly onto the host site's
 * enabled Commerce payment gateways (WeChat, Alipay, Hupijiao, Epay, PayPal,
 * Stripe, Wallet), computes platform commission by membership tier, and
 * credits net creator income atomically into Commerce\Wallet for withdrawal.
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use Litheme\Commerce\Db;
use Litheme\Commerce\Gateways\Manager as GatewayManager;
use Litheme\Commerce\Money;
use Litheme\Commerce\Orders;
use Litheme\Commerce\Wallet;
use Litheme\Core\Account;
use Litheme\Core\Notifications;
use Litheme\Core\Settings;
use Litheme\Core\Tree;
use Litheme\Modules\Conversion\CheckoutEmbedModule;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Settlements {

	public static function boot(): void {
		// Disabling new checkouts must not strand payments or refunds for existing orders.
		add_action( 'lt_order_paid', array( self::class, 'on_order_paid' ), 10, 2 );
		add_action( 'lt_order_paid', array( self::class, 'send_receipt' ), 20, 2 );
		add_action( 'lt_order_refunded', array( self::class, 'on_order_refunded' ), 10, 3 );
		if ( ! Config::enabled() ) {
			return;
		}
		add_action( 'init', array( self::class, 'maybe_settle_due' ), 22 );
	}

	/**
	 * Public list of currently enabled host-site payment gateways.
	 */
	public static function available_payment_methods(): array {
		$enabled = Config::payments_enabled();
		$methods = array();
		if ( $enabled && class_exists( GatewayManager::class ) ) {
			$methods = GatewayManager::available( is_user_logged_in() );
		}
		$any_configured = $enabled && class_exists( GatewayManager::class ) && ! empty( GatewayManager::available( true ) );
		return array(
			'enabled'        => $enabled,
			'anyConfigured'  => $any_configured,
			'usdRate'        => self::usd_exchange_rate(),
			'methods'        => $methods,
			'allowAnonymous' => '1' === (string) Settings::get( 'commerce_anonymous', '1' ),
		);
	}

	/**
	 * Create a standard Commerce order for a CheckoutEmbed module on a published landing page.
	 * Price and delivery details are ALWAYS loaded from the server-side module tree (never trusted from client).
	 *
	 * @return array|WP_Error
	 */
	public static function create_public_order( array $payload ): array|WP_Error {
		if ( ! Config::enabled() || ! Config::payments_enabled() ) {
			return new WP_Error( 'lt_payments_disabled', '当前站点暂未开放落地页收款功能。', array( 'status' => 403 ) );
		}
		if ( ! class_exists( Orders::class ) || ! class_exists( GatewayManager::class ) ) {
			return new WP_Error( 'lt_commerce_unavailable', '站内商城支付模块未就绪。', array( 'status' => 503 ) );
		}
		if ( empty( GatewayManager::available( true ) ) ) {
			return new WP_Error( 'lt_no_gateways', '站点管理员尚未在后台「主题设置 → 支付方式」中开通任何收款通道。', array( 'status' => 503 ) );
		}

		foreach ( array( 'nodeId', 'locale', 'variantKey', 'buyerName', 'buyerPhone', 'buyerEmail', 'couponCode' ) as $field ) {
			if ( array_key_exists( $field, $payload ) && ! is_string( $payload[ $field ] ) ) {
				return new WP_Error( 'lt_invalid_checkout', '收款参数格式错误。', array( 'status' => 400 ) );
			}
		}
		$payload   += array( 'landingId' => 0, 'nodeId' => '', 'skuIndex' => 0, 'quantity' => 1 );
		$landing_id = $payload['landingId'];
		$node_id    = $payload['nodeId'];
		$sku_index  = $payload['skuIndex'];
		$quantity   = $payload['quantity'];
		if ( ! is_int( $landing_id ) || $landing_id <= 0 || ! preg_match( '/^[A-Za-z0-9_-]{1,80}$/D', $node_id ) ) {
			return new WP_Error( 'lt_invalid_checkout', '无效的收款商品标识。', array( 'status' => 400 ) );
		}
		if ( ! is_int( $sku_index ) || $sku_index < 0 || $sku_index > 2 || ! is_int( $quantity ) || $quantity < 1 || $quantity > 99 ) {
			return new WP_Error( 'lt_invalid_sku', '无效的套餐或数量。', array( 'status' => 400 ) );
		}

		$landing = Landings::get( $landing_id );
		if ( ! $landing || ! Landings::is_live( $landing ) ) {
			return new WP_Error( 'lt_landing_unavailable', '活动尚未开始或已结束，暂不可下单。', array( 'status' => 404 ) );
		}

		$locale      = $payload['locale'] ?? $landing['defaultLocale'];
		$variant_key = $payload['variantKey'] ?? 'A';
		if ( ! preg_match( '/^[a-z]{2}(?:-[A-Z]{2})?$/D', $locale ) || ! preg_match( '/^[A-E]$/D', $variant_key ) ) {
			return new WP_Error( 'lt_invalid_checkout', '无效的页面版本。', array( 'status' => 400 ) );
		}

		// The editable tree can contain unreviewed changes or differ from a rolled-back release.
		$publisher_id = 0;
		$tree = StaticCompiler::published_tree( $landing, $locale, $variant_key, $publisher_id );
		if ( null === $tree ) {
			return new WP_Error( 'lt_checkout_release_missing', '当前版本缺少收款配置，请刷新页面或联系创作者重新发布。', array( 'status' => 409 ) );
		}
		$node = Tree::find_raw_node( $tree, $node_id )['node'] ?? null;
		if ( 'checkout-embed' !== ( $node['type'] ?? '' ) ) {
			return new WP_Error( 'lt_checkout_node_not_found', '未找到对应的收款商品配置。', array( 'status' => 404 ) );
		}

		$s = is_array( $node['settings'] ?? null ) ? $node['settings'] : array();
		if ( 'external' === (string) ( $s['payMode'] ?? 'platform' ) ) {
			return new WP_Error( 'lt_external_checkout', '该商品使用外部收款链接。', array( 'status' => 400 ) );
		}

		$skus = $s['skus'] ?? array();
		$sku  = $skus ? ( $skus[ $sku_index ] ?? null ) : ( 0 === $sku_index ? array( 'price' => $s['price'] ?? '' ) : null );
		if ( ! $sku ) {
			return new WP_Error( 'lt_invalid_sku', '所选套餐不存在。', array( 'status' => 400 ) );
		}
		$deadline = CheckoutEmbedModule::deadline( $sku );
		if ( $deadline && $deadline <= time() ) {
			return new WP_Error( 'lt_sale_ended', '该套餐已停售。', array( 'status' => 409 ) );
		}
		$currency = 'USD' === ( $s['currency'] ?? 'CNY' ) ? 'USD' : 'CNY';
		$price    = Money::parse( $sku['price'] );
		if ( ! $price ) {
			return new WP_Error( 'lt_invalid_price', '该商品未配置有效价格，无法下单。', array( 'status' => 400 ) );
		}

		$cny_cents = $price;
		$title     = mb_substr( trim( (string) ( $s['title'] ?? $landing['name'] ) ), 0, 120 );
		if ( $skus ) {
			$title .= ' · ' . mb_substr( $sku['title'], 0, 46 );
		}
		if ( 'USD' === $currency ) {
			$rate = Money::parse( self::usd_exchange_rate() );
			if ( ! $rate || $rate > 10000 ) {
				return new WP_Error( 'lt_invalid_rate', '请联系站长检查美元换算汇率。', array( 'status' => 503 ) );
			}
			$cny_cents = max( 1, intdiv( $price * $rate + 50, 100 ) );
			$title    .= ' ($' . Money::plain( $price ) . ')';
		}

		$coupon  = trim( $payload['couponCode'] ?? '' );
		$percent = 0;
		if ( '' !== $coupon ) {
			if ( ! preg_match( '/^[A-Za-z0-9_-]{1,32}$/D', $coupon ) || $coupon !== ( $s['couponCode'] ?? '' ) ) {
				return new WP_Error( 'lt_invalid_coupon', '优惠码无效，请核对后重试。', array( 'status' => 400 ) );
			}
			$percent = (int) $s['couponPercent'];
		}

		$buyer = array(
			'name'  => mb_substr( sanitize_text_field( (string) ( $payload['buyerName'] ?? '' ) ), 0, 100 ),
			'email' => trim( $payload['buyerEmail'] ?? '' ),
			'phone' => mb_substr( sanitize_text_field( (string) ( $payload['buyerPhone'] ?? '' ) ), 0, 32 ),
		);
		if ( is_user_logged_in() ) {
			$u                = wp_get_current_user();
			$buyer['user_id'] = (int) $u->ID;
			if ( '' === $buyer['email'] ) {
				$buyer['email'] = (string) $u->user_email;
			}
			if ( '' === $buyer['name'] ) {
				$buyer['name'] = (string) $u->display_name;
			}
		} else {
			if ( '1' !== (string) Settings::get( 'commerce_anonymous', '1' ) ) {
				return new WP_Error(
					'lt_login_required',
					'请先登录账号后再下单支付。',
					array( 'status' => 401, 'loginUrl' => Account::entry_url( $landing['publicUrl'] ) )
				);
			}
		}
		if ( strlen( $buyer['email'] ) > 190 || ! is_email( $buyer['email'] ) || sanitize_email( $buyer['email'] ) !== $buyer['email'] ) {
			return new WP_Error( 'lt_buyer_email_required', '请填写有效的联系邮箱，用于接收订单凭证与交付内容。', array( 'status' => 400 ) );
		}

		$ws         = Workspaces::get( (int) $landing['workspaceId'] );
		$creator_id = $ws ? (int) $ws['ownerUserId'] : 0;
		if ( $creator_id <= 0 || 'active' !== $ws['status'] ) {
			return new WP_Error( 'lt_landing_unavailable', '当前商品暂不可购买。', array( 'status' => 409 ) );
		}
		$card_id = (int) ( $s['cardProductId'] ?? 0 );
		// Inventory belongs to the host site. Neither a tenant approved by an admin
		// nor a non-admin editor in the site's workspace can grant access on their own.
		if ( $card_id && ( ! user_can( $creator_id, 'manage_options' ) || ! user_can( $publisher_id, 'manage_options' ) ) ) {
			return new WP_Error( 'lt_invalid_card_pool', '该卡密商品尚未获授权，请联系站长。', array( 'status' => 403 ) );
		}
		$commission = QuotaGuard::commission_rate_for_user( $creator_id );

		$meta = array(
			'landing_id'        => $landing_id,
			'workspace_id'      => (int) $landing['workspaceId'],
			'creator_user_id'   => $creator_id,
			'node_id'           => $node_id,
			'release_id'        => (int) $landing['activeReleaseId'],
			'sku_index'         => $sku_index,
			'sku_stock'         => (int) ( $sku['stock'] ?? -1 ),
			'sale_deadline'     => $deadline,
			'coupon_percent'    => $percent,
			'card_product_id'   => $card_id,
			'locale'            => $locale,
			'variant_key'       => $variant_key,
			'commission_rate'   => $commission,
			'original_currency' => $currency,
			'original_cents'    => $price,
			'landing_url'       => $landing['publicUrl'],
			'delivery_content'  => mb_substr( sanitize_textarea_field( (string) ( $s['deliveryContent'] ?? '' ) ), 0, 4000 ),
			'delivery_url'      => esc_url_raw( (string) ( $s['deliveryUrl'] ?? '' ), array( 'https', 'http' ) ),
		);

		$order = Orders::create_landing_order( $landing_id, $node_id, $title, $cny_cents, $quantity, $buyer, $meta, 'CNY' );
		if ( is_wp_error( $order ) ) {
			return $order;
		}

		return array(
			'ok'            => true,
			'orderId'       => (int) $order['id'],
			'orderNo'       => (string) $order['order_no'],
			'payableAmount' => (int) $order['payable_amount'],
			'payableLabel'  => Money::format( (int) $order['payable_amount'] ),
			'checkoutUrl'   => Orders::checkout_url( $order ),
			'orderUrl'      => Orders::success_url( $order ),
		);
	}

	/** The payment transition emits lt_order_paid once, after the order and its cards are committed. */
	public static function send_receipt( int $order_id, array $order ): void {
		if ( 'landing' !== $order['item_type'] || 'paid' !== $order['status'] || ! is_email( $order['buyer_email'] ) ) {
			return;
		}
		$meta = $order['meta'];
		$en   = str_starts_with( $meta['locale'] ?? '', 'en' );
		$subject = ( $en ? 'Payment received · Order ' : '支付成功 · 订单 ' ) . $order['order_no'];
		$body = '<h2>' . esc_html( $subject ) . '</h2><p>' . esc_html( $order['title'] ) . ' × ' . (int) $order['quantity']
			. ' · ' . esc_html( Money::format( (int) $order['paid_amount'] ) ) . '</p>';
		if ( 'failed' === $order['fulfillment'] ) {
			$body .= '<p>' . ( $en ? 'Automatic delivery failed. Please contact support with your order number.' : '自动交付未完成，请凭订单号联系站长处理。' ) . '</p>';
		} else {
			if ( '' !== ( $meta['delivery_content'] ?? '' ) ) {
				$body .= '<p>' . nl2br( esc_html( $meta['delivery_content'] ) ) . '</p>';
			}
			$url = esc_url( $meta['delivery_url'] ?? '', array( 'https', 'http' ) );
			if ( $url ) {
				$body .= '<p><a href="' . $url . '">' . ( $en ? 'Download / Access purchase' : '获取已购内容' ) . '</a></p>';
			}
		}
		// Keep card credentials on the authorized order page, out of mail bodies and mail logs.
		$body .= '<p><a href="' . esc_url( Orders::success_url( $order ) ) . '">'
			. ( $en ? 'View order and delivery' : '查看订单及交付信息' ) . '</a></p>';
		try {
			$sent = wp_mail( $order['buyer_email'], $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
		} catch ( \Throwable $e ) {
			// A mail plugin failure must not make a committed wallet payment appear to have failed.
			$sent = false;
		}
		Orders::refresh_meta( $order_id, array( 'delivery_email_status' => $sent ? 'sent' : 'failed' ) );
	}

	/**
	 * Handle paid landing orders: create settlement record & credit creator wallet (immediately or after T+N hold).
	 */
	public static function on_order_paid( int $order_id, array $order ): void {
		if ( 'landing' !== (string) ( $order['item_type'] ?? '' ) ) {
			return;
		}
		global $wpdb;
		$meta       = is_array( $order['meta'] ?? null ) ? $order['meta'] : array();
		$landing_id = (int) ( $meta['landing_id'] ?? $order['item_id'] ?? 0 );
		$ws_id      = (int) ( $meta['workspace_id'] ?? 0 );
		$creator_id = (int) ( $meta['creator_user_id'] ?? 0 );
		$gross      = (int) ( $order['paid_amount'] ?? $order['payable_amount'] ?? 0 );
		if ( $creator_id <= 0 || $gross <= 0 ) {
			return;
		}

		$rate = isset( $meta['commission_rate'] )
			? max( 0, min( 80, (int) $meta['commission_rate'] ) )
			: QuotaGuard::commission_rate_for_user( $creator_id );
		$fee  = intdiv( $gross * $rate + 50, 100 );
		$net  = max( 0, $gross - $fee );

		$hold_days = max( 0, min( 30, (int) Config::setting( 'saas_settle_days', 0 ) ) );
		$now       = Config::now();
		$settle_at = $hold_days > 0 ? gmdate( 'Y-m-d H:i:s', time() + $hold_days * DAY_IN_SECONDS ) : $now;

		$tbl    = Config::table( 'settlements' );
		$orders = Db::table( 'orders' );
		$insert = $wpdb->prepare(
				"INSERT INTO {$tbl}
				 (order_id, order_no, landing_id, workspace_id, creator_user_id, gross_amount, platform_fee, net_amount, commission_rate, currency, status, settle_at, created_at)
				 VALUES (%d, %s, %d, %d, %d, %d, %d, %d, %d, %s, 'pending', %s, %s)
				 ON DUPLICATE KEY UPDATE order_id = order_id",
				$order_id,
				(string) ( $order['order_no'] ?? '' ),
				$landing_id,
				$ws_id,
				$creator_id,
				$gross,
				$fee,
				$net,
				$rate,
				(string) ( $order['currency'] ?? 'CNY' ),
				$settle_at,
				$now
		);
		$created = Db::tx( static function () use ( $wpdb, $orders, $order_id, $insert ) {
			$status = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$orders} WHERE id = %d FOR UPDATE", $order_id ) );
			return 'paid' === $status ? $wpdb->query( $insert ) : 0;
		} );
		if ( ! $created ) {
			if ( false === $created ) {
				error_log( 'Litheme: settlement creation failed for order ' . $order_id );
			}
			return;
		}

		// Attribute conversion to landing page analytics.
		if ( $landing_id > 0 ) {
			Analytics::record_beacon(
				array(
					'landingId'  => $landing_id,
					'variantKey' => (string) ( $meta['variant_key'] ?? 'A' ),
					'locale'     => (string) ( $meta['locale'] ?? 'zh-CN' ),
					'event'      => 'conversion',
					'target'     => 'checkout-embed',
				)
			);
		}

		$sid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tbl} WHERE order_id = %d LIMIT 1", $order_id ) );
		if ( $sid > 0 && 0 === $hold_days ) {
			self::settle_one( $sid );
		}
	}

	public static function maybe_settle_due(): void {
		if ( ! Installer::ready() || get_transient( 'lt_saas_settle_lock' ) ) {
			return;
		}
		set_transient( 'lt_saas_settle_lock', 1, 300 );
		self::settle_due();
	}

	/**
	 * Settle all matured pending creator settlements into Commerce\Wallet.
	 */
	public static function settle_due(): int {
		global $wpdb;
		$tbl = Config::table( 'settlements' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tbl ) ) !== $tbl ) {
			return 0;
		}
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$tbl} WHERE status = 'pending' AND settle_at <= %s ORDER BY id ASC LIMIT 100",
				Config::now()
			)
		);
		$count = 0;
		foreach ( $ids ?: array() as $id ) {
			if ( self::settle_one( (int) $id ) ) {
				++$count;
			}
		}
		return $count;
	}

	public static function settle_one( int $settlement_id ): bool {
		global $wpdb;
		$tbl    = Config::table( 'settlements' );
		$orders = Db::table( 'orders' );
		try {
			// Lock the order first, as in on_order_paid. The wallet write and status must commit together.
			$row = Db::tx( static function () use ( $wpdb, $tbl, $orders, $settlement_id ) {
				$order_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT order_id FROM {$tbl} WHERE id = %d", $settlement_id ) );
				$status   = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$orders} WHERE id = %d FOR UPDATE", $order_id ) );
				$row      = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE id = %d AND status = 'pending' AND settle_at <= %s FOR UPDATE", $settlement_id, Config::now() ) );
				if ( ! $row || ! $status ) {
					return null;
				}
				if ( 'paid' !== $status ) {
					if ( in_array( $status, array( 'refunded', 'cancelled' ), true ) ) {
						$wpdb->update( $tbl, array( 'status' => 'cancelled' ), array( 'id' => $settlement_id ) );
					}
					return null;
				}
				if ( $row->net_amount > 0 ) {
					Db::ensure( Wallet::credit(
						(int) $row->creator_user_id, (int) $row->net_amount, 'landing_income', 'order', $order_id,
						sprintf( '落地页收款收益（订单 %s，平台服务费 %d%%）', $row->order_no, $row->commission_rate ),
						'landing_settle_' . $order_id
					) );
				}
				if ( 1 !== $wpdb->update( $tbl, array( 'status' => 'settled', 'settled_at' => Config::now() ), array( 'id' => $settlement_id, 'status' => 'pending' ) ) ) {
					throw new \RuntimeException( '结算状态写入失败' );
				}
				return $row;
			} );
		} catch ( \RuntimeException $e ) {
			error_log( 'Litheme settlement #' . $settlement_id . ': ' . $e->getMessage() );
			return false;
		}
		if ( $row && $row->net_amount > 0 ) {
			Notifications::send(
				(int) $row->creator_user_id, '落地页收益已入账',
				sprintf( '订单 %s 扣除 %d%% 平台服务费后，净收益 %s 已入账您的站内钱包。', $row->order_no, $row->commission_rate, Money::format( (int) $row->net_amount ) )
			);
		}
		return (bool) $row;
	}

	public static function on_order_refunded( int $order_id, array $order, string $reason = '' ): void {
		if ( 'landing' !== ( $order['item_type'] ?? '' ) || 'refunded' !== ( $order['status'] ?? '' ) ) {
			return;
		}
		self::reverse_settlement( $order_id, $reason );
	}

	/** Also used by the administrator when the creator has replenished a short balance. */
	public static function reverse_settlement( int $order_id, string $reason ): string|WP_Error {
		global $wpdb;
		$tbl    = Config::table( 'settlements' );
		$orders = Db::table( 'orders' );
		try {
			$result = Db::tx( static function () use ( $wpdb, $tbl, $orders, $order_id, $reason ) {
				$order = $wpdb->get_row( $wpdb->prepare( "SELECT status, updated_at FROM {$orders} WHERE id = %d FOR UPDATE", $order_id ) );
				if ( ! $order || 'refunded' !== $order->status ) {
					return new WP_Error( 'lt_not_refunded', '仅已退款订单可冲正。' );
				}
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE order_id = %d FOR UPDATE", $order_id ) );
				if ( ! $row || ! in_array( $row->status, array( 'pending', 'settled', 'clawback_pending' ), true ) ) {
					return new WP_Error( 'lt_no_clawback', '没有需要冲正的分账。' );
				}
				$next = 'cancelled';
				if ( 'pending' !== $row->status && $row->net_amount > 0 ) {
					$debit = Wallet::debit(
						(int) $row->creator_user_id, (int) $row->net_amount, 'landing_refund', 'order', $order_id,
						sprintf( '落地页订单退款扣回（订单 %s%s）', $row->order_no, '' !== $reason ? '，' . $reason : '' ),
						'landing_refund_' . $order_id
					);
					$next = is_wp_error( $debit ) ? 'clawback_pending' : 'reversed';
					if ( is_wp_error( $debit ) && 'insufficient_balance' !== $debit->get_error_code() ) {
						error_log( 'Litheme refund #' . $order_id . ': ' . $debit->get_error_code() );
					}
				}
				if ( $next === $row->status ) {
					return new WP_Error( 'lt_clawback_pending', '扣回未成功，请核对钱包余额及流水。' );
				}
				$fields = array( 'status' => $next );
				// A site may disable SaaS before updating the schema for historical orders.
				if ( Installer::ready() && empty( $row->refunded_at ) ) {
					$fields['refunded_at'] = $order->updated_at;
				}
				if ( 1 !== $wpdb->update( $tbl, $fields, array( 'id' => $row->id, 'status' => $row->status ) ) ) {
					throw new \RuntimeException( '冲正状态写入失败' );
				}
				return array( $row, $next );
			} );
		} catch ( \RuntimeException $e ) {
			error_log( 'Litheme refund #' . $order_id . ': ' . $e->getMessage() );
			return new WP_Error( 'lt_refund_failed', '钱包冲正失败，请核对流水后重新处理。' );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		list( $row, $next ) = $result;
		$text = match ( $next ) {
			'cancelled' => '待结算收益已取消',
			'reversed'  => '已从钱包扣回',
			'clawback_pending' => '尚未扣回，请核对钱包余额并联系管理员补缴，处理前暂停提现',
		};
		Notifications::send(
			(int) $row->creator_user_id, '落地页订单退款',
			sprintf( '订单 %s 已退款，净收益 %s %s。', $row->order_no, Money::format( (int) $row->net_amount ), $text )
		);
		return $next;
	}

	/**
	 * Sum of unresolved refund clawbacks owed by a creator (blocks new withdrawals until cleared).
	 */
	public static function clawback_pending_for_user( int $user_id ): int {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return 0;
		}
		$tbl = Config::table( 'settlements' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tbl ) ) !== $tbl ) {
			return 0;
		}
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COALESCE(SUM(net_amount), 0) FROM {$tbl} WHERE creator_user_id = %d AND status = 'clawback_pending'", $user_id )
		);
	}

	public static function pending_for_user( int $user_id ): int {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return 0;
		}
		$tbl = Config::table( 'settlements' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tbl ) ) !== $tbl ) {
			return 0;
		}
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COALESCE(SUM(net_amount), 0) FROM {$tbl} WHERE creator_user_id = %d AND status = 'pending'", $user_id )
		);
	}

	/** Group by event month in the site's timezone. A later refund must not rewrite the original sale. */
	public static function monthly_statement( int $workspace_id, string $month ): string|WP_Error {
		global $wpdb;
		$start = new \DateTimeImmutable( $month . '-01 00:00:00', wp_timezone() );
		$from  = gmdate( 'Y-m-d H:i:s', $start->getTimestamp() );
		$until = gmdate( 'Y-m-d H:i:s', $start->modify( '+1 month' )->getTimestamp() );
		$tbl   = Config::table( 'settlements' );
		$logs  = Db::table( 'wallet_log' );
		$orders = Db::table( 'orders' );
		// Older settlement rows have no refund timestamp. The refund transition updated the order.
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT landing_id, SUM(sales) AS sales, SUM(gross) AS gross, SUM(fee) AS fee,
			        SUM(refund) AS refund, SUM(fee_refund) AS fee_refund, SUM(debit) AS debit
			 FROM (
			    SELECT landing_id, 1 AS sales, gross_amount AS gross, platform_fee AS fee,
			           0 AS refund, 0 AS fee_refund, 0 AS debit
			    FROM {$tbl} WHERE workspace_id = %d AND created_at >= %s AND created_at < %s
			    UNION ALL
			    SELECT s.landing_id, 0, 0, 0, s.gross_amount, s.platform_fee, 0
			    FROM {$tbl} s INNER JOIN {$orders} o ON o.id = s.order_id
			    WHERE s.workspace_id = %d AND o.status = 'refunded'
			      AND COALESCE(s.refunded_at, o.updated_at) >= %s AND COALESCE(s.refunded_at, o.updated_at) < %s
			    UNION ALL
			    SELECT s.landing_id, 0, 0, 0, 0, 0, -l.amount
			    FROM {$tbl} s INNER JOIN {$logs} l ON l.idempotency = CONCAT('landing_refund_', s.order_id)
			    WHERE s.workspace_id = %d AND l.created_at >= %s AND l.created_at < %s
			 ) events GROUP BY landing_id ORDER BY landing_id",
			$workspace_id, $from, $until, $workspace_id, $from, $until, $workspace_id, $from, $until
		), ARRAY_A );
		if ( $wpdb->last_error ) {
			return new WP_Error( 'lt_statement_error', '读取对账数据失败，请稍后重试。', array( 'status' => 500 ) );
		}
		$totals = array_fill_keys( array( 'sales', 'gross', 'fee', 'refund', 'fee_refund', 'debit' ), 0 );
		foreach ( $rows as $row ) {
			foreach ( $totals as $key => $amount ) {
				$totals[ $key ] += (int) $row[ $key ];
			}
		}
		$rows[] = $totals;
		$csv = "\xEF\xBB\xBF月份,落地页ID,成交笔数,成交额(元),服务费(元),退款额(元),退回服务费(元),净收益(元),钱包实际扣回(元)\r\n";
		foreach ( $rows as $row ) {
			$net = (int) $row['gross'] - (int) $row['fee'] - (int) $row['refund'] + (int) $row['fee_refund'];
			$csv .= implode( ',', array(
				$month, isset( $row['landing_id'] ) ? (int) $row['landing_id'] : '合计', (int) $row['sales'],
				Money::plain( (int) $row['gross'] ), Money::plain( (int) $row['fee'] ),
				Money::plain( (int) $row['refund'] ), Money::plain( (int) $row['fee_refund'] ),
				Money::plain( $net ), Money::plain( (int) $row['debit'] ),
			) ) . "\r\n";
		}
		return $csv;
	}

	/**
	 * Creator earnings & settlement dashboard DTO for the Studio console.
	 */
	public static function overview( int $workspace_id, int $user_id ): array {
		global $wpdb;
		self::settle_due();
		$tbl = Config::table( 'settlements' );
		$ws  = Workspaces::get( $workspace_id );
		$owner_id = $ws ? (int) $ws['ownerUserId'] : $user_id;

		$totals = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(CASE WHEN status IN ('pending', 'settled') THEN gross_amount ELSE 0 END), 0) AS gross,
				        COALESCE(SUM(CASE WHEN status IN ('pending', 'settled') THEN platform_fee ELSE 0 END), 0) AS fee,
				        COALESCE(SUM(CASE WHEN status = 'settled' THEN net_amount ELSE 0 END), 0) AS settled,
				        COALESCE(SUM(CASE WHEN status = 'pending' THEN net_amount ELSE 0 END), 0) AS pending,
				        COUNT(CASE WHEN status IN ('pending', 'settled') THEN 1 END) AS orders
				 FROM {$tbl} WHERE workspace_id = %d",
				$workspace_id
			)
		);

		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$tbl} WHERE workspace_id = %d ORDER BY id DESC LIMIT 50", $workspace_id )
		);
		$landing_names = array();
		foreach ( Landings::options( $workspace_id ) as $opt ) {
			$landing_names[ (int) $opt['id'] ] = (string) $opt['name'];
		}

		$items = array();
		foreach ( $rows ?: array() as $r ) {
			$items[] = array(
				'id'             => (int) $r->id,
				'orderId'        => (int) $r->order_id,
				'orderNo'        => (string) $r->order_no,
				'landingId'      => (int) $r->landing_id,
				'landingName'    => $landing_names[ (int) $r->landing_id ] ?? ( '落地页 #' . (int) $r->landing_id ),
				'grossAmount'    => (int) $r->gross_amount,
				'platformFee'    => (int) $r->platform_fee,
				'netAmount'      => (int) $r->net_amount,
				'commissionRate' => (int) $r->commission_rate,
				'status'         => (string) $r->status,
				'settleAt'       => (string) $r->settle_at,
				'settledAt'      => (string) ( $r->settled_at ?? '' ),
				'createdAt'      => (string) $r->created_at,
			);
		}

		$gateways = class_exists( GatewayManager::class ) ? GatewayManager::available( true ) : array();
		return array(
			'paymentsEnabled'  => Config::payments_enabled(),
			'statementMonth'   => wp_date( 'Y-m' ),
			'withdrawEnabled'  => Config::withdraw_enabled(),
			'withdrawMode'     => (string) Config::setting( 'saas_withdraw_mode', 'manual' ),
			'commissionRate'   => QuotaGuard::commission_rate_for_user( $owner_id ),
			'settleDays'       => (int) Config::setting( 'saas_settle_days', 0 ),
			'walletBalance'    => class_exists( Wallet::class ) ? (int) Wallet::balance( $owner_id ) : 0,
			'walletUrl'        => Account::url( 'wallet' ),
			'membershipUrl'    => Account::url( 'membership' ),
			'availableGateways' => $gateways,
			'summary'          => array(
				'orders'  => (int) ( $totals->orders ?? 0 ),
				'gross'   => (int) ( $totals->gross ?? 0 ),
				'fee'     => (int) ( $totals->fee ?? 0 ),
				'settled' => (int) ( $totals->settled ?? 0 ),
				'pending' => (int) ( $totals->pending ?? 0 ),
			),
			'items'            => $items,
		);
	}

	private static function usd_exchange_rate(): float {
		$rate = (float) Settings::get( 'paypal_exchange_rate', 7.2 );
		return $rate > 0 ? $rate : 7.2;
	}
}
