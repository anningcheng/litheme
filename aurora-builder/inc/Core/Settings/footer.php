<?php
/**
 * 主题设置分组数据：站点外观 / 页脚与联系（footer）。
 *
 * 由 Settings::schema() 按原顺序加载并合并。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

return array(
			array(
				'id'          => 'footer',
				'category'    => '站点外观',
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
);
