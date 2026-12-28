<?php
/**
 * 主题设置分组数据：站点外观 / 页头与导航（header）。
 *
 * 由 Settings::schema() 按原顺序加载并合并。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

return array(
			array(
				'id'          => 'header',
				'category'    => '站点外观',
				'title'       => '页头与导航',
				'description' => 'Logo、页头尺寸、菜单动效与顶部通告',
				'icon'        => 'layout',
				'fields'      => array(
					'logo'                 => array(
						'name'        => 'logo',
						'section'     => '品牌 Logo',
						'label'       => '主 Logo 图片',
						'type'        => 'upload',
						'default'     => '',
						'description' => '推荐透明底 PNG 或 SVG，留空显示站点文字标志。',
					),
					'logo_light'           => array(
						'name'        => 'logo_light',
						'section'     => '品牌 Logo',
						'label'       => '反色 Logo（深色背景）',
						'type'        => 'upload',
						'default'     => '',
						'description' => '用于深色模式、深色页脚和透明深底页头。',
					),
					'logo_height'          => array(
						'name'    => 'logo_height',
						'section' => '品牌 Logo',
						'label'   => 'Logo 高度（桌面）',
						'type'    => 'length',
						'default' => '44px',
					),
					'logo_height_mobile'   => array(
						'name'    => 'logo_height_mobile',
						'section' => '品牌 Logo',
						'label'   => 'Logo 高度（手机）',
						'type'    => 'length',
						'default' => '32px',
					),
					'header_layout' => array( 'name' => 'header_layout', 'section' => '页头容器与配色', 'label' => '页头样式', 'type' => 'radio', 'default' => 'floating', 'options' => array( 'floating' => '悬浮卡片', 'bar' => '通栏' ), 'description' => '悬浮卡片会叠在首屏区块或内页横幅上方，滚动后自动收窄。' ),
					'header_fixed'         => array(
						'name'    => 'header_fixed',
						'section' => '页头容器与配色',
						'label'   => '滚动吸顶固定',
						'type'    => 'toggle',
						'default' => '1',
					),
					'header_fluid'         => array(
						'name'    => 'header_fluid',
						'section' => '页头容器与配色',
						'label'   => '全宽页头 (Fluid)',
						'type'    => 'toggle',
						'default' => '0',
					),
					'header_height'        => array(
						'name'    => 'header_height',
						'section' => '页头容器与配色',
						'label'   => '页头高度（桌面）',
						'type'    => 'length',
						'default' => '72px',
					),
					'header_height_mobile' => array(
						'name'    => 'header_height_mobile',
						'section' => '页头容器与配色',
						'label'   => '页头高度（手机）',
						'type'    => 'length',
						'default' => '60px',
					),
					'header_fixed_height'  => array(
						'name'    => 'header_fixed_height',
						'section' => '页头容器与配色',
						'label'   => '吸顶后高度',
						'type'    => 'length',
						'default' => '60px',
					),
					'header_bg'            => array(
						'name'          => 'header_bg',
						'section'       => '页头容器与配色',
						'label'         => '页头背景色 / 渐变',
						'type'          => 'color', 'gradient'=>true,

						'default'       => '',
					),
					'header_style'         => array(
						'name'      => 'header_style',
						'section'   => '页头容器与配色',
						'label'     => '页头文字风格',
						'type'      => 'radio',
						'default'   => '0',
						'condition' => array( 'field' => 'header_bg', 'op' => 'notEmpty' ),
						'options'   => array(
							'0' => '深色文字',
							'1' => '白色文字',
						),
					),
					'topbar_enable' => array( 'name' => 'topbar_enable', 'section' => '顶部工具条', 'label' => '显示顶部工具条', 'type' => 'toggle', 'default' => '1', 'description' => '显示在主导航上方，填写链接或电话后出现；手机端收进菜单。' ),
					'topbar_links' => array( 'name' => 'topbar_links', 'section' => '顶部工具条', 'label' => '快捷链接', 'type' => 'repeat', 'default' => array(), 'max' => 8, 'condition' => array( 'field' => 'topbar_enable', 'op' => 'eq', 'value' => '1' ), 'itemFields' => array(
						'title'    => array( 'name' => 'title', 'label' => '文字', 'type' => 'text', 'default' => '' ),
						'link'     => array( 'name' => 'link', 'label' => '链接', 'type' => 'link', 'default' => array( 'url' => '', 'newTab' => false, 'nofollow' => false ) ),
						'badge'    => array( 'name' => 'badge', 'label' => '角标', 'type' => 'text', 'default' => '', 'description' => '如 VIP、新，留空不显示。' ),
						'badge_bg' => array( 'name' => 'badge_bg', 'label' => '角标颜色', 'type' => 'color', 'default' => '#e4435a', 'condition' => array( 'field' => 'badge', 'op' => 'notEmpty' ) ),
					) ),
					'topbar_text' => array( 'name' => 'topbar_text', 'section' => '顶部工具条', 'label' => '电话前文字', 'type' => 'text', 'default' => '咨询热线', 'condition' => array( 'field' => 'topbar_enable', 'op' => 'eq', 'value' => '1' ) ),
					'topbar_tel' => array( 'name' => 'topbar_tel', 'section' => '顶部工具条', 'label' => '电话号码', 'type' => 'text', 'default' => '', 'condition' => array( 'field' => 'topbar_enable', 'op' => 'eq', 'value' => '1' ) ),
					'menu_location'        => array(
						'name'    => 'menu_location',
						'section' => '导航菜单样式',
						'label'   => '主菜单对齐方式',
						'type'    => 'radio',
						'default' => '1',
						'options' => array(
							'0' => '靠左',
							'2' => '居中',
							'1' => '靠右',
						),
					),
					'menu_hover_style'     => array(
						'name'    => 'menu_hover_style',
						'section' => '导航菜单样式',
						'label'   => '菜单悬停动效',
						'type'    => 'radio',
						'default' => '1',
						'options' => array(
							'1' => '底部滑线',
							'2' => '顶部线条',
							'3' => '胶囊高亮',
						),
					),
					'menu_dropdown_icon'   => array(
						'name'    => 'menu_dropdown_icon',
						'section' => '导航菜单样式',
						'label'   => '显示子菜单下拉箭头',
						'type'    => 'toggle',
						'default' => '1',
					),
					'header_font_size'     => array(
						'name'    => 'header_font_size',
						'section' => '导航菜单样式',
						'label'   => '菜单字号',
						'type'    => 'length',
						'default' => '15px',
					),
					'menu_font_weight'     => array(
						'name'    => 'menu_font_weight',
						'section' => '导航菜单样式',
						'label'   => '菜单字重',
						'type'    => 'select',
						'default' => '400',
						'options' => array(
							'400' => '常规 (400)',
							'500' => '中等 (500)',
							'600' => '半粗 (600)',
							'700' => '粗体 (700)',
						),
					),
					'menu_item_gap'        => array(
						'name'    => 'menu_item_gap',
						'section' => '导航菜单样式',
						'label'   => '菜单项间距',
						'type'    => 'length',
						'default' => '28px',
					),
					'header_search'        => array(
						'name'    => 'header_search',
						'section' => '搜索、登录与按钮',
						'label'   => '页头搜索图标',
						'type'    => 'toggle',
						'default' => '1',
					),
					'search_hot' => array( 'name' => 'search_hot', 'section' => '搜索、登录与按钮', 'label' => '热门搜索词', 'type' => 'text', 'default' => '', 'description' => '用逗号分隔，显示在搜索弹窗和没有搜索结果的页面中。' ),
					'header_login' => array( 'name' => 'header_login', 'section' => '搜索、登录与按钮', 'label' => '显示登录入口', 'type' => 'toggle', 'default' => '0', 'description' => '访客可登录或找回密码，登录后显示「我的」。注册是否开放由 WordPress 常规设置决定。' ),
					'header_btn' => array( 'name' => 'header_btn', 'section' => '搜索、登录与按钮', 'label' => '行动按钮文字', 'type' => 'text', 'default' => '', 'description' => '填写文字和链接后显示在页头右侧。' ),
					'header_btn_link' => array( 'name' => 'header_btn_link', 'section' => '搜索、登录与按钮', 'label' => '行动按钮链接', 'type' => 'link', 'default' => array( 'url' => '', 'newTab' => false, 'nofollow' => false ), 'condition' => array( 'field' => 'header_btn', 'op' => 'notEmpty' ) ),
					'header_btn_style' => array( 'name' => 'header_btn_style', 'section' => '搜索、登录与按钮', 'label' => '行动按钮样式', 'type' => 'radio', 'default' => 'fill', 'options' => array( 'fill' => '实心', 'outline' => '描边', 'glow' => '流光边框' ), 'condition' => array( 'field' => 'header_btn', 'op' => 'notEmpty' ) ),
					'mobile_header_style'  => array(
						'name'    => 'mobile_header_style',
						'section' => '导航菜单样式',
						'label'   => '移动端页头布局',
						'type'    => 'radio',
						'default' => '0',
						'options' => array(
							'0' => 'Logo 居左',
							'1' => 'Logo 居中',
						),
					),
					'mobile_menu_style'    => array(
						'name'    => 'mobile_menu_style',
						'section' => '导航菜单样式',
						'label'   => '移动端抽屉风格',
						'type'    => 'radio',
						'default' => '1',
						'options' => array(
							'0' => '主题色背景',
							'1' => '浅色白底',
						),
					),
					'top_news'             => array(
						'name'        => 'top_news',
						'section'     => '页头顶部通告栏',
						'label'       => '通告栏内容',
						'type'        => 'text',
						'default'     => '',
						'description' => '填写后显示在页头最上方，留空则隐藏。',
					),
					'top_news_bg'          => array(
						'name'          => 'top_news_bg',
						'section'       => '页头顶部通告栏',
						'label'         => '通告栏背景色',
						'type'          => 'color', 'gradient'=>true,

						'default'       => '',
						'condition'     => array( 'field' => 'top_news', 'op' => 'notEmpty' ),
					),
				),
			),
);
