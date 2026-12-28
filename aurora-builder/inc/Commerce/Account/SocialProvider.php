<?php
namespace Litheme\Commerce\Account;

use Litheme\Commerce\Follows;
use Litheme\Commerce\Messages;

defined( 'ABSPATH' ) || exit;

/** 用户中心的私信与关注分区。 */
final class SocialProvider extends AbstractProvider {
	public function member_sections(): array {
		return [ 'messages', 'following' ];
	}

	public function menu_items( int $user_id ): array {
		$unread = self::messages_unread( $user_id );
		$messages = [ 'icon' => 'messages-square', 'label' => '我的私信', 'group' => '社交', 'url' => self::url( 'messages' ), 'full' => true, 'order' => 130 ];
		if ( $unread ) $messages['badge'] = $unread;
		return [
			'messages' => $messages,
			'following' => [ 'icon' => 'users', 'label' => '我的关注', 'group' => '社交', 'url' => self::url( 'following' ), 'full' => true, 'order' => 140 ],
		];
	}

	public function member_view( string $section, int $user_id, int $page, array $context ): ?array {
		return match ( $section ) {
			'messages' => self::messages_view( $user_id, $page ),
			'following' => self::following_view( $user_id, $page ),
			default => null,
		};
	}

	public function handle_post( string $section, int $user_id, string $action, array $context ): ?array {
		if ( 'messages' === $section ) {
			if ( $action !== '' && $action !== 'send_message' ) return [ 'error' => '无效的操作。' ];
			if ( ! self::service( 'Messages' ) ) return [ 'error' => '私信服务尚未启用。' ];
			$body = trim( self::field( 'body' ) );
			$subject = trim( self::field( 'subject' ) );
			$thread_id = (int) filter_var( self::field( 'thread_id' ), FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 0 ] ] );
			$to = (int) filter_var( self::field( 'to' ), FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 0 ] ] );
			if ( $to < 1 && $thread_id > 0 ) {
				$thread = self::call( 'Messages', 'thread', [ $thread_id, $user_id ] );
				if ( is_array( $thread ) && isset( $thread['with']['id'] ) ) $to = (int) $thread['with']['id'];
			}
			if ( $to < 1 ) return [ 'error' => '收件人不存在。' ];
			if ( $body === '' ) return [ 'error' => '请输入私信内容。' ];
			$result = self::call( 'Messages', 'send', [ $user_id, $to, $body, $subject, $thread_id ] );
			if ( is_wp_error( $result ) ) return [ 'error' => $result->get_error_message() ];
			$tid = (int) $result;
			$redirect = '';
			if ( $tid > 0 ) $redirect = add_query_arg( [ 'thread' => $tid, 'saved' => 'message' ], self::url( 'messages' ) );
			return [ 'notice' => '私信已发送。', 'saved' => 'message', 'redirect' => $redirect, 'json_thread' => $tid ];
		}
		if ( 'following' === $section ) {
			if ( $action === '' ) {
				$fallback = self::field( 'follow_action' );
				if ( in_array( $fallback, [ 'follow', 'unfollow' ], true ) ) $action = $fallback;
			}
			if ( $action === '' ) $action = 'follow';
			if ( ! in_array( $action, [ 'follow', 'unfollow' ], true ) ) return [ 'error' => '无效的操作。' ];
			$target = (int) filter_var( self::field( 'target_id' ), FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 0 ] ] );
			if ( $target < 1 ) $target = (int) filter_var( self::field( 'follow_id' ), FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 0 ] ] );
			if ( $target < 1 ) return [ 'error' => '用户不存在。' ];
			if ( $target === $user_id ) return [ 'error' => '不能关注自己。' ];
			if ( ! self::service( 'Follows' ) || ( method_exists( Follows::class, 'enabled' ) && ! Follows::enabled() ) ) return [ 'error' => '关注功能暂未开启。' ];
			$result = self::call( 'Follows', $action === 'unfollow' ? 'unfollow' : 'follow', [ $user_id, $target ] );
			if ( is_wp_error( $result ) ) return [ 'error' => $result->get_error_message() ];
			if ( $result === false ) return [ 'error' => $action === 'unfollow' ? '取消关注失败，请稍后重试。' : '关注失败，请稍后重试。' ];
			$saved = $action;
			$redirect = '';
			$return_to = self::field( 'return_to' );
			if ( $return_to === '' ) $return_to = self::field( 'return' );
			if ( $return_to !== '' ) {
				$target_url = wp_validate_redirect( wp_unslash( $return_to ), self::url( 'following' ) );
				$redirect = add_query_arg( 'saved', $saved, $target_url );
			}
			return [ 'notice' => $action === 'unfollow' ? '已取消关注。' : '已关注。', 'saved' => $saved, 'redirect' => $redirect ];
		}
		return null;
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

	private static function messages_unread( int $uid ): int {
		if ( ! self::service( 'Messages' ) || ! method_exists( Messages::class, 'enabled' ) ) return 0;
		try {
			if ( ! Messages::enabled() ) return 0;
			return max( 0, (int) Messages::unread( $uid ) );
		} catch ( \Throwable $e ) {
			return 0;
		}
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
}
