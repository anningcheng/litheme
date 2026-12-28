<?php
namespace Litheme\Commerce\Content;

use Litheme\Commerce\Content as ContentService;

defined( 'ABSPATH' ) || exit;

/** 付费内容、下载项与文章内容的解析、键生成和安全文本辅助。 */
final class Parser {
	public static function content_items( \WP_Post $post ): array {
		$items = [];
		$raw   = (string) $post->post_content;
		self::walk_blocks(
			parse_blocks( $raw ),
			static function ( array $block ) use ( &$items ): void {
				if ( ( $block['blockName'] ?? '' ) !== ContentService::BLOCK_CONTENT ) {
					return;
				}
				$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : [];
				$key   = self::content_key( $attrs, $block );
				if ( '' === $key || isset( $items[ $key ] ) ) {
					return;
				}
				$price         = Money::parse( $attrs['price'] ?? '' );
				$title         = self::clean_text( $attrs['title'] ?? '' );
				$items[ $key ] = [
					'key'   => $key,
					'title' => '' !== $title ? $title : '付费内容',
					'price' => null === $price ? 0 : $price,
				];
			}
		);

		$pattern = get_shortcode_regex( [ 'lt_paid_content' ] );
		if ( preg_match_all( "/$pattern/s", $raw, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				if ( '[' === ( $m[1] ?? '' ) || 'lt_paid_content' !== ( $m[2] ?? '' ) ) {
					continue;
				}
				$parsed = shortcode_parse_atts( $m[3] ?? '' );
				if ( ! is_array( $parsed ) ) {
					$parsed = [];
				}
				$inner = (string) ( $m[5] ?? '' );
				$key   = self::shortcode_content_key( $parsed, $inner );
				if ( '' === $key || isset( $items[ $key ] ) ) {
					continue;
				}
				$price         = Money::parse( $parsed['price'] ?? '' );
				$title         = self::clean_text( $parsed['title'] ?? '' );
				$items[ $key ] = [
					'key'   => $key,
					'title' => '' !== $title ? $title : '付费内容',
					'price' => null === $price ? 0 : $price,
				];
			}
		}
		return $items;
	}

	public static function download_items( \WP_Post $post ): array {
		$items = [];
		$raw   = (string) $post->post_content;
		self::walk_blocks(
			parse_blocks( $raw ),
			static function ( array $block ) use ( &$items ): void {
				if ( ( $block['blockName'] ?? '' ) !== ContentService::BLOCK_DOWNLOAD ) {
					return;
				}
				$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : [];
				$key   = self::download_key( $attrs );
				if ( '' === $key || isset( $items[ $key ] ) ) {
					return;
				}
				$price         = Money::parse( $attrs['price'] ?? '' );
				$title         = self::clean_text( $attrs['title'] ?? '' );
				$items[ $key ] = [
					'key'   => $key,
					'title' => '' !== $title ? $title : '付费下载',
					'price' => null === $price ? 0 : $price,
					'url'   => self::resolve_file_url( $attrs ),
				];
			}
		);

		$pattern = get_shortcode_regex( [ 'lt_paid_download' ] );
		if ( preg_match_all( "/$pattern/s", $raw, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				if ( '[' === ( $m[1] ?? '' ) || 'lt_paid_download' !== ( $m[2] ?? '' ) ) {
					continue;
				}
				$parsed = shortcode_parse_atts( $m[3] ?? '' );
				if ( ! is_array( $parsed ) ) {
					$parsed = [];
				}
				$key = self::download_key( $parsed );
				if ( '' === $key || isset( $items[ $key ] ) ) {
					continue;
				}
				$price         = Money::parse( $parsed['price'] ?? '' );
				$title         = self::clean_text( $parsed['title'] ?? '' );
				$items[ $key ] = [
					'key'   => $key,
					'title' => '' !== $title ? $title : '付费下载',
					'price' => null === $price ? 0 : $price,
					'url'   => self::resolve_file_url( $parsed ),
				];
			}
		}
		return $items;
	}

	public static function walk_blocks( array $blocks, callable $callback ): void {
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$callback( $block );
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				self::walk_blocks( $block['innerBlocks'], $callback );
			}
		}
	}

	public static function normalize_key( string $key ): string {
		$key = trim( wp_strip_all_tags( $key ) );
		if ( '' === $key ) {
			return '';
		}
		return mb_substr( $key, 0, 80, 'UTF-8' );
	}

	public static function content_key( array $attrs, array $parsed_block = [] ): string {
		$explicit = isset( $attrs['key'] ) && is_scalar( $attrs['key'] ) ? trim( (string) $attrs['key'] ) : '';
		if ( '' !== $explicit ) {
			return self::normalize_key( $explicit );
		}
		$raw = $attrs;
		if ( isset( $parsed_block['attrs'] ) && is_array( $parsed_block['attrs'] ) ) {
			$raw = $parsed_block['attrs'];
		}
		unset( $raw['key'] );
		$canonical = [
			'title'  => isset( $raw['title'] ) && is_scalar( $raw['title'] ) ? (string) $raw['title'] : '',
			'price'  => isset( $raw['price'] ) && is_scalar( $raw['price'] ) ? (string) $raw['price'] : '',
			'teaser' => isset( $raw['teaser'] ) && is_scalar( $raw['teaser'] ) ? (string) $raw['teaser'] : '',
		];
		$html      = isset( $parsed_block['innerHTML'] ) ? (string) $parsed_block['innerHTML'] : '';
		$inner     = '';
		if ( ! empty( $parsed_block['innerBlocks'] ) && is_array( $parsed_block['innerBlocks'] ) && function_exists( 'serialize_blocks' ) ) {
			$inner = (string) serialize_blocks( $parsed_block['innerBlocks'] );
		}
		$payload = 'lt-block|' . (string) wp_json_encode( $canonical ) . '|' . $html . '|' . $inner;
		return 'b' . substr( hash( 'sha256', $payload ), 0, 16 );
	}

	public static function shortcode_content_key( array $atts, string $inner ): string {
		$explicit = isset( $atts['key'] ) && is_scalar( $atts['key'] ) ? trim( (string) $atts['key'] ) : '';
		if ( '' !== $explicit ) {
			return self::normalize_key( $explicit );
		}
		$canonical = [
			'title'  => isset( $atts['title'] ) && is_scalar( $atts['title'] ) ? (string) $atts['title'] : '',
			'price'  => isset( $atts['price'] ) && is_scalar( $atts['price'] ) ? (string) $atts['price'] : '',
			'teaser' => isset( $atts['teaser'] ) && is_scalar( $atts['teaser'] ) ? (string) $atts['teaser'] : '',
		];
		$payload = 'lt-sc|' . (string) wp_json_encode( $canonical ) . '|' . $inner;
		return 's' . substr( hash( 'sha256', $payload ), 0, 16 );
	}

	public static function download_key( array $attrs ): string {
		foreach ( [ 'key', 'id' ] as $field ) {
			if ( isset( $attrs[ $field ] ) && is_scalar( $attrs[ $field ] ) ) {
				$explicit = self::normalize_key( (string) $attrs[ $field ] );
				if ( '' !== $explicit ) {
					return $explicit;
				}
			}
		}
		$canonical = [
			'title'         => isset( $attrs['title'] ) && is_scalar( $attrs['title'] ) ? (string) $attrs['title'] : '',
			'file'          => isset( $attrs['file'] ) && is_scalar( $attrs['file'] ) ? trim( (string) $attrs['file'] ) : '',
			'attachment_id' => isset( $attrs['attachment_id'] ) ? absint( $attrs['attachment_id'] ) : 0,
			'price'         => isset( $attrs['price'] ) && is_scalar( $attrs['price'] ) ? (string) $attrs['price'] : '',
			'note'          => isset( $attrs['note'] ) && is_scalar( $attrs['note'] ) ? (string) $attrs['note'] : '',
		];
		$payload = 'lt-download|' . (string) wp_json_encode( $canonical );
		return 'd' . substr( hash( 'sha256', $payload ), 0, 16 );
	}

	public static function dom_id( string $key ): string {
		$id = preg_replace( '/[^A-Za-z0-9_-]/', '-', $key );
		return is_string( $id ) && '' !== $id ? $id : 'item';
	}

	public static function is_http_url( string $url ): bool {
		if ( '' === $url || preg_match( '/[\x00-\x1f\x7f]/', $url ) ) {
			return false;
		}
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		$host   = wp_parse_url( $url, PHP_URL_HOST );
		return in_array( $scheme, [ 'http', 'https' ], true ) && is_string( $host ) && '' !== $host;
	}

	public static function resolve_file_url( array $attrs ): string {
		$attachment_id = isset( $attrs['attachment_id'] ) ? absint( $attrs['attachment_id'] ) : 0;
		if ( $attachment_id > 0 ) {
			$url = wp_get_attachment_url( $attachment_id );
			if ( is_string( $url ) && self::is_http_url( $url ) ) {
				return (string) esc_url_raw( $url, [ 'http', 'https' ] );
			}
		}
		$file = isset( $attrs['file'] ) && is_scalar( $attrs['file'] ) ? trim( (string) $attrs['file'] ) : '';
		if ( '' !== $file && self::is_http_url( $file ) ) {
			return (string) esc_url_raw( $file, [ 'http', 'https' ] );
		}
		return '';
	}

	public static function file_label( string $url, array $attrs ): string {
		$attachment_id = isset( $attrs['attachment_id'] ) ? absint( $attrs['attachment_id'] ) : 0;
		$path          = (string) wp_parse_url( $url, PHP_URL_PATH );
		$name          = rawurldecode( basename( $path ) );
		$name          = sanitize_text_field( $name );
		$info          = [];
		if ( $attachment_id > 0 ) {
			$mime = get_post_mime_type( $attachment_id );
			if ( is_string( $mime ) && '' !== $mime ) {
				$info[] = strtoupper( (string) preg_replace( '/^.*\//', '', $mime ) );
			}
			$file = get_attached_file( $attachment_id );
			if ( is_string( $file ) && '' !== $file && is_readable( $file ) ) {
				$size = @filesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- 本地文件大小属于可选项。
				if ( is_int( $size ) && $size > 0 ) {
					$info[] = size_format( $size );
				}
			}
		}
		$label = '' !== $name ? $name : '下载文件';
		if ( $info ) {
			$label .= ' · ' . implode( ' · ', $info );
		}
		return $label;
	}

	public static function supports_post( \WP_Post $post ): bool {
		$type = (string) $post->post_type;
		if ( in_array( $type, [ 'revision', 'attachment', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'wp_font_family', 'wp_font_face' ], true ) ) {
			return false;
		}
		return in_array( $type, [ 'post', 'page' ], true ) || is_post_type_viewable( $type );
	}

	public static function meta_enabled( int $post_id, string $key ): bool {
		return '1' === (string) get_post_meta( $post_id, $key, true );
	}

	public static function content_has_paywall_markup( string $content ): bool {
		if ( '' === $content ) {
			return false;
		}
		foreach ( [ 'wp:litheme/paid-content', 'wp:litheme/paid-download', 'wp:litheme/hidden-download', 'wp:litheme/paid-copy-info', '[lt_paid_content', '[lt_paid_download', '[lt_hidden_download' ] as $needle ) {
			if ( false !== strpos( $content, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	public static function is_rest_request(): bool {
		if ( function_exists( 'wp_is_serving_rest_request' ) && wp_is_serving_rest_request() ) {
			return true;
		}
		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}

	public static function protected_excerpt_html( \WP_Post $post, bool $read_locked ): string {
		$raw = (string) $post->post_content;
		if ( $read_locked ) {
			$pos = strpos( $raw, '<!--more' );
			if ( false !== $pos ) {
				$raw = substr( $raw, 0, $pos );
			}
		}
		$text = self::plain_text( self::strip_paywall_markup( $raw ), 55, 140 );
		return '' === $text ? '' : self::text_to_html( $text );
	}

	public static function strip_paywall_markup( string $content ): string {
		if ( '' === $content ) {
			return '';
		}
		$content = self::strip_blocks_walk( parse_blocks( $content ) );
		// [lt_paid_content]...[/lt_paid_content] 必须连同正文完全移除。
		$content = preg_replace( '/\[lt_paid_content\b[^\]]*\].*?\[\/lt_paid_content\]/is', '', $content );
		$content = preg_replace( '/\[\/?(?:lt_paid_content|lt_paid_download|lt_hidden_download)\b[^\]]*\]/is', '', $content );
		return is_string( $content ) ? $content : '';
	}

	public static function strip_blocks_walk( array $blocks ): string {
		$out = '';
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
			if ( in_array( $name, [ ContentService::BLOCK_CONTENT, ContentService::BLOCK_DOWNLOAD, ContentService::BLOCK_HIDDEN, ContentService::BLOCK_COPY_INFO ], true ) ) {
				continue;
			}
			$out .= isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$out .= self::strip_blocks_walk( $block['innerBlocks'] );
			}
		}
		return $out;
	}

	public static function plain_text( string $content, int $words, int $chars ): string {
		$text = strip_shortcodes( $content );
		$text = wp_strip_all_tags( $text );
		$text = preg_replace( '/\s+/u', ' ', $text );
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return '';
		}
		if ( preg_match( '/[\x{3040}-\x{30ff}\x{3400}-\x{4dbf}\x{4e00}-\x{9fff}\x{f900}-\x{faff}]/u', $text ) ) {
			// CJK 文本不含空格，wp_trim_words() 无法截断它；因此按字符数限制。
			if ( mb_strlen( $text, 'UTF-8' ) > $chars ) {
				return rtrim( mb_substr( $text, 0, $chars, 'UTF-8' ) ) . '…';
			}
			return $text;
		}
		return wp_trim_words( $text, $words, '…' );
	}

	public static function text_to_html( string $text ): string {
		return '<p>' . esc_html( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '</p>';
	}

	public static function post_title( \WP_Post $post ): string {
		$title = wp_strip_all_tags( get_the_title( $post ) );
		$title = trim( wp_specialchars_decode( $title, ENT_QUOTES ) );
		return '' !== $title ? $title : '文章';
	}

	public static function clean_text( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return trim( sanitize_text_field( (string) $value ) );
	}

	public static function icon( string $name ): string {
		$class = '\Litheme\Support\Icons';
		if ( class_exists( $class ) && method_exists( $class, 'render' ) ) {
			try {
				$svg = (string) \Litheme\Support\Icons::render( $name );
				if ( '' !== $svg ) {
					return $svg;
				}
			} catch ( \Throwable $e ) {
				// 回退为不显示图标。
			}
		}
		return '';
	}
}
