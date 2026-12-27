<?php
namespace Litheme\Commerce;

use Litheme\Core\Notifications;
use Litheme\Core\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * One-to-one private messages. Every conversation is a thread whose root message
 * owns the thread id (root.thread_id = root.id); replies share the same subject.
 */
final class Messages {
	private static bool $booted = false;

	/** Boot hook kept for a uniform service lifecycle; no hooks are needed. */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
	}

	public static function enabled(): bool {
		return (string) Settings::get( 'social_messages', '1' ) === '1';
	}

	/**
	 * Send a private message; returns the conversation (thread) id.
	 *
	 * @return int|WP_Error Thread id.
	 */
	public static function send( int $sender_id, int $recipient_id, string $body, string $subject = '', int $thread_id = 0 ): int|WP_Error {
		if ( ! self::enabled() ) {
			return new WP_Error( 'messages_disabled', '私信功能暂未开启。' );
		}
		if ( $sender_id <= 0 || $recipient_id <= 0 ) {
			return new WP_Error( 'invalid_user', '私信参与用户无效。' );
		}
		if ( $sender_id === $recipient_id ) {
			return new WP_Error( 'self_message', '不能给自己发送私信。' );
		}
		$sender    = get_userdata( $sender_id );
		$recipient = get_userdata( $recipient_id );
		if ( ! $sender instanceof \WP_User || ! $recipient instanceof \WP_User ) {
			return new WP_Error( 'invalid_user', '收件人或发件人不存在。' );
		}
		$body = trim( str_replace( "\r\n", "\n", $body ) );
		$len  = mb_strlen( $body );
		if ( $len < 1 || $len > 5000 ) {
			return new WP_Error( 'invalid_body', '私信内容需为 1 至 5000 个字。' );
		}
		$subject = trim( $subject );
		if ( $subject !== '' && mb_strlen( $subject ) > 80 ) {
			return new WP_Error( 'invalid_subject', '私信主题最多 80 个字。' );
		}
		$subject = $subject === '' ? '' : sanitize_text_field( $subject );

		global $wpdb;
		$table = self::table();
		$now   = Db::now();

		if ( $thread_id > 0 ) {
			$root = $wpdb->get_row( $wpdb->prepare( "SELECT id, sender_id, recipient_id, subject FROM {$table} WHERE id = %d AND thread_id = id LIMIT 1", $thread_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
			if ( ! $root ) {
				return new WP_Error( 'invalid_thread', '会话不存在或已失效。' );
			}
			$pair_ok = ( (int) $root->sender_id === $sender_id && (int) $root->recipient_id === $recipient_id )
				|| ( (int) $root->sender_id === $recipient_id && (int) $root->recipient_id === $sender_id );
			if ( ! $pair_ok ) {
				return new WP_Error( 'invalid_thread', '无法在该会话中发送私信。' );
			}
			$subject = (string) $root->subject;
			$inserted = $wpdb->insert(
				$table,
				[
					'thread_id'    => $thread_id,
					'sender_id'    => $sender_id,
					'recipient_id' => $recipient_id,
					'subject'      => $subject,
					'body'         => $body,
					'created_at'   => $now,
				],
				[ '%d', '%d', '%d', '%s', '%s', '%s' ]
			);
			if ( false === $inserted ) {
				return new WP_Error( 'message_failed', '私信发送失败，请稍后重试。' );
			}
			$thread = $thread_id;
		} else {
			if ( $subject === '' ) {
				$plain   = trim( (string) preg_replace( '/\s+/u', ' ', $body ) );
				$subject = mb_substr( $plain, 0, 30 );
			}
			$inserted = $wpdb->insert(
				$table,
				[
					'thread_id'    => 0,
					'sender_id'    => $sender_id,
					'recipient_id' => $recipient_id,
					'subject'      => $subject,
					'body'         => $body,
					'created_at'   => $now,
				],
				[ '%d', '%d', '%d', '%s', '%s', '%s' ]
			);
			if ( false === $inserted ) {
				return new WP_Error( 'message_failed', '私信发送失败，请稍后重试。' );
			}
			$thread = (int) $wpdb->insert_id;
			$wpdb->update( $table, [ 'thread_id' => $thread ], [ 'id' => $thread ], [ '%d' ], [ '%d' ] );
		}

		if ( class_exists( Notifications::class ) && is_callable( [ Notifications::class, 'send' ] ) ) {
			$sender_name = wp_specialchars_decode( $sender->display_name, ENT_QUOTES );
			try {
				Notifications::send( $recipient_id, '新的私信', $sender_name . ' 给你发来私信：' . mb_substr( $body, 0, 80 ) );
			} catch ( \Throwable $e ) {
				// Notifications are best effort and must not break message delivery.
				unset( $e );
			}
		}
		return $thread;
	}

	/**
	 * Conversation list ordered by the latest message.
	 *
	 * @return array<int,array{thread_id:int,subject:string,preview:string,unread:int,date:string,created_at:string,with:array{id:int,name:string,avatar:string}}>
	 */
	public static function threads( int $user_id, int $limit = 20, int $offset = 0 ): array {
		if ( ! self::enabled() || $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return [];
		}
		global $wpdb;
		$table  = self::table();
		$limit  = max( 1, min( 100, $limit ) );
		$offset = max( 0, $offset );
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT thread_id, MAX(id) AS last_id FROM {$table} WHERE sender_id = %d OR recipient_id = %d GROUP BY thread_id ORDER BY last_id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
				$user_id,
				$user_id,
				$limit,
				$offset
			)
		);
		if ( empty( $rows ) ) {
			return [];
		}
		$last_ids     = array_map( static fn( $row ): int => (int) $row->last_id, $rows );
		$placeholders = implode( ',', array_fill( 0, count( $last_ids ), '%d' ) );
		$last_rows    = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT m.id, m.thread_id, m.sender_id, m.recipient_id, m.subject, m.body, m.created_at,
					(SELECT COUNT(*) FROM {$table} u WHERE u.thread_id = m.thread_id AND u.recipient_id = %d AND u.read_at IS NULL) AS unread
				FROM {$table} m WHERE m.id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table + placeholder list generated internally.
				array_merge( [ $user_id ], $last_ids )
			)
		);
		$by_id = [];
		foreach ( $last_rows as $row ) {
			$by_id[ (int) $row->id ] = $row;
		}
		$out = [];
		foreach ( $last_ids as $last_id ) {
			$row = $by_id[ $last_id ] ?? null;
			if ( ! $row ) {
				continue;
			}
			$other_id = (int) $row->sender_id === $user_id ? (int) $row->recipient_id : (int) $row->sender_id;
			$body     = (string) $row->body;
			$preview  = mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', $body ) ), 0, 80 );
			if ( mb_strlen( $body ) > 80 ) {
				$preview .= '…';
			}
			$subject = (string) $row->subject;
			if ( $subject === '' ) {
				$subject = mb_substr( $preview, 0, 30 );
			}
			$out[] = [
				'thread_id'  => (int) $row->thread_id,
				'subject'    => $subject,
				'preview'    => $preview,
				'unread'     => (int) $row->unread,
				'date'       => get_date_from_gmt( (string) $row->created_at, 'Y-m-d H:i' ),
				'created_at' => (string) $row->created_at,
				'with'       => self::person( $other_id ),
			];
		}
		return $out;
	}

	public static function count_threads( int $user_id ): int {
		if ( ! self::enabled() || $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return 0;
		}
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT thread_id) FROM {$table} WHERE sender_id = %d OR recipient_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
				$user_id,
				$user_id
			)
		);
	}

	/**
	 * Read a conversation (latest 200 messages, ascending) and mark incoming messages read.
	 *
	 * @return array{id:int,subject:string,with:array{id:int,name:string,avatar:string},messages:array<int,array<string,mixed>>}|WP_Error
	 */
	public static function thread( int $thread_id, int $user_id ): array|WP_Error {
		if ( ! self::enabled() ) {
			return new WP_Error( 'messages_disabled', '私信功能暂未开启。' );
		}
		if ( $thread_id <= 0 || $user_id <= 0 ) {
			return new WP_Error( 'invalid_thread', '会话不存在或无权查看。' );
		}
		global $wpdb;
		$table = self::table();
		$root  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND thread_id = id LIMIT 1", $thread_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
		if ( ! $root ) {
			return new WP_Error( 'invalid_thread', '会话不存在或无权查看。' );
		}
		if ( (int) $root->sender_id !== $user_id && (int) $root->recipient_id !== $user_id ) {
			return new WP_Error( 'invalid_thread', '会话不存在或无权查看。' );
		}
		$other_id = (int) $root->sender_id === $user_id ? (int) $root->recipient_id : (int) $root->sender_id;

		self::mark_read( $thread_id, $user_id );

		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE thread_id = %d ORDER BY id DESC LIMIT 200", $thread_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
		$rows = array_reverse( is_array( $rows ) ? $rows : [] );
		$people  = [];
		$messages = [];
		foreach ( $rows as $row ) {
			$sender_id = (int) $row->sender_id;
			if ( ! isset( $people[ $sender_id ] ) ) {
				$people[ $sender_id ] = self::person( $sender_id );
			}
			$messages[] = [
				'id'          => (int) $row->id,
				'mine'        => $sender_id === $user_id,
				'sender_id'   => $sender_id,
				'sender_name' => $people[ $sender_id ]['name'],
				'avatar'      => $people[ $sender_id ]['avatar'],
				'body'        => (string) $row->body,
				'date'        => get_date_from_gmt( (string) $row->created_at, 'Y-m-d H:i' ),
				'created_at'  => (string) $row->created_at,
			];
		}
		return [
			'id'       => (int) $thread_id,
			'subject'  => (string) $root->subject,
			'with'     => self::person( $other_id ),
			'messages' => $messages,
		];
	}

	public static function mark_read( int $thread_id, int $user_id ): int {
		if ( $thread_id <= 0 || $user_id <= 0 ) {
			return 0;
		}
		global $wpdb;
		$table   = self::table();
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET read_at = %s WHERE thread_id = %d AND recipient_id = %d AND read_at IS NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
				Db::now(),
				$thread_id,
				$user_id
			)
		);
		return false === $updated ? 0 : (int) $updated;
	}

	public static function unread( int $user_id ): int {
		if ( ! self::enabled() || $user_id <= 0 ) {
			return 0;
		}
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE recipient_id = %d AND read_at IS NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from Db::table().
				$user_id
			)
		);
	}

	private static function table(): string {
		return Db::table( 'messages' );
	}

	/** @return array{id:int,name:string,avatar:string} */
	private static function person( int $user_id ): array {
		$user = get_userdata( $user_id );
		if ( ! $user instanceof \WP_User ) {
			return [
				'id'     => $user_id,
				'name'   => '已注销用户',
				'avatar' => '',
			];
		}
		$avatar = get_option( 'show_avatars' ) ? (string) get_avatar_url( $user_id, [ 'size' => 96 ] ) : '';
		return [
			'id'     => $user_id,
			'name'   => wp_specialchars_decode( $user->display_name, ENT_QUOTES ),
			'avatar' => $avatar,
		];
	}
}
