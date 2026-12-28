<?php
namespace Litheme\Commerce\Content;

use Litheme\Commerce\Content as ContentService;

defined( 'ABSPATH' ) || exit;

/** 付费墙、付费下载、隐藏下载与复制保护条的 HTML 渲染。 */
final class Renderer {
	public static function render_paid_content( array $attributes, string $inner_html, int $post_id, string $key, bool $format_inner ): string {
		if ( $post_id <= 0 ) {
			return '';
		}
		$key = Parser::normalize_key( $key );
		if ( '' === $key ) {
			$key = 'b' . substr( hash( 'sha256', $inner_html . '|' . (string) wp_json_encode( $attributes ) ), 0, 16 );
		}
		$item_key = $post_id . ':block:' . $key;
		$title    = Parser::clean_text( $attributes['title'] ?? '' );
		$title    = '' !== $title ? $title : '付费内容';
		$teaser   = isset( $attributes['teaser'] ) && is_scalar( $attributes['teaser'] ) ? (string) $attributes['teaser'] : '';
		$price    = Money::parse( $attributes['price'] ?? '' );
		$price    = null === $price ? 0 : $price;
		$dom      = Parser::dom_id( $key );

		if ( ContentService::has_access( 'block', $post_id, $item_key ) ) {
			if ( $format_inner && '' !== $inner_html ) {
				$post = get_post( $post_id );
				if ( $post instanceof \WP_Post ) {
					$inner_html = ContentService::format_fragment( $inner_html, $post );
				}
			}
			return '<div class="lt-paid-content lt-paid-content--unlocked" id="lt-paid-block-' . esc_attr( $dom ) . '">' . $inner_html . '</div>';
		}

		$html  = '<div class="lt-paid-content lt-paid-content--locked" id="lt-paid-block-' . esc_attr( $dom ) . '">';
		$html .= '<div class="lt-paid-content__head"><span class="lt-badge">' . Parser::icon( 'lock' ) . '<span>付费内容</span></span><h3 class="lt-paid-content__title">' . esc_html( $title ) . '</h3></div>';
		if ( '' !== trim( $teaser ) ) {
			$html .= '<div class="lt-paid-content__teaser">' . wp_kses_post( wpautop( $teaser ) ) . '</div>';
		}
		if ( $price > 0 ) {
			$html .= '<div class="lt-purchase"><div class="lt-purchase__price"><span class="lt-purchase__label">解锁完整内容</span><strong class="lt-purchase__amount">' . esc_html( Money::format( $price ) ) . '</strong></div>' . self::buy_form( 'block', $post_id, $key, '购买并查看', 'lt-paid-block-' . $dom ) . '</div>';
			$html .= self::guest_note( $post_id );
		} else {
			$html .= '<p class="lt-purchase__unavailable">' . esc_html( current_user_can( 'manage_options' ) ? '管理员提示：请为该付费内容设置大于 0 的价格（单位：元）。' : '该内容暂未开放购买。' ) . '</p>';
		}
		$html .= '</div>';
		return $html;
	}

	public static function render_paid_download( array $attrs, int $post_id ): string {
		$key = Parser::download_key( $attrs );
		if ( '' === $key || $post_id <= 0 ) {
			return '';
		}
		$title    = Parser::clean_text( $attrs['title'] ?? '' );
		$title    = '' !== $title ? $title : '付费下载';
		$note     = isset( $attrs['note'] ) && is_scalar( $attrs['note'] ) ? (string) $attrs['note'] : '';
		$price    = Money::parse( $attrs['price'] ?? '' );
		$price    = null === $price ? 0 : $price;
		$url      = Parser::resolve_file_url( $attrs );
		$item_key = $post_id . ':' . $key;
		$unlocked = ContentService::has_access( 'download', $post_id, $item_key );
		$dom      = Parser::dom_id( $key );
		$is_admin = current_user_can( 'manage_options' );

		if ( '' === $url ) {
			if ( $unlocked ) {
				return self::config_card( 'lt-paid-download', $title, '下载文件暂不可用，请联系站长。', $is_admin );
			}
			if ( $is_admin ) {
				return self::config_card( 'lt-paid-download', $title, '管理员提示：请为该付费下载项填写有效的文件 URL 或选择附件。', true );
			}
			return '';
		}

		if ( $unlocked ) {
			$filename = Parser::file_label( $url, $attrs );
			$html     = '<div class="lt-download-card lt-paid-download lt-paid-download--unlocked" id="lt-paid-download-' . esc_attr( $dom ) . '">';
			$html    .= '<span class="lt-download-card__icon">' . Parser::icon( 'download' ) . '</span>';
			$html    .= '<div class="lt-download-card__body"><div class="lt-download-card__head"><h3 class="lt-download-card__title">' . esc_html( $title ) . '</h3><span class="lt-badge">' . Parser::icon( 'circle-check' ) . '<span>已解锁</span></span></div>';
			if ( '' !== $filename ) {
				$html .= '<p class="lt-download-card__meta">' . Parser::icon( 'file-text' ) . '<span>' . esc_html( $filename ) . '</span></p>';
			}
			if ( '' !== trim( $note ) ) {
				$html .= '<div class="lt-download-card__note">' . wp_kses_post( wpautop( $note ) ) . '</div>';
			}
			$html .= '<div class="lt-download-card__actions"><a class="lt-btn lt-download-button" href="' . esc_url( $url ) . '" download rel="nofollow noopener">' . Parser::icon( 'download' ) . '<span>下载文件</span></a></div>';
			$html .= '</div></div>';
			return $html;
		}

		$html  = '<div class="lt-download-card lt-paid-download lt-paid-download--locked" id="lt-paid-download-' . esc_attr( $dom ) . '">';
		$html .= '<span class="lt-download-card__icon">' . Parser::icon( 'lock' ) . '</span>';
		$html .= '<div class="lt-download-card__body"><div class="lt-download-card__head"><h3 class="lt-download-card__title">' . esc_html( $title ) . '</h3><span class="lt-badge">付费下载</span></div>';
		if ( '' !== trim( $note ) ) {
			$html .= '<div class="lt-download-card__note">' . wp_kses_post( wpautop( $note ) ) . '</div>';
		}
		if ( $price > 0 ) {
			$html .= '<div class="lt-download-card__purchase"><div class="lt-download-card__price"><span>解锁下载</span><strong>' . esc_html( Money::format( $price ) ) . '</strong></div>' . self::buy_form( 'download', $post_id, $key, '购买并下载', 'lt-paid-download-' . $dom ) . '</div>';
			$html .= self::guest_note( $post_id );
		} else {
			$html .= '<p class="lt-download-card__hint">' . esc_html( $is_admin ? '管理员提示：请为该付费下载项设置大于 0 的价格（单位：元）。' : '该下载项暂未开放购买。' ) . '</p>';
		}
		$html .= '</div></div>';
		return $html;
	}

	public static function render_hidden_download( array $attrs, int $post_id ): string {
		$title   = Parser::clean_text( $attrs['title'] ?? '' );
		$title   = '' !== $title ? $title : '资源下载';
		$access  = isset( $attrs['access'] ) && is_scalar( $attrs['access'] ) ? sanitize_key( (string) $attrs['access'] ) : 'all';
		if ( '' === $access ) {
			$access = 'all';
		}
		$group_id = isset( $attrs['group_id'] ) ? absint( $attrs['group_id'] ) : 0;
		$button   = Parser::clean_text( $attrs['button_label'] ?? '' );
		$button   = '' !== $button ? $button : '下载文件';
		$url      = Parser::resolve_file_url( $attrs );
		$is_admin = current_user_can( 'manage_options' );

		if ( '' === $url ) {
			if ( ! $is_admin ) {
				return '';
			}
			return self::config_card( 'lt-hidden-download', $title, '管理员提示：请为该下载区块填写有效的文件 URL 或选择附件。', true );
		}

		$allowed = ContentService::can_bypass( $post_id ) || self::hidden_download_allowed( $access, $post_id, $group_id );
		if ( $allowed ) {
			$filename = Parser::file_label( $url, $attrs );
			$html     = '<div class="lt-download-card lt-hidden-download lt-hidden-download--unlocked">';
			$html    .= '<span class="lt-download-card__icon">' . Parser::icon( 'download' ) . '</span>';
			$html    .= '<div class="lt-download-card__body"><div class="lt-download-card__head"><h3 class="lt-download-card__title">' . esc_html( $title ) . '</h3></div>';
			if ( '' !== $filename ) {
				$html .= '<p class="lt-download-card__meta">' . Parser::icon( 'file-text' ) . '<span>' . esc_html( $filename ) . '</span></p>';
			}
			$html .= '<div class="lt-download-card__actions"><a class="lt-btn lt-download-button" href="' . esc_url( $url ) . '" download rel="nofollow noopener">' . Parser::icon( 'download' ) . '<span>' . esc_html( $button ) . '</span></a></div>';
			$html .= '</div></div>';
			return $html;
		}

		// 未满足条件：只显示提示卡片。真实 URL 有意不放入 DOM。
		[ $message, $cta_url, $cta_label ] = self::hidden_download_prompt( $access, $post_id, $group_id );
		$html  = '<div class="lt-download-card lt-hidden-download lt-hidden-download--locked" role="note">';
		$html .= '<span class="lt-download-card__icon">' . Parser::icon( 'lock' ) . '</span>';
		$html .= '<div class="lt-download-card__body"><div class="lt-download-card__head"><h3 class="lt-download-card__title">' . esc_html( $title ) . '</h3><span class="lt-badge">' . esc_html( self::hidden_access_label( $access ) ) . '</span></div>';
		$html .= '<p class="lt-download-card__hint">' . esc_html( $message ) . '</p>';
		if ( '' !== $cta_url ) {
			$html .= '<div class="lt-download-card__actions"><a class="lt-btn" href="' . esc_url( $cta_url ) . '">' . esc_html( $cta_label ) . '</a></div>';
		}
		$html .= '</div></div>';
		return $html;
	}

	public static function render_copy_info( array $attrs, int $post_id ): string {
		if ( $post_id <= 0 || ! Parser::meta_enabled( $post_id, ContentService::META_COPY ) ) {
			if ( current_user_can( 'manage_options' ) ) {
				return '<div class="lt-copy-bar lt-copy-bar--config"><span class="lt-copy-bar__hint">管理员提示：在文章「付费与下载」中开启「付费复制」后，此处会显示复制权限提示。</span></div>';
			}
			return '';
		}
		$custom = isset( $attrs['text'] ) && is_scalar( $attrs['text'] ) ? trim( (string) $attrs['text'] ) : '';
		$front  = ! Parser::is_rest_request() && ! is_feed() && ! is_admin();

		if ( ContentService::has_access( 'copy', $post_id, (string) $post_id ) ) {
			$html  = '<div class="lt-copy-bar lt-copy-bar--unlocked"><div class="lt-copy-bar__text">';
			$html .= '' !== $custom ? wp_kses_post( wpautop( $custom ) ) : '<strong>复制已解锁</strong><span>你可以复制本文全文内容。</span>';
			$html .= '</div>';
			if ( $front ) {
				$html .= '<button type="button" class="lt-btn lt-copy-full-button" data-lt-copy-content="#lt-article-content">复制全文</button><span class="lt-copy-feedback" role="status" aria-live="polite"></span>';
			}
			$html .= '</div>';
			return $html;
		}

		$price = (int) get_post_meta( $post_id, ContentService::META_COPY_PRICE, true );
		$html  = '<div class="lt-copy-bar lt-copy-bar--locked"><div class="lt-copy-bar__text">';
		$html .= '' !== $custom ? wp_kses_post( wpautop( $custom ) ) : '<strong>复制受限</strong><span>本文受版权保护，购买复制权限后可复制全文内容。</span>';
		$html .= '</div>';
		if ( $price > 0 ) {
			$html .= '<div class="lt-copy-bar__action"><span class="lt-copy-bar__price">' . esc_html( Money::format( $price ) ) . '</span>' . self::buy_form( 'copy', $post_id, (string) $post_id, '购买复制权限', 'lt-copy-bar' ) . '</div>';
		} else {
			$html .= '<span class="lt-copy-bar__hint">' . esc_html( current_user_can( 'manage_options' ) ? '管理员提示：尚未设置有效的复制价格。' : '复制权限暂未开放购买。' ) . '</span>';
		}
		$html .= '</div>';
		return $html;
	}

	public static function render_read_locked_html( \WP_Post $post, string $mode ): string {
		$preview = self::preview_html( $post );
		$card    = self::read_paywall_card( $post );
		$inner   = $preview . $card;

		if ( 'front' === $mode && Parser::meta_enabled( $post->ID, ContentService::META_COPY )
			&& ! ContentService::has_access( 'copy', $post->ID, (string) $post->ID ) ) {
			// 复制条购买 CTA 绝不会暴露 <!--more--> 之后的内容；只包裹可见的预览部分。
			$inner = '<div class="lt-copy-locked" data-lt-copy-guard="1">' . $inner . self::copy_locked_bar( $post ) . '</div>';
		}
		return $inner;
	}

	public static function preview_html( \WP_Post $post ): string {
		$raw = (string) $post->post_content;
		$pos = strpos( $raw, '<!--more' );
		if ( false !== $pos ) {
			// 对未解锁的读者，首个 more 标签之后的所有内容都不会被处理。
			$part = substr( $raw, 0, $pos );
			$html = ContentService::format_fragment( $part, $post );
			return '<div class="lt-paywall-preview">' . $html . '</div>';
		}
		$plain = Parser::plain_text( Parser::strip_paywall_markup( $raw ), 120, 200 );
		if ( '' === $plain ) {
			return '';
		}
		return '<div class="lt-paywall-preview">' . Parser::text_to_html( $plain ) . '</div>';
	}

	public static function read_paywall_card( \WP_Post $post ): string {
		$price    = (int) get_post_meta( $post->ID, ContentService::META_READ_PRICE, true );
		$is_admin = current_user_can( 'manage_options' );
		$html     = '<div class="lt-paywall lt-paywall--read" id="lt-paywall-read" role="region" aria-label="付费阅读">';
		$html    .= '<div class="lt-paywall__head"><span class="lt-badge">' . Parser::icon( 'lock' ) . '<span>付费阅读</span></span></div>';
		$html    .= '<h3 class="lt-paywall__title">继续阅读全文</h3>';
		$html    .= '<p class="lt-paywall__desc">以上为本文试读内容。购买全文阅读权限后，即可立即解锁剩余内容。</p>';
		$html    .= '<ul class="lt-paywall__benefits"><li>一次购买，长期解锁本文全文</li><li>支持登录账号或访客订单找回权益</li><li>数字内容，支付完成后即时生效</li></ul>';

		if ( $price > 0 ) {
			$html .= '<div class="lt-paywall__offer"><div class="lt-purchase__price"><span class="lt-purchase__label">全文阅读</span><strong class="lt-purchase__amount">' . esc_html( Money::format( $price ) ) . '</strong></div><div class="lt-paywall__actions">' . self::buy_form( 'read', $post->ID, (string) $post->ID, '解锁全文', 'lt-paywall-read' );
			if ( ! is_user_logged_in() ) {
				$login = self::login_url( $post->ID );
				if ( '' !== $login ) {
					$html .= '<a class="lt-btn lt-btn--ghost lt-login-button" href="' . esc_url( $login ) . '">登录后查看</a>';
				}
			}
			$html .= '</div></div>';
			$html .= self::guest_note( $post->ID, false );
		} else {
			$html .= '<p class="lt-purchase__unavailable">' . esc_html( $is_admin ? '管理员提示：请在文章「付费与下载」中为付费阅读设置大于 0 的价格。' : '全文阅读暂未开放购买。' ) . '</p>';
		}
		$html .= '</div>';
		return $html;
	}

	public static function copy_locked_bar( \WP_Post $post ): string {
		$price    = (int) get_post_meta( $post->ID, ContentService::META_COPY_PRICE, true );
		$is_admin = current_user_can( 'manage_options' );
		$html     = '<div class="lt-copy-bar lt-copy-bar--locked" id="lt-copy-bar" role="note">';
		$html    .= '<div class="lt-copy-bar__text"><strong>复制受限</strong><span>本文受版权保护，购买复制权限后可复制全文内容。</span></div>';
		if ( $price > 0 ) {
			$html .= '<div class="lt-copy-bar__action"><span class="lt-copy-bar__price">' . esc_html( Money::format( $price ) ) . '</span>' . self::buy_form( 'copy', $post->ID, (string) $post->ID, '购买复制权限', 'lt-copy-bar' ) . '</div>';
		} else {
			$html .= '<span class="lt-copy-bar__hint">' . esc_html( $is_admin ? '管理员提示：尚未设置有效的复制价格。' : '复制权限暂未开放购买。' ) . '</span>';
		}
		$html .= self::guest_note( $post->ID );
		$html .= '</div>';
		return $html;
	}

	public static function copy_unlocked_bar( \WP_Post $post ): string {
		return '<div class="lt-copy-bar lt-copy-bar--unlocked" id="lt-copy-bar" role="note"><div class="lt-copy-bar__text"><strong>复制已解锁</strong><span>你可以复制本文全文内容。</span></div><button type="button" class="lt-btn lt-copy-full-button" data-lt-copy-content="#lt-article-content">复制全文</button><span class="lt-copy-feedback" role="status" aria-live="polite"></span></div>';
	}

	public static function apply_copy_bar( \WP_Post $post, string $content, string $mode ): string {
		if ( 'front' !== $mode ) {
			return $content;
		}
		if ( ContentService::has_access( 'copy', $post->ID, (string) $post->ID ) ) {
			if ( false !== strpos( $content, 'id="lt-article-content"' ) ) {
				return $content;
			}
			return '<div id="lt-article-content" class="lt-copy-unlocked" data-lt-copy-ready="1">' . $content . '</div>' . self::copy_unlocked_bar( $post );
		}
		if ( false !== strpos( $content, 'data-lt-copy-guard="1"' ) ) {
			return $content;
		}
		return '<div class="lt-copy-locked" data-lt-copy-guard="1">' . $content . self::copy_locked_bar( $post ) . '</div>';
	}

	public static function hidden_download_prompt( string $access, int $post_id, int $group_id ): array {
		$login = self::login_url( $post_id );
		if ( 'login' === $access ) {
			return [ '登录后即可下载该文件。', $login, '登录后下载' ];
		}
		if ( 'comment' === $access ) {
			if ( ! is_user_logged_in() ) {
				return [ '登录并发表评论后即可下载该文件。', $login, '登录后下载' ];
			}
			$permalink = get_permalink( $post_id );
			$cta       = $permalink ? $permalink . '#respond' : '';
			return [ '发表评论后即可下载该文件。', $cta, '发表评论' ];
		}
		if ( 'group' === $access ) {
			if ( ! is_user_logged_in() ) {
				return [ '登录并加入指定用户组后即可下载该文件。', $login, '登录后下载' ];
			}
			$cta = '';
			if ( class_exists( '\Litheme\Core\Account' ) && method_exists( '\Litheme\Core\Account', 'enabled' )
				&& method_exists( '\Litheme\Core\Account', 'url' ) ) {
				try {
					if ( \Litheme\Core\Account::enabled() ) {
						$cta = (string) \Litheme\Core\Account::url( 'membership' );
					}
				} catch ( \Throwable $e ) {
					$cta = '';
				}
			}
			return [ '加入指定用户组后即可下载该文件。', $cta, '查看会员与用户组' ];
		}
		// 未知或为空的访问规则：按默认拒绝处理。
		return [ '当前暂不可下载该文件。', '', '' ];
	}

	public static function hidden_access_label( string $access ): string {
		switch ( $access ) {
			case 'all':
				return '公开下载';
			case 'login':
				return '登录可下载';
			case 'comment':
				return '评论可下载';
			case 'group':
				return '用户组可下载';
		}
		return '隐藏下载';
	}

	public static function hidden_download_allowed( string $access, int $post_id, int $group_id ): bool {
		switch ( $access ) {
			case 'all':
				return true;
			case 'login':
				return is_user_logged_in();
			case 'comment':
				if ( ! is_user_logged_in() || $post_id <= 0 ) {
					return false;
				}
				$count = get_comments(
					[
						'user_id' => get_current_user_id(),
						'post_id' => $post_id,
						'status'  => 'approve',
						'count'   => true,
						'type'    => 'comment',
					]
				);
				return (int) $count > 0;
			case 'group':
				if ( ! is_user_logged_in() || $group_id <= 0 ) {
					return false;
				}
				$class = __NAMESPACE__ . '\\Groups';
				if ( ! class_exists( $class ) ) {
					return false;
				}
				try {
					return (bool) Groups::in_group( get_current_user_id(), $group_id );
				} catch ( \Throwable $e ) {
					return false;
				}
		}
		return false;
	}

	public static function config_card( string $kind, string $title, string $message, bool $for_admin ): string {
		$html  = '<div class="lt-download-card ' . esc_attr( $kind ) . ' lt-download-card--config">';
		$html .= '<span class="lt-download-card__icon">' . Parser::icon( 'info' ) . '</span>';
		$html .= '<div class="lt-download-card__body"><div class="lt-download-card__head"><h3 class="lt-download-card__title">' . esc_html( $title ) . '</h3></div>';
		$html .= '<p class="lt-download-card__hint">' . esc_html( $message ) . '</p>';
		$html .= '</div></div>';
		return $html;
	}

	public static function buy_form( string $type, int $post_id, string $item_ref, string $label, string $anchor = '' ): string {
		$action = add_query_arg( 'lt_buy', '1', home_url( '/' ) );
		$return = get_permalink( $post_id );
		if ( ! is_string( $return ) || '' === $return ) {
			$return = home_url( '/' );
		}
		if ( '' !== $anchor ) {
			$return .= '#' . $anchor;
		}
		$html  = '<form class="lt-buy-form" method="post" action="' . esc_url( $action ) . '">';
		$html .= '<input type="hidden" name="_lt_nonce" value="' . esc_attr( wp_create_nonce( ContentService::NONCE_BUY ) ) . '">';
		$html .= '<input type="hidden" name="type" value="' . esc_attr( $type ) . '">';
		$html .= '<input type="hidden" name="post_id" value="' . esc_attr( (string) $post_id ) . '">';
		$html .= '<input type="hidden" name="item_ref" value="' . esc_attr( $item_ref ) . '">';
		$html .= '<input type="hidden" name="return_to" value="' . esc_attr( $return ) . '">';
		$html .= '<button type="submit" class="lt-btn lt-buy-button">' . esc_html( $label ) . '</button>';
		$html .= '</form>';
		return $html;
	}

	public static function guest_note( int $post_id, bool $with_login = true ): string {
		if ( is_user_logged_in() ) {
			return '';
		}
		$html = '<p class="lt-purchase__guest">访客可直接购买，结算时填写邮箱即可找回权益。';
		if ( $with_login ) {
			$login = self::login_url( $post_id );
			if ( '' !== $login ) {
				$html .= '<a class="lt-login-link" href="' . esc_url( $login ) . '">登录后购买</a>';
			}
		}
		$html .= '</p>';
		return $html;
	}

	public static function login_url( int $post_id ): string {
		$return = $post_id > 0 ? get_permalink( $post_id ) : '';
		if ( ! is_string( $return ) || '' === $return ) {
			$return = home_url( '/' );
		}
		if ( class_exists( '\Litheme\Core\Account' ) && method_exists( '\Litheme\Core\Account', 'entry_url' ) ) {
			try {
				return (string) \Litheme\Core\Account::entry_url( $return );
			} catch ( \Throwable $e ) {
				// 回退到 wp_login_url()。
			}
		}
		return wp_login_url( $return );
	}
}
