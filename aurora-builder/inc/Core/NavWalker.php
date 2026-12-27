<?php
/**
 * Litheme compatible navigation walker with full 6-style MegaMenu,
 * icon/image, submenu description, badge (`flag`) and CTA button (`btn`) support.
 *
 * @package Litheme
 */

namespace Litheme\Core;
use Litheme\Support\Sanitizer;

use Walker_Nav_Menu;

defined( 'ABSPATH' ) || exit;

final class NavWalker extends Walker_Nav_Menu {

	/**
	 * Build `<nav>` container classes 
	 *
	 * @return string
	 */
	public static function nav_menu_classes(): string {
		$classes       = array( 'navbar-menu', 'collapse', 'navbar-collapse' );
		$menu_location = (string) Settings::get( 'menu_location', '1' );
		$mobile_menu   = (string) Settings::get( 'mobile_menu_style', '0' );
		$has_icon      = '1' === (string) Settings::get( 'menu_dropdown_icon', '0' );

		if ( '0' === $menu_location ) {
			$classes[] = 'navbar-left';
		} elseif ( '2' === $menu_location ) {
			$classes[] = 'navbar-center';
		} else {
			$classes[] = 'navbar-right';
		}
		$classes[] = 'mobile-style-' . sanitize_html_class( $mobile_menu );

		if ( $has_icon ) {
			$classes[] = 'has-dropdown-icon';
		}

		return implode( ' ', $classes );
	}

	/**
	 * Build `<ul>` classes for the primary navigation menu including Module's
	 * menu-hover-style-{1|2|3}.
	 *
	 * @return string
	 */
	public static function primary_ul_classes(): string {
		$hover = (string) Settings::get( 'menu_hover_style', '1' );
		if ( ! in_array( $hover, array( '1', '2', '3' ), true ) ) {
			$hover = '1';
		}
		return 'nav navbar-nav main-menu lt-menu menu-hover-style-' . $hover;
	}

	/** @var array<int,string> Propagated root dropdown style per menu item db_id. */
	private array $root_style = array();

	/** @var array<int,bool> Tracks style-5 items that opened a mega-menu wrapper div. */
	private array $style5_wrapped = array();

	/**
	 * Starts the submenu list.
	 *
	 * @param string         $output Output HTML.
	 * @param int            $depth  Depth.
	 * @param \stdClass|null $args   Menu args.
	 * @return void
	 */
	public function start_lvl( &$output, $depth = 0, $args = null ): void {
		$indent      = str_repeat( "\t", $depth );
		$class_names = 'dropdown-menu';
		if ( 0 === $depth ) {
			$class_names .= ' menu-item-wrap';
			if ( is_object( $args ) && ! empty( $args->child_count ) && (int) $args->child_count > 1 ) {
				$cols         = min( 5, (int) $args->child_count );
				$class_names .= ' menu-item-col-' . $cols;
			}
		}
		$output .= "\n{$indent}<ul class=\"" . esc_attr( $class_names ) . "\">\n";
	}

	/**
	 * Starts one menu item element.
	 *
	 * @param string         $output            Output HTML.
	 * @param \WP_Post       $data_object       Menu item.
	 * @param int            $depth             Depth.
	 * @param \stdClass|null $args              Menu args.
	 * @param int            $current_object_id Current ID.
	 * @return void
	 */
	public function start_el( &$output, $data_object, $depth = 0, $args = null, $current_object_id = 0 ): void {
		$item   = $data_object;
		$indent = $depth ? str_repeat( "\t", $depth ) : '';

		$has_children = is_object( $args ) && ! empty( $args->has_children );
		$style        = isset( $item->lt_style ) ? (string) $item->lt_style : '';
		$image        = isset( $item->lt_image ) ? (string) $item->lt_image : '';
		$desc         = isset( $item->lt_desc ) ? (string) $item->lt_desc : '';
		$adv_style    = isset( $item->lt_adv_style ) ? (string) $item->lt_adv_style : '';
		$db_id        = isset( $item->db_id ) ? (int) $item->db_id : (int) $item->ID;
		$parent_id    = isset( $item->menu_item_parent ) ? (int) $item->menu_item_parent : 0;

		if ( $has_children ) {
			$inherited                  = $parent_id && isset( $this->root_style[ $parent_id ] ) ? $this->root_style[ $parent_id ] : $style;
			$this->root_style[ $db_id ] = $inherited;
		}
		$parent_style = $parent_id && isset( $this->root_style[ $parent_id ] ) ? $this->root_style[ $parent_id ] : '';

		$classes = empty( $item->classes ) ? array() : (array) $item->classes;
		$current = array( 'current-menu-item', 'current-menu-ancestor', 'current-menu-parent', 'current-post-ancestor', 'current_page_item', 'current_page_ancestor' );
		if ( Account::active() && ! str_contains( (string) $item->url, 'lt_account=' ) ) {
			$classes = array_diff( $classes, $current );
		} elseif ( str_contains( (string) $item->url, '#' ) ) {
			// WordPress marks every link to a section of this page as current.
			$classes = array_diff( $classes, $current );
		} elseif ( array_intersect( $current, $classes ) ) {
			$classes[] = 'active';
		}

		if ( 0 === $depth ) {
			$style_num = in_array( $style, array( '1', '2', '3', '4', '5' ), true ) ? $style : '0';
			$classes[] = 'menu-item-style';
			$classes[] = 'menu-item-style-' . $style_num;
			if ( in_array( $adv_style, array( 'flag', 'btn' ), true ) ) {
				$classes[] = 'adv-style-' . $adv_style;
			}
		}

		if ( '' !== $image ) {
			$classes[] = 'menu-item-has-image';
		}
		if ( $has_children ) {
			$classes[] = 'dropdown';
		}

		$classes     = apply_filters( 'nav_menu_css_class', array_values( array_unique( array_filter( $classes ) ) ), $item, $args, $depth );
		$class_names = $classes ? ' class="' . esc_attr( implode( ' ', $classes ) ) . '"' : '';

		$output .= $indent . '<li' . $class_names . '>';

		$atts           = array();
		$atts['title']  = ! empty( $item->attr_title ) ? (string) $item->attr_title : '';
		$atts['target'] = ! empty( $item->target ) ? (string) $item->target : '';
		if ( '_blank' === $atts['target'] && empty( $item->xfn ) ) {
			$atts['rel'] = 'noopener noreferrer';
		} else {
			$atts['rel'] = ! empty( $item->xfn ) ? (string) $item->xfn : '';
		}
		$atts['href'] = ! empty( $item->url ) ? (string) $item->url : '';

		$link_classes = array();
		if ( $has_children && 0 === $depth ) {
			$link_classes[] = 'dropdown-toggle';
		}

		// Top-level CTA button styling (`adv_style === 'btn'`).
		if ( 0 === $depth && 'btn' === $adv_style ) {
			$btn_color  = isset( $item->lt_btn_color ) ? \Litheme\Support\Color::solid( (string) $item->lt_btn_color ) : '';
			$btn_bg     = isset( $item->lt_btn_bg ) ? (string) $item->lt_btn_bg : '';
			$btn_radius = isset( $item->lt_btn_radius ) && '1' === (string) $item->lt_btn_radius;
			$btn_style  = '';
			if ( '' !== $btn_color ) {
				$btn_style .= 'color:' . $btn_color . ';';
			}
			if ( '' !== $btn_bg ) {
				$btn_style .= (string) 'background:'.\Litheme\Support\Color::css_background($btn_bg).';';
			}
			if ( '' !== $btn_style ) {
				$atts['style'] = $btn_style;
			}
			if ( $btn_radius ) {
				$link_classes[] = 'btn-radius';
			}
		}

		if ( $link_classes ) {
			$atts['class'] = implode( ' ', $link_classes );
		}

		$atts       = apply_filters( 'nav_menu_link_attributes', $atts, $item, $args, $depth );
		$attributes = '';
		foreach ( $atts as $attr => $value ) {
			if ( is_scalar( $value ) && '' !== (string) $value ) {
				$value       = ( 'href' === $attr ) ? esc_url( (string) $value ) : esc_attr( (string) $value );
				$attributes .= ' ' . $attr . '="' . $value . '"';
			}
		}

		$title       = apply_filters( 'the_title', $item->title, $item->ID );
		$title       = apply_filters( 'nav_menu_item_title', $title, $item, $args, $depth );
		$before      = is_object( $args ) && isset( $args->before ) ? (string) $args->before : '';
		$after       = is_object( $args ) && isset( $args->after ) ? (string) $args->after : '';
		$link_before = is_object( $args ) && isset( $args->link_before ) ? (string) $args->link_before : '';
		$link_after  = is_object( $args ) && isset( $args->link_after ) ? (string) $args->link_after : '';

		// Badge flag (`adv_style === 'flag'`).
		$flag = '';
		if ( 'flag' === $adv_style ) {
			$flag_text = isset( $item->lt_flag_text ) ? trim( (string) $item->lt_flag_text ) : '';
			if ( '' !== $flag_text ) {
				$f_color = isset( $item->lt_flag_color ) ? \Litheme\Support\Color::solid( (string) $item->lt_flag_color ) : '';
				$f_bg    = isset( $item->lt_flag_bg ) ? (string) $item->lt_flag_bg : '';
				$f_style = '';
				if ( '' !== $f_color ) {
					$f_style .= 'color:' . $f_color . ';';
				}
				if ( '' !== $f_bg ) {
					$f_style .= (string) 'background:'.\Litheme\Support\Color::css_background($f_bg).';';
				}
				$style_attr   = '' !== $f_style ? ' style="' . esc_attr( $f_style ) . '"' : '';
				$flag = '<span class="menu-item-flag"' . $style_attr . '>' . esc_html( $flag_text ) . '</span>';
			}
		}

		$item_output = $before;
		if ( '0' !== trim( (string) $item->title ) ) {
			$item_output .= '<a' . $attributes . '>';

			if ( '' !== $image ) {
				if ( preg_match( '~^(?:https?:)?//~i', $image ) ) {
					$item_output .= litheme_image( $image, (string) $item->title, ['class'=>'menu-item-image'] );
				} else {
					$item_output .= (string) \Litheme\Support\Icons::render($image, 'menu-item-icon');
				}
			}

			$has_desc = ( $depth > 0 && '4' === $parent_style ) || ( 2 === $depth && '5' === $parent_style );
			if ( $has_desc ) {
				$item_output .= '<span class="menu-item-inner">';
			}

			$item_output .= $link_before . esc_html( wp_strip_all_tags( (string) $title ) ) . $link_after;

			if ( $has_desc ) {
				if ( '' !== trim( $desc ) ) {
					$item_output .= '<span class="menu-item-desc">' . esc_html( trim( $desc ) ) . '</span>';
				}
				$item_output .= '</span>';
			}

			// Inside the link, so mega menu items keep it next to their label.
			$item_output .= $flag . '</a>';
		}

		// Style 5 wraps nested categories in a dedicated mega-menu container div.
		if ( 0 === $depth && '5' === $style && $has_children ) {
			$this->style5_wrapped[ $db_id ] = true;
			$item_output                   .= '<div class="dropdown-menu menu-item-wrap menu-item-col-5">';
		}

		$item_output .= $after;
		$output      .= apply_filters( 'walker_nav_menu_start_el', $item_output, $item, $depth, $args );
	}

	/**
	 * Closes the menu item element (and style-5 wrapper when applicable).
	 *
	 * @param string         $output      Output HTML.
	 * @param \WP_Post       $data_object Menu item.
	 * @param int            $depth       Depth.
	 * @param \stdClass|null $args        Menu args.
	 * @return void
	 */
	public function end_el( &$output, $data_object, $depth = 0, $args = null ): void {
		$n          = ( is_object( $args ) && isset( $args->item_spacing ) && 'discard' === $args->item_spacing ) ? '' : "\n";
		$db_id      = isset( $data_object->db_id ) ? (int) $data_object->db_id : (int) $data_object->ID;
		$end_output = '';

		if ( ! empty( $this->style5_wrapped[ $db_id ] ) ) {
			unset( $this->style5_wrapped[ $db_id ] );
			$end_output .= "</div>{$n}";
		}
		$end_output .= "</li>{$n}";

		$output .= apply_filters( 'walker_nav_menu_end_el', $end_output, $data_object, $depth, $args );
	}

	/**
	 * Track children state and count per item.
	 *
	 * @param object $element           Item.
	 * @param array  $children_elements Children map.
	 * @param int    $max_depth         Max depth.
	 * @param int    $depth             Depth.
	 * @param array  $args              Args.
	 * @param string $output            Output HTML.
	 * @return void
	 */
	public function display_element( $element, &$children_elements, $max_depth, $depth, $args, &$output ): void {
		if ( ! $element ) {
			return;
		}
		$id_field = $this->db_fields['id'];
		if ( isset( $args[0] ) && is_object( $args[0] ) ) {
			$has                   = ! empty( $children_elements[ $element->$id_field ] );
			$args[0]->has_children = $has;
			$args[0]->child_count  = ( 0 === $depth && $has ) ? count( $children_elements[ $element->$id_field ] ) : 0;
		}
		parent::display_element( $element, $children_elements, $max_depth, $depth, $args, $output );
	}
}
