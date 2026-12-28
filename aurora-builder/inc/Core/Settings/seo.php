<?php
/**
 * 主题设置分组数据：系统与扩展 / SEO 优化（seo）。
 *
 * 由 Settings::schema() 按原顺序加载并合并。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

return array(
			array(
				'id'          => 'seo',
				'category'    => '系统与扩展',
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
);
