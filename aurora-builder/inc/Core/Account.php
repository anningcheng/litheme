<?php
namespace Litheme\Core;

defined( 'ABSPATH' ) || exit;

/** 独立的账号路由，在普通固定链接站点上也可用；业务分区由 AccountSectionProvider 注入。 */
final class Account {
	private static string $section = '';
	private static string $error = '';
	private static string $notice = '';
	/** @var array<string,string> 为非 JSON POST 之后渲染的表单保留的值。 */
	private static array $old = [];
	/** @var array<string,AccountSectionProvider> 已注册的用户中心分区提供者。 */
	private static array $providers = [];

	private const VUE_GUEST = [ 'login', 'register', 'recover', 'registered', 'sent' ];
	private const VUE_MEMBER = [ 'profile', 'security', 'notifications', 'favorites', 'comments' ];

	public static function register_provider( AccountSectionProvider $provider ): void {
		self::$providers[ $provider::class ] = $provider;
	}

	/** @return AccountSectionProvider[] */
	private static function providers(): array {
		return array_values( self::$providers );
	}

	/** @return string[] */
	private static function provider_member_sections(): array {
		$sections = [];
		foreach ( self::providers() as $provider ) {
			$sections = array_merge( $sections, $provider->member_sections() );
		}
		return array_values( array_unique( $sections ) );
	}

	/** @return string[] */
	private static function provider_guest_sections(): array {
		$sections = [];
		foreach ( self::providers() as $provider ) {
			$sections = array_merge( $sections, $provider->guest_sections() );
		}
		return array_values( array_unique( $sections ) );
	}

	private static function provider_menu_items( int $uid ): array {
		$items = [];
		foreach ( self::providers() as $provider ) {
			foreach ( $provider->menu_items( $uid ) as $key => $item ) {
				if ( is_string( $key ) && is_array( $item ) ) $items[ $key ] = $item;
			}
		}
		return $items;
	}

	private static function provider_member_view( string $section, int $uid, int $page, array $context ): ?array {
		foreach ( self::providers() as $provider ) {
			if ( ! in_array( $section, $provider->member_sections(), true ) ) continue;
			$data = $provider->member_view( $section, $uid, $page, $context );
			if ( is_array( $data ) ) return $data;
		}
		return null;
	}

	private static function provider_view_extras( string $section, int $uid, int $page, array $data, array $context ): array {
		$extras = [];
		foreach ( self::providers() as $provider ) {
			$part = $provider->view_extras( $section, $uid, $page, $data, $context );
			if ( is_array( $part ) && $part ) $extras = array_replace( $extras, $part );
		}
		return $extras;
	}

	private static function provider_guest_view( string $section, array $context ): array {
		$extras = [];
		foreach ( self::providers() as $provider ) {
			$part = $provider->guest_view( $section, $context );
			if ( is_array( $part ) && $part ) $extras = array_replace( $extras, $part );
		}
		return $extras;
	}

	private static function provider_handle_post( string $section, int $uid, string $action, array $context ): ?array {
		foreach ( self::providers() as $provider ) {
			$result = $provider->handle_post( $section, $uid, $action, $context );
			if ( is_array( $result ) ) return $result;
		}
		return null;
	}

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

	/** @return array{0:array<string,array>,1:int} */
	private static function member_menu( int $uid ): array {
		$items = [
			'profile' => [ 'user-round', '个人资料', '账户', 10 ],
			'security' => [ 'shield-check', '账号安全', '账户', 20 ],
		];
		if ( Notifications::enabled() ) $items['notifications'] = [ 'bell', '系统通知', '账户', 30 ];
		if ( Favorites::enabled() ) $items['favorites'] = [ 'bookmark', '我的收藏', '账户', 40 ];
		$items['comments'] = [ 'message-circle', '我的评论', '账户', 50 ];

		$unread = Notifications::unread();
		$menu = [];
		foreach ( $items as $key => [ $icon, $label, $group, $order ] ) {
			$link = [
				'icon' => $icon, 'label' => $label, 'url' => self::url( $key ),
				'group' => $group, 'full' => ! in_array( $key, self::VUE_MEMBER, true ), 'order' => $order,
			];
			if ( $key === 'notifications' && $unread ) $link['badge'] = (int) $unread;
			$menu[ $key ] = $link;
		}
		foreach ( self::provider_menu_items( $uid ) as $key => $link ) {
			if ( ! isset( $link['icon'], $link['label'], $link['url'], $link['group'] ) ) continue;
			$link += [ 'full' => true, 'order' => 1000 ];
			$menu[ $key ] = $link;
		}
		uasort( $menu, static fn( array $a, array $b ): int => (int) ( $a['order'] ?? 1000 ) <=> (int) ( $b['order'] ?? 1000 ) );
		foreach ( $menu as &$link ) unset( $link['order'] );
		unset( $link );
		return [ $menu, (int) $unread ];
	}

	/** 初始 HTML 和页内导航都使用本次请求中已授权的分区。 */
	public static function view(): array {
		$section = self::$section;
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		if ( ! is_user_logged_in() ) return self::guest_view( $section, $site );

		// wp_update_user 会清除对象缓存，但当前请求仍可能持有旧的 WP_User。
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

		$result = $view;
		switch ( $section ) {
			case 'profile':
				$result['bio'] = wp_strip_all_tags( $user->description );
				$result['upload'] = $can_edit && Avatars::enabled() ? [
					'endpoint' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'lt_avatar' ),
				] : null;
				break;

			case 'security':
				$result['username'] = $user->user_login;
				$result['recover'] = wp_lostpassword_url();
				break;

			case 'notifications':
				$rows = Notifications::inbox( $page );
				$result['ready'] = Notifications::ready();
				$result['items'] = array_map( static fn( $row ) => [
					'id' => (string) $row->id, 'title' => $row->title, 'message' => $row->message,
					'date' => get_date_from_gmt( $row->created_at, 'Y-m-d H:i' ), 'read' => $row->read_at !== null,
				], array_slice( $rows, 0, 10 ) );
				$result['prev'] = $page > 1 ? self::url( $section, $page - 1 ) : '';
				$result['next'] = count( $rows ) > 10 ? self::url( $section, $page + 1 ) : '';
				break;

			case 'favorites':
				$result['favorites'] = Favorites::items( $favorites['ids'] );
				$result['prev'] = $page > 1 ? self::url( $section, $page - 1 ) : '';
				$result['next'] = $page < $favorites['pages'] ? self::url( $section, $page + 1 ) : '';
				break;

			case 'comments':
				$result['comments'] = self::comments( $user->ID );
				break;

			default:
				$provider_view = self::provider_member_view( $section, $user->ID, $page, [ 'old' => self::$old ] );
				if ( is_array( $provider_view ) ) {
					$result = array_merge( $result, $provider_view );
				} else {
					$result['comments'] = self::comments( $user->ID );
				}
		}

		$extras = self::provider_view_extras( $section, $user->ID, $page, $result, [ 'old' => self::$old ] );
		if ( $extras ) $result = array_replace( $result, $extras );
		return $result;
	}

	private static function guest_view( string $section, string $site ): array {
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
			'feedback' => self::feedback() ?: null,
		];
		$extras = self::provider_guest_view( $section, [ 'old' => self::$old ] );
		return $extras ? array_replace( $view, $extras ) : $view;
	}

	public static function route(): void {
		if ( ! isset( $_GET['lt_account'] ) || ! is_string( $_GET['lt_account'] ) || Preview::is_active() || ! self::enabled() || is_feed() ) return;
		self::$error = '';
		self::$notice = '';
		self::$old = [];
		$section = wp_unslash( $_GET['lt_account'] );
		$guest = [ 'login', 'recover', 'sent', 'registered' ];
		if ( ! is_multisite() && self::can_register() ) $guest[] = 'register';
		$guest = array_merge( $guest, self::provider_guest_sections() );
		$member = [ 'profile', 'security', 'comments' ];
		if ( Notifications::enabled() ) $member[] = 'notifications';
		if ( Favorites::enabled() ) $member[] = 'favorites';
		$member = array_merge( $member, self::provider_member_sections() );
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
		if ( ! in_array( $section, self::provider_guest_sections(), true ) ) self::forbidden( '无效的操作。' );
		$nonce = $_POST['_lt_nonce'] ?? '';
		if ( ! is_string( $nonce ) || ! wp_verify_nonce( wp_unslash( $nonce ), 'lt_' . $section ) ) {
			self::forbidden( '页面已过期，请刷新后重试。' );
		}
		$action = self::field( 'lt_action' );
		$result = self::provider_handle_post( $section, 0, $action, [ 'old' => self::$old, 'guest' => true ] );
		if ( ! is_array( $result ) ) self::forbidden( '无效的操作。' );
		if ( isset( $result['old'] ) && is_array( $result['old'] ) ) self::$old = array_merge( self::$old, $result['old'] );
		if ( ! empty( $result['error'] ) ) {
			self::fail_guest( (string) $result['error'] );
			return;
		}
		if ( array_key_exists( 'send_code', $result ) ) {
			if ( self::wants_json() ) wp_send_json_success( $result['send_code'] );
			self::$notice = self::code_message( $result['send_code'] );
			return;
		}
		if ( ! empty( $result['guest_success'] ) ) {
			$key = (string) $result['guest_success'];
			$target = isset( $result['redirect'] ) && is_string( $result['redirect'] ) && $result['redirect'] !== '' ? $result['redirect'] : self::destination();
			if ( self::wants_json() ) wp_send_json_success( [ $key => true, 'redirect' => $target ] );
			wp_safe_redirect( $target, 303 );
			exit;
		}
		if ( ! empty( $result['notice'] ) ) self::$notice = (string) $result['notice'];
	}

	private static function submit( string $section ): void {
		$id = get_current_user_id();
		$nonce = $_POST['_lt_nonce'] ?? '';
		if ( ! $id || $section !== self::$section || ! is_string( $nonce ) || ! wp_verify_nonce( wp_unslash( $nonce ), 'lt_' . $section ) ) {
			self::forbidden( '登录状态已变化，请刷新后重试。' );
		}
		if ( in_array( $section, [ 'profile', 'security' ], true ) && ! current_user_can( 'edit_user', $id ) ) self::forbidden( '无权更改资料。' );
		$action = self::field( 'lt_action' );
		$provider_result = self::provider_handle_post( $section, $id, $action, [ 'old' => self::$old ] );

		if ( is_array( $provider_result ) ) {
			if ( isset( $provider_result['old'] ) && is_array( $provider_result['old'] ) ) {
				self::$old = array_merge( self::$old, $provider_result['old'] );
			}
			if ( array_key_exists( 'send_code', $provider_result ) ) {
				$result = $provider_result['send_code'];
				if ( self::wants_json() ) {
					$view = self::view();
					$view['phone_code'] = $result;
					$view['feedback'] = [ 'text' => self::code_message( $result ), 'error' => false ];
					wp_send_json_success( $view );
				}
				self::$notice = self::code_message( $result );
				return;
			}
			$error = (string) ( $provider_result['error'] ?? '' );
			$notice = (string) ( $provider_result['notice'] ?? '' );
			$saved = (string) ( $provider_result['saved'] ?? '1' );
			$redirect = (string) ( $provider_result['redirect'] ?? '' );
			$json_thread = (int) ( $provider_result['json_thread'] ?? 0 );
		} else {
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
					$error = self::change_password( wp_get_current_user() );
					$notice = '密码已更新。';
					break;

				case 'notifications':
					$error = Notifications::mark_read( self::field( 'read' ) ) ? '' : '无法更新通知，请稍后重试。';
					break;

				case 'favorites':
					$error = Favorites::remove( self::field( 'remove' ) ) ? '' : '无法取消收藏，请刷新后重试。';
					break;

				default:
					$error = '无效的操作。';
			}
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
			// WordPress 会把空值（包括 "0"）替换为登录名。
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
