<?php
/**
 * 主题设置：包含 9 个分组的字段结构、清理与动态 CSS。
 *
 * 覆盖 Litheme 非 WooCommerce 的全部配置面（常规、品牌/颜色、
 * 页头/导航/顶部资讯、横幅/排版、文章/侧边栏、页脚/联系方式/社交、
 * 悬浮操作栏 + 移动端页脚栏、SEO、自定义代码），
 * 每个视觉选项都清晰地映射到 CSS 变量和模板。
 *
 * @package Litheme
 */

namespace Litheme\Core;
use Litheme\Support\Sanitizer;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'lt_theme_settings';

	/** @var array|null 每次请求记忆化的规范化值。 */
	private static ?array $cache = null;

	/**
	 * Vue 主题设置界面展示的分组字段结构。
	 * 字段上可选的 `section` 字符串可让 UI 将相关设置归入
	 * 结构化的子卡片。
	 *
	 * @return array<int,array{id:string,title:string,description:string,icon:string,fields:array}>
	 */
	public static function schema(): array {
		return array_merge(
			require __DIR__ . '/Settings/general.php',
			require __DIR__ . '/Settings/brand.php',
			require __DIR__ . '/Settings/header.php',
			require __DIR__ . '/Settings/banner.php',
			require __DIR__ . '/Settings/layout.php',
			require __DIR__ . '/Settings/footer.php',
			require __DIR__ . '/Settings/floating.php',
			require __DIR__ . '/Settings/seo.php',
			require __DIR__ . '/Settings/advanced.php',
			require __DIR__ . '/Settings/account.php',
			require __DIR__ . '/Settings/commerce.php',
			require __DIR__ . '/Settings/payments.php',
			require __DIR__ . '/Settings/saas.php'
		);
	}

	/**
	 * 将所有分组的字段扁平化为一张字段映射表。
	 *
	 * @return array<string,array>
	 */
	public static function flat_fields(): array {
		$fields = array();
		foreach ( self::schema() as $group ) {
			foreach ( $group['fields'] as $name => $field ) {
				$fields[ $name ] = $field;
			}
		}
		return $fields;
	}

	/**
	 * 从字段结构推导出的默认值。
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return Schema::defaults( self::flat_fields() );
	}

	/**
	 * 所有设置，经清理并与默认值合并。
	 *
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$saved       = get_option( self::OPTION, array() );
		$saved       = is_array( $saved ) ? $saved : array();
		// 读取时的规范化会为已持久化的选项合并默认值；
		// 写入时的权限检查在 save() 和 with() 中执行，因此访客
		// 不得再次剥离管理员保存的 raw_html 代码片段。
		self::$cache = FieldValidator::normalize( self::flat_fields(), array_merge( self::defaults(), $saved ), 'theme-settings', true );
		return self::$cache;
	}

	/**
	 * 清空内存中的设置缓存。
	 *
	 * @return void
	 */
	public static function flush_cache(): void {
		self::$cache = null;
	}

	/**
	 * 使用未保存的设置运行回调，供搭建器实时预览使用。
	 *
	 * @param array    $input    原始值。
	 * @param callable $callback 渲染回调。
	 * @return mixed
	 */
	public static function with( array $input, callable $callback ) {
		self::$cache = FieldValidator::normalize( self::flat_fields(), array_merge( self::defaults(), $input ), 'theme-settings' );
		try {
			return $callback();
		} finally {
			self::$cache = null;
		}
	}

	/**
	 * 读取单个设置。
	 *
	 * @param string $key     设置键。
	 * @param mixed  $default 缺失时的回退值。
	 * @return mixed
	 */
	public static function get( string $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * 校验并持久化提交的设置。
	 *
	 * @param array $input 原始值。
	 * @return array 清理后的值。
	 */
	public static function save( array $input ): array {
		$fields   = self::flat_fields();
		$existing = get_option( self::OPTION, array() );
		$existing = is_array( $existing ) ? $existing : array();
		$clean    = FieldValidator::normalize( $fields, array_merge( self::defaults(), $input ), 'theme-settings' );

		if ( ! current_user_can( 'unfiltered_html' ) ) {
			foreach ( $fields as $key => $field ) {
				if ( ( $field['sanitize'] ?? '' ) !== 'raw_html' ) {
					continue;
				}
				if ( array_key_exists( $key, $existing ) && is_string( $existing[ $key ] ) ) {
					$submitted = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? trim( (string) $input[ $key ] ) : null;
					if ( null === $submitted || $submitted === trim( $existing[ $key ] ) ) {
						$clean[ $key ] = trim( $existing[ $key ] );
					}
				}
			}
		}

		update_option( self::OPTION, $clean, false );
		self::$cache = null;
		do_action( 'lt_settings_updated', $clean );
		return $clean;
	}

	/**
	 * 通过删除已存储的选项恢复默认值。
	 *
	 * @return array 默认值。
	 */
	public static function reset(): array {
		delete_option( self::OPTION );
		self::$cache = null;
		do_action( 'lt_settings_updated', self::defaults() );
		return self::defaults();
	}

	/**
	 * 将 6 位十六进制颜色转换为 HSL 分量。
	 *
	 * @param string $hex 十六进制颜色。
	 * @return array{h:int,s:string,l:string}
	 */
	private static function hex_to_hsl( string $hex ): array {
		$hex = ltrim( Sanitizer::color( $hex, '#262626' ), '#' );
		$r   = hexdec( substr( $hex, 0, 2 ) ) / 255;
		$g   = hexdec( substr( $hex, 2, 2 ) ) / 255;
		$b   = hexdec( substr( $hex, 4, 2 ) ) / 255;
		$max = max( $r, $g, $b );
		$min = min( $r, $g, $b );
		$l   = ( $max + $min ) / 2;
		$d   = $max - $min;

		if ( 0.0 === $d ) {
			$h = 0.0;
			$s = 0.0;
		} else {
			$s = $d / ( 1 - abs( 2 * $l - 1 ) );
			if ( $max === $r ) {
				$h = fmod( ( ( $g - $b ) / $d ), 6 );
			} elseif ( $max === $g ) {
				$h = ( ( $b - $r ) / $d ) + 2;
			} else {
				$h = ( ( $r - $g ) / $d ) + 4;
			}
			$h *= 60;
			if ( $h < 0 ) {
				$h += 360;
			}
		}

		return array(
			'h' => (int) round( $h ),
			's' => round( $s * 100, 1 ) . '%',
			'l' => round( $l * 100, 1 ) . '%',
		);
	}

	/**
	 * 略微加深十六进制颜色，用于悬浮状态的回退值。
	 *
	 * @param string $hex    十六进制颜色。
	 * @param float  $factor 乘数。
	 * @return string
	 */
	private static function darken_hex( string $hex, float $factor = 0.86 ): string {
		$hex = ltrim( Sanitizer::color( $hex, '#197dff' ), '#' );
		$r   = max( 0, min( 255, (int) round( hexdec( substr( $hex, 0, 2 ) ) * $factor ) ) );
		$g   = max( 0, min( 255, (int) round( hexdec( substr( $hex, 2, 2 ) ) * $factor ) ) );
		$b   = max( 0, min( 255, (int) round( hexdec( substr( $hex, 4, 2 ) ) * $factor ) ) );
		return sprintf( '#%02x%02x%02x', $r, $g, $b );
	}

	/**
	 * 为基础主题生成全局 CSS 变量块。
	 *
	 * @return string
	 */
	public static function palette(): array {
		$primary = self::get('primary_color');
		return [$primary,self::get('primary_hover') ?: self::darken_hex($primary),self::get('ink_color'),'#52647a','#edf5ff','#ffffff'];
	}

	public static function css(): string {
		$v = self::all();

		$primary = Sanitizer::color( $v['primary_color'], '#197dff' );
		$hover   = '' !== (string) $v['primary_hover']
			? \Litheme\Support\Color::solid( $v['primary_hover'], self::darken_hex( $primary ) )
			: self::darken_hex( $primary );
		$accent  = Sanitizer::color( $v['accent_color'], '#0f766e' );
		$ink     = Sanitizer::color( $v['ink_color'], '#262626' );
		$canvas  = Sanitizer::color( $v['canvas_color'], '#ffffff' );
		$hsl     = self::hex_to_hsl( $ink );

		$font_body    = '-apple-system, BlinkMacSystemFont, "Segoe UI", "Helvetica Neue", Arial, "PingFang SC", "Hiragino Sans GB", "Microsoft YaHei", "Noto Sans CJK SC", sans-serif';
		$font_heading = ( 'editorial' === (string) $v['font_style'] )
			? 'Georgia, "Noto Serif SC", "Songti SC", "SimSun", serif'
			: 'var(--lt-font-family)';

		$vars = array(
			'--lt-primary'                   => $primary,
			'--lt-brand'                     => $primary,
			'--lt-scene-image'               => 'url("' . esc_url_raw( LITHEME_URI . 'assets/images/blue-hour.webp' ) . '")',
			'--lt-brand-hover'               => $hover,
			'--lt-primary-hover'             => $hover,
			'--lt-accent'                    => $accent,
			'--lt-ink'                       => $ink,
			'--lt-canvas'                    => $canvas,
			'--lt-container'                 => Sanitizer::length( $v['container_width'], '1200px' ),
			'--lt-heading-size'              => Sanitizer::length( $v['heading_size'], '32px' ),
			'--lt-body-size'                 => Sanitizer::length( $v['body_size'], '14px' ),
			'--lt-radius'                    => Sanitizer::length( $v['radius_l'], '8px' ),
			'--lt-btn-radius'                => Sanitizer::length( $v['radius_m'], '5px' ),

			'--lt-color'                  => $primary,
			'--lt-hover'                  => $hover,
			'--lt-action-color'                 => '' !== (string) $v['action_color'] ? \Litheme\Support\Color::solid( $v['action_color'], $primary ) : $primary,
			'--lt-menu-hover'                   => $hover,
			'--wp-admin-theme-color'         => $primary,
			'--lt-color-h'                => (string) $hsl['h'],
			'--lt-color-s'                => $hsl['s'],
			'--lt-color-l'                => $hsl['l'],
			'--lt-font-family'            => $font_body,
			'--lt-title-font'             => $font_heading,
			'--lt-title-font-size'        => Sanitizer::length( $v['heading_size'], '32px' ),
			'--lt-title-font-size-mobile' => Sanitizer::length( $v['heading_size_mobile'], '24px' ),
			'--lt-title-font-weight'      => (string) $v['heading_weight'],
			'--lt-border-radius-s'        => Sanitizer::length( $v['radius_s'], '3px' ),
			'--lt-border-radius-m'        => Sanitizer::length( $v['radius_m'], '5px' ),
			'--lt-border-radius-l'        => Sanitizer::length( $v['radius_l'], '8px' ),
			'--lt-border-radius-xl'       => Sanitizer::length( $v['radius_xl'], '12px' ),
			'--lt-header-height'                => Sanitizer::length( $v['header_height'], '80px' ),
			'--lt-header-height-mobile'         => Sanitizer::length( $v['header_height_mobile'], '60px' ),
			'--lt-header-fixed-height'          => Sanitizer::length( $v['header_fixed_height'], '72px' ),
			'--lt-logo-height'                  => Sanitizer::length( $v['logo_height'], '44px' ),
			'--lt-logo-height-mobile'           => Sanitizer::length( $v['logo_height_mobile'], '32px' ),
			'--lt-header-font-size'             => Sanitizer::length( $v['header_font_size'], '16px' ),
			'--lt-menu-font-weight'             => (string) $v['menu_font_weight'],
			'--lt-menu-item-gap'                => Sanitizer::length( $v['menu_item_gap'], '30px' ),
		);

		foreach (['header_bg','footer_bg'] as $key) {
			$vars['--lt-'.str_replace('_','-',$key)] = \Litheme\Support\Color::css_background($v[$key]);
		}
		$vars['--lt-footer-ink'] = $v['footer_color'] === '1' ? '#33445c' : '#c9d6e8';
		$rules = '';
		foreach ( $vars as $name => $value ) {
			if ( '' !== $value && 'auto' !== $value ) {
				$rules .= $name . ':' . $value . ';';
			}
		}

		$css = ':root{' . $rules . '}';

		$container = Sanitizer::length( $v['container_width'], '1200px' );
		if ( '' !== $container && 'auto' !== $container ) {
			$css .= '@media (min-width:1240px){:root{--lt-container-width:' . $container . ';}}';
		}

		$body_rules = '';
		if ( '#ffffff' !== strtolower( $canvas ) ) {
			$body_rules .= 'background-color:' . $canvas . ';';
		}
		$body_size = Sanitizer::length( $v['body_size'], '14px' );
		if ( '' !== $body_size && '14px' !== $body_size && 'auto' !== $body_size ) {
			$body_rules .= 'font-size:' . $body_size . ';';
		}
		if ( '' !== $body_rules ) {
			$css .= 'body{' . $body_rules . '}';
		}

		if ( '1' === (string) $v['theme_gray'] || ( '2' === (string) $v['theme_gray'] && ( is_home() || is_front_page() ) ) ) {
			$css .= 'html{-webkit-filter:grayscale(100%);filter:grayscale(100%);}';
		}

		if ( ! empty( $v['custom_css'] ) ) {
			$css .= "\n" . $v['custom_css'];
		}
		return $css;
	}
}
