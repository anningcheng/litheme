<?php
/**
 * Template Name: 可视化页面搭建
 * Template Post Type: page
 *
 * 该页面由编辑器预览所使用的同一个 Renderer 渲染。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Core\Preview;
use Litheme\Core\Renderer;

get_header();

Renderer::render_page( (int) get_the_ID(), Preview::is_active() );

get_footer();
