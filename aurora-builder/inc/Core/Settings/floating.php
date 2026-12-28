<?php
/**
 * 主题设置分组数据：站点外观 / 悬浮与底栏（floating）。
 *
 * 由 Settings::schema() 按原顺序加载并合并。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

return array(
			array(
				'id'          => 'floating',
				'category'    => '站点外观',
				'title'       => '悬浮与底栏',
				'description' => '桌面侧边悬浮客服条与手机底部固定菜单',
				'icon'        => 'smartphone',
				'fields'      => array(
					'show_action_bar' => array(
						'name'    => 'show_action_bar',
						'section' => '桌面侧边悬浮工具条',
						'label'   => '启用侧边悬浮工具栏',
						'type'    => 'toggle',
						'default' => '1',
					),
					'action_style'    => array(
						'name'      => 'action_style',
						'section'   => '桌面侧边悬浮工具条',
						'label'     => '显示风格',
						'type'      => 'radio',
						'default'   => '0',
						'condition' => array( 'field' => 'show_action_bar', 'op' => 'eq', 'value' => '1' ),
						'options'   => array(
							'0' => '纯图标按钮',
							'1' => '图标 + 文字',
						),
					),
					'action_cstyle'   => array(
						'name'      => 'action_cstyle',
						'section'   => '桌面侧边悬浮工具条',
						'label'     => '配色风格',
						'type'      => 'radio',
						'default'   => '0',
						'condition' => array( 'field' => 'show_action_bar', 'op' => 'eq', 'value' => '1' ),
						'options'   => array(
							'0' => '浅色卡片底',
							'1' => '主色实底',
						),
					),
					'action_pos'      => array(
						'name'      => 'action_pos',
						'section'   => '桌面侧边悬浮工具条',
						'label'     => '停靠位置',
						'type'      => 'radio',
						'default'   => '0',
						'condition' => array( 'field' => 'show_action_bar', 'op' => 'eq', 'value' => '1' ),
						'options'   => array(
							'0' => '贴靠屏幕右侧',
							'1' => '紧贴内容右侧',
						),
					),
					'action_bottom'   => array(
						'name'      => 'action_bottom',
						'section'   => '桌面侧边悬浮工具条',
						'label'     => '距离底部高度',
						'type'      => 'length',
						'default'   => '80px',
						'condition' => array( 'field' => 'show_action_bar', 'op' => 'eq', 'value' => '1' ),
					),
					'action_color'    => array(
						'name'      => 'action_color',
						'section'   => '桌面侧边悬浮工具条',
						'label'     => '工具栏强调色',
						'type'      => 'color',
						'default'   => '',
						'condition' => array( 'field' => 'show_action_bar', 'op' => 'eq', 'value' => '1' ),
					),
					'show_share'      => array(
						'name'      => 'show_share',
						'section'   => '桌面侧边悬浮工具条',
						'label'     => '显示悬浮分享按钮',
						'type'      => 'toggle',
						'default'   => '0',
						'condition' => array( 'field' => 'show_action_bar', 'op' => 'eq', 'value' => '1' ),
					),
					'show_gotop'      => array(
						'name'      => 'show_gotop',
						'section'   => '桌面侧边悬浮工具条',
						'label'     => '显示返回顶部按钮',
						'type'      => 'toggle',
						'default'   => '1',
						'condition' => array( 'field' => 'show_action_bar', 'op' => 'eq', 'value' => '1' ),
					),
					'action_items'    => array(
						'name'       => 'action_items',
						'section'    => '桌面侧边悬浮工具条',
						'label'      => '自定义悬浮快捷项',
						'type'       => 'repeat',
						'max'        => 6,
						'default'    => array(),
						'condition'  => array( 'field' => 'show_action_bar', 'op' => 'eq', 'value' => '1' ),
						'itemFields' => array(
							'icon'   => array( 'name' => 'icon', 'label' => '图标', 'type' => 'icon', 'default' => 'headset' ),
							'title'  => array( 'name' => 'title', 'label' => '名称', 'type' => 'text', 'default' => '客服' ),
							'type'   => array(
								'name'    => 'type',
								'label'   => '点击行为',
								'type'    => 'radio',
								'default' => '0',
								'options' => array(
									'0' => '跳转链接',
									'1' => '弹出二维码图',
									'2' => '弹出文字信息',
								),
							),
							'target' => array( 'name' => 'target', 'label' => '链接 / 图片 URL / 文案', 'type' => 'text', 'default' => '' ),
						),
					),
					'footer_bar'      => array(
						'name'        => 'footer_bar',
						'section'     => '移动端底部固定栏',
						'label'       => '底部导航按钮组',
						'type'        => 'repeat',
						'max'         => 5,
						'default'     => array(),
						'description' => '仅在手机端屏幕底部固定显示（如一键拨号、微信二维码、在线咨询）。',
						'itemFields'  => array(
							'icon'  => array( 'name' => 'icon', 'label' => '图标', 'type' => 'icon', 'default' => 'phone' ),
							'title' => array( 'name' => 'title', 'label' => '标题', 'type' => 'text', 'default' => '电话咨询' ),
							'type'  => array(
								'name'    => 'type',
								'label'   => '交互类型',
								'type'    => 'radio',
								'default' => '0',
								'options' => array(
									'0' => '链接 / tel:',
									'1' => '弹出二维码',
									'2' => '一键复制文本',
									'3' => '弹出文本提示',
								),
							),
							'url'   => array( 'name' => 'url', 'label' => '链接 / 图片地址 / 文本内容', 'type' => 'text', 'default' => '' ),
							'bg'    => array( 'name' => 'bg', 'label' => '背景色', 'type' => 'color', 'default' => '' ),
							'color' => array( 'name' => 'color', 'label' => '文字色', 'type' => 'color', 'default' => '' ),
						),
					),
				),
			),
);
