<?php
namespace Litheme\Core;

use Litheme\Commerce\Follows;
use Litheme\Commerce\Memberships;
use Litheme\Commerce\Money;
use Litheme\Commerce\Messages;
use Litheme\Commerce\Orders;
use Litheme\Commerce\PhoneAuth;
use Litheme\Commerce\Points;
use Litheme\Commerce\QrLogin;
use Litheme\Commerce\Referrals;
use Litheme\Commerce\Shop;
use Litheme\Commerce\Wallet;

defined( 'ABSPATH' ) || exit;

/** Standalone account route, also available on plain-permalink sites. */
final class Account {
	private static string $section = '';
	private static string $error = '';
	private static string $notice = '';
	/** @var array<string,string> Values kept for a form rendered after a non-JSON POST. */
	private static array $old = [];

	private const VUE_GUEST = [ 'login', 'register', 'recover', 'registered', 'sent' ];
	private const VUE_MEMBER = [ 'profile', 'security', 'notifications', 'favorites', 'comments' ];
	private const COMMERCE_MEMBER = [ 'wallet', 'orders', 'membership', 'cards', 'points', 'referrals', 'messages', 'following' ];

	public static function boot(): void {
		add_action( 'template_redirect', [ self::class, 'route' ], 0 );
		add_filter( 'comment_reply_link', [ self::class, 'reply_link' ], 10, 4 );
	}

	public static function enabled(): bool {
		return Settings::get( 'account_enabled' ) === '1';
	}

	public static function active(): bool {
		return self::$section !== '';
	}

	public static function section(): string {
		return self::$section;
	}

	public static function url( string $section = 'profile', int $page = 1, array $extra = [] ): string {
		$args = [ 'lt_account' => $section ];
		if ( $page > 1 ) $args[ self::page_param( $section ) ] = $page;
		foreach ( $extra as $key => $value ) {
			if ( ( is_string( $value ) || is_int( $value ) ) && $value !== '' ) $args[ $key ] = $value;
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	public static function entry_url( string $return = '' ): string {
		if ( ! self::enabled() ) return is_user_logged_in() ? get_edit_profile_url() : wp_login_url( $return ?: home_url( '/' ) );
		if ( is_user_logged_in() ) return self::url();
		return $return ? add_query_arg( 'return_to', rawurlencode( $return ), self::url( 'login' ) ) : self::url( 'login' );
	}

	public static function reply_link( string $link, array $args, $comment, $post ): string {
		if ( ! self::enabled() || is_user_logged_in() || ! get_option( 'comment_registration' ) ) return $link;
		$tag = new \WP_HTML_Tag_Processor( $link );
		if ( $tag->next_tag( [ 'class_name' => 'comment-reply-login' ] ) ) {
			$tag->set_attribute( 'href', self::entry_url( get_permalink( $post ) . '#respond' ) );
		}
		return $tag->get_updated_html();
	}

	public static function destination(): string {
		$target = '';
		if ( isset( $_POST['return_to'] ) && is_string( $_POST['return_to'] ) && $_POST['return_to'] !== '' ) {
			$target = wp_unslash( $_POST['return_to'] );
		} elseif ( isset( $_GET['return_to'] ) && is_string( $_GET['return_to'] ) ) {
			$target = wp_unslash( $_GET['return_to'] );
		}
		return $target !== '' ? wp_validate_redirect( $target, self::url() ) : self::url();
	}

	public static function can_register(): bool {
		return is_multisite() ? in_array( get_site_option( 'registration' ), [ 'all', 'user' ], true ) : (bool) get_option( 'users_can_register' );
	}

	public static function inbox_page(): int {
		return max( 1, (int) filter_var( $_GET['inbox_page'] ?? 1, FILTER_VALIDATE_INT, [ 'options' => [ 'max_range' => intdiv( PHP_INT_MAX, 10 ) ] ] ) );
	}

	/* ---------------------------------------------------------------------
	 * Small helpers
	 * ------------------------------------------------------------------ */

	private static function page_param( string $section ): string {
		return match ( $section ) {
			'favorites' => 'favorites_page',
			'notifications' => 'inbox_page',
			default => 'lt_page',
		};
	}

	private static function page_number( string $section ): int {
		$raw = $_GET[ self::page_param( $section ) ] ?? 1;
		if ( ! is_string( $raw ) && ! is_int( $raw ) ) return 1;
		$page = filter_var( $raw, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
		return $page === false ? 1 : (int) $page;
	}

	/** @return array{page:int,pages:int,prev:string,next:string} */
	private static function paginate( string $section, int $page, int $pages, array $extra = [] ): array {
		return [
			'page' => $page,
			'pages' => $pages,
			'prev' => $page > 1 ? self::url( $section, $page - 1, $extra ) : '',
			'next' => $page < $pages ? self::url( $section, $page + 1, $extra ) : '',
		];
	}

	private static function service( string $name ): bool {
		return class_exists( 'Litheme\\Commerce\\' . $name );
	}

	/** Call a commerce/social service without letting a missing or broken feature take the site down. */
	private static function call( string $class, string $method, array $args = [] ) {
		$fqcn = 'Litheme\\Commerce\\' . $class;
		if ( ! class_exists( $fqcn ) || ! method_exists( $fqcn, $method ) ) {
			return new \WP_Error( 'lt_unavailable', '相关服务暂时不可用，请稍后重试。' );
		}
		try {
			return $fqcn::$method( ...$args );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'lt_failed', '服务暂时不可用，请稍后重试。' );
		}
	}

	private static function val( $row, string $key, $default = '' ) {
		if ( is_array( $row ) ) return $row[ $key ] ?? $default;
		if ( is_object( $row ) ) return $row->$key ?? $default;
		return $default;
	}

	private static function money( int $cents ): string {
		if ( class_exists( Money::class ) ) return Money::format( $cents );
		return '¥' . number_format( $cents / 100, 2 );
	}

	private static function setting_money( string $key, float $default_yuan ): int {
		$raw = Settings::get( $key, (string) $default_yuan );
		if ( class_exists( Money::class ) ) {
			$parsed = Money::parse( $raw );
			if ( $parsed !== null ) return $parsed;
		}
		return (int) round( (float) $raw * 100 );
	}

	private static function date_label( $value, string $format = 'Y-m-d H:i' ): string {
		if ( is_numeric( $value ) && (int) $value > 0 ) return wp_date( $format, (int) $value );
		if ( ! is_string( $value ) || $value === '' || str_starts_with( $value, '0000' ) ) return '';
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}$/', $value ) ) {
			return get_date_from_gmt( str_replace( 'T', ' ', $value ), $format );
		}
		return $value;
	}

	private static function wants_json(): bool {
		return wp_is_json_request() || (string) ( $_POST['_ajax'] ?? '' ) === '1';
	}

	private static function code_message( $result ): string {
		$message = is_array( $result ) && ! empty( $result['message'] ) ? (string) $result['message'] : '验证码已发送，请注意查收。';
		if ( is_array( $result ) && ! empty( $result['debug_code'] ) ) {
			$message .= ' 测试验证码：' . (string) $result['debug_code'];
		}
		return $message;
	}

	/* ---------------------------------------------------------------------
	 * Feature switches
	 * ------------------------------------------------------------------ */

	private static function phone_login_enabled(): bool {
		if ( ! self::service( 'PhoneAuth' ) || ! method_exists( PhoneAuth::class, 'enabled_login' ) ) return false;
		try {
			return (bool) PhoneAuth::enabled_login();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	private static function phone_register_enabled(): bool {
		if ( ! self::can_register() || ! self::service( 'PhoneAuth' ) || ! method_exists( PhoneAuth::class, 'enabled_register' ) ) return false;
		try {
			return (bool) PhoneAuth::enabled_register();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	private static function qr_enabled(): bool {
		if ( ! self::service( 'QrLogin' ) || ! method_exists( QrLogin::class, 'enabled' ) ) return false;
		try {
			return (bool) QrLogin::enabled();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	private static function invite_required(): bool {
		return self::service( 'Referrals' ) && (string) Settings::get( 'affiliate_require_invite', '0' ) === '1';
	}

	private static function invite_code_input(): string {
		$candidates = [];
		if ( isset( $_POST['lt_invite'] ) && is_string( $_POST['lt_invite'] ) ) $candidates[] = wp_unslash( $_POST['lt_invite'] );
		if ( isset( $_GET['invite'] ) && is_string( $_GET['invite'] ) ) $candidates[] = wp_unslash( $_GET['invite'] );
		if ( isset( $_COOKIE['lt_invite_code'] ) && is_string( $_COOKIE['lt_invite_code'] ) ) $candidates[] = wp_unslash( $_COOKIE['lt_invite_code'] );
		foreach ( $candidates as $candidate ) {
			$candidate = sanitize_text_field( trim( $candidate ) );
			if ( $candidate !== '' && strlen( $candidate ) <= 32 ) return strtoupper( $candidate );
		}
		return '';
	}

	private static function invite_from_cookie(): string {
		if ( ! isset( $_COOKIE['lt_invite_code'] ) || ! is_string( $_COOKIE['lt_invite_code'] ) ) return '';
		$code = sanitize_text_field( trim( wp_unslash( $_COOKIE['lt_invite_code'] ) ) );
		return strlen( $code ) <= 32 ? strtoupper( $code ) : '';
	}

	private static function affiliate_enabled(): bool {
		if ( self::service( 'Referrals' ) && method_exists( Referrals::class, 'enabled' ) ) {
			try {
				return (bool) Referrals::enabled();
			} catch ( \Throwable $e ) {
				return false;
			}
		}
		return (string) Settings::get( 'affiliate_enabled', '1' ) === '1';
	}

	private static function messages_unread( int $uid ): int {
		if ( ! self::service( 'Messages' ) || ! method_exists( Messages::class, 'enabled' ) ) return 0;
		try {
			if ( ! Messages::enabled() ) return 0;
			return max( 0, (int) Messages::unread( $uid ) );
		} catch ( \Throwable $e ) {
			return 0;
		}
	}

	private static function mask_phone( string $phone ): string {
		$length = strlen( $phone );
		if ( $length === 0 ) return '';
		if ( $length <= 4 ) return str_repeat( '*', $length );
		if ( $length <= 7 ) return substr( $phone, 0, 1 ) . str_repeat( '*', $length - 3 ) . substr( $phone, -2 );
		return substr( $phone, 0, 3 ) . str_repeat( '*', $length - 7 ) . substr( $phone, -4 );
	}

	/* ---------------------------------------------------------------------
	 * Menu
	 * ------------------------------------------------------------------ */

	/** @return array{0:array<string,array>,1:int} */
	private static function member_menu( int $uid ): array {
		$items = [
			'profile' => [ 'user-round', '个人资料', '账户' ],
			'security' => [ 'shield-check', '账号安全', '账户' ],
		];
		if ( Notifications::enabled() ) $items['notifications'] = [ 'bell', '系统通知', '账户' ];
		if ( Favorites::enabled() ) $items['favorites'] = [ 'bookmark', '我的收藏', '账户' ];
		$items['comments'] = [ 'message-circle', '我的评论', '账户' ];
		$items['wallet'] = [ 'wallet', '我的钱包', '资产' ];
		$items['orders'] = [ 'receipt', '我的订单', '资产' ];
		$items['membership'] = [ 'crown', '会员中心', '资产' ];
		if ( class_exists( \Litheme\Saas\Config::class ) && \Litheme\Saas\Config::enabled() ) {
			$items['landings'] = [ 'layout-dashboard', '我的落地页', '资产' ];
		}
		$items['cards'] = [ 'ticket', '我的卡密', '资产' ];
		$items['points'] = [ 'coins', '我的积分', '资产' ];
		$items['referrals'] = [ 'share-2', '推广中心', '资产' ];
		$items['messages'] = [ 'messages-square', '我的私信', '社交' ];
		$items['following'] = [ 'users', '我的关注', '社交' ];

		$unread = Notifications::unread();
		$messages = self::messages_unread( $uid );
		$menu = [];
		foreach ( $items as $key => [ $icon, $label, $group ] ) {
			$url = 'landings' === $key && class_exists( \Litheme\Saas\Config::class )
				? \Litheme\Saas\Config::app_url()
				: self::url( $key );
			$link = [
				'icon' => $icon, 'label' => $label, 'url' => $url,
				'group' => $group, 'full' => ! in_array( $key, self::VUE_MEMBER, true ),
			];
			if ( $key === 'notifications' && $unread ) $link['badge'] = (int) $unread;
			if ( $key === 'messages' && $messages ) $link['badge'] = (int) $messages;
			$menu[ $key ] = $link;
		}
		return [ $menu, (int) $unread ];
	}

	/* ---------------------------------------------------------------------
	 * View
	 * ------------------------------------------------------------------ */

	/** Both the initial HTML and in-page navigation use this request's authorized section. */
	public static function view(): array {
		$section = self::$section;
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		if ( ! is_user_logged_in() ) return self::guest_view( $section, $site );

		// wp_update_user clears the object cache but the current request can still hold the old WP_User.
		$user = get_userdata( get_current_user_id() );
		if ( ! $user ) wp_die( '账号不可用，请重新登录。', '', [ 'response' => 403 ] );
		$can_edit = current_user_can( 'edit_user', $user->ID );
		[ $menu, $unread ] = self::member_menu( $user->ID );
		$favorites = $section === 'favorites' ? Favorites::page() : null;
		$page = $section === 'notifications' ? self::inbox_page() : ( $favorites['number'] ?? self::page_number( $section ) );
		$view = [
			'section' => $section, 'site' => $site, 'member' => true, 'menu' => $menu,
			'action' => self::url( $section, $page ), 'nonce' => wp_create_nonce( 'lt_' . $section ),
			'name' => wp_specialchars_decode( $user->display_name, ENT_QUOTES ),
			'joined' => get_date_from_gmt( $user->user_registered, 'Y年n月' ),
			'avatar' => get_option( 'show_avatars' ) ? (string) get_avatar_url( $user->ID, [ 'size' => 192 ] ) : '',
			'logout' => wp_specialchars_decode( wp_logout_url( home_url( '/' ) ), ENT_QUOTES ),
			'canEdit' => $can_edit, 'unread' => $unread, 'feedback' => self::feedback() ?: null,
		];

		switch ( $section ) {
			case 'profile':
				$view['bio'] = wp_strip_all_tags( $user->description );
				$view['upload'] = $can_edit && Avatars::enabled() ? [
					'endpoint' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'lt_avatar' ),
				] : null;
				return $view;

			case 'security':
				$phone = (string) get_user_meta( $user->ID, 'lt_phone', true );
				$view['username'] = $user->user_login;
				$view['recover'] = wp_lostpassword_url();
				$view['phone'] = $phone;
				$view['phoneMasked'] = self::mask_phone( $phone );
				$view['phoneEnabled'] = self::service( 'PhoneAuth' ) && method_exists( PhoneAuth::class, 'bind' );
				$view['phoneDraft'] = (string) ( self::$old['phone'] ?? '' );
				return $view;

			case 'notifications':
				$rows = Notifications::inbox( $page );
				$view['ready'] = Notifications::ready();
				$view['items'] = array_map( static fn( $row ) => [
					'id' => (string) $row->id, 'title' => $row->title, 'message' => $row->message,
					'date' => get_date_from_gmt( $row->created_at, 'Y-m-d H:i' ), 'read' => $row->read_at !== null,
				], array_slice( $rows, 0, 10 ) );
				$view['prev'] = $page > 1 ? self::url( $section, $page - 1 ) : '';
				$view['next'] = count( $rows ) > 10 ? self::url( $section, $page + 1 ) : '';
				return $view;

			case 'favorites':
				$view['favorites'] = Favorites::items( $favorites['ids'] );
				$view['prev'] = $page > 1 ? self::url( $section, $page - 1 ) : '';
				$view['next'] = $page < $favorites['pages'] ? self::url( $section, $page + 1 ) : '';
				return $view;

			case 'comments':
				$view['comments'] = self::comments( $user->ID );
				return $view;

			case 'wallet':
				return array_merge( $view, self::wallet_view( $user->ID, $page ) );

			case 'orders':
				return array_merge( $view, self::orders_view( $user->ID, $page ) );

			case 'membership':
				return array_merge( $view, self::membership_view( $user->ID ) );

			case 'cards':
				return array_merge( $view, self::cards_view( $user->ID, $page ) );

			case 'points':
				return array_merge( $view, self::points_view( $user->ID, $page ) );

			case 'referrals':
				return array_merge( $view, self::referrals_view( $user->ID, $page ) );

			case 'messages':
				return array_merge( $view, self::messages_view( $user->ID, $page ) );

			case 'following':
				return array_merge( $view, self::following_view( $user->ID, $page ) );
		}

		$view['comments'] = self::comments( $user->ID );
		return $view;
	}

	private static function guest_view( string $section, string $site ): array {
		$phone_login = self::phone_login_enabled();
		$phone_register = self::phone_register_enabled();
		$qr = self::qr_enabled();
		$actions = [
			'login' => site_url( 'wp-login.php', 'login_post' ),
			'register' => site_url( 'wp-login.php?action=register', 'login_post' ),
			'recover' => network_site_url( 'wp-login.php?action=lostpassword', 'login_post' ),
			'phone' => self::url( 'phone' ),
			'register_phone' => self::url( 'register_phone' ),
		];
		$view = [
			'section' => $section, 'site' => $site, 'member' => false,
			'action' => $actions[ $section ] ?? '',
			'redirect' => match ( $section ) {
				'register' => self::url( 'registered' ),
				'recover' => self::url( 'sent' ),
				default => self::destination(),
			},
			'login' => self::url( 'login' ),
			'recover' => self::url( 'recover' ),
			'register' => self::can_register() ? ( is_multisite() ? wp_registration_url() : self::url( 'register' ) ) : '',
			'invite' => self::invite_code_input(),
			'inviteRequired' => self::invite_required(),
			'phoneLoginUrl' => $phone_login ? self::url( 'phone' ) : '',
			'phoneRegisterUrl' => $phone_register ? self::url( 'register_phone' ) : '',
			'qrLoginUrl' => $qr ? self::url( 'qr' ) : '',
			'feedback' => self::feedback() ?: null,
		];
		if ( in_array( $section, [ 'phone', 'register_phone' ], true ) ) {
			$view = array_merge( $view, [
				'nonce' => wp_create_nonce( 'lt_' . $section ),
				'return_to' => self::destination(),
				'phone' => (string) ( self::$old['phone'] ?? '' ),
				'username' => (string) ( self::$old['username'] ?? '' ),
				'email' => (string) ( self::$old['email'] ?? '' ),
				'invite' => (string) ( self::$old['invite'] ?? self::invite_code_input() ),
				'phoneLoginEnabled' => $phone_login,
				'phoneRegisterEnabled' => $phone_register,
			] );
		}
		return $view;
	}

	/* ---------------------------------------------------------------------
	 * Section data
	 * ------------------------------------------------------------------ */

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
			'landingsUrl' => ( class_exists( \Litheme\Saas\Config::class ) && \Litheme\Saas\Config::enabled() ) ? \Litheme\Saas\Config::app_url() : '',
			'affiliateEnabled' => self::affiliate_enabled(),
			'withdrawEnabled' => self::affiliate_enabled() || ( class_exists( \Litheme\Saas\Config::class ) && \Litheme\Saas\Config::enabled() && \Litheme\Saas\Config::withdraw_enabled() ),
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
		if ( class_exists( \Litheme\Saas\Settlements::class ) ) {
			try {
				$pending = \Litheme\Saas\Settlements::pending_for_user( $uid );
				$data['pendingSettlement'] = $pending;
				$data['pendingSettlementLabel'] = self::money( $pending );
			} catch ( \Throwable $e ) {
				// Ignore before table upgrade.
			}
		}
		if ( ! empty( $data['withdrawEnabled'] ) ) {
			global $wpdb;
			$wd_tbl = \Litheme\Commerce\Db::table( 'withdrawals' );
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wd_tbl ) ) === $wd_tbl ) {
				$wd_rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wd_tbl} WHERE user_id = %d ORDER BY id DESC LIMIT 10", $uid ) );
				$m_labels = $data['withdrawMethods'];
				$s_labels = [
					'pending'    => '待人工审核',
					'queued'     => '待自动打款',
					'processing' => '渠道对账中',
					'paid'       => '已打款',
					'rejected'   => '已退回',
				];
				foreach ( $wd_rows ?: [] as $w ) {
					$data['withdrawals'][] = [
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
			}
		}
		return $data;
	}

	private static function order_item( array $order ): array {
		$status = (string) ( $order['status'] ?? '' );
		$item_type = (string) ( $order['item_type'] ?? '' );
		$type_labels = [
			'card' => '卡密商品', 'workspace_pack' => '工作空间权益包', 'membership' => '会员方案', 'landing' => '落地页商品', 'read' => '付费阅读',
			'copy' => '付费复制', 'download' => '付费下载', 'block' => '付费内容',
		];
		$status_labels = [ 'pending' => '待支付', 'paid' => '已支付', 'cancelled' => '已取消', 'refunded' => '已退款' ];
		$fulfillment_labels = [ 'none' => '无需履约', 'pending' => '待发放', 'done' => '已发放', 'failed' => '发放失败' ];
		$status_label = (string) ( $order['status_label'] ?? '' );
		if ( $status_label === '' && self::service( 'Orders' ) && method_exists( Orders::class, 'status_label' ) ) {
			try {
				$status_label = (string) Orders::status_label( $status );
			} catch ( \Throwable $e ) {
				$status_label = '';
			}
		}
		$fulfillment = (string) ( $order['fulfillment'] ?? 'none' );
		$fulfillment_label = (string) ( $order['fulfillment_label'] ?? '' );
		if ( $fulfillment_label === '' && self::service( 'Orders' ) && method_exists( Orders::class, 'fulfillment_label' ) ) {
			try {
				$fulfillment_label = (string) Orders::fulfillment_label( $fulfillment );
			} catch ( \Throwable $e ) {
				$fulfillment_label = '';
			}
		}
		$checkout = '';
		$success = '';
		if ( self::service( 'Orders' ) ) {
			try {
				if ( $status === 'pending' && method_exists( Orders::class, 'checkout_url' ) ) $checkout = (string) Orders::checkout_url( $order );
				if ( method_exists( Orders::class, 'success_url' ) ) $success = (string) Orders::success_url( $order );
			} catch ( \Throwable $e ) {
				$checkout = $checkout ?: '';
				$success = $success ?: '';
			}
		}
		return [
			'id' => (int) ( $order['id'] ?? 0 ),
			'order_no' => (string) ( $order['order_no'] ?? '' ),
			'title' => (string) ( $order['title'] ?? '' ),
			'item_type' => $item_type,
			'item_type_label' => $type_labels[ $item_type ] ?? '订单',
			'quantity' => (int) ( $order['quantity'] ?? 1 ),
			'amount_label' => self::money( (int) ( $order['amount'] ?? 0 ) ),
			'discount_label' => self::money( (int) ( $order['discount_amount'] ?? 0 ) ),
			'payable_label' => self::money( (int) ( $order['payable_amount'] ?? 0 ) ),
			'paid_label' => self::money( (int) ( $order['paid_amount'] ?? 0 ) ),
			'status' => $status,
			'status_label' => $status_label !== '' ? $status_label : ( $status_labels[ $status ] ?? $status ),
			'fulfillment' => $fulfillment,
			'fulfillment_label' => $fulfillment_label !== '' ? $fulfillment_label : ( $fulfillment_labels[ $fulfillment ] ?? '' ),
			'created' => self::date_label( $order['created_at'] ?? '' ),
			'paid_at' => self::date_label( $order['paid_at'] ?? '' ),
			'checkout_url' => $checkout,
			'success_url' => $success,
			'can_cancel' => $status === 'pending',
		];
	}

	/** Orders::for_user() caps each query; walk the pages for card/filter views. */
	private static function orders_for_user_all( int $uid, int $max = 2000 ): array {
		$all = [];
		for ( $offset = 0; $offset < $max; $offset += 200 ) {
			$batch = (array) Orders::for_user( $uid, 200, $offset );
			foreach ( $batch as $row ) {
				if ( is_array( $row ) ) $all[] = $row;
			}
			if ( count( $batch ) < 200 ) break;
		}
		return $all;
	}

	private static function orders_view( int $uid, int $page ): array {
		$status = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		$allowed = [ 'all', 'pending', 'paid', 'cancelled', 'refunded' ];
		if ( ! in_array( $status, $allowed, true ) ) $status = 'all';
		$labels = [ 'all' => '全部', 'pending' => '待支付', 'paid' => '已支付', 'cancelled' => '已取消', 'refunded' => '已退款' ];
		$data = [
			'ordersAvailable' => self::service( 'Orders' ),
			'ordersNotice' => '',
			'orders' => [],
			'orderTotal' => 0,
			'statusFilter' => $status,
			'statusTabs' => [],
			'prev' => '',
			'next' => '',
			'page' => 1,
			'pages' => 1,
		];
		foreach ( $labels as $key => $label ) {
			$data['statusTabs'][] = [
				'key' => $key, 'label' => $label,
				'url' => self::url( 'orders', 1, $key === 'all' ? [] : [ 'status' => $key ] ),
			];
		}
		if ( ! self::service( 'Orders' ) ) {
			$data['ordersNotice'] = '订单服务尚未启用。';
			return $data;
		}
		try {
			if ( $status === 'all' ) {
				$total = max( 0, (int) Orders::count_for_user( $uid ) );
				$pages = max( 1, (int) ceil( $total / 10 ) );
				$page = min( $pages, max( 1, $page ) );
				$rows = (array) Orders::for_user( $uid, 10, ( $page - 1 ) * 10 );
			} else {
				$all = self::orders_for_user_all( $uid );
				$filtered = array_values( array_filter( $all, static fn( $order ) => is_array( $order ) && ( $order['status'] ?? '' ) === $status ) );
				$total = count( $filtered );
				$pages = max( 1, (int) ceil( $total / 10 ) );
				$page = min( $pages, max( 1, $page ) );
				$rows = array_slice( $filtered, ( $page - 1 ) * 10, 10 );
			}
			foreach ( $rows as $order ) {
				if ( is_array( $order ) ) $data['orders'][] = self::order_item( $order );
			}
			$data['orderTotal'] = $total;
			$data = array_merge( $data, self::paginate( 'orders', $page, $pages, $status === 'all' ? [] : [ 'status' => $status ] ) );
		} catch ( \Throwable $e ) {
			$data['ordersNotice'] = '订单数据暂时无法加载，请稍后重试。';
			$data['orders'] = [];
		}
		return $data;
	}

	private static function membership_view( int $uid ): array {
		$enabled = (string) Settings::get( 'membership_enabled', '1' ) === '1';
		$data = [
			'membershipEnabled' => $enabled,
			'membershipAvailable' => self::service( 'Memberships' ),
			'membershipNotice' => '',
			'activeMembership' => null,
			'showCreatorBenefits' => class_exists( \Litheme\Saas\QuotaGuard::class ) && \Litheme\Saas\Config::enabled(),
			'plans' => [],
			'buyUrl' => add_query_arg( 'lt_buy', '1', home_url( '/' ) ),
			'purchaseNonce' => wp_create_nonce( 'lt_purchase' ),
			'returnUrl' => self::url( 'membership' ),
			'shopUrl' => add_query_arg( 'lt_shop', '1', home_url( '/' ) ),
		];
		if ( ! self::service( 'Memberships' ) ) {
			$data['membershipNotice'] = '会员服务尚未启用。';
			return $data;
		}
		if ( ! $enabled ) {
			$data['membershipNotice'] = '会员功能暂未开启。';
			return $data;
		}
		try {
			$active = Memberships::active_for_user( $uid );
			if ( is_array( $active ) ) {
				$plan = is_array( $active['plan'] ?? null ) ? $active['plan'] : [];
				$subscription = is_array( $active['subscription'] ?? null ) ? $active['subscription'] : [];
				$data['activeMembership'] = [
					'plan_id' => (int) ( $subscription['plan_id'] ?? $plan['id'] ?? 0 ),
					'title' => (string) ( $plan['title'] ?? '' ),
					'badge' => (string) ( $plan['badge'] ?? '' ),
					'expires_at' => self::date_label( $active['expires_at'] ?? ( $subscription['expires_at'] ?? '' ), 'Y-m-d' ),
					'started_at' => self::date_label( $subscription['starts_at'] ?? '', 'Y-m-d' ),
					'days_left' => max( 0, (int) ( $active['days_left'] ?? 0 ) ),
				];
			}
			$group_names = self::service( 'Groups' ) ? array_column( \Litheme\Commerce\Groups::all(), 'name', 'id' ) : [];
			foreach ( (array) Memberships::plans( true ) as $plan ) {
				if ( ! is_array( $plan ) ) continue;
				$features = $plan['feature_list'] ?? null;
				if ( ! is_array( $features ) ) {
					$raw = $plan['features'] ?? '';
					$features = is_array( $raw ) ? $raw : preg_split( '/\r\n|\r|\n/', (string) $raw );
				}
				$features = array_values( array_filter( array_map( static function ( $feature ) {
					return trim( wp_strip_all_tags( (string) $feature ) );
				}, (array) $features ), static fn( $feature ) => $feature !== '' ) );
				$price = (int) ( $plan['price'] ?? 0 );
				$original = (int) ( $plan['original_price'] ?? 0 );
				$data['plans'][] = [
					'id' => (int) ( $plan['id'] ?? 0 ),
					'title' => (string) ( $plan['title'] ?? '' ),
					'subtitle' => (string) ( $plan['subtitle'] ?? '' ),
					'description' => trim( wp_strip_all_tags( (string) ( $plan['description'] ?? '' ) ) ),
					'price' => $price,
					'price_label' => self::money( $price ),
					'original_price_label' => $original > $price ? self::money( $original ) : '',
					'duration_days' => max( 1, (int) ( $plan['duration_days'] ?? 30 ) ),
					'badge' => (string) ( $plan['badge'] ?? '' ),
					'features' => $features,
					'discount_rate' => (int) ( $plan['discount_rate'] ?? 100 ),
					'resourceGroup' => $group_names[ $plan['group_id'] ] ?? '',
					'creatorBenefits' => $data['showCreatorBenefits'] ? \Litheme\Saas\QuotaGuard::vip_benefits( $plan ) : [],
					'is_current' => ! empty( $data['activeMembership'] ) && (int) $data['activeMembership']['plan_id'] === (int) ( $plan['id'] ?? 0 ),
				];
			}
		} catch ( \Throwable $e ) {
			$data['membershipNotice'] = '会员数据暂时无法加载，请稍后重试。';
			$data['plans'] = [];
			$data['activeMembership'] = null;
		}
		return $data;
	}

	private static function cards_view( int $uid, int $page ): array {
		$data = [
			'cardsAvailable' => self::service( 'Orders' ),
			'cardsNotice' => '',
			'cardOrders' => [],
			'cardTotal' => 0,
			'shopUrl' => add_query_arg( 'lt_shop', '1', home_url( '/' ) ),
			'prev' => '',
			'next' => '',
			'page' => 1,
			'pages' => 1,
		];
		if ( ! self::service( 'Orders' ) ) {
			$data['cardsNotice'] = '订单服务尚未启用。';
			return $data;
		}
		try {
			$all = self::orders_for_user_all( $uid, 4000 );
			$paid = array_values( array_filter( $all, static fn( $order ) => is_array( $order ) && ( $order['status'] ?? '' ) === 'paid' && ( $order['item_type'] ?? '' ) === 'card' ) );
			$total = count( $paid );
			$pages = max( 1, (int) ceil( $total / 10 ) );
			$page = min( $pages, max( 1, $page ) );
			foreach ( array_slice( $paid, ( $page - 1 ) * 10, 10 ) as $order ) {
				$order_id = (int) ( $order['id'] ?? 0 );
				$delivery_type = 'cards';
				$content = '';
				if ( self::service( 'Shop' ) && method_exists( Shop::class, 'product' ) ) {
					try {
						$product = Shop::product( (int) ( $order['item_id'] ?? 0 ) );
						if ( is_array( $product ) ) {
							$delivery_type = (string) ( $product['delivery_type'] ?? 'cards' );
							$content = (string) ( $product['delivery_content'] ?? '' );
						}
					} catch ( \Throwable $e ) {
						$delivery_type = 'cards';
					}
				}
				$cards = [];
				if ( method_exists( Orders::class, 'delivered_cards' ) ) {
					foreach ( (array) Orders::delivered_cards( $order_id ) as $card ) {
						$no = (string) self::val( $card, 'card_no', '' );
						$secret = (string) self::val( $card, 'card_secret', '' );
						if ( $no !== '' || $secret !== '' ) $cards[] = [ 'card_no' => $no, 'card_secret' => $secret ];
					}
				}
				$success = '';
				if ( method_exists( Orders::class, 'success_url' ) ) {
					try {
						$success = (string) Orders::success_url( $order );
					} catch ( \Throwable $e ) {
						$success = '';
					}
				}
				$data['cardOrders'][] = [
					'id' => $order_id,
					'order_no' => (string) ( $order['order_no'] ?? '' ),
					'title' => (string) ( $order['title'] ?? '' ),
					'quantity' => (int) ( $order['quantity'] ?? 1 ),
					'paid_at' => self::date_label( $order['paid_at'] ?? ( $order['created_at'] ?? '' ) ),
					'delivery_type' => $delivery_type === 'content' ? 'content' : 'cards',
					'content' => $content,
					'cards' => $cards,
					'view_url' => $success,
				];
			}
			$data['cardTotal'] = $total;
			$data = array_merge( $data, self::paginate( 'cards', $page, $pages ) );
		} catch ( \Throwable $e ) {
			$data['cardsNotice'] = '卡密数据暂时无法加载，请稍后重试。';
			$data['cardOrders'] = [];
		}
		return $data;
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

	private static function messages_view( int $uid, int $page ): array {
		$available = self::service( 'Messages' );
		$enabled = false;
		if ( $available && method_exists( Messages::class, 'enabled' ) ) {
			try {
				$enabled = (bool) Messages::enabled();
			} catch ( \Throwable $e ) {
				$enabled = false;
			}
		}
		$data = [
			'messagesAvailable' => $available,
			'messagesEnabled' => $enabled,
			'messagesNotice' => '',
			'messagesUnread' => 0,
			'threads' => [],
			'threadsTotal' => 0,
			'thread' => null,
			'compose' => null,
			'threadError' => '',
			'prev' => '',
			'next' => '',
			'page' => 1,
			'pages' => 1,
		];
		if ( ! $available ) {
			$data['messagesNotice'] = '私信服务尚未启用。';
			return $data;
		}
		if ( ! $enabled ) {
			$data['messagesNotice'] = '私信功能暂未开启。';
			return $data;
		}
		try {
			$data['messagesUnread'] = max( 0, (int) Messages::unread( $uid ) );
			$thread_id = (int) filter_var( $_GET['thread'] ?? 0, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
			$to_id = (int) filter_var( $_GET['to'] ?? 0, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
			if ( $thread_id > 0 ) {
				$thread = Messages::thread( $thread_id, $uid );
				if ( is_wp_error( $thread ) ) {
					$data['threadError'] = $thread->get_error_message();
				} elseif ( is_array( $thread ) ) {
					$with = is_array( $thread['with'] ?? null ) ? $thread['with'] : [];
					$messages = [];
					foreach ( (array) ( $thread['messages'] ?? [] ) as $message ) {
						if ( ! is_array( $message ) ) continue;
						$messages[] = [
							'id' => (int) ( $message['id'] ?? 0 ),
							'mine' => ! empty( $message['mine'] ),
							'sender_id' => (int) ( $message['sender_id'] ?? 0 ),
							'sender_name' => (string) ( $message['sender_name'] ?? '' ),
							'avatar' => (string) ( $message['avatar'] ?? '' ),
							'body' => (string) ( $message['body'] ?? '' ),
							'date' => self::date_label( $message['date'] ?? '' ),
						];
					}
					$data['thread'] = [
						'id' => (int) ( $thread['id'] ?? $thread_id ),
						'subject' => (string) ( $thread['subject'] ?? '' ),
						'with' => [
							'id' => (int) ( $with['id'] ?? 0 ),
							'name' => (string) ( $with['name'] ?? '用户' ),
							'avatar' => (string) ( $with['avatar'] ?? '' ),
						],
						'messages' => $messages,
					];
				}
			} elseif ( $to_id > 0 ) {
				$user = get_userdata( $to_id );
				if ( $user ) {
					$data['compose'] = [
						'id' => (int) $user->ID,
						'name' => wp_specialchars_decode( $user->display_name, ENT_QUOTES ),
						'avatar' => get_option( 'show_avatars' ) ? (string) get_avatar_url( $user->ID, [ 'size' => 96 ] ) : '',
						'bio' => wp_strip_all_tags( (string) $user->description ),
						'profile_url' => get_author_posts_url( $user->ID ),
					];
				} else {
					$data['threadError'] = '收件人不存在。';
				}
			}
			$total = max( 0, (int) Messages::count_threads( $uid ) );
			$pages = max( 1, (int) ceil( $total / 20 ) );
			$page = min( $pages, max( 1, $page ) );
			foreach ( (array) Messages::threads( $uid, 20, ( $page - 1 ) * 20 ) as $row ) {
				if ( ! is_array( $row ) ) continue;
				$with = is_array( $row['with'] ?? null ) ? $row['with'] : [];
				$tid = (int) ( $row['thread_id'] ?? 0 );
				$data['threads'][] = [
					'thread_id' => $tid,
					'subject' => (string) ( $row['subject'] ?? '' ),
					'preview' => (string) ( $row['preview'] ?? '' ),
					'unread' => (int) ( $row['unread'] ?? 0 ),
					'date' => self::date_label( $row['date'] ?? '' ),
					'with' => [
						'id' => (int) ( $with['id'] ?? 0 ),
						'name' => (string) ( $with['name'] ?? '用户' ),
						'avatar' => (string) ( $with['avatar'] ?? '' ),
					],
					'url' => add_query_arg( 'thread', $tid, self::url( 'messages' ) ),
				];
			}
			$data['threadsTotal'] = $total;
			$extra = [];
			if ( ! empty( $data['thread'] ) ) $extra['thread'] = (int) $data['thread']['id'];
			elseif ( ! empty( $data['compose'] ) ) $extra['to'] = (int) $data['compose']['id'];
			$data = array_merge( $data, self::paginate( 'messages', $page, $pages, $extra ) );
		} catch ( \Throwable $e ) {
			$data['messagesNotice'] = '私信数据暂时无法加载，请稍后重试。';
			$data['threads'] = [];
		}
		return $data;
	}

	private static function people_items( array $rows, bool $messages_enabled ): array {
		$people = [];
		foreach ( $rows as $row ) {
			$id = (int) self::val( $row, 'id', 0 );
			if ( $id < 1 ) continue;
			$following = ! empty( self::val( $row, 'is_following', false ) );
			$people[] = [
				'id' => $id,
				'name' => (string) self::val( $row, 'name', '用户' ),
				'avatar' => (string) self::val( $row, 'avatar', '' ),
				'bio' => wp_strip_all_tags( (string) self::val( $row, 'bio', '' ) ),
				'is_following' => $following,
				'profile_url' => get_author_posts_url( $id ),
				'message_url' => $messages_enabled ? add_query_arg( 'to', $id, self::url( 'messages' ) ) : '',
			];
		}
		return $people;
	}

	private static function following_view( int $uid, int $page ): array {
		$available = self::service( 'Follows' );
		$enabled = false;
		if ( $available && method_exists( Follows::class, 'enabled' ) ) {
			try {
				$enabled = (bool) Follows::enabled();
			} catch ( \Throwable $e ) {
				$enabled = false;
			}
		}
		$messages_enabled = false;
		if ( self::service( 'Messages' ) && method_exists( Messages::class, 'enabled' ) ) {
			try {
				$messages_enabled = (bool) Messages::enabled();
			} catch ( \Throwable $e ) {
				$messages_enabled = false;
			}
		}
		$data = [
			'followingAvailable' => $available,
			'followEnabled' => $enabled,
			'followNotice' => '',
			'tab' => 'following',
			'tabs' => [],
			'people' => [],
			'followingCount' => 0,
			'followersCount' => 0,
			'total' => 0,
			'returnTo' => self::url( 'following' ),
			'prev' => '',
			'next' => '',
			'page' => 1,
			'pages' => 1,
			'messagesEnabled' => $messages_enabled,
		];
		if ( ! $available ) {
			$data['followNotice'] = '关注服务尚未启用。';
			return $data;
		}
		if ( ! $enabled ) {
			$data['followNotice'] = '关注功能暂未开启。';
			return $data;
		}
		try {
			$tab = isset( $_GET['view'] ) && is_string( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'following';
			if ( ! in_array( $tab, [ 'following', 'followers', 'discover' ], true ) ) $tab = 'following';
			$data['tab'] = $tab;
			$following_count = max( 0, (int) Follows::count_following( $uid ) );
			$followers_count = max( 0, (int) Follows::count_followers( $uid ) );
			$data['followingCount'] = $following_count;
			$data['followersCount'] = $followers_count;
			$data['tabs'] = [
				[ 'key' => 'following', 'label' => '关注中', 'count' => $following_count, 'url' => self::url( 'following' ) ],
				[ 'key' => 'followers', 'label' => '粉丝', 'count' => $followers_count, 'url' => self::url( 'following', 1, [ 'view' => 'followers' ] ) ],
				[ 'key' => 'discover', 'label' => '发现用户', 'count' => null, 'url' => self::url( 'following', 1, [ 'view' => 'discover' ] ) ],
			];
			$extra = $tab === 'following' ? [] : [ 'view' => $tab ];
			if ( $tab === 'discover' ) {
				$data['people'] = self::people_items( (array) Follows::suggestions( $uid, 24 ), $messages_enabled );
				$data['returnTo'] = self::url( 'following', 1, [ 'view' => 'discover' ] );
			} else {
				$total = $tab === 'followers' ? $followers_count : $following_count;
				$pages = max( 1, (int) ceil( $total / 20 ) );
				$page = min( $pages, max( 1, $page ) );
				$rows = $tab === 'followers' ? Follows::followers( $uid, 20, ( $page - 1 ) * 20 ) : Follows::following( $uid, 20, ( $page - 1 ) * 20 );
				$data['people'] = self::people_items( (array) $rows, $messages_enabled );
				$data['total'] = $total;
				$data = array_merge( $data, self::paginate( 'following', $page, $pages, $extra ) );
				$data['returnTo'] = $page > 1 ? self::url( 'following', $page, $extra ) : self::url( 'following', 1, $extra );
			}
		} catch ( \Throwable $e ) {
			$data['followNotice'] = '关注数据暂时无法加载，请稍后重试。';
			$data['people'] = [];
		}
		return $data;
	}

	/* ---------------------------------------------------------------------
	 * Routing and POST handling
	 * ------------------------------------------------------------------ */

	public static function route(): void {
		if ( ! isset( $_GET['lt_account'] ) || ! is_string( $_GET['lt_account'] ) || Preview::is_active() || ! self::enabled() || is_feed() ) return;
		self::$error = '';
		self::$notice = '';
		self::$old = [];
		$section = wp_unslash( $_GET['lt_account'] );
		$guest = [ 'login', 'recover', 'sent', 'registered' ];
		if ( ! is_multisite() && self::can_register() ) $guest[] = 'register';
		if ( self::phone_login_enabled() ) $guest[] = 'phone';
		if ( self::phone_register_enabled() ) $guest[] = 'register_phone';
		if ( self::qr_enabled() ) $guest[] = 'qr';
		$member = [ 'profile', 'security', 'comments' ];
		if ( Notifications::enabled() ) $member[] = 'notifications';
		if ( Favorites::enabled() ) $member[] = 'favorites';
		$member = array_merge( $member, self::COMMERCE_MEMBER );
		$allowed = is_user_logged_in() ? $member : $guest;
		self::$section = in_array( $section, $allowed, true ) ? $section : $allowed[0];
		nocache_headers();
		status_header( 200 );
		if ( ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) === 'POST' ) {
			if ( is_user_logged_in() ) self::submit( self::$section );
			else self::guest_submit( self::$section );
		}
		if ( wp_is_json_request() ) wp_send_json_success( self::view() );
		remove_action( 'template_redirect', 'redirect_canonical' );
		remove_action( 'wp_head', 'rel_canonical' );
		add_filter( 'wp_robots', 'wp_robots_sensitive_page' );
		add_filter( 'pre_get_document_title', static fn() => ( is_user_logged_in() ? '用户中心' : '账号服务' ) . ' · ' . esc_html( get_bloginfo( 'name' ) ), 30 );
		add_filter( 'template_include', static fn() => LITHEME_DIR . '/templates/account.php', 99 );
	}

	private static function forbidden( string $message ): void {
		if ( self::wants_json() ) wp_send_json_error( $message, 403 );
		wp_die( $message, '', [ 'response' => 403 ] );
	}

	private static function fail_guest( string $message, array $old = [] ): void {
		self::$old = array_merge( self::$old, $old );
		self::$error = $message;
		if ( self::wants_json() ) wp_send_json_error( $message, 422 );
	}

	private static function guest_submit( string $section ): void {
		if ( ! in_array( $section, [ 'phone', 'register_phone' ], true ) ) self::forbidden( '无效的操作。' );
		$nonce = $_POST['_lt_nonce'] ?? '';
		if ( ! is_string( $nonce ) || ! wp_verify_nonce( wp_unslash( $nonce ), 'lt_' . $section ) ) {
			self::forbidden( '页面已过期，请刷新后重试。' );
		}
		if ( $section === 'phone' ) self::phone_login_submit();
		else self::phone_register_submit();
	}

	private static function phone_login_submit(): void {
		if ( ! self::phone_login_enabled() ) self::forbidden( '手机号登录暂未开启。' );
		$action = self::field( 'lt_action' );
		$phone = trim( self::field( 'phone' ) );
		$old = [ 'phone' => $phone ];
		if ( $action === 'send_code' ) {
			$result = self::call( 'PhoneAuth', 'send_code', [ $phone, 'login' ] );
			if ( is_wp_error( $result ) ) {
				self::fail_guest( $result->get_error_message(), $old );
				return;
			}
			if ( self::wants_json() ) wp_send_json_success( $result );
			self::$old = $old;
			self::$notice = self::code_message( $result );
			return;
		}
		if ( $action !== '' && $action !== 'login' ) {
			self::fail_guest( '无效的操作。', $old );
			return;
		}
		$code = trim( self::field( 'code' ) );
		if ( $phone === '' ) {
			self::fail_guest( '请输入手机号。', $old );
			return;
		}
		if ( $code === '' ) {
			self::fail_guest( '请输入短信验证码。', $old );
			return;
		}
		$normalized = self::call( 'PhoneAuth', 'normalize_phone', [ $phone ] );
		if ( is_wp_error( $normalized ) ) {
			self::fail_guest( $normalized->get_error_message(), $old );
			return;
		}
		$uid = (int) self::call( 'PhoneAuth', 'user_by_phone', [ $normalized ] );
		if ( $uid < 1 ) {
			self::fail_guest( '该手机号尚未注册账号，请先注册。', $old );
			return;
		}
		$verified = self::call( 'PhoneAuth', 'verify_code', [ $normalized, $code, 'login' ] );
		if ( is_wp_error( $verified ) ) {
			self::fail_guest( $verified->get_error_message(), $old );
			return;
		}
		$login = self::call( 'PhoneAuth', 'login', [ $uid, true ] );
		if ( is_wp_error( $login ) ) {
			self::fail_guest( $login->get_error_message(), $old );
			return;
		}
		$target = self::destination();
		if ( self::wants_json() ) wp_send_json_success( [ 'logged_in' => true, 'redirect' => $target ] );
		wp_safe_redirect( $target, 303 );
		exit;
	}

	private static function phone_register_submit(): void {
		if ( ! self::phone_register_enabled() ) self::forbidden( '手机号注册暂未开启。' );
		$action = self::field( 'lt_action' );
		$phone = trim( self::field( 'phone' ) );
		$invite = trim( self::field( 'lt_invite' ) );
		if ( $invite === '' ) $invite = trim( self::field( 'invite' ) );
		$old = [
			'phone' => $phone,
			'username' => trim( self::field( 'username' ) ),
			'email' => trim( self::field( 'email' ) ),
			'invite' => $invite,
		];
		if ( $action === 'send_code' ) {
			$result = self::call( 'PhoneAuth', 'send_code', [ $phone, 'register' ] );
			if ( is_wp_error( $result ) ) {
				self::fail_guest( $result->get_error_message(), $old );
				return;
			}
			if ( self::wants_json() ) wp_send_json_success( $result );
			self::$old = $old;
			self::$notice = self::code_message( $result );
			return;
		}
		if ( $action !== '' && $action !== 'register' ) {
			self::fail_guest( '无效的操作。', $old );
			return;
		}
		$data = [
			'username' => $old['username'],
			'password' => self::field( 'password' ),
			'phone' => $phone,
			'code' => trim( self::field( 'code' ) ),
		];
		if ( $old['email'] !== '' ) $data['email'] = $old['email'];
		if ( $invite !== '' ) $data['invite'] = $invite;
		$result = self::call( 'PhoneAuth', 'register', [ $data ] );
		if ( is_wp_error( $result ) ) {
			self::fail_guest( $result->get_error_message(), $old );
			return;
		}
		$new_id = (int) $result;
		$code = $invite !== '' ? $invite : self::invite_from_cookie();
		if ( $new_id > 0 && $code !== '' && self::service( 'Referrals' ) && method_exists( Referrals::class, 'attribute' ) ) {
			try {
				if ( method_exists( Referrals::class, 'referred_by' ) && (int) Referrals::referred_by( $new_id ) === 0 ) {
					Referrals::attribute( $new_id, $code );
				}
			} catch ( \Throwable $e ) {
				// Referral attribution also runs on user_register; never fail registration here.
			}
		}
		$target = self::destination();
		if ( self::wants_json() ) wp_send_json_success( [ 'registered' => true, 'redirect' => $target ] );
		wp_safe_redirect( $target, 303 );
		exit;
	}

	private static function submit( string $section ): void {
		$id = get_current_user_id();
		$nonce = $_POST['_lt_nonce'] ?? '';
		if ( ! $id || $section !== self::$section || ! is_string( $nonce ) || ! wp_verify_nonce( wp_unslash( $nonce ), 'lt_' . $section ) ) {
			self::forbidden( '登录状态已变化，请刷新后重试。' );
		}
		if ( in_array( $section, [ 'profile', 'security' ], true ) && ! current_user_can( 'edit_user', $id ) ) self::forbidden( '无权更改资料。' );
		$action = self::field( 'lt_action' );
		if ( $section === 'security' && $action === 'send_phone_code' ) {
			self::send_bind_code();
			return;
		}

		$error = '';
		$notice = '';
		$saved = '1';
		$redirect = '';
		$json_thread = 0;

		switch ( $section ) {
			case 'profile':
				$error = self::save_profile( wp_get_current_user() );
				$notice = '资料已保存。';
				break;

			case 'security':
				if ( $action === 'bind_phone' ) {
					$phone = trim( self::field( 'phone' ) );
					$code = trim( self::field( 'code' ) );
					self::$old = [ 'phone' => $phone ];
					if ( $phone === '' ) {
						$error = '请输入要绑定的手机号。';
						break;
					}
					if ( $code === '' ) {
						$error = '请输入短信验证码。';
						break;
					}
					$result = self::call( 'PhoneAuth', 'bind', [ $id, $phone, $code ] );
					if ( is_wp_error( $result ) ) {
						$error = $result->get_error_message();
						break;
					}
					if ( $result === false ) {
						$error = '手机号绑定失败，请稍后重试。';
						break;
					}
					$notice = '手机号已绑定。';
					$saved = 'bind';
				} else {
					$error = self::change_password( wp_get_current_user() );
					$notice = '密码已更新。';
				}
				break;

			case 'notifications':
				$error = Notifications::mark_read( self::field( 'read' ) ) ? '' : '无法更新通知，请稍后重试。';
				break;

			case 'favorites':
				$error = Favorites::remove( self::field( 'remove' ) ) ? '' : '无法取消收藏，请刷新后重试。';
				break;

			case 'wallet':
				if ( $action === 'request_withdraw' ) {
					$amount = class_exists( Money::class ) ? Money::parse( self::field( 'amount' ) ) : null;
					if ( $amount === null || $amount <= 0 ) {
						$error = '请输入正确的提现金额（最多两位小数）。';
						break;
					}
					$method = self::field( 'method' );
					if ( ! in_array( $method, [ 'wechat', 'alipay', 'bank', 'paypal' ], true ) ) {
						$error = '请选择提现方式。';
						break;
					}
					$account = trim( self::field( 'account' ) );
					if ( $account === '' ) {
						$error = '请填写收款账号信息。';
						break;
					}
					if ( mb_strlen( $account ) > 200 ) {
						$error = '收款账号信息最多 200 个字。';
						break;
					}
					$result = self::call( 'Wallet', 'request_withdrawal', [ $id, $amount, $method, $account ] );
					if ( is_wp_error( $result ) ) {
						$error = $result->get_error_message();
						break;
					}
					$notice = is_array( $result ) && 'queued' === ( $result['status'] ?? '' )
						? '提现申请已进入自动打款队列，对应余额已冻结。'
						: '提现申请已提交，对应余额已冻结，请等待后台审核打款。';
					$saved = is_array( $result ) && 'queued' === ( $result['status'] ?? '' ) ? 'withdraw_queued' : 'withdraw';
					break;
				}
				if ( $action !== '' && $action !== 'redeem_voucher' ) {
					$error = '无效的操作。';
					break;
				}
				$code = trim( self::field( 'code' ) );
				if ( $code === '' ) {
					$error = '请输入代金券码。';
					break;
				}
				$result = self::call( 'Wallet', 'redeem_voucher', [ $id, $code ] );
				if ( is_wp_error( $result ) ) {
					$error = $result->get_error_message();
					break;
				}
				$notice = '代金券兑换成功，余额已更新。';
				break;

			case 'orders':
				if ( $action !== '' && $action !== 'cancel_order' ) {
					$error = '无效的操作。';
					break;
				}
				$order_id = (int) filter_var( self::field( 'order_id' ), FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
				if ( $order_id < 1 ) {
					$error = '订单不存在。';
					break;
				}
				$result = self::call( 'Orders', 'cancel', [ $order_id, $id ] );
				if ( is_wp_error( $result ) ) {
					$error = $result->get_error_message();
					break;
				}
				if ( ! is_array( $result ) ) {
					$error = '订单取消失败，请稍后重试。';
					break;
				}
				$notice = '订单已取消。';
				$saved = 'cancel';
				$extra = [];
				$status_filter = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
				if ( in_array( $status_filter, [ 'pending', 'paid', 'cancelled', 'refunded' ], true ) ) $extra['status'] = $status_filter;
				$redirect = add_query_arg( 'saved', 'cancel', self::url( 'orders', self::page_number( 'orders' ), $extra ) );
				break;

			case 'points':
				if ( $action !== '' && $action !== 'exchange_points' ) {
					$error = '无效的操作。';
					break;
				}
				$points = (int) filter_var( self::field( 'points' ), FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
				if ( $points < 1 ) {
					$error = '请输入要兑换的积分数量。';
					break;
				}
				$result = self::call( 'Points', 'exchange_for_wallet', [ $id, $points ] );
				if ( is_wp_error( $result ) ) {
					$error = $result->get_error_message();
					break;
				}
				if ( ! is_array( $result ) ) {
					$error = '积分兑换失败，请稍后重试。';
					break;
				}
				$notice = '积分兑换成功，余额已更新。';
				break;

			case 'referrals':
				if ( $action !== '' && $action !== 'request_withdraw' ) {
					$error = '无效的操作。';
					break;
				}
				$amount = class_exists( Money::class ) ? Money::parse( self::field( 'amount' ) ) : null;
				if ( $amount === null || $amount <= 0 ) {
					$error = '请输入正确的提现金额（最多两位小数）。';
					break;
				}
				$method = self::field( 'method' );
				if ( ! in_array( $method, [ 'wechat', 'alipay', 'bank', 'paypal' ], true ) ) {
					$error = '请选择提现方式。';
					break;
				}
				$account = trim( self::field( 'account' ) );
				if ( $account === '' ) {
					$error = '请填写收款账号信息。';
					break;
				}
				if ( mb_strlen( $account ) > 200 ) {
					$error = '收款账号信息最多 200 个字。';
					break;
				}
				$result = self::call( 'Wallet', 'request_withdrawal', [ $id, $amount, $method, $account ] );
				if ( is_wp_error( $result ) ) {
					$error = $result->get_error_message();
					break;
				}
				if ( ! is_array( $result ) ) {
					$error = '提现申请提交失败，请稍后重试。';
					break;
				}
				$notice = 'queued' === ( $result['status'] ?? '' )
					? '提现申请已进入自动打款队列，对应余额已冻结。'
					: '提现申请已提交，请等待审核。';
				$saved = 'queued' === ( $result['status'] ?? '' ) ? 'withdraw_queued' : '1';
				break;

			case 'messages':
				if ( $action !== '' && $action !== 'send_message' ) {
					$error = '无效的操作。';
					break;
				}
				if ( ! self::service( 'Messages' ) ) {
					$error = '私信服务尚未启用。';
					break;
				}
				$body = trim( self::field( 'body' ) );
				$subject = trim( self::field( 'subject' ) );
				$thread_id = (int) filter_var( self::field( 'thread_id' ), FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 0 ] ] );
				$to = (int) filter_var( self::field( 'to' ), FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 0 ] ] );
				if ( $to < 1 && $thread_id > 0 ) {
					$thread = self::call( 'Messages', 'thread', [ $thread_id, $id ] );
					if ( is_array( $thread ) && isset( $thread['with']['id'] ) ) $to = (int) $thread['with']['id'];
				}
				if ( $to < 1 ) {
					$error = '收件人不存在。';
					break;
				}
				if ( $body === '' ) {
					$error = '请输入私信内容。';
					break;
				}
				$result = self::call( 'Messages', 'send', [ $id, $to, $body, $subject, $thread_id ] );
				if ( is_wp_error( $result ) ) {
					$error = $result->get_error_message();
					break;
				}
				$tid = (int) $result;
				$notice = '私信已发送。';
				$saved = 'message';
				if ( $tid > 0 ) {
					$redirect = add_query_arg( [ 'thread' => $tid, 'saved' => 'message' ], self::url( 'messages' ) );
					$json_thread = $tid;
				}
				break;

			case 'following':
				if ( $action === '' ) {
					$fallback = self::field( 'follow_action' );
					if ( in_array( $fallback, [ 'follow', 'unfollow' ], true ) ) $action = $fallback;
				}
				if ( $action === '' ) $action = 'follow';
				if ( ! in_array( $action, [ 'follow', 'unfollow' ], true ) ) {
					$error = '无效的操作。';
					break;
				}
				$target = (int) filter_var( self::field( 'target_id' ), FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 0 ] ] );
				if ( $target < 1 ) {
					$target = (int) filter_var( self::field( 'follow_id' ), FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 0 ] ] );
				}
				if ( $target < 1 ) {
					$error = '用户不存在。';
					break;
				}
				if ( $target === $id ) {
					$error = '不能关注自己。';
					break;
				}
				if ( ! self::service( 'Follows' ) || ( method_exists( Follows::class, 'enabled' ) && ! Follows::enabled() ) ) {
					$error = '关注功能暂未开启。';
					break;
				}
				$result = self::call( 'Follows', $action === 'unfollow' ? 'unfollow' : 'follow', [ $id, $target ] );
				if ( is_wp_error( $result ) ) {
					$error = $result->get_error_message();
					break;
				}
				if ( $result === false ) {
					$error = $action === 'unfollow' ? '取消关注失败，请稍后重试。' : '关注失败，请稍后重试。';
					break;
				}
				$notice = $action === 'unfollow' ? '已取消关注。' : '已关注。';
				$saved = $action;
				$return_to = self::field( 'return_to' );
				if ( $return_to === '' ) $return_to = self::field( 'return' );
				if ( $return_to !== '' ) {
					$target_url = wp_validate_redirect( wp_unslash( $return_to ), self::url( 'following' ) );
					$redirect = add_query_arg( 'saved', $saved, $target_url );
				}
				break;

			default:
				$error = '无效的操作。';
		}

		self::$error = $error;
		if ( $error === '' && $notice !== '' ) self::$notice = $notice;

		if ( self::wants_json() ) {
			if ( $error !== '' ) wp_send_json_error( $error, 422 );
			if ( $json_thread > 0 ) $_GET['thread'] = $json_thread;
			$view = self::view();
			$view['feedback'] = [ 'text' => $notice !== '' ? $notice : '操作已完成。', 'error' => false ];
			wp_send_json_success( $view );
		}
		if ( $error !== '' ) return;
		if ( $redirect === '' ) {
			$redirect = match ( $section ) {
				'notifications' => self::url( $section, self::inbox_page() ),
				'favorites' => add_query_arg( 'saved', '1', self::url( $section, Favorites::page()['number'] ) ),
				'following' => add_query_arg( 'saved', $saved, self::url( 'following' ) ),
				default => add_query_arg( 'saved', $saved, self::url( $section ) ),
			};
		}
		wp_safe_redirect( $redirect, 303 );
		exit;
	}

	private static function send_bind_code(): void {
		$phone = trim( self::field( 'phone' ) );
		self::$old = [ 'phone' => $phone ];
		if ( $phone === '' ) {
			$message = '请输入要绑定的手机号。';
			if ( self::wants_json() ) wp_send_json_error( $message, 422 );
			self::$error = $message;
			return;
		}
		$result = self::call( 'PhoneAuth', 'send_code', [ $phone, 'bind' ] );
		if ( is_wp_error( $result ) ) {
			$message = $result->get_error_message();
			if ( self::wants_json() ) wp_send_json_error( $message, 422 );
			self::$error = $message;
			return;
		}
		if ( self::wants_json() ) {
			$view = self::view();
			$view['phone_code'] = $result;
			$view['feedback'] = [ 'text' => self::code_message( $result ), 'error' => false ];
			wp_send_json_success( $view );
		}
		self::$notice = self::code_message( $result );
	}

	private static function feedback(): array {
		if ( self::$error !== '' ) return [ 'text' => self::$error, 'error' => true ];
		if ( self::$notice !== '' ) return [ 'text' => self::$notice, 'error' => false ];
		$saved = $_GET['saved'] ?? '';
		if ( ! is_string( $saved ) || $saved === '' ) return [];
		$saved = sanitize_key( wp_unslash( $saved ) );
		$messages = [
			'profile' => [ '1' => '资料已保存。' ],
			'security' => [ '1' => '密码已更新。', 'bind' => '手机号已绑定。' ],
			'favorites' => [ '1' => '已取消收藏。' ],
			'wallet' => [
				'1'               => '代金券兑换成功，余额已更新。',
				'withdraw'        => '提现申请已提交，对应余额已冻结，请等待后台审核打款。',
				'withdraw_queued' => '提现申请已进入自动打款队列，对应余额已冻结。',
			],
			'orders' => [ '1' => '操作已完成。', 'cancel' => '订单已取消。' ],
			'points' => [ '1' => '积分兑换成功，余额已更新。' ],
			'referrals' => [
				'1'               => '提现申请已提交，请等待审核。',
				'withdraw_queued' => '提现申请已进入自动打款队列，对应余额已冻结。',
			],
			'messages' => [ '1' => '操作已完成。', 'message' => '私信已发送。' ],
			'following' => [ '1' => '操作已完成。', 'follow' => '已关注。', 'unfollow' => '已取消关注。' ],
			'membership' => [ '1' => '操作已完成。' ],
			'cards' => [ '1' => '操作已完成。' ],
		];
		$text = $messages[ self::$section ][ $saved ] ?? '';
		return $text !== '' ? [ 'text' => $text, 'error' => false ] : [];
	}

	private static function field( string $key ): string {
		return is_string( $_POST[ $key ] ?? null ) ? wp_unslash( $_POST[ $key ] ) : '';
	}

	private static function save_profile( \WP_User $user ): string {
		if ( ! is_string( $_POST['bio'] ?? null ) ) return '请检查个人简介。';
		$name = self::field( 'display_name' );
		$bio = str_replace( "\r\n", "\n", self::field( 'bio' ) );
		$changes = [ 'ID' => $user->ID ];
		if ( $name !== wp_specialchars_decode( $user->display_name, ENT_QUOTES ) ) {
			$name = sanitize_text_field( $name );
			// WordPress substitutes the login name for empty values, including "0".
			if ( empty( $name ) || mb_strlen( $name ) > 60 ) return '公开显示名应为 1 至 60 个字，不能仅为 0。';
			$changes['display_name'] = $name;
		}
		if ( $bio !== str_replace( "\r\n", "\n", wp_strip_all_tags( $user->description ) ) ) {
			$bio = sanitize_textarea_field( $bio );
			if ( mb_strlen( $bio ) > 500 ) return '简介最多 500 个字。';
			$changes['description'] = $bio;
		}
		if ( count( $changes ) === 1 ) return '';
		if ( is_wp_error( wp_update_user( wp_slash( $changes ) ) ) ) return '资料未能保存，请稍后重试。';
		Notifications::send( $user->ID, '个人资料已更新', '你的公开资料已更改。如果不是你本人操作，请及时修改密码。' );
		return '';
	}

	private static function change_password( \WP_User $user ): string {
		$current = self::field( 'current_password' );
		$next = self::field( 'new_password' );
		if ( $current === '' || ! wp_check_password( $current, $user->user_pass, $user->ID ) ) return '当前密码不正确。';
		if ( $next !== self::field( 'confirm_password' ) ) return '两次输入的新密码不一致。';
		if ( mb_strlen( $next ) < 12 || strlen( $next ) > 4096 || trim( $next ) !== $next || str_contains( $next, chr( 0 ) ) ) return '新密码至少 12 个字符，首尾不能留空格。';
		if ( $current === $next ) return '新密码不能与当前密码相同。';
		if ( is_wp_error( wp_update_user( [ 'ID' => $user->ID, 'user_pass' => $next ] ) ) ) return '密码未能更新，请稍后重试。';
		wp_destroy_other_sessions();
		Notifications::send( $user->ID, '登录密码已修改', '其他设备已退出登录。如果不是你本人操作，请立即找回密码并联系站点管理员。' );
		return '';
	}

	private static function comments( int $id ): array {
		$comments = get_comments( [
			'user_id' => $id, 'number' => 5, 'status' => 'approve', 'type' => 'comment',
			'post_status' => 'publish', 'post_type' => [ 'post', 'page' ],
		] );
		$items = [];
		foreach ( $comments as $comment ) {
			$post = get_post( $comment->comment_post_ID );
			if ( ! $post || post_password_required( $post ) ) continue;
			$items[] = [
				'url'   => esc_url_raw( get_comment_link( $comment ) ),
				'title' => wp_strip_all_tags( get_the_title( $post ) ),
				'text'  => wp_specialchars_decode( wp_html_excerpt( $comment->comment_content, 90, '…' ), ENT_QUOTES ),
				'date'  => get_comment_date( 'Y-m-d', $comment ),
			];
		}
		return $items;
	}

}
