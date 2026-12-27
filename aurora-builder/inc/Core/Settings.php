<?php
/**
 * Theme settings: 9-group grouped schema, sanitization & dynamic CSS.
 *
 * Covers the full Litheme non-WooCommerce configuration surface (general,
 * brand/colors, header/nav/top-news, banner/typography, posts/sidebar,
 * footer/contact/socials, floating action bar + mobile footer bar, SEO, custom
 * code) with every visual option mapped cleanly to CSS variables and templates.
 *
 * @package Litheme
 */

namespace Litheme\Core;
use Litheme\Support\Sanitizer;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'lt_theme_settings';

	/** @var array|null Per-request memoized normalized values. */
	private static ?array $cache = null;

	/**
	 * Grouped schema shown on the Vue Theme Settings screen.
	 * Optional `section` string on fields lets the UI group related settings
	 * into structured sub-cards.
	 *
	 * @return array<int,array{id:string,title:string,description:string,icon:string,fields:array}>
	 */
	public static function schema(): array {
		return array(
			array(
				'id'          => 'general',
				'title'       => '常规与性能',
				'description' => '站点图标、缩略图、轮播速度与系统精简',
				'icon'        => 'settings',
				'fields'      => array(
					'favicon'            => array(
						'name'        => 'favicon',
						'section'     => '基础标识与媒体',
						'label'       => '浏览器图标 (Favicon)',
						'type'        => 'upload',
						'default'     => '',
						'description' => '建议上传 64×64 PNG 或 ICO 图标，留空则沿用 WordPress 站点图标。',
					),
					'thumb_width'        => array(
						'name'        => 'thumb_width',
						'section'     => '基础标识与媒体',
						'label'       => '列表缩略图宽度 (px)',
						'type'        => 'range',
						'min'         => 200,
						'max'         => 1200,
						'step'        => 20,
						'default'     => 480,
					),
					'thumb_height'       => array(
						'name'        => 'thumb_height',
						'section'     => '基础标识与媒体',
						'label'       => '列表缩略图高度 (px)',
						'type'        => 'range',
						'min'         => 140,
						'max'         => 900,
						'step'        => 20,
						'default'     => 320,
					),
					'slide_speed'        => array(
						'name'        => 'slide_speed',
						'section'     => '基础标识与媒体',
						'label'       => '轮播图自动切换间隔 (ms)',
						'type'        => 'range',
						'min'         => 1500,
						'max'         => 10000,
						'step'        => 500,
						'default'     => 5000,
						'description' => '应用于幻灯滑块、产品轮播等模块。',
					),
					'product_inquiries' => array(
						'name' => 'product_inquiries', 'section' => '产品中心', 'label' => '开放产品询价',
						'type' => 'toggle', 'default' => '1',
						'description' => '在公开产品详情页显示询价表单。管理员在「产品 → 产品询价」中处理。关闭后保留已有记录。',
					),
					'disable_emoji'      => array(
						'name'        => 'disable_emoji',
						'section'     => '前台性能优化',
						'label'       => '禁用 WordPress 表情脚本',
						'type'        => 'toggle',
						'default'     => '1',
						'description' => '移除前台冗余的 wp-emoji 脚本与样式。',
					),
					'disable_block_css'  => array(
						'name'        => 'disable_block_css',
						'section'     => '前台性能优化',
						'label'       => '搭建页精简古腾堡样式',
						'type'        => 'toggle',
						'default'     => '1',
						'description' => '页面搭建页未插入「区块编辑器」模块时跳过加载默认 block-library CSS。',
					),
					'account_enabled' => array( 'name' => 'account_enabled', 'section' => '用户中心', 'label' => '启用独立用户中心', 'type' => 'toggle', 'default' => '1', 'description' => '关闭后，登录和个人资料入口返回 WordPress 原生页面。页头入口在「页头与导航」中设置。' ),
					'account_avatar' => array( 'name' => 'account_avatar', 'section' => '用户中心', 'label' => '允许上传头像', 'type' => 'toggle', 'default' => '1', 'condition' => array( 'field' => 'account_enabled', 'op' => 'eq', 'value' => '1' ) ),
					'account_notifications' => array( 'name' => 'account_notifications', 'section' => '用户中心', 'label' => '启用系统通知', 'type' => 'toggle', 'default' => '1', 'condition' => array( 'field' => 'account_enabled', 'op' => 'eq', 'value' => '1' ) ),
					'account_favorites' => array( 'name' => 'account_favorites', 'section' => '用户中心', 'label' => '启用文章收藏', 'type' => 'toggle', 'default' => '1', 'condition' => array( 'field' => 'account_enabled', 'op' => 'eq', 'value' => '1' ) ),
					'classic_widgets'    => array(
						'name'        => 'classic_widgets',
						'section'     => '前台性能优化',
						'label'       => '启用经典小工具界面',
						'type'        => 'toggle',
						'default'     => '0',
						'description' => '将「外观 → 小工具」切回轻量经典拖拽界面。',
					),
					'file_upload_rename' => array(
						'name'        => 'file_upload_rename',
						'section'     => '前台性能优化',
						'label'       => '上传媒体自动重命名',
						'type'        => 'toggle',
						'default'     => '0',
						'description' => '上传中文或含空格文件名时自动改为时间戳随机名，避免路径乱码。',
					),
				),
			),
			array(
				'id'          => 'brand',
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
			array(
				'id'          => 'header',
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
			array(
				'id'          => 'banner',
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
			array(
				'id'          => 'layout',
				'title'       => '文章与侧栏',
				'description' => '容器宽度、侧栏方向、阅读体验与相关文章',
				'icon'        => 'grid',
				'fields'      => array(
					'container_width'   => array(
						'name'        => 'container_width',
						'section'     => '页面容器与侧边栏',
						'label'       => '桌面容器最大宽度',
						'type'        => 'length',
						'default'     => '1200px',
						'description' => '大屏断点下主体内容宽度，如 1200px 或 1320px。',
					),
					'sidebar_left'      => array(
						'name'    => 'sidebar_left',
						'section' => '页面容器与侧边栏',
						'label'   => '侧边栏靠左显示',
						'type'    => 'toggle',
						'default' => '0',
					),
					'sidebar_fixed'     => array(
						'name'    => 'sidebar_fixed',
						'section' => '页面容器与侧边栏',
						'label'   => '侧边栏滚动吸顶',
						'type'    => 'toggle',
						'default' => '1',
					),
					'post_target'       => array(
						'name'    => 'post_target',
						'section' => '阅读与互动',
						'label'   => '列表文章新窗口打开',
						'type'    => 'toggle',
						'default' => '1',
					),
					'post_toc'          => array(
						'name'    => 'post_toc',
						'section' => '阅读与互动',
						'label'   => '长文自动生成目录',
						'type'    => 'toggle',
						'default' => '1',
						'description' => '正文至少有三个二级或三级标题时显示可折叠目录。',
					),
					'show_indent'       => array(
						'name'    => 'show_indent',
						'section' => '阅读与互动',
						'label'   => '文章段落首行缩进',
						'type'    => 'toggle',
						'default' => '0',
					),
					'post_img_lightbox' => array(
						'name'    => 'post_img_lightbox',
						'section' => '阅读与互动',
						'label'   => '文章图片点击灯箱放大',
						'type'    => 'toggle',
						'default' => '1',
					),
					'comments_open'     => array(
						'name'    => 'comments_open',
						'section' => '阅读与互动',
						'label'   => '启用文章评论区',
						'type'    => 'toggle',
						'default' => '1',
					),
					'post_shares'       => array(
						'name'    => 'post_shares',
						'section' => '文章分享与推荐',
						'label'   => '文章底部分享渠道',
						'type'    => 'select-multi',
						'default' => array( 'wechat', 'weibo', 'qq' ),
						'options' => array(
							'wechat'   => '微信',
							'weibo'    => '微博',
							'qq'       => 'QQ',
							'qzone'    => 'QQ空间',
							'linkedin' => 'LinkedIn',
							'x'        => 'X (Twitter)',
							'mail'     => '邮件',
						),
					),
					'related_posts'     => array(
						'name'    => 'related_posts',
						'section' => '文章分享与推荐',
						'label'   => '显示相关文章推荐',
						'type'    => 'toggle',
						'default' => '1',
					),
					'related_by'        => array(
						'name'      => 'related_by',
						'section'   => '文章分享与推荐',
						'label'     => '相关匹配依据',
						'type'      => 'radio',
						'default'   => '0',
						'condition' => array( 'field' => 'related_posts', 'op' => 'eq', 'value' => '1' ),
						'options'   => array(
							'0' => '按同分类',
							'1' => '优先按标签',
						),
					),
					'related_order'     => array(
						'name'      => 'related_order',
						'section'   => '文章分享与推荐',
						'label'     => '相关文章排序',
						'type'      => 'radio',
						'default'   => '1',
						'condition' => array( 'field' => 'related_posts', 'op' => 'eq', 'value' => '1' ),
						'options'   => array(
							'1' => '按最新发布',
							'0' => '按更新时间',
						),
					),
					'related_num'       => array(
						'name'      => 'related_num',
						'section'   => '文章分享与推荐',
						'label'     => '相关文章数量',
						'type'      => 'range',
						'min'       => 2,
						'max'       => 12,
						'step'      => 1,
						'default'   => 6,
						'condition' => array( 'field' => 'related_posts', 'op' => 'eq', 'value' => '1' ),
					),
				),
			),
			array(
				'id'          => 'footer',
				'title'       => '页脚与联系',
				'description' => '页脚风格、联系方式、社交二维码与版权',
				'icon'        => 'layers',
				'fields'      => array(
					'footer_style'     => array(
						'name'    => 'footer_style',
						'section' => '页脚外观',
						'label'   => '页脚布局模式',
						'type'    => 'radio',
						'default' => '0',
						'options' => array(
							'0' => '多列小工具页脚',
							'1' => '简洁单行页脚',
						),
					),
					'footer_bg'        => array(
						'name'          => 'footer_bg',
						'section'       => '页脚外观',
						'label'         => '页脚背景色 / 渐变',
						'type'          => 'color', 'gradient'=>true,
						
						'default'       => '',
					),
					'footer_color'     => array(
						'name'    => 'footer_color',
						'section' => '页脚外观',
						'label'   => '页脚文字色系',
						'type'    => 'radio',
						'default' => '1',
						'options' => array(
							'0' => '浅色文字（深底）',
							'1' => '深色文字（浅底）',
						),
					),
					'footer_text'      => array(
						'name'        => 'footer_text',
						'section'     => '页脚外观',
						'label'       => '页脚品牌简介',
						'type'        => 'textarea',
						'default'     => '以模块为基础，构建你的网站。',
						'description' => '显示在页脚左侧 Logo 下方。',
					),
					'footer_columns' => array( 'name' => 'footer_columns', 'section' => '链接分栏', 'label' => '链接栏', 'type' => 'repeat', 'default' => array(), 'max' => 4, 'description' => '留空时自动显示站点页面和最新文章。', 'itemFields' => array(
						'title' => array( 'name' => 'title', 'label' => '栏目标题', 'type' => 'text', 'default' => '' ),
						'links' => array( 'name' => 'links', 'label' => '链接', 'type' => 'repeat', 'max' => 10, 'default' => array(), 'itemFields' => array(
							'title' => array( 'name' => 'title', 'label' => '文字', 'type' => 'text', 'default' => '' ),
							'link'  => array( 'name' => 'link', 'label' => '链接', 'type' => 'link', 'default' => array( 'url' => '', 'newTab' => false, 'nofollow' => false ) ),
						) ),
					) ),
					'footer_copyright' => array(
						'name'        => 'footer_copyright',
						'section'     => '版权与备案',
						'label'       => '底部版权与备案信息',
						'type'        => 'textarea',
						'default'     => 'Copyright © %YEAR% %SITE_NAME%',
						'description' => '支持 %YEAR% 和 %SITE_NAME% 占位符。',
					),
					'footer_icp' => array( 'name' => 'footer_icp', 'section' => '版权与备案', 'label' => 'ICP 备案号', 'type' => 'text', 'default' => '', 'description' => '自动链接到工信部备案查询网站。' ),
					'footer_police' => array( 'name' => 'footer_police', 'section' => '版权与备案', 'label' => '公安备案号', 'type' => 'text', 'default' => '', 'description' => '自动链接到公安备案查询网站。' ),
					'show_bookmarks'   => array(
						'name'    => 'show_bookmarks',
						'section' => '页脚外观',
						'label'   => '首页显示友情链接',
						'type'    => 'toggle',
						'default' => '1',
					),
					'contact_title'    => array(
						'name'        => 'contact_title',
						'section'     => '联系方式与社交媒体',
						'label'       => '联系栏标题',
						'type'        => 'text',
						'default'     => '',
						'description' => '留空显示“联系我们”。',
					),
					'contact_tel'      => array(
						'name'      => 'contact_tel',
						'section'   => '联系方式与社交媒体',
						'label'     => '服务热线 / 电话',
						'type'      => 'text',
						'default'   => '',
					),
					'contact_time'     => array(
						'name'      => 'contact_time',
						'section'   => '联系方式与社交媒体',
						'label'     => '服务时间说明',
						'type'      => 'text',
						'default'   => '',
					),
					'contact_email' => array( 'name' => 'contact_email', 'section' => '联系方式与社交媒体', 'label' => '邮箱', 'type' => 'text', 'default' => '' ),
					'contact_address' => array( 'name' => 'contact_address', 'section' => '联系方式与社交媒体', 'label' => '地址', 'type' => 'text', 'default' => '' ),
					'contact_btn'      => array(
						'name'      => 'contact_btn',
						'section'   => '联系方式与社交媒体',
						'label'     => '联系按钮文案',
						'type'      => 'text',
						'default'   => '在线咨询',
					),
					'contact_btn_url'  => array(
						'name'      => 'contact_btn_url',
						'section'   => '联系方式与社交媒体',
						'label'     => '联系按钮链接',
						'type'      => 'link',
						'default'   => ['url'=>'','newTab'=>false,'nofollow'=>false],
					),
					'footer_qr' => array( 'name' => 'footer_qr', 'section' => '联系方式与社交媒体', 'label' => '二维码图片', 'type' => 'upload', 'default' => '' ),
					'footer_qr_text' => array( 'name' => 'footer_qr_text', 'section' => '联系方式与社交媒体', 'label' => '二维码说明', 'type' => 'text', 'default' => '微信扫码关注', 'condition' => array( 'field' => 'footer_qr', 'op' => 'notEmpty' ) ),
					'footer_socials'   => array(
						'name'        => 'footer_socials',
						'section'     => '联系方式与社交媒体',
						'label'       => '页脚社交图标',
						'type'        => 'repeat',
						'max'         => 8,
						'default'     => array(),
						'itemFields'  => array(
							'icon'   => array( 'name' => 'icon', 'label' => '图标', 'type' => 'icon', 'default' => 'message-circle' ),
							'type'   => array(
								'name'    => 'type',
								'label'   => '交互类型',
								'type'    => 'radio',
								'default' => '0',
								'options' => array(
									'0' => '跳转链接',
									'1' => '悬停弹出二维码',
								),
							),
							'target' => array( 'name' => 'target', 'label' => '链接或二维码图片 URL', 'type' => 'text', 'default' => '' ),
						),
					),
				),
			),
			array(
				'id'          => 'floating',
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
			array(
				'id'          => 'seo',
				'title'       => 'SEO 优化',
				'description' => '首页 TDK、分隔符与社交 Open Graph 标签',
				'icon'        => 'search',
				'fields'      => array(
					'seo_enable'         => array(
						'name'        => 'seo_enable',
						'section'     => '搜索引擎优化',
						'label'       => '启用主题内置 SEO',
						'type'        => 'toggle',
						'default'     => '1',
						'description' => '如已使用 Yoast / RankMath 等独立 SEO 插件建议关闭，避免重复标签。',
					),
					'title_sep'          => array(
						'name'      => 'title_sep',
						'section'   => '搜索引擎优化',
						'label'     => '标题分隔符',
						'type'      => 'text',
						'default'   => ' | ',
						'condition' => array( 'field' => 'seo_enable', 'op' => 'eq', 'value' => '1' ),
					),
					'home_title'         => array(
						'name'        => 'home_title',
						'section'     => '搜索引擎优化',
						'label'       => '首页自定义标题',
						'type'        => 'text',
						'default'     => '',
						'condition'   => array( 'field' => 'seo_enable', 'op' => 'eq', 'value' => '1' ),
						'description' => '留空使用站点名称与副标题。',
					),
					'home_keywords'      => array(
						'name'        => 'home_keywords',
						'section'     => '搜索引擎优化',
						'label'       => '首页关键词 (Keywords)',
						'type'        => 'text',
						'default'     => '',
						'condition'   => array( 'field' => 'seo_enable', 'op' => 'eq', 'value' => '1' ),
						'description' => '多个关键词以英文逗号分隔。',
					),
					'home_description'   => array(
						'name'      => 'home_description',
						'section'   => '搜索引擎优化',
						'label'     => '首页描述 (Description)',
						'type'      => 'textarea',
						'default'   => '',
						'condition' => array( 'field' => 'seo_enable', 'op' => 'eq', 'value' => '1' ),
					),
					'open_graph'         => array(
						'name'      => 'open_graph',
						'section'   => '搜索引擎优化',
						'label'     => '输出 Open Graph 社交元标签',
						'type'      => 'toggle',
						'default'   => '1',
						'condition' => array( 'field' => 'seo_enable', 'op' => 'eq', 'value' => '1' ),
					),
					'noindex_attachment' => array(
						'name'      => 'noindex_attachment',
						'section'   => '搜索引擎优化',
						'label'     => '禁止收录附件独立页',
						'type'      => 'toggle',
						'default'   => '1',
						'condition' => array( 'field' => 'seo_enable', 'op' => 'eq', 'value' => '1' ),
					),
				),
			),
			array(
				'id'          => 'advanced',
				'title'       => '自定义代码',
				'description' => '全局样式覆盖与统计验证代码注入',
				'icon'        => 'code',
				'fields'      => array(
					'custom_css'  => array(
						'name'        => 'custom_css',
						'section'     => '样式与脚本扩展',
						'label'       => '自定义 CSS',
						'type'        => 'textarea',
						'code'        => 'css',
						'sanitize'    => 'css',
						'default'     => '',
						'description' => '追加输出在前台主样式表之后。',
					),
					'head_code'   => array(
						'name'        => 'head_code',
						'section'     => '样式与脚本扩展',
						'label'       => '页头自定义代码 (wp_head)',
						'type'        => 'textarea',
						'code'        => 'html',
						'sanitize'    => 'raw_html',
						'default'     => '',
						'description' => '可放置站长验证 meta 或统计脚本，输出在 </head> 之前。',
					),
					'footer_code' => array(
						'name'        => 'footer_code',
						'section'     => '样式与脚本扩展',
						'label'       => '页脚自定义代码 (wp_footer)',
						'type'        => 'textarea',
						'code'        => 'html',
						'sanitize'    => 'raw_html',
						'default'     => '',
						'description' => '可放置统计或客服嵌入脚本，输出在 </body> 之前。',
					),
				),
			),
			array(
				'id'          => 'commerce',
				'title'       => '商城与社交',
				'description' => '订单支付、会员卡密、钱包推广、短信与扫码登录',
				'icon'        => 'shopping-bag',
				'fields'      => array(
					'commerce_anonymous'       => array(
						'name' => 'commerce_anonymous', 'section' => '交易与订单', 'label' => '允许匿名下单',
						'type' => 'toggle', 'default' => '1',
						'description' => '开启后，访客可购买卡密、文章阅读/复制/下载权益；结算前需填写邮箱。会员订阅仍需登录。',
					),
					'commerce_order_expire'    => array(
						'name' => 'commerce_order_expire', 'section' => '交易与订单', 'label' => '待支付订单有效期（分钟）',
						'type' => 'number', 'min' => 5, 'max' => 1440, 'step' => 5, 'default' => 30,
						'description' => '超时未支付的订单自动取消，并释放已预留的卡密库存。',
					),
					'membership_enabled'       => array(
						'name' => 'membership_enabled', 'section' => '会员与积分', 'label' => '启用付费会员订阅',
						'type' => 'toggle', 'default' => '1',
						'description' => '会员方案在「商城运营 → 会员方案」中维护。有效会员可按方案折扣价购买卡密商品。',
					),
					'points_enabled'           => array(
						'name' => 'points_enabled', 'section' => '会员与积分', 'label' => '启用积分',
						'type' => 'toggle', 'default' => '1',
						'description' => '订单付款后按消费金额发放积分，可在用户中心兑换为钱包余额。',
					),
					'points_earn_rate'         => array(
						'name' => 'points_earn_rate', 'section' => '会员与积分', 'label' => '消费奖励（每消费 1 元获得积分）',
						'type' => 'number', 'min' => 0, 'max' => 100, 'step' => 1, 'default' => 1,
						'condition' => array( 'field' => 'points_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'points_exchange_rate'     => array(
						'name' => 'points_exchange_rate', 'section' => '会员与积分', 'label' => '兑换汇率（多少积分兑 1 元）',
						'type' => 'number', 'min' => 1, 'max' => 10000, 'step' => 1, 'default' => 100,
						'condition' => array( 'field' => 'points_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'points_min_exchange'      => array(
						'name' => 'points_min_exchange', 'section' => '会员与积分', 'label' => '最低兑换积分',
						'type' => 'number', 'min' => 1, 'max' => 100000, 'step' => 1, 'default' => 100,
						'condition' => array( 'field' => 'points_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'affiliate_enabled'        => array(
						'name' => 'affiliate_enabled', 'section' => '推广与提现', 'label' => '启用推广佣金',
						'type' => 'toggle', 'default' => '1',
						'description' => '用户注册后获得专属邀请码。被邀请人付款后，按订单实付金额计算佣金并自动进入邀请人钱包。',
					),
					'affiliate_rate'           => array(
						'name' => 'affiliate_rate', 'section' => '推广与提现', 'label' => '佣金比例（%）',
						'type' => 'number', 'min' => 0, 'max' => 50, 'step' => 1, 'default' => 10,
						'condition' => array( 'field' => 'affiliate_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'affiliate_require_invite' => array(
						'name' => 'affiliate_require_invite', 'section' => '推广与提现', 'label' => '注册必须填写邀请码',
						'type' => 'toggle', 'default' => '0',
						'description' => '开启后，通过邮箱或手机号注册都需要有效的邀请码。请先确保已有用户可生成邀请码。',
						'condition' => array( 'field' => 'affiliate_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'affiliate_invite_bonus'   => array(
						'name' => 'affiliate_invite_bonus', 'section' => '推广与提现', 'label' => '邀请注册奖励积分',
						'type' => 'number', 'min' => 0, 'max' => 100000, 'step' => 10, 'default' => 0,
						'description' => '每成功邀请一位新用户注册，赠送给邀请人的积分。',
						'condition' => array( 'field' => 'affiliate_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'affiliate_min_withdraw'   => array(
						'name' => 'affiliate_min_withdraw', 'section' => '推广与提现', 'label' => '最低提现金额（元）',
						'type' => 'number', 'min' => 0, 'max' => 100000, 'step' => 1, 'default' => 10,
						'condition' => array( 'field' => 'affiliate_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'affiliate_cookie_days'    => array(
						'name' => 'affiliate_cookie_days', 'section' => '推广与提现', 'label' => '邀请链接归因天数',
						'type' => 'number', 'min' => 1, 'max' => 365, 'step' => 1, 'default' => 30,
						'condition' => array( 'field' => 'affiliate_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'pay_wallet'               => array(
						'name' => 'pay_wallet', 'section' => '钱包与支付方式', 'label' => '钱包余额支付',
						'type' => 'toggle', 'default' => '1',
						'description' => '登录用户可使用钱包余额支付订单。余额来自代金券兑换、推广佣金及积分兑换。',
					),
					'pay_wechat'               => array(
						'name' => 'pay_wechat', 'section' => '钱包与支付方式', 'label' => '微信支付（官方商户）',
						'type' => 'toggle', 'default' => '0',
						'description' => '需要微信支付商户号、API v3 密钥、商户私钥及平台证书。',
					),
					'pay_alipay'               => array(
						'name' => 'pay_alipay', 'section' => '钱包与支付方式', 'label' => '支付宝（官方开放平台）',
						'type' => 'toggle', 'default' => '0',
						'description' => '需要开放平台应用 AppID、应用私钥和支付宝公钥，支持沙箱。',
					),
					'pay_hupijiao_wechat'      => array(
						'name' => 'pay_hupijiao_wechat', 'section' => '钱包与支付方式', 'label' => '虎皮椒 · 微信个人支付',
						'type' => 'toggle', 'default' => '0',
					),
					'pay_hupijiao_alipay'      => array(
						'name' => 'pay_hupijiao_alipay', 'section' => '钱包与支付方式', 'label' => '虎皮椒 · 支付宝个人支付',
						'type' => 'toggle', 'default' => '0',
					),
					'pay_epay'                 => array(
						'name' => 'pay_epay', 'section' => '钱包与支付方式', 'label' => '易支付',
						'type' => 'toggle', 'default' => '0',
						'description' => '支持对接兼容易支付协议的第三方聚合支付站点。',
					),
					'pay_paypal'               => array(
						'name' => 'pay_paypal', 'section' => '钱包与支付方式', 'label' => 'PayPal',
						'type' => 'toggle', 'default' => '0',
						'description' => '使用 PayPal Orders v2 收款，按下方汇率将人民币应付金额换算为美元。',
					),
					'wechatpay_appid'          => array(
						'name' => 'wechatpay_appid', 'section' => '微信支付（官方商户）', 'label' => 'AppID',
						'type' => 'text', 'default' => '',
						'description' => '已绑定微信支付商户号的公众号或开放平台应用 AppID。',
						'condition' => array( 'field' => 'pay_wechat', 'op' => 'eq', 'value' => '1' ),
					),
					'wechatpay_mchid'          => array(
						'name' => 'wechatpay_mchid', 'section' => '微信支付（官方商户）', 'label' => '商户号 MchID',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'pay_wechat', 'op' => 'eq', 'value' => '1' ),
					),
					'wechatpay_serial'         => array(
						'name' => 'wechatpay_serial', 'section' => '微信支付（官方商户）', 'label' => '商户证书序列号',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'pay_wechat', 'op' => 'eq', 'value' => '1' ),
					),
					'wechatpay_private_key'    => array(
						'name' => 'wechatpay_private_key', 'section' => '微信支付（官方商户）', 'label' => '商户私钥（apiclient_key.pem 内容）',
						'type' => 'textarea', 'default' => '',
						'description' => '仅保存在本站数据库，不会输出到前台。请勿填写带口令的私钥。',
						'condition' => array( 'field' => 'pay_wechat', 'op' => 'eq', 'value' => '1' ),
					),
					'wechatpay_v3_key'         => array(
						'name' => 'wechatpay_v3_key', 'section' => '微信支付（官方商户）', 'label' => 'API v3 密钥',
						'type' => 'text', 'default' => '',
						'description' => '32 位 APIv3 密钥，用于解密支付回调通知。',
						'condition' => array( 'field' => 'pay_wechat', 'op' => 'eq', 'value' => '1' ),
					),
					'wechatpay_platform_serial' => array(
						'name' => 'wechatpay_platform_serial', 'section' => '微信支付（官方商户）', 'label' => '微信支付平台证书序列号',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'pay_wechat', 'op' => 'eq', 'value' => '1' ),
					),
					'wechatpay_platform_cert'  => array(
						'name' => 'wechatpay_platform_cert', 'section' => '微信支付（官方商户）', 'label' => '微信支付平台证书（PEM 公钥证书内容）',
						'type' => 'textarea', 'default' => '',
						'description' => '用于验证微信支付回调签名，请填写当前有效的平台证书。',
						'condition' => array( 'field' => 'pay_wechat', 'op' => 'eq', 'value' => '1' ),
					),
					'alipay_app_id'            => array(
						'name' => 'alipay_app_id', 'section' => '支付宝（官方开放平台）', 'label' => '应用 AppID',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'pay_alipay', 'op' => 'eq', 'value' => '1' ),
					),
					'alipay_private_key'       => array(
						'name' => 'alipay_private_key', 'section' => '支付宝（官方开放平台）', 'label' => '应用私钥（RSA2）',
						'type' => 'textarea', 'default' => '',
						'description' => '可填写完整 PEM，或支付宝工具生成的一行 Base64 私钥。',
						'condition' => array( 'field' => 'pay_alipay', 'op' => 'eq', 'value' => '1' ),
					),
					'alipay_public_key'        => array(
						'name' => 'alipay_public_key', 'section' => '支付宝（官方开放平台）', 'label' => '支付宝公钥（RSA2）',
						'type' => 'textarea', 'default' => '',
						'description' => '用于验证支付宝回调签名，不是应用公钥。',
						'condition' => array( 'field' => 'pay_alipay', 'op' => 'eq', 'value' => '1' ),
					),
					'alipay_mode'              => array(
						'name' => 'alipay_mode', 'section' => '支付宝（官方开放平台）', 'label' => '运行环境',
						'type' => 'select', 'default' => 'sandbox',
						'options' => array( 'sandbox' => '沙箱', 'live' => '正式环境' ),
						'condition' => array( 'field' => 'pay_alipay', 'op' => 'eq', 'value' => '1' ),
					),
					'hupijiao_appid'           => array(
						'name' => 'hupijiao_appid', 'section' => '虎皮椒个人支付', 'label' => '通用 AppID（旧配置回退）',
						'type' => 'text', 'default' => '',
						'description' => '可留空。虎皮椒的收款渠道由 AppID 绑定的通道决定；如需同时启用微信和支付宝，请分别填写下方两个通道的 AppID。',
					),
					'hupijiao_secret'          => array(
						'name' => 'hupijiao_secret', 'section' => '虎皮椒个人支付', 'label' => '通用 AppSecret（旧配置回退）',
						'type' => 'text', 'default' => '',
						'description' => '仅当对应通道未单独配置 AppID/AppSecret 时使用。',
					),
					'hupijiao_gateway'         => array(
						'name' => 'hupijiao_gateway', 'section' => '虎皮椒个人支付', 'label' => '接口地址',
						'type' => 'text', 'default' => 'https://api.xunhupay.com/payment/do.html',
						'description' => '通常保持默认；如服务商提供独立网关域名可在此替换。',
					),
					'hupijiao_wechat_appid'    => array(
						'name' => 'hupijiao_wechat_appid', 'section' => '虎皮椒个人支付', 'label' => '微信通道 AppID',
						'type' => 'text', 'default' => '',
						'description' => '在虎皮椒后台创建并绑定微信收款渠道的应用 AppID。',
					),
					'hupijiao_wechat_secret'   => array(
						'name' => 'hupijiao_wechat_secret', 'section' => '虎皮椒个人支付', 'label' => '微信通道 AppSecret',
						'type' => 'text', 'default' => '',
					),
					'hupijiao_alipay_appid'    => array(
						'name' => 'hupijiao_alipay_appid', 'section' => '虎皮椒个人支付', 'label' => '支付宝通道 AppID',
						'type' => 'text', 'default' => '',
						'description' => '在虎皮椒后台创建并绑定支付宝收款渠道的应用 AppID。',
					),
					'hupijiao_alipay_secret'   => array(
						'name' => 'hupijiao_alipay_secret', 'section' => '虎皮椒个人支付', 'label' => '支付宝通道 AppSecret',
						'type' => 'text', 'default' => '',
					),
					'epay_url'                 => array(
						'name' => 'epay_url', 'section' => '易支付', 'label' => '易支付站点地址',
						'type' => 'text', 'default' => '',
						'description' => '填写易支付站点根地址，例如 https://pay.example.com/，无需填写 submit.php。',
						'condition' => array( 'field' => 'pay_epay', 'op' => 'eq', 'value' => '1' ),
					),
					'epay_pid'                 => array(
						'name' => 'epay_pid', 'section' => '易支付', 'label' => '商户 PID',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'pay_epay', 'op' => 'eq', 'value' => '1' ),
					),
					'epay_key'                 => array(
						'name' => 'epay_key', 'section' => '易支付', 'label' => '商户密钥',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'pay_epay', 'op' => 'eq', 'value' => '1' ),
					),
					'epay_channel'             => array(
						'name' => 'epay_channel', 'section' => '易支付', 'label' => '支付通道',
						'type' => 'select', 'default' => 'alipay',
						'options' => array( 'alipay' => '支付宝', 'wxpay' => '微信支付', 'qqpay' => 'QQ 钱包' ),
						'condition' => array( 'field' => 'pay_epay', 'op' => 'eq', 'value' => '1' ),
					),
					'paypal_client_id'         => array(
						'name' => 'paypal_client_id', 'section' => 'PayPal', 'label' => 'Client ID',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'pay_paypal', 'op' => 'eq', 'value' => '1' ),
					),
					'paypal_secret'            => array(
						'name' => 'paypal_secret', 'section' => 'PayPal', 'label' => 'Client Secret',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'pay_paypal', 'op' => 'eq', 'value' => '1' ),
					),
					'paypal_mode'              => array(
						'name' => 'paypal_mode', 'section' => 'PayPal', 'label' => '运行环境',
						'type' => 'select', 'default' => 'sandbox',
						'options' => array( 'sandbox' => 'Sandbox 沙箱', 'live' => 'Live 正式环境' ),
						'condition' => array( 'field' => 'pay_paypal', 'op' => 'eq', 'value' => '1' ),
					),
					'paypal_exchange_rate'     => array(
						'name' => 'paypal_exchange_rate', 'section' => 'PayPal', 'label' => '换算汇率（1 美元 = 多少人民币）',
						'type' => 'number', 'min' => 0.1, 'max' => 100, 'step' => 0.01, 'default' => 7.2,
						'description' => 'PayPal 以美元收款，收银台展示的仍是人民币订单金额。请按实际汇率定期调整。',
						'condition' => array( 'field' => 'pay_paypal', 'op' => 'eq', 'value' => '1' ),
					),
					'paypal_brand_name'        => array(
						'name' => 'paypal_brand_name', 'section' => 'PayPal', 'label' => 'PayPal 品牌名称',
						'type' => 'text', 'default' => '',
						'description' => '显示在 PayPal 支付页，留空使用站点名称。',
						'condition' => array( 'field' => 'pay_paypal', 'op' => 'eq', 'value' => '1' ),
					),
					'account_phone_login'      => array(
						'name' => 'account_phone_login', 'section' => '手机号与短信', 'label' => '启用手机号验证码登录',
						'type' => 'toggle', 'default' => '0',
						'description' => '用户需先在账号安全中绑定手机号，或通过手机号注册。',
					),
					'account_phone_register'   => array(
						'name' => 'account_phone_register', 'section' => '手机号与短信', 'label' => '启用手机号注册',
						'type' => 'toggle', 'default' => '0',
						'description' => '仍遵循 WordPress「设置 → 常规 → 成员资格」开关；注册后自动登录。',
					),
					'sms_provider'             => array(
						'name' => 'sms_provider', 'section' => '手机号与短信', 'label' => '短信服务商',
						'type' => 'select', 'default' => 'test',
						'options' => array( 'test' => '测试模式（仅非生产环境）', 'aliyun' => '阿里云短信', 'tencent' => '腾讯云短信' ),
						'description' => '测试模式不会真实发送，验证码只在非生产环境页面显示，供本地联调使用。',
					),
					'sms_sign_name'            => array(
						'name' => 'sms_sign_name', 'section' => '手机号与短信', 'label' => '短信签名',
						'type' => 'text', 'default' => '',
					),
					'sms_template_code'        => array(
						'name' => 'sms_template_code', 'section' => '手机号与短信', 'label' => '验证码模板 Code / TemplateId',
						'type' => 'text', 'default' => '',
						'description' => '模板需包含一个验证码变量（阿里云 ${code} / 腾讯云 {1}）。',
					),
					'sms_aliyun_key'           => array(
						'name' => 'sms_aliyun_key', 'section' => '手机号与短信', 'label' => '阿里云 AccessKey ID',
						'type' => 'text', 'default' => '',
					),
					'sms_aliyun_secret'        => array(
						'name' => 'sms_aliyun_secret', 'section' => '手机号与短信', 'label' => '阿里云 AccessKey Secret',
						'type' => 'text', 'default' => '',
					),
					'sms_tencent_secret_id'    => array(
						'name' => 'sms_tencent_secret_id', 'section' => '手机号与短信', 'label' => '腾讯云 SecretId',
						'type' => 'text', 'default' => '',
					),
					'sms_tencent_secret_key'   => array(
						'name' => 'sms_tencent_secret_key', 'section' => '手机号与短信', 'label' => '腾讯云 SecretKey',
						'type' => 'text', 'default' => '',
					),
					'sms_tencent_sdk_app_id'   => array(
						'name' => 'sms_tencent_sdk_app_id', 'section' => '手机号与短信', 'label' => '腾讯云短信 SdkAppId',
						'type' => 'text', 'default' => '',
					),
					'sms_tencent_app_id'       => array(
						'name' => 'sms_tencent_app_id', 'section' => '手机号与短信', 'label' => '腾讯云 AppID',
						'type' => 'text', 'default' => '',
					),
					'sms_tencent_region'       => array(
						'name' => 'sms_tencent_region', 'section' => '手机号与短信', 'label' => '腾讯云地域',
						'type' => 'text', 'default' => 'ap-guangzhou',
					),
					'account_qr_login'         => array(
						'name' => 'account_qr_login', 'section' => '扫码与微信登录', 'label' => '启用扫码登录',
						'type' => 'toggle', 'default' => '1',
						'description' => '手机扫描二维码并在已登录状态下确认，即可让电脑端登录。',
					),
					'account_wechat_login'     => array(
						'name' => 'account_wechat_login', 'section' => '扫码与微信登录', 'label' => '启用微信公众号扫码关注登录',
						'type' => 'toggle', 'default' => '0',
						'description' => '需认证服务号、配置服务器 URL 与 Token。首次扫码的微信用户会自动创建一个本站订阅者账号。',
					),
					'wechat_mp_appid'          => array(
						'name' => 'wechat_mp_appid', 'section' => '扫码与微信登录', 'label' => '公众号 AppID',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'account_wechat_login', 'op' => 'eq', 'value' => '1' ),
					),
					'wechat_mp_secret'         => array(
						'name' => 'wechat_mp_secret', 'section' => '扫码与微信登录', 'label' => '公众号 AppSecret',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'account_wechat_login', 'op' => 'eq', 'value' => '1' ),
					),
					'wechat_mp_token'          => array(
						'name' => 'wechat_mp_token', 'section' => '扫码与微信登录', 'label' => '服务器配置 Token',
						'type' => 'text', 'default' => '',
						'description' => '必须与微信公众平台「服务器配置」中的 Token 完全一致。回调地址：站点首页后接 ?lt_wechat=callback。',
						'condition' => array( 'field' => 'account_wechat_login', 'op' => 'eq', 'value' => '1' ),
					),
					'wechat_mp_qr_expire'      => array(
						'name' => 'wechat_mp_qr_expire', 'section' => '扫码与微信登录', 'label' => '公众号二维码有效期（秒）',
						'type' => 'number', 'min' => 60, 'max' => 1800, 'step' => 30, 'default' => 300,
						'condition' => array( 'field' => 'account_wechat_login', 'op' => 'eq', 'value' => '1' ),
					),
					'social_follow'            => array(
						'name' => 'social_follow', 'section' => '社交互动', 'label' => '启用用户关注',
						'type' => 'toggle', 'default' => '1',
					),
					'social_messages'          => array(
						'name' => 'social_messages', 'section' => '社交互动', 'label' => '启用用户私信',
						'type' => 'toggle', 'default' => '1',
					),
				),
			),
		);
	}

	/**
	 * Flatten all group fields into one field map.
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
	 * Default values derived from schema.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return Schema::defaults( self::flat_fields() );
	}

	/**
	 * All settings, sanitized and merged with defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$saved       = get_option( self::OPTION, array() );
		$saved       = is_array( $saved ) ? $saved : array();
		// Read-time normalization merges defaults on already-persisted options;
		// write-time capability checks happen in save() and with(), so visitors
		// must not re-strip admin-saved raw_html snippets.
		self::$cache = FieldValidator::normalize( self::flat_fields(), array_merge( self::defaults(), $saved ), 'theme-settings', true );
		return self::$cache;
	}

	/**
	 * Clear in-memory settings cache.
	 *
	 * @return void
	 */
	public static function flush_cache(): void {
		self::$cache = null;
	}

	/**
	 * Run a callback with unsaved settings, for the builder's live preview.
	 *
	 * @param array    $input    Raw values.
	 * @param callable $callback Renderer.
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
	 * Read one setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback if missing.
	 * @return mixed
	 */
	public static function get( string $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Validate and persist submitted settings.
	 *
	 * @param array $input Raw values.
	 * @return array Sanitized values.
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
	 * Restore defaults by removing the stored option.
	 *
	 * @return array Default values.
	 */
	public static function reset(): array {
		delete_option( self::OPTION );
		self::$cache = null;
		do_action( 'lt_settings_updated', self::defaults() );
		return self::defaults();
	}

	/**
	 * Convert a 6-digit hex color to HSL components.
	 *
	 * @param string $hex Hex color.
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
	 * Darken a hex color slightly for hover fallback.
	 *
	 * @param string $hex    Hex color.
	 * @param float  $factor Multiplier.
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
	 * Generate the global CSS variable block for the base theme.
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
