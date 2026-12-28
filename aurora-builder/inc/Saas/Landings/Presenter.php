<?php
/**
 * 落地页呈现辅助：可用性判断、预览链接、对比色与设计令牌 CSS 编译。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Landings;

use Litheme\Core\Tree;
use Litheme\Saas\Config;
use Litheme\Support\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * 落地页呈现辅助与数据库行格式化。
 */
final class Presenter {

	/** 定时发布只能收窄对已发布版本的访问范围。所有时间均为 UTC。 */
	public static function availability( array $landing ): string {
		if ( 'published' !== $landing['status'] ) {
			return $landing['status'];
		}
		$now = Config::now();
		if ( ! empty( $landing['expireAt'] ) && $landing['expireAt'] <= $now ) {
			return 'expired';
		}
		return ! empty( $landing['publishAt'] ) && $landing['publishAt'] > $now ? 'scheduled' : 'published';
	}

	public static function is_live( array $landing ): bool {
		return 'published' === self::availability( $landing );
	}

	/**
	 * 用于在 aurora-studio iframe 中嵌入落地页变体的带签名预览 URL。
	 */
	public static function preview_url( int $wp_post_id ): string {
		return add_query_arg(
			array(
				Config::QUERY_PREVIEW => $wp_post_id,
				'_lt_nonce'           => wp_create_nonce( 'lt_preview_' . $wp_post_id ),
			),
			home_url( '/' )
		);
	}

	/**
	 * W3C WCAG 相对亮度对比色选择器（#ffffff 或 #0f172a）。
	 */
	public static function contrast_color( string $hex ): string {
		$h = ltrim( Sanitizer::color( $hex, '#2563eb' ), '#' );
		if ( 3 === strlen( $h ) ) {
			$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}
		$rgb = array(
			hexdec( substr( $h, 0, 2 ) ) / 255,
			hexdec( substr( $h, 2, 2 ) ) / 255,
			hexdec( substr( $h, 4, 2 ) ) / 255,
		);
		$lin = array_map( static fn( float $c ): float => $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4, $rgb );
		$lum = 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
		$contrast_white = 1.05 / ( $lum + 0.05 );
		$contrast_dark  = ( $lum + 0.05 ) / 0.05;
		return $contrast_white >= $contrast_dark ? '#ffffff' : '#0f172a';
	}

	/**
	 * 将页面级设计令牌编译为 Litheme 原生的 --lt-* CSS 变量。
	 */
	public static function compile_tokens_css( array $tokens, string $scene_asset_url = '' ): string {
		$t       = array_merge( StarterData::default_tokens(), $tokens );
		$primary = Sanitizer::color( $t['primary'], '#2563eb' );
		$hover   = Sanitizer::color( $t['primaryHover'], '#1d4ed8' );
		$accent  = Sanitizer::color( $t['accent'], '#0ea5e9' );
		$ink     = Sanitizer::color( $t['ink'], '#0f172a' );
		$canvas  = Sanitizer::color( $t['canvas'], '#ffffff' );
		$width   = Sanitizer::length( (string) $t['containerWidth'], '1200px' );
		$rad_m   = Sanitizer::length( (string) $t['radiusM'], '8px' );
		$rad_l   = Sanitizer::length( (string) $t['radiusL'], '14px' );
		$on_pri  = self::contrast_color( $primary );
		$scene   = '' !== $scene_asset_url ? $scene_asset_url : ( LITHEME_URI . 'assets/images/blue-hour.webp' );

		$font_body = '-apple-system, BlinkMacSystemFont, "Segoe UI", "Helvetica Neue", Arial, "PingFang SC", "Hiragino Sans GB", "Microsoft YaHei", sans-serif';
		$font_head = 'editorial' === $t['fontStyle']
			? 'Georgia, "Noto Serif SC", "Songti SC", serif'
			: 'var(--lt-font-family)';

		$vars = array(
			'--lt-primary'          => $primary,
			'--lt-on-primary'       => $on_pri,
			'--lt-brand'            => $primary,
			'--lt-color'            => $primary,
			'--lt-primary-hover'    => $hover,
			'--lt-brand-hover'      => $hover,
			'--lt-hover'            => $hover,
			'--lt-accent'           => $accent,
			'--lt-ink'              => $ink,
			'--lt-canvas'           => $canvas,
			'--lt-container'        => $width,
			'--lt-container-width'  => $width,
			'--lt-font-family'      => $font_body,
			'--lt-title-font'       => $font_head,
			'--lt-border-radius-m'  => $rad_m,
			'--lt-btn-radius'       => $rad_m,
			'--lt-border-radius-l'  => $rad_l,
			'--lt-radius'           => $rad_l,
			'--lt-scene-image'      => 'url("' . esc_url_raw( $scene ) . '")',
		);

		$rules = '';
		foreach ( $vars as $k => $v ) {
			if ( '' !== $v ) {
				$rules .= $k . ':' . $v . ';';
			}
		}
		$css = ':root{' . $rules . '}';
		$css .= 'html[data-lt-theme="dark"]{--lt-canvas:#090d16;--lt-ink:#f8fafc;}';
		$css .= 'body.lt-landing-page{background-color:var(--lt-canvas);color:var(--lt-ink);}';
		$css .= '.lt-btn--primary,.lt-btn.is-primary{color:var(--lt-on-primary,#ffffff);}';
		return $css;
	}

	/** 将落地页数据行格式化为对外返回的数组。 */
	public static function format( object $row ): array {
		global $wpdb;
		$id           = (int) $row->id;
		$variants_tbl = LandingRepository::table( 'variants' );
		$variants     = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$variants_tbl} WHERE landing_id = %d ORDER BY (locale = %s) DESC, is_control DESC, id ASC",
				$id, $row->default_locale
			)
		);

		$variant_list    = array();
		$primary_post_id = 0;
		foreach ( $variants ?: array() as $v ) {
			$pid = (int) $v->wp_post_id;
			if ( 0 === $primary_post_id ) {
				$primary_post_id = $pid;
			}
			$variant_list[] = array(
				'id'            => (int) $v->id,
				'wpPostId'      => $pid,
				'locale'        => (string) $v->locale,
				'variantKey'    => (string) $v->variant_key,
				'label'         => (string) $v->label,
				'trafficWeight' => (int) $v->traffic_weight,
				'isControl'     => (bool) $v->is_control,
				'status'        => (string) $v->status,
				'previewUrl'    => self::preview_url( $pid ),
			);
		}

		$decode = static function ( ?string $json, array $defaults ): array {
			$arr = is_string( $json ) && '' !== $json ? json_decode( $json, true ) : array();
			return is_array( $arr ) ? array_merge( $defaults, $arr ) : $defaults;
		};

		$slug     = (string) $row->slug;
		$revision = $primary_post_id > 0 ? max( 1, (int) get_post_meta( $primary_post_id, Tree::REVISION_KEY, true ) ) : 1;

		$landing = array(
			'id'              => $id,
			'uuid'            => (string) $row->uuid,
			'workspaceId'     => (int) $row->workspace_id,
			'name'            => (string) $row->name,
			'slug'            => $slug,
			'publicUrl'       => Config::landing_url( $slug ),
			'defaultLocale'   => (string) $row->default_locale,
			'status'          => (string) $row->status,
			'publishAt'       => (string) ( $row->publish_at ?? '' ),
			'expireAt'        => (string) ( $row->expire_at ?? '' ),
			'reviewStatus'    => (string) ( $row->review_status ?? 'none' ),
			'reviewNote'      => (string) ( $row->review_note ?? '' ),
			'submittedAt'     => (string) ( $row->submitted_at ?? '' ),
			'reviewedAt'      => (string) ( $row->reviewed_at ?? '' ),
			'activeReleaseId' => (int) ( $row->active_release_id ?? 0 ),
			'abEnabled'       => ! empty( $row->ab_enabled ),
			'primaryPostId'   => $primary_post_id,
			'previewUrl'      => $primary_post_id > 0 ? self::preview_url( $primary_post_id ) : '',
			'revision'        => $revision,
			'variants'        => $variant_list,
			'seo'             => $decode( $row->seo_json ?? null, array( 'title' => (string) $row->name, 'description' => '', 'ogImage' => '', 'noindex' => false ) ),
			'tokens'          => $decode( $row->tokens_json ?? null, StarterData::default_tokens() ),
			'chrome'          => $decode( $row->chrome_json ?? null, StarterData::default_chrome() ),
			'pixels'          => $decode( $row->pixels_json ?? null, array( 'ga4Id' => '', 'metaPixelId' => '', 'tiktokPixelId' => '' ) ),
			'createdAt'       => (string) $row->created_at,
			'updatedAt'       => (string) $row->updated_at,
		);
		$landing['availability'] = self::availability( $landing );
		return $landing;
	}
}
