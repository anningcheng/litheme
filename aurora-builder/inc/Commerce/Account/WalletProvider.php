<?php
namespace Litheme\Commerce\Account;

use Litheme\Commerce\Points;
use Litheme\Commerce\Referrals;
use Litheme\Commerce\Wallet;
use Litheme\Commerce\Money;
use Litheme\Core\Settings;

defined( 'ABSPATH' ) || exit;

/** 用户中心的钱包、积分与推广分区。 */
final class WalletProvider extends AbstractProvider {
	public function member_sections(): array {
		return [ 'wallet', 'points', 'referrals' ];
	}

	public function menu_items( int $user_id ): array {
		return [
			'wallet'    => [ 'icon' => 'wallet', 'label' => '我的钱包', 'group' => '资产', 'url' => self::url( 'wallet' ), 'full' => true, 'order' => 60 ],
			'points'    => [ 'icon' => 'coins', 'label' => '我的积分', 'group' => '资产', 'url' => self::url( 'points' ), 'full' => true, 'order' => 110 ],
			'referrals' => [ 'icon' => 'share-2', 'label' => '推广中心', 'group' => '资产', 'url' => self::url( 'referrals' ), 'full' => true, 'order' => 120 ],
		];
	}

	public function member_view( string $section, int $user_id, int $page, array $context ): ?array {
		return match ( $section ) {
			'wallet' => self::wallet_view( $user_id, $page ),
			'points' => self::points_view( $user_id, $page ),
			'referrals' => self::referrals_view( $user_id, $page ),
			default => null,
		};
	}

	public function handle_post( string $section, int $user_id, string $action, array $context ): ?array {
		if ( 'wallet' === $section ) {
			if ( $action === 'request_withdraw' ) {
				$amount = Money::parse( self::field( 'amount' ) );
				if ( $amount === null || $amount <= 0 ) return [ 'error' => '请输入正确的提现金额（最多两位小数）。' ];
				$method = self::field( 'method' );
				if ( ! in_array( $method, [ 'wechat', 'alipay', 'bank', 'paypal' ], true ) ) return [ 'error' => '请选择提现方式。' ];
				$account = trim( self::field( 'account' ) );
				if ( $account === '' ) return [ 'error' => '请填写收款账号信息。' ];
				if ( mb_strlen( $account ) > 200 ) return [ 'error' => '收款账号信息最多 200 个字。' ];
				$result = self::call( 'Wallet', 'request_withdrawal', [ $user_id, $amount, $method, $account ] );
				if ( is_wp_error( $result ) ) return [ 'error' => $result->get_error_message() ];
				$queued = is_array( $result ) && 'queued' === ( $result['status'] ?? '' );
				return [
					'notice' => $queued ? '提现申请已进入自动打款队列，对应余额已冻结。' : '提现申请已提交，对应余额已冻结，请等待后台审核打款。',
					'saved' => $queued ? 'withdraw_queued' : 'withdraw',
				];
			}
			if ( $action !== '' && $action !== 'redeem_voucher' ) return [ 'error' => '无效的操作。' ];
			$code = trim( self::field( 'code' ) );
			if ( $code === '' ) return [ 'error' => '请输入代金券码。' ];
			$result = self::call( 'Wallet', 'redeem_voucher', [ $user_id, $code ] );
			if ( is_wp_error( $result ) ) return [ 'error' => $result->get_error_message() ];
			return [ 'notice' => '代金券兑换成功，余额已更新。' ];
		}
		if ( 'points' === $section ) {
			if ( $action !== '' && $action !== 'exchange_points' ) return [ 'error' => '无效的操作。' ];
			$points = (int) filter_var( self::field( 'points' ), FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
			if ( $points < 1 ) return [ 'error' => '请输入要兑换的积分数量。' ];
			$result = self::call( 'Points', 'exchange_for_wallet', [ $user_id, $points ] );
			if ( is_wp_error( $result ) ) return [ 'error' => $result->get_error_message() ];
			if ( ! is_array( $result ) ) return [ 'error' => '积分兑换失败，请稍后重试。' ];
			return [ 'notice' => '积分兑换成功，余额已更新。' ];
		}
		if ( 'referrals' === $section ) {
			if ( $action !== '' && $action !== 'request_withdraw' ) return [ 'error' => '无效的操作。' ];
			$amount = Money::parse( self::field( 'amount' ) );
			if ( $amount === null || $amount <= 0 ) return [ 'error' => '请输入正确的提现金额（最多两位小数）。' ];
			$method = self::field( 'method' );
			if ( ! in_array( $method, [ 'wechat', 'alipay', 'bank', 'paypal' ], true ) ) return [ 'error' => '请选择提现方式。' ];
			$account = trim( self::field( 'account' ) );
			if ( $account === '' ) return [ 'error' => '请填写收款账号信息。' ];
			if ( mb_strlen( $account ) > 200 ) return [ 'error' => '收款账号信息最多 200 个字。' ];
			$result = self::call( 'Wallet', 'request_withdrawal', [ $user_id, $amount, $method, $account ] );
			if ( is_wp_error( $result ) ) return [ 'error' => $result->get_error_message() ];
			if ( ! is_array( $result ) ) return [ 'error' => '提现申请提交失败，请稍后重试。' ];
			$queued = 'queued' === ( $result['status'] ?? '' );
			return [
				'notice' => $queued ? '提现申请已进入自动打款队列，对应余额已冻结。' : '提现申请已提交，请等待审核。',
				'saved' => $queued ? 'withdraw_queued' : '1',
			];
		}
		return null;
	}

	private static function wallet_view( int $uid, int $page ): array {
		$data = [
			'walletAvailable' => self::service( 'Wallet' ),
			'walletNotice' => '',
			'balance' => 0,
			'balanceLabel' => self::money( 0 ),
			'transactions' => [],
			'transactionTotal' => 0,
			'pointsEnabled' => false,
			'pointsBalance' => 0,
			'pointsRate' => max( 1, (int) Settings::get( 'points_exchange_rate', 100 ) ),
			'pointsMin' => max( 1, (int) Settings::get( 'points_min_exchange', 100 ) ),
			'pointsPageUrl' => self::url( 'points' ),
			'referralsUrl' => self::url( 'referrals' ),
			'shopUrl' => add_query_arg( 'lt_shop', '1', home_url( '/' ) ),
			'landingsUrl' => '',
			'affiliateEnabled' => self::affiliate_enabled(),
			'withdrawEnabled' => self::affiliate_enabled(),
			'withdrawMethods' => [ 'wechat' => '微信', 'alipay' => '支付宝', 'bank' => '银行卡', 'paypal' => 'PayPal' ],
			'pendingSettlement' => 0,
			'pendingSettlementLabel' => self::money( 0 ),
			'withdrawals' => [],
			'minWithdraw' => self::setting_money( 'affiliate_min_withdraw', 10 ),
			'prev' => '',
			'next' => '',
			'page' => 1,
			'pages' => 1,
		];
		$data['minWithdrawLabel'] = self::money( (int) $data['minWithdraw'] );

		if ( self::service( 'Wallet' ) ) {
			try {
				$data['balance'] = (int) Wallet::balance( $uid );
				$data['balanceLabel'] = self::money( $data['balance'] );
				$total = max( 0, (int) Wallet::count_transactions( $uid ) );
				$pages = max( 1, (int) ceil( $total / 20 ) );
				$page = min( $pages, max( 1, $page ) );
				foreach ( (array) Wallet::transactions( $uid, 20, ( $page - 1 ) * 20 ) as $row ) {
					$amount = (int) self::val( $row, 'amount', 0 );
					$type = (string) self::val( $row, 'type', '' );
					$label = (string) self::val( $row, 'type_label', '' );
					if ( $label === '' && method_exists( Wallet::class, 'label' ) ) {
						try {
							$label = (string) Wallet::label( $type );
						} catch ( \Throwable $e ) {
							$label = $type;
						}
					}
					$data['transactions'][] = [
						'id' => (int) self::val( $row, 'id', 0 ),
						'type' => $type,
						'type_label' => $label !== '' ? $label : '余额变动',
						'amount' => $amount,
						'amount_label' => ( $amount < 0 ? '-' : '+' ) . self::money( abs( $amount ) ),
						'positive' => $amount >= 0,
						'balance_after_label' => self::money( (int) self::val( $row, 'balance_after', 0 ) ),
						'note' => (string) self::val( $row, 'note', '' ),
						'date' => self::date_label( self::val( $row, 'created_at', '' ) ),
					];
				}
				$data['transactionTotal'] = $total;
				$data = array_merge( $data, self::paginate( 'wallet', $page, $pages ) );
			} catch ( \Throwable $e ) {
				$data['walletAvailable'] = false;
				$data['walletNotice'] = '钱包数据暂时无法加载，请稍后重试。';
			}
		} else {
			$data['walletNotice'] = '钱包服务尚未启用。';
		}

		if ( self::service( 'Points' ) ) {
			try {
				$data['pointsEnabled'] = (bool) Points::enabled();
				if ( $data['pointsEnabled'] ) $data['pointsBalance'] = max( 0, (int) Points::balance( $uid ) );
			} catch ( \Throwable $e ) {
				$data['pointsEnabled'] = false;
			}
		}
		if ( ! empty( $data['withdrawEnabled'] ) ) {
			$data['withdrawals'] = self::withdrawal_rows( $uid );
		}
		return $data;
	}

	/** 读取用户最近 10 条提现记录，供钱包视图与 SaaS 扩展共用。 */
	public static function withdrawal_rows( int $uid ): array {
		global $wpdb;
		$rows = [];
		$wd_tbl = \Litheme\Commerce\Db::table( 'withdrawals' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wd_tbl ) ) !== $wd_tbl ) return $rows;
		$wd_rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wd_tbl} WHERE user_id = %d ORDER BY id DESC LIMIT 10", $uid ) );
		$m_labels = [ 'wechat' => '微信', 'alipay' => '支付宝', 'bank' => '银行卡', 'paypal' => 'PayPal' ];
		$s_labels = [
			'pending'    => '待人工审核',
			'queued'     => '待自动打款',
			'processing' => '渠道对账中',
			'paid'       => '已打款',
			'rejected'   => '已退回',
		];
		foreach ( $wd_rows ?: [] as $w ) {
			$rows[] = [
				'id' => (int) $w->id,
				'amount_label' => self::money( (int) $w->amount ),
				'method_label' => $m_labels[ (string) $w->method ] ?? (string) $w->method,
				'account_info' => (string) $w->account_info,
				'status' => (string) $w->status,
				'status_label' => $s_labels[ (string) $w->status ] ?? (string) $w->status,
				'note' => (string) $w->note,
				'date' => self::date_label( (string) $w->created_at ),
			];
		}
		return $rows;
	}

	private static function points_view( int $uid, int $page ): array {
		$rate = max( 1, (int) Settings::get( 'points_exchange_rate', 100 ) );
		$min = max( 1, (int) Settings::get( 'points_min_exchange', 100 ) );
		$data = [
			'pointsAvailable' => self::service( 'Points' ),
			'pointsEnabled' => false,
			'pointsNotice' => '',
			'pointsBalance' => 0,
			'pointsRate' => $rate,
			'pointsMin' => $min,
			'earnRate' => (float) Settings::get( 'points_earn_rate', 1 ),
			'exchangePreview' => self::money( 0 ),
			'canExchange' => false,
			'transactions' => [],
			'pointsTotal' => 0,
			'prev' => '',
			'next' => '',
			'page' => 1,
			'pages' => 1,
		];
		if ( ! self::service( 'Points' ) ) {
			$data['pointsNotice'] = '积分服务尚未启用。';
			return $data;
		}
		try {
			$data['pointsEnabled'] = (bool) Points::enabled();
			if ( ! $data['pointsEnabled'] ) {
				$data['pointsNotice'] = '积分功能暂未开启。';
				return $data;
			}
			$balance = max( 0, (int) Points::balance( $uid ) );
			$data['pointsBalance'] = $balance;
			$data['canExchange'] = $balance >= $min;
			$data['exchangePreview'] = self::money( intdiv( $balance * 100, $rate ) );
			$total = max( 0, (int) Points::count_transactions( $uid ) );
			$pages = max( 1, (int) ceil( $total / 20 ) );
			$page = min( $pages, max( 1, $page ) );
			foreach ( (array) Points::transactions( $uid, 20, ( $page - 1 ) * 20 ) as $row ) {
				$points = (int) self::val( $row, 'points', 0 );
				$type = (string) self::val( $row, 'type', '' );
				$label = (string) self::val( $row, 'type_label', '' );
				if ( $label === '' && method_exists( Points::class, 'label' ) ) {
					try {
						$label = (string) Points::label( $type );
					} catch ( \Throwable $e ) {
						$label = $type;
					}
				}
				$data['transactions'][] = [
					'id' => (int) self::val( $row, 'id', 0 ),
					'type' => $type,
					'type_label' => $label !== '' ? $label : '积分变动',
					'points' => $points,
					'points_label' => ( $points < 0 ? '-' : '+' ) . number_format( abs( $points ) ),
					'positive' => $points >= 0,
					'balance_after' => (int) self::val( $row, 'balance_after', 0 ),
					'note' => (string) self::val( $row, 'note', '' ),
					'date' => self::date_label( self::val( $row, 'created_at', '' ) ),
				];
			}
			$data['pointsTotal'] = $total;
			$data = array_merge( $data, self::paginate( 'points', $page, $pages ) );
		} catch ( \Throwable $e ) {
			$data['pointsNotice'] = '积分数据暂时无法加载，请稍后重试。';
			$data['transactions'] = [];
		}
		return $data;
	}

	private static function referrals_view( int $uid, int $page ): array {
		$min_withdraw = self::setting_money( 'affiliate_min_withdraw', 10 );
		$balance = 0;
		if ( self::service( 'Wallet' ) ) {
			try {
				$balance = max( 0, (int) Wallet::balance( $uid ) );
			} catch ( \Throwable $e ) {
				$balance = 0;
			}
		}
		$available = self::service( 'Referrals' );
		$enabled = $available ? self::affiliate_enabled() : false;
		$data = [
			'referralsAvailable' => $available,
			'referralsEnabled' => $enabled,
			'referralsNotice' => '',
			'inviteCode' => '',
			'inviteUrl' => '',
			'stats' => [],
			'invitees' => [],
			'commissions' => [],
			'withdrawals' => [],
			'tab' => 'invitees',
			'tabs' => [],
			'total' => 0,
			'prev' => '',
			'next' => '',
			'page' => 1,
			'pages' => 1,
			'withdraw' => [
				'min' => $min_withdraw,
				'minLabel' => self::money( $min_withdraw ),
				'balance' => $balance,
				'balanceLabel' => self::money( $balance ),
				'open' => $enabled && $balance >= $min_withdraw,
			],
			'methods' => [ 'wechat' => '微信', 'alipay' => '支付宝', 'bank' => '银行卡', 'paypal' => 'PayPal' ],
		];
		if ( ! $available ) {
			$data['referralsNotice'] = '推广服务尚未启用。';
			return $data;
		}
		if ( ! $enabled ) {
			$data['referralsNotice'] = '推广功能暂未开启。';
			return $data;
		}
		$data['tabs'] = [
			[ 'key' => 'invitees', 'label' => '邀请记录', 'url' => self::url( 'referrals' ) ],
			[ 'key' => 'commissions', 'label' => '佣金明细', 'url' => self::url( 'referrals', 1, [ 'view' => 'commissions' ] ) ],
			[ 'key' => 'withdrawals', 'label' => '提现记录', 'url' => self::url( 'referrals', 1, [ 'view' => 'withdrawals' ] ) ],
		];
		try {
			$stats = (array) Referrals::stats( $uid );
			$data['inviteCode'] = (string) ( $stats['code'] ?? '' );
			if ( $data['inviteCode'] === '' && method_exists( Referrals::class, 'invite_code' ) ) $data['inviteCode'] = (string) Referrals::invite_code( $uid );
			$data['inviteUrl'] = (string) ( $stats['url'] ?? '' );
			if ( $data['inviteUrl'] === '' && method_exists( Referrals::class, 'invite_url' ) ) $data['inviteUrl'] = (string) Referrals::invite_url( $uid );
			$data['stats'] = [
				'invitees' => (int) ( $stats['invitees'] ?? 0 ),
				'orders' => (int) ( $stats['orders'] ?? 0 ),
				'commission_total' => (int) ( $stats['commission_total'] ?? 0 ),
				'commission_total_label' => self::money( (int) ( $stats['commission_total'] ?? 0 ) ),
				'commission_month' => (int) ( $stats['commission_month'] ?? 0 ),
				'commission_month_label' => self::money( (int) ( $stats['commission_month'] ?? 0 ) ),
				'withdraw_pending' => (int) ( $stats['withdraw_pending'] ?? 0 ),
				'withdraw_pending_label' => self::money( (int) ( $stats['withdraw_pending'] ?? 0 ) ),
				'withdraw_paid' => (int) ( $stats['withdraw_paid'] ?? 0 ),
				'withdraw_paid_label' => self::money( (int) ( $stats['withdraw_paid'] ?? 0 ) ),
			];

			$tab = isset( $_GET['view'] ) && is_string( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'invitees';
			if ( ! in_array( $tab, [ 'invitees', 'commissions', 'withdrawals' ], true ) ) $tab = 'invitees';
			$data['tab'] = $tab;
			$extra = $tab === 'invitees' ? [] : [ 'view' => $tab ];
			if ( $tab === 'invitees' ) {
				$total = max( 0, (int) Referrals::count_invitees( $uid ) );
				$pages = max( 1, (int) ceil( $total / 20 ) );
				$page = min( $pages, max( 1, $page ) );
				foreach ( (array) Referrals::invitees( $uid, 20, ( $page - 1 ) * 20 ) as $row ) {
					$data['invitees'][] = [
						'id' => (int) self::val( $row, 'id', 0 ),
						'name' => (string) self::val( $row, 'name', '用户' ),
						'avatar' => (string) self::val( $row, 'avatar', '' ),
						'joined' => self::date_label( self::val( $row, 'joined', '' ), 'Y-m-d' ),
						'orders' => (int) self::val( $row, 'orders', 0 ),
						'commission' => (int) self::val( $row, 'commission', 0 ),
						'commission_label' => self::money( (int) self::val( $row, 'commission', 0 ) ),
					];
				}
			} elseif ( $tab === 'commissions' ) {
				$total = max( 0, (int) Referrals::count_commissions( $uid ) );
				$pages = max( 1, (int) ceil( $total / 20 ) );
				$page = min( $pages, max( 1, $page ) );
				foreach ( (array) Referrals::commissions( $uid, 20, ( $page - 1 ) * 20 ) as $row ) {
					$status = (string) self::val( $row, 'status', '' );
					$data['commissions'][] = [
						'id' => (int) self::val( $row, 'id', 0 ),
						'invitee_name' => (string) self::val( $row, 'invitee_name', '用户' ),
						'order_no' => (string) self::val( $row, 'order_no', '' ),
						'order_id' => (int) self::val( $row, 'order_id', 0 ),
						'title' => (string) self::val( $row, 'title', '' ),
						'order_amount' => (int) self::val( $row, 'order_amount', 0 ),
						'order_amount_label' => self::money( (int) self::val( $row, 'order_amount', 0 ) ),
						'rate' => (int) self::val( $row, 'rate', 0 ),
						'commission' => (int) self::val( $row, 'commission', 0 ),
						'commission_label' => self::money( (int) self::val( $row, 'commission', 0 ) ),
						'status' => $status,
						'status_label' => match ( $status ) {
							'paid' => '已结算', 'pending' => '待结算', 'cancelled' => '已取消', 'available' => '可提现',
							default => $status !== '' ? $status : '已记录',
						},
						'note' => (string) self::val( $row, 'note', '' ),
						'date' => self::date_label( self::val( $row, 'created_at', '' ) ),
					];
				}
			} else {
				$total = max( 0, (int) Referrals::count_withdrawals( $uid ) );
				$pages = max( 1, (int) ceil( $total / 20 ) );
				$page = min( $pages, max( 1, $page ) );
				$methods = $data['methods'];
				foreach ( (array) Referrals::withdrawals( $uid, 20, ( $page - 1 ) * 20 ) as $row ) {
					$status = (string) self::val( $row, 'status', '' );
					$method = (string) self::val( $row, 'method', '' );
					$data['withdrawals'][] = [
						'id' => (int) self::val( $row, 'id', 0 ),
						'amount' => (int) self::val( $row, 'amount', 0 ),
						'amount_label' => self::money( (int) self::val( $row, 'amount', 0 ) ),
						'method' => $method,
						'method_label' => $methods[ $method ] ?? $method,
						'account_info' => (string) self::val( $row, 'account_info', '' ),
						'status' => $status,
						'status_label' => match ( $status ) {
							'paid' => '已打款',
							'rejected' => '已退回',
							'queued' => '待自动打款',
							'processing' => '渠道对账中',
							'pending' => '待人工审核',
							default => $status !== '' ? $status : '待人工审核',
						},
						'note' => (string) self::val( $row, 'note', '' ),
						'date' => self::date_label( self::val( $row, 'created_at', '' ) ),
						'handled_at' => self::date_label( self::val( $row, 'handled_at', '' ) ),
					];
				}
			}
			$data['total'] = $total;
			$data = array_merge( $data, self::paginate( 'referrals', $page, $pages, $extra ) );
		} catch ( \Throwable $e ) {
			$data['referralsNotice'] = '推广数据暂时无法加载，请稍后重试。';
			$data['invitees'] = [];
			$data['commissions'] = [];
			$data['withdrawals'] = [];
		}
		return $data;
	}
}
