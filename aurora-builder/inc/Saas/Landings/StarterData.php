<?php
/**
 * 落地页起始数据：默认设计令牌、默认页面外壳与内置起始模块树。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Landings;

defined( 'ABSPATH' ) || exit;

/**
 * 落地页默认设计令牌、默认页面外壳与内置起始模块树。
 */
final class StarterData {

	/**
	 * 默认的页面级设计令牌（可清晰映射到 Litheme 的 --lt-* CSS 变量）。
	 */
	public static function default_tokens(): array {
		return array(
			'colorMode'      => 'light',
			'allowSwitch'    => false,
			'primary'        => '#2563eb',
			'primaryHover'   => '#1d4ed8',
			'accent'         => '#0ea5e9',
			'ink'            => '#0f172a',
			'canvas'         => '#ffffff',
			'containerWidth' => '1200px',
			'radiusM'        => '8px',
			'radiusL'        => '14px',
			'fontStyle'      => 'sans',
		);
	}

	/**
	 * 默认的逐页独立页面外壳（Chrome）配置。
	 */
	public static function default_chrome(): array {
		return array(
			'headerMode'       => 'none',
			'brandName'        => '',
			'ctaLabel'         => '',
			'ctaUrl'           => '#contact',
			'footerMode'       => 'minimal',
			'footerText'       => '',
			'showBadge'        => true,
			'stickyCtaEnabled' => false,
			'stickyCtaText'    => '',
			'stickyCtaLabel'   => '立即咨询',
			'stickyCtaUrl'     => '#contact',
		);
	}

	/**
	 * 第 1 阶段用于快速创建落地页的内置起始模块树。
	 *
	 * @return array<int,array>
	 */
	public static function starter_tree( string $preset = 'blank', string $title = '' ): array {
		$headline = '' !== $title ? $title : '打造高转化的现代产品落地页';
		if ( 'saas-hero' === $preset ) {
			return array(
				array(
					'id'       => 'lp_hero',
					'type'     => 'section',
					'settings' => array(
						'background' => array(
							'mode'  => 'gradient',
							'color' => '#081a33',
							'from'  => '#071325',
							'to'    => '#0f3a6b',
							'angle' => 150,
						),
						'padding'    => array(
							'pc'     => array( 'top' => 96, 'right' => 0, 'bottom' => 96, 'left' => 0, 'unit' => 'px', 'linked' => false ),
							'tablet' => array( 'top' => 72, 'right' => 0, 'bottom' => 72, 'left' => 0, 'unit' => 'px', 'linked' => false ),
							'mobile' => array( 'top' => 56, 'right' => 0, 'bottom' => 56, 'left' => 0, 'unit' => 'px', 'linked' => false ),
						),
						'modules'    => array(
							array(
								'id'       => 'lp_hero_heading',
								'type'     => 'heading',
								'settings' => array(
									'title'         => $headline,
									'subtitle'      => '从页面搭建到收集客户需求，在同一个工作空间完成。',
									'tag'           => 'h1',
									'align'         => array( 'pc' => 'center', 'tablet' => 'center', 'mobile' => 'center' ),
									'textColor'     => '#ffffff',
									'subtitleColor' => '#cbd5e1',
									'fontSize'      => array( 'pc' => 52, 'tablet' => 40, 'mobile' => 30 ),
								),
							),
							array(
								'id'       => 'lp_hero_btns',
								'type'     => 'button-group',
								'settings' => array(
									'align'  => array( 'pc' => 'center', 'tablet' => 'center', 'mobile' => 'center' ),
									'margin' => array(
										'pc'     => array( 'top' => 28, 'right' => 0, 'bottom' => 0, 'left' => 0, 'unit' => 'px', 'linked' => false ),
										'tablet' => array( 'top' => 24, 'right' => 0, 'bottom' => 0, 'left' => 0, 'unit' => 'px', 'linked' => false ),
										'mobile' => array( 'top' => 20, 'right' => 0, 'bottom' => 0, 'left' => 0, 'unit' => 'px', 'linked' => false ),
									),
									'items'  => array(
										array(
											'title'   => '查看方案',
											'link'    => array( 'url' => '#pricing', 'newTab' => false, 'nofollow' => false ),
											'variant' => 'fill',
										),
										array(
											'title'     => '了解核心优势',
											'link'      => array( 'url' => '#features', 'newTab' => false, 'nofollow' => false ),
											'textColor' => '#ffffff',
											'variant'   => 'outline',
										),
									),
								),
							),
						),
					),
				),
				array(
					'id'       => 'lp_features_sec',
					'type'     => 'section',
					'settings' => array(
						'anchor'     => 'features',
						'background' => '#ffffff',
						'padding'    => array(
							'pc'     => array( 'top' => 72, 'right' => 0, 'bottom' => 72, 'left' => 0, 'unit' => 'px', 'linked' => false ),
							'tablet' => array( 'top' => 52, 'right' => 0, 'bottom' => 52, 'left' => 0, 'unit' => 'px', 'linked' => false ),
							'mobile' => array( 'top' => 40, 'right' => 0, 'bottom' => 40, 'left' => 0, 'unit' => 'px', 'linked' => false ),
						),
						'modules'    => array(
							array(
								'id'       => 'lp_features',
								'type'     => 'feature-grid',
								'settings' => array(
									'title'   => '为什么选择我们',
									'align'   => array( 'pc' => 'center', 'tablet' => 'center', 'mobile' => 'center' ),
									'columns' => array( 'pc' => '3', 'tablet' => '2', 'mobile' => '1' ),
									'items'   => array(
										array( 'title' => '可视化编辑', 'text' => '拖动模块调整布局，在页面中查看效果。', 'icon' => 'zap' ),
										array( 'title' => '跟进客户', 'text' => '记录访客提交的需求，跟踪每次联系的结果。', 'icon' => 'inbox' ),
										array( 'title' => '适配多种设备', 'text' => '为桌面、平板和手机分别调整字号与间距。', 'icon' => 'smartphone' ),
									),
								),
							),
						),
					),
				),
				array(
					'id'       => 'lp_pricing_sec',
					'type'     => 'section',
					'settings' => array(
						'anchor'     => 'pricing',
						'background' => '#f8fafc',
						'padding'    => array(
							'pc'     => array( 'top' => 72, 'right' => 0, 'bottom' => 72, 'left' => 0, 'unit' => 'px', 'linked' => false ),
							'tablet' => array( 'top' => 52, 'right' => 0, 'bottom' => 52, 'left' => 0, 'unit' => 'px', 'linked' => false ),
							'mobile' => array( 'top' => 40, 'right' => 0, 'bottom' => 40, 'left' => 0, 'unit' => 'px', 'linked' => false ),
						),
						'modules'    => array(
							array(
								'id'       => 'lp_pricing',
								'type'     => 'pricing',
								'settings' => array(
									'title' => '透明灵活的方案选择',
									'items' => array(
										array( 'title' => '基础版', 'price' => 39, 'annual' => 390, 'button' => '咨询基础版', 'link' => array( 'url' => '#contact' ) ),
										array( 'title' => '专业版', 'price' => 99, 'annual' => 990, 'button' => '咨询专业版', 'link' => array( 'url' => '#contact' ) ),
										array( 'title' => '企业版', 'price' => 199, 'annual' => 1990, 'button' => '咨询企业版', 'link' => array( 'url' => '#contact' ) ),
									),
									'align' => array( 'pc' => 'center', 'tablet' => 'center', 'mobile' => 'center' ),
								),
							),
						),
					),
				),
				array(
					'id' => 'lp_contact', 'type' => 'lead-form',
					'settings' => array(
						'anchor' => 'contact', 'title' => '咨询方案', 'subtitle' => '请留下联系方式和感兴趣的方案。',
						'submitLabel' => '提交咨询', 'padding' => array( 'top' => 48, 'bottom' => 48 ),
					),
				),
			);
		}
		return array();
	}
}
