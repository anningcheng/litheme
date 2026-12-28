<?php
namespace Litheme\Commerce\Storefront;

use Litheme\Commerce\Gateways\Manager;
use Litheme\Commerce\Money;
use Litheme\Commerce\Orders;
use Litheme\Commerce\Wallet;

defined( 'ABSPATH' ) || exit;

/** 收银台控制器：校验订单访问、发起支付并构建支付方式卡片。 */
final class CheckoutController {
	public static function handle_checkout(): void {
		$order_no = sanitize_text_field( wp_unslash( (string) $_GET['lt_checkout'] ) );
		$key      = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? wp_unslash( $_GET['key'] ) : '';
		if ( ! class_exists( Orders::class ) ) {
			View::service_unavailable();
			return;
		}
		$order = Support::authorize_order( $order_no, $key );
		if ( ! $order ) {
			View::order_missing();
			return;
		}
		$o = Presenter::present_order( $order );
		if ( 'paid' === $o['status'] ) {
			wp_safe_redirect( Urls::success_url( $o ), 303 );
			exit;
		}

		$error       = '';
		$qr          = null;
		$status_code = 200;
		$selected    = '';
		$checkout    = Urls::checkout_url( $o );
		$success     = Urls::success_url( $o );

		if ( 'POST' === (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			$nonce    = isset( $_POST['_lt_nonce'] ) && is_string( $_POST['_lt_nonce'] ) ? wp_unslash( $_POST['_lt_nonce'] ) : '';
			$selected = sanitize_key( Support::post_str( 'gateway' ) );
			if ( ! wp_verify_nonce( $nonce, 'lt_pay_' . $o['order_no'] ) ) {
				$error       = '页面已过期或请求无效，请刷新本页后重试。';
				$status_code = 403;
			} elseif ( $selected === '' ) {
				$error = '请选择一种支付方式。';
			} elseif ( ! class_exists( Manager::class ) || ! method_exists( Manager::class, 'start' ) ) {
				$error = '支付服务暂不可用，请稍后重试或联系站点管理员。';
			} else {
				$result = Support::try_call( static fn() => Manager::start( $order, $selected ) );
				if ( is_wp_error( $result ) ) {
					$error = $result->get_error_message();
				} elseif ( ! is_array( $result ) ) {
					$error = '支付服务返回异常，请稍后重试或更换支付方式。';
				} else {
					$type = isset( $result['type'] ) && is_string( $result['type'] ) ? $result['type'] : '';
					if ( 'completed' === $type || 'redirect' === $type ) {
						$url = '';
						if ( 'completed' === $type ) {
							$url = isset( $result['redirect'] ) && is_string( $result['redirect'] ) ? $result['redirect'] : '';
							if ( $url === '' ) {
								$url = $success;
							}
						} elseif ( isset( $result['url'] ) && is_string( $result['url'] ) ) {
							$url = $result['url'];
						}
						if ( Urls::is_redirectable( $url ) ) {
							Urls::redirect_to_payment( $url );
							return;
						}
						$error = '支付页面暂时无法打开，请稍后重试或更换支付方式。';
					} elseif ( 'qr' === $type ) {
						$content = isset( $result['qr'] ) && is_string( $result['qr'] ) ? trim( $result['qr'] ) : '';
						$hint    = isset( $result['hint'] ) && is_string( $result['hint'] ) ? sanitize_text_field( $result['hint'] ) : '';
						if ( $content === '' ) {
							$error = '支付服务未返回二维码内容，请更换支付方式重试。';
						} else {
							$qr = [
								'content'       => $content,
								'hint'          => $hint !== '' ? $hint : '请使用对应的手机应用扫描二维码完成支付。',
								'gateway_label' => Presenter::gateway_label( $selected ),
							];
						}
					} else {
						$error = '支付服务返回了无法识别的结果，请更换支付方式重试。';
					}
				}
			}

			// 支付网关可能已经完成该订单（或订单在此期间发生了变化）。
			if ( null === $qr ) {
				try {
					$fresh = Orders::get_by_no( $o['order_no'] );
				} catch ( \Throwable $e ) {
					$fresh = null;
				}
				if ( is_array( $fresh ) ) {
					$o = Presenter::present_order( $fresh );
					if ( 'paid' === $o['status'] && $error === '' ) {
						wp_safe_redirect( Urls::success_url( $o ), 303 );
						exit;
					}
				}
			}
		}

		$methods     = self::checkout_methods( $o, $selected );
		$has_enabled = false;
		foreach ( $methods as $method ) {
			if ( ! $method['disabled'] ) {
				$has_enabled = true;
				break;
			}
		}

		$state = 'pending';
		if ( 'cancelled' === $o['status'] ) {
			$state = 'cancelled';
		} elseif ( 'refunded' === $o['status'] ) {
			$state = 'refunded';
		} elseif ( $o['expired'] ) {
			$state = 'expired';
		}

		View::render(
			'checkout.php',
			[
				'o'            => $o,
				'state'        => $state,
				'checkout_url' => $checkout,
				'success_url'  => $success,
				'form_action'  => $checkout,
				'nonce'        => wp_create_nonce( 'lt_pay_' . $o['order_no'] ),
				'methods'      => $methods,
				'has_enabled'  => $has_enabled,
				'error'        => $error,
				'qr'           => $qr,
				'poll'         => [
					'status_url'  => add_query_arg( [ 'lt_payment' => 'status', 'order' => $o['order_no'], 'key' => $o['access_key'] ], home_url( '/' ) ),
					'success_url' => $success,
					'order_no'    => $o['order_no'],
				],
				'shop_url'     => Urls::shop_url(),
				'lookup_url'   => Urls::lookup_url(),
			],
			'收银台',
			$status_code,
			[ 'lt-commerce--checkout' ],
			true
		);
	}

	/**
	 * 构建支付方式卡片。不可用的方式仍然可见，并显示原因
	 * （钱包未登录 / 余额不足）。
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function checkout_methods( array $o, string $selected ): array {
		if ( ! class_exists( Manager::class ) || ! method_exists( Manager::class, 'available' ) ) {
			return [];
		}
		try {
			$raw = Manager::available( true );
		} catch ( \Throwable $e ) {
			error_log( '[Litheme Storefront] ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return [];
		}
		if ( ! is_array( $raw ) ) {
			return [];
		}
		$uid     = get_current_user_id();
		$balance = null;
		if ( $uid > 0 && class_exists( Wallet::class ) && method_exists( Wallet::class, 'balance' ) ) {
			try {
				$balance = (int) Wallet::balance( $uid );
			} catch ( \Throwable $e ) {
				$balance = null;
			}
		}
		$methods = [];
		$seen    = [];
		foreach ( $raw as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$id = isset( $item['id'] ) && is_string( $item['id'] ) ? sanitize_key( $item['id'] ) : '';
			if ( $id === '' || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$type        = ( isset( $item['type'] ) && 'wallet' === $item['type'] ) ? 'wallet' : 'external';
			$label       = isset( $item['label'] ) && is_string( $item['label'] ) && trim( $item['label'] ) !== '' ? sanitize_text_field( $item['label'] ) : Presenter::gateway_label( $id );
			$desc        = isset( $item['description'] ) && is_string( $item['description'] ) ? sanitize_text_field( $item['description'] ) : '';
			$reason      = '';
			$balance_txt = '';
			if ( 'wallet' === $type ) {
				if ( ! is_user_logged_in() ) {
					$reason = '登录后可使用钱包余额支付。';
				} elseif ( $uid > 0 && (int) $o['user_id'] === $uid && $balance !== null ) {
					$balance_txt = '当前余额 ' . Money::format( $balance );
				}
				if ( $reason === '' ) {
					if ( (int) $o['user_id'] <= 0 ) {
						$reason = '访客订单不支持钱包余额支付。';
					} elseif ( (int) $o['user_id'] !== $uid ) {
						$reason = '请登录下单账号后使用钱包余额。';
					} elseif ( $balance === null ) {
						$reason = '暂时无法读取钱包余额，请稍后重试。';
					} elseif ( $balance < (int) $o['payable_amount'] ) {
						$reason = '钱包余额不足，当前 ' . Money::format( $balance ) . '，应付 ' . $o['payable_text'] . '。';
					}
				}
			}
			$methods[] = [
				'id'           => $id,
				'label'        => $label,
				'description'  => $desc,
				'type'         => $type,
				'icon'         => Presenter::gateway_icon( $id, $type ),
				'disabled'     => $reason !== '',
				'reason'       => $reason,
				'balance_text' => $balance_txt,
				'checked'      => false,
			];
		}

		$first_enabled = '';
		foreach ( $methods as $method ) {
			if ( ! $method['disabled'] ) {
				$first_enabled = $method['id'];
				break;
			}
		}
		$chosen = '';
		if ( $selected !== '' ) {
			foreach ( $methods as $method ) {
				if ( $method['id'] === $selected && ! $method['disabled'] ) {
					$chosen = $selected;
					break;
				}
			}
		}
		if ( $chosen === '' ) {
			$chosen = $first_enabled;
		}
		foreach ( $methods as $i => $method ) {
			$methods[ $i ]['checked'] = ( $method['id'] === $chosen );
		}
		return $methods;
	}
}
