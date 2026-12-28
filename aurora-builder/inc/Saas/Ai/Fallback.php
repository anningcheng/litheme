<?php
namespace Litheme\Saas\Ai;

use InvalidArgumentException;
use Litheme\Commerce\Db;
use Litheme\Core\ModuleRegistry;
use Litheme\Core\Tree;
use Litheme\Saas\Config;
use Litheme\Saas\Landings;
use Litheme\Saas\QuotaGuard;
use Litheme\Support\Sanitizer;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/** 无密钥开发模式与 LLM 失败时的确定性回退合成器。 */
final class Fallback {
	public static function synthesize_landing( string $prompt, string $industry, string $locale, string $tone ): array {
		$en      = str_starts_with( strtolower( $locale ), 'en' );
		$uid     = substr( bin2hex( random_bytes( 3 ) ), 0, 5 );
		$center  = array( 'pc' => 'center', 'tablet' => 'center', 'mobile' => 'center' );
		$short   = mb_substr( $prompt, 0, 42 );
		$pad_big = array(
			'pc'     => array( 'top' => 96, 'right' => 0, 'bottom' => 96, 'left' => 0, 'unit' => 'px', 'linked' => false ),
			'tablet' => array( 'top' => 72, 'right' => 0, 'bottom' => 72, 'left' => 0, 'unit' => 'px', 'linked' => false ),
			'mobile' => array( 'top' => 52, 'right' => 0, 'bottom' => 52, 'left' => 0, 'unit' => 'px', 'linked' => false ),
		);
		$pad_std = array(
			'pc'     => array( 'top' => 76, 'right' => 0, 'bottom' => 76, 'left' => 0, 'unit' => 'px', 'linked' => false ),
			'tablet' => array( 'top' => 56, 'right' => 0, 'bottom' => 56, 'left' => 0, 'unit' => 'px', 'linked' => false ),
			'mobile' => array( 'top' => 40, 'right' => 0, 'bottom' => 40, 'left' => 0, 'unit' => 'px', 'linked' => false ),
		);

		$palette_map = array(
			'b2b'      => array( '#0f766e', '#115e59', '#042f2e' ),
			'commerce' => array( '#7c3aed', '#6d28d9', '#1e1b4b' ),
			'event'    => array( '#e11d48', '#be123c', '#2a0814' ),
			'agency'   => array( '#0f172a', '#334155', '#090d16' ),
		);
		$pal = $palette_map[ strtolower( $industry ) ] ?? array( '#2563eb', '#1d4ed8', '#071325' );

		return array(
			'title'   => $short,
			'tokens'  => array_merge(
				Landings::default_tokens(),
				array(
					'primary'      => $pal[0],
					'primaryHover' => $pal[1],
					'colorMode'    => 'bold' === $tone ? 'dark' : 'light',
				)
			),
			'chrome'  => array_merge(
				Landings::default_chrome(),
				array(
					'headerMode'       => 'minimal',
					'brandName'        => mb_substr( $short, 0, 20 ),
					'ctaLabel'         => $en ? 'Get Started' : '立即开始',
					'ctaUrl'           => '#pricing',
					'stickyCtaEnabled' => true,
					'stickyCtaText'    => $en ? 'Launch faster with ' . $short : $short . ' · 立即开启增长体验',
					'stickyCtaLabel'   => $en ? 'Start Free' : '免费试用',
					'stickyCtaUrl'     => '#pricing',
				)
			),
			'modules' => array(
				array(
					'id'       => "ai_{$uid}_hero",
					'type'     => 'section',
					'settings' => array(
						'background' => array( 'mode' => 'gradient', 'color' => $pal[2], 'from' => $pal[2], 'to' => $pal[0], 'angle' => 145 ),
						'padding'    => $pad_big,
						'modules'    => array(
							array(
								'id'       => "ai_{$uid}_h1",
								'type'     => 'heading',
								'settings' => array(
									'title'         => $short,
									'subtitle'      => $en
										? 'Built for high-converting teams: launch, capture qualified leads, and scale globally in minutes.'
										: '围绕「' . $short . '」打造的高转化全链路方案，让每一位访客 3 秒看懂核心价值并立即行动。',
									'tag'           => 'h1',
									'align'         => $center,
									'textColor'     => '#ffffff',
									'subtitleColor' => '#e2e8f0',
									'fontSize'      => array( 'pc' => 52, 'tablet' => 40, 'mobile' => 30 ),
								),
							),
							array(
								'id'       => "ai_{$uid}_btns",
								'type'     => 'button-group',
								'settings' => array(
									'align' => $center,
									'items' => array(
										array( 'title' => $en ? 'Start Free Trial' : '立即免费体验', 'link' => array( 'url' => '#pricing', 'newTab' => false, 'nofollow' => false ), 'variant' => 'fill' ),
										array( 'title' => $en ? 'See How It Works' : '查看核心能力', 'link' => array( 'url' => '#features', 'newTab' => false, 'nofollow' => false ), 'textColor' => '#ffffff', 'variant' => 'outline' ),
									),
								),
							),
						),
					),
				),
				array(
					'id'       => "ai_{$uid}_feat_sec",
					'type'     => 'section',
					'settings' => array(
						'anchor'     => 'features',
						'background' => '#ffffff',
						'padding'    => $pad_std,
						'modules'    => array(
							array(
								'id'       => "ai_{$uid}_feat",
								'type'     => 'feature-grid',
								'settings' => array(
									'title'   => $en ? 'Why Teams Switch to Us' : '核心价值与差异化优势',
									'align'   => $center,
									'columns' => array( 'pc' => '3', 'tablet' => '2', 'mobile' => '1' ),
									'items'   => $en
										? array(
											array( 'title' => '10x Faster Launch', 'desc' => 'Go from brief to live page in minutes without engineering bottlenecks.', 'icon' => 'zap' ),
											array( 'title' => 'Conversion First', 'desc' => 'Structured hero, social proof, sticky showcase, and high-intent CTAs.', 'icon' => 'target' ),
											array( 'title' => 'Global Edge Speed', 'desc' => 'Static HTML delivery under 300ms for higher ROAS on every click.', 'icon' => 'globe' ),
										)
										: array(
											array( 'title' => '极速交付上线', 'desc' => '跳过繁琐研发周期，数分钟内从想法直接变成高颜值线上增长页。', 'icon' => 'zap' ),
											array( 'title' => '全链路转化设计', 'desc' => '首屏钩子、场景拆解、客户背书与定价对比环环相扣。', 'icon' => 'target' ),
											array( 'title' => '全球极速打开', 'desc' => '纯静态轻量化编译，广告投流点击毫秒直达不流失。', 'icon' => 'globe' ),
										),
								),
							),
						),
					),
				),
				array(
					'id'       => "ai_{$uid}_sticky_sec",
					'type'     => 'section',
					'settings' => array(
						'background' => '#f8fafc',
						'padding'    => $pad_std,
						'modules'    => array(
							array(
								'id'       => "ai_{$uid}_sticky",
								'type'     => 'sticky-showcase',
								'settings' => array(
									'title'    => $en ? 'Built Around Real Workflows' : '一步步拆解落地效果',
									'subtitle' => $en ? 'Every touchpoint engineered for clarity and trust' : '清晰直观的场景化呈现，打消客户决策顾虑',
								),
							),
						),
					),
				),
				array(
					'id'       => "ai_{$uid}_price_sec",
					'type'     => 'section',
					'settings' => array(
						'anchor'     => 'pricing',
						'background' => '#ffffff',
						'padding'    => $pad_std,
						'modules'    => array(
							array(
								'id'       => "ai_{$uid}_price",
								'type'     => 'pricing',
								'settings' => array( 'title' => $en ? 'Simple, Predictable Pricing' : '清晰透明的方案定价', 'align' => $center ),
							),
						),
					),
				),
				array(
					'id'       => "ai_{$uid}_faq_sec",
					'type'     => 'section',
					'settings' => array(
						'background' => '#f8fafc',
						'padding'    => $pad_std,
						'modules'    => array(
							array(
								'id'       => "ai_{$uid}_faq",
								'type'     => 'accordion',
								'settings' => array(
									'title' => $en ? 'Frequently Asked Questions' : '常见问题解答',
									'items' => $en
										? array(
											array( 'title' => 'How quickly can we get started?', 'text' => 'You can launch your first production page in under 5 minutes with zero setup.' ),
											array( 'title' => 'Can we cancel or upgrade anytime?', 'text' => 'Yes, plans are flexible with instant self-serve upgrades and no lock-in.' ),
										)
										: array(
											array( 'title' => '上线需要多久？', 'text' => '选择模板或由 AI 生成后，5 分钟即可完成修改并发布至线上。' ),
											array( 'title' => '后续可以随时调整内容或升级方案吗？', 'text' => '支持随时可视化修改并一键发布，历史版本可秒级回滚。' ),
										),
								),
							),
						),
					),
				),
			),
		);
	}

	public static function heuristic_rewrite( array $node, string $goal, string $locale ): array {
		$en     = str_starts_with( strtolower( $locale ), 'en' );
		$prefix = match ( $goal ) {
			'more_concise' => '',
			'more_trust'   => $en ? 'Trusted by Industry Leaders · ' : '行业领先团队信赖 · ',
			'ab_variant'   => $en ? 'New: ' : '限时升级：',
			default        => $en ? 'Boost Results Now — ' : '立即提升转化：',
		};
		$s = $node['settings'];
		if ( ! empty( $s['title'] ) && is_string( $s['title'] ) ) {
			$clean      = preg_replace( '/^(立即提升转化：|行业领先团队信赖 · |限时升级：|Boost Results Now — |Trusted by Industry Leaders · |New: )/u', '', $s['title'] );
			$s['title'] = 'more_concise' === $goal ? mb_substr( (string) $clean, 0, 22 ) : $prefix . $clean;
		}
		if ( ! empty( $s['subtitle'] ) && is_string( $s['subtitle'] ) && 'more_conversion' === $goal ) {
			$s['subtitle'] = rtrim( $s['subtitle'], '。.' ) . ( $en ? ' — Start free today with zero risk.' : '—— 零门槛立即体验，3 分钟见证转化提升。' );
		}
		$node['settings'] = $s;
		return $node;
	}

	public static function heuristic_translate_tree( array $nodes, string $target_locale ): array {
		$tag  = '[' . $target_locale . '] ';
		$walk = static function ( array $list ) use ( &$walk, $tag ): array {
			foreach ( $list as &$node ) {
				if ( ! is_array( $node['settings'] ?? null ) ) {
					continue;
				}
				foreach ( array( 'title', 'subtitle', 'text', 'description', 'buttonLabel', 'ctaLabel' ) as $k ) {
					if ( isset( $node['settings'][ $k ] ) && is_string( $node['settings'][ $k ] ) && '' !== trim( $node['settings'][ $k ] ) && ! str_starts_with( $node['settings'][ $k ], '[' ) ) {
						$node['settings'][ $k ] = $tag . $node['settings'][ $k ];
					}
				}
				if ( is_array( $node['settings']['modules'] ?? null ) ) {
					$node['settings']['modules'] = $walk( $node['settings']['modules'] );
				}
				if ( is_array( $node['settings']['grids'] ?? null ) ) {
					foreach ( $node['settings']['grids'] as &$col ) {
						if ( is_array( $col ) ) {
							$col = $walk( $col );
						}
					}
				}
				if ( is_array( $node['settings']['tabs'] ?? null ) ) {
					foreach ( $node['settings']['tabs'] as &$panel ) {
						if ( is_array( $panel ) ) {
							$panel = $walk( $panel );
						}
					}
				}
			}
			return $list;
		};
		return $walk( $nodes );
	}
}
