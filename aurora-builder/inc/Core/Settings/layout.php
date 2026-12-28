<?php
/**
 * 主题设置分组数据：站点外观 / 文章与侧栏（layout）。
 *
 * 由 Settings::schema() 按原顺序加载并合并。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

return array(
			array(
				'id'          => 'layout',
				'category'    => '站点外观',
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
);
