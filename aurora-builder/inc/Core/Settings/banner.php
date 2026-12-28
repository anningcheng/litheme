<?php
/**
 * 主题设置分组数据：站点外观 / 横幅与排版（banner）。
 *
 * 由 Settings::schema() 按原顺序加载并合并。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

return array(
			array(
				'id'          => 'banner',
				'category'    => '站点外观',
				'title'       => '横幅与排版',
				'description' => '内页横幅样式、模块标题风格与全站字体',
				'icon'        => 'type',
				'fields'      => array(
					'enable_banner'       => array(
						'name'    => 'enable_banner',
						'section' => '内页顶部横幅',
						'label'   => '启用内页横幅',
						'type'    => 'toggle',
						'default' => '1',
					),
					'banner_image'        => array(
						'name'        => 'banner_image',
						'section'     => '内页顶部横幅',
						'label'       => '默认横幅背景图',
						'type'        => 'upload',
						'default'     => '',
						'condition'   => array( 'field' => 'enable_banner', 'op' => 'eq', 'value' => '1' ),
						'description' => '推荐 1920×400px，留空使用内置横幅图。',
					),
					'banner_style'        => array(
						'name'      => 'banner_style',
						'section'   => '内页顶部横幅',
						'label'     => '横幅布局样式',
						'type'      => 'radio',
						'default'   => '1',
						'condition' => array( 'field' => 'enable_banner', 'op' => 'eq', 'value' => '1' ),
						'options'   => array(
							'0' => '纯图片横幅',
							'1' => '图上展示标题',
							'2' => '通顶融合页头',
						),
					),
					'banner_color'        => array(
						'name'      => 'banner_color',
						'section'   => '内页顶部横幅',
						'label'     => '横幅文字颜色',
						'type'      => 'radio',
						'default'   => '0',
						'condition' => array( 'field' => 'enable_banner', 'op' => 'eq', 'value' => '1' ),
						'options'   => array(
							'0' => '白色文字',
							'1' => '深色文字',
						),
					),
					'sec_title_style'     => array(
						'name'    => 'sec_title_style',
						'section' => '模块标题与排版',
						'label'   => '模块标题布局风格',
						'type'    => 'select',
						'default' => '1',
						'options' => array(
							'1' => '左对齐 + 右侧副标题',
							'2' => '居中 + 下方副标题',
							'3' => '居中 + 底部短线',
							'4' => '居中 + 两侧横线',
							'5' => '居中 + 淡化大字副标题',
							'6' => '左对齐 + 左侧竖条',
							'7' => '居中 + 分色标题',
							'8' => '左对齐 + 栏目分隔线',
						),
					),
					'font_style'          => array(
						'name'    => 'font_style',
						'section' => '模块标题与排版',
						'label'   => '标题字体体系',
						'type'    => 'select',
						'default' => 'system',
						'options' => array(
							'system'    => '系统无衬线',
							'editorial' => '衬线标题',
						),
					),
					'heading_size'        => array(
						'name'    => 'heading_size',
						'section' => '模块标题与排版',
						'label'   => '模块标题字号（桌面）',
						'type'    => 'length',
						'default' => '32px',
					),
					'heading_size_mobile' => array(
						'name'    => 'heading_size_mobile',
						'section' => '模块标题与排版',
						'label'   => '模块标题字号（手机）',
						'type'    => 'length',
						'default' => '24px',
					),
					'heading_weight'      => array(
						'name'    => 'heading_weight',
						'section' => '模块标题与排版',
						'label'   => '模块标题字重',
						'type'    => 'select',
						'default' => '500',
						'options' => array(
							'400' => '常规 (400)',
							'500' => '中等 (500)',
							'600' => '半粗 (600)',
							'700' => '粗体 (700)',
						),
					),
					'body_size'           => array(
						'name'    => 'body_size',
						'section' => '模块标题与排版',
						'label'   => '全站正文字号',
						'type'    => 'length',
						'default' => '14px',
					),
				),
			),
);
