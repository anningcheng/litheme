<?php
/**
 * 主题设置分组数据：站点外观 / 风格与色彩（brand）。
 *
 * 由 Settings::schema() 按原顺序加载并合并。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

return array(
			array(
				'id'          => 'brand',
				'category'    => '站点外观',
				'title'       => '风格与色彩',
				'description' => '显示模式、主色调、文本底色、四级圆角与灰度模式',
				'icon'        => 'palette',
				'fields'      => array(
					'visual_style' => array(
						'name' => 'visual_style', 'section' => '显示模式', 'label' => '版式风格',
						'type' => 'radio', 'default' => 'showcase',
						'options' => [ 'showcase' => '展陈', 'classic' => '经典' ],
						'description' => '展陈使用大图横幅、分层列表和章节导航。切回经典可恢复原有版式。两种风格均支持浅色和深色。',
					),
					'color_mode' => array(
						'name' => 'color_mode', 'section' => '显示模式', 'label' => '默认显示模式',
						'type' => 'radio', 'default' => 'auto',
						'options' => [ 'auto' => '跟随系统', 'light' => '浅色', 'dark' => '深色' ],
					),
					'color_switch' => array(
						'name' => 'color_switch', 'section' => '显示模式', 'label' => '允许访客切换模式',
						'type' => 'toggle', 'default' => '1',
						'description' => '在页头显示切换按钮。关闭后所有访客使用站点默认模式。',
					),
					'primary_color' => array(
						'alpha' => false,
						'name'        => 'primary_color',
						'section'     => '品牌色板',
						'label'       => '主题主色',
						'type'        => 'color',
						'default'     => '#197dff',
						'description' => '按钮、链接、导航高亮与模块主装饰色。',
					),
					'primary_hover' => array(
						'name'        => 'primary_hover',
						'section'     => '品牌色板',
						'label'       => '悬停高亮色',
						'type'        => 'color',
						'default'     => '',
						'description' => '留空则自动按主色加深生成。',
					),
					'accent_color'  => array(
						'alpha' => false,
						'name'        => 'accent_color',
						'section'     => '品牌色板',
						'label'       => '辅助强调色',
						'type'        => 'color',
						'default'     => '#0f766e',
						'description' => '次级装饰与扩展模块渐变配色。',
					),
					'ink_color'     => array(
						'alpha' => false,
						'name'        => 'ink_color',
						'section'     => '品牌色板',
						'label'       => '正文基准文字色',
						'type'        => 'color',
						'default'     => '#262626',
						'description' => '自动同步推导次级灰字、分割线与边框色阶。',
					),
					'canvas_color'  => array(
						'alpha' => false,
						'name'        => 'canvas_color',
						'section'     => '品牌色板',
						'label'       => '整站页面底色',
						'type'        => 'color',
						'default'     => '#ffffff',
					),
					'radius_s'      => array(
						'name'    => 'radius_s',
						'section' => '四级圆角规范',
						'label'   => '小圆角 (S)',
						'type'    => 'length',
						'default' => '3px',
					),
					'radius_m'      => array(
						'name'    => 'radius_m',
						'section' => '四级圆角规范',
						'label'   => '常规圆角 (M)',
						'type'    => 'length',
						'default' => '5px',
					),
					'radius_l'      => array(
						'name'    => 'radius_l',
						'section' => '四级圆角规范',
						'label'   => '卡片大圆角 (L)',
						'type'    => 'length',
						'default' => '8px',
					),
					'radius_xl'     => array(
						'name'    => 'radius_xl',
						'section' => '四级圆角规范',
						'label'   => '容器超大圆角 (XL)',
						'type'    => 'length',
						'default' => '12px',
					),
					'theme_gray'    => array(
						'name'    => 'theme_gray',
						'section' => '四级圆角规范',
						'label'   => '站点灰度模式',
						'type'    => 'radio',
						'default' => '0',
						'options' => array(
							'0' => '正常彩色',
							'1' => '全站变灰',
							'2' => '仅首页变灰',
						),
					),
				),
			),
);
