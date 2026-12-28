<?php
/**
 * 主题设置分组数据：站点外观 / 站点基础（general）。
 *
 * 由 Settings::schema() 按原顺序加载并合并。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

return array(
			array(
				'id'          => 'general',
				'category'    => '站点外观',
				'title'       => '站点基础',
				'description' => '站点图标、缩略图、产品询价与前台性能优化',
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
);
