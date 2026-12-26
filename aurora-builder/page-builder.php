<?php
/**
 * Template Name: 可视化页面搭建
 * Template Post Type: page
 *
 * The page is rendered by the same Renderer used by the editor preview.
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Core\Preview;
use Litheme\Core\Renderer;

get_header();

Renderer::render_page( (int) get_the_ID(), Preview::is_active() );

get_footer();
