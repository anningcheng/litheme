<?php
/**
 * 主题设置分组数据：系统与扩展 / 自定义代码（advanced）。
 *
 * 由 Settings::schema() 按原顺序加载并合并。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

return array(
			array(
				'id'          => 'advanced',
				'category'    => '系统与扩展',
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
);
