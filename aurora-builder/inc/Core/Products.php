<?php
namespace Litheme\Core;

defined( 'ABSPATH' ) || exit;

final class Products {
	public const TYPE = 'lt_product';
	public const TAXONOMY = 'lt_product_cat';
	public const PRICE = '_lt_product_price';
	private const META = [
		'price' => self::PRICE,
		'sku' => '_lt_product_sku',
		'specs' => '_lt_product_specs',
		'gallery' => '_lt_product_gallery',
	];

	public static function boot(): void {
		add_action( 'init', [ self::class, 'register' ] );
		add_action( 'admin_enqueue_scripts', [ self::class, 'assets' ] );
		add_action( 'add_meta_boxes_' . self::TYPE, [ self::class, 'meta_box' ] );
		add_action( 'save_post_' . self::TYPE, [ self::class, 'save' ] );
		add_action( 'restrict_manage_posts', [ self::class, 'category_filter' ] );
		add_filter( 'manage_' . self::TYPE . '_posts_columns', [ self::class, 'columns' ] );
		add_action( 'manage_' . self::TYPE . '_posts_custom_column', [ self::class, 'column' ], 10, 2 );
	}

	public static function register(): void {
		register_post_type( self::TYPE, [
			'labels' => [
				'name' => '产品', 'singular_name' => '产品', 'menu_name' => '产品',
				'all_items' => '所有产品', 'archives' => '产品中心', 'add_new' => '添加产品',
				'add_new_item' => '添加产品', 'edit_item' => '编辑产品', 'new_item' => '新产品',
				'view_item' => '查看产品', 'view_items' => '查看产品中心', 'search_items' => '搜索产品',
				'not_found' => '没有找到产品。', 'not_found_in_trash' => '回收站中没有产品。',
				'featured_image' => '产品封面', 'set_featured_image' => '设置产品封面',
				'remove_featured_image' => '移除产品封面', 'use_featured_image' => '用作产品封面',
				'attributes' => '产品属性', 'item_published' => '产品已发布。', 'item_updated' => '产品已更新。',
			],
			'public' => true, 'show_in_rest' => true, 'has_archive' => true, 'rewrite' => false,
			'capability_type' => 'page', 'map_meta_cap' => true, 'menu_icon' => 'dashicons-products',
			'supports' => [ 'title', 'editor', 'thumbnail', 'excerpt', 'page-attributes', 'revisions' ],
			'taxonomies' => [ self::TAXONOMY ],
		] );
		register_taxonomy( self::TAXONOMY, self::TYPE, [
			'labels' => [
				'name' => '产品分类', 'singular_name' => '产品分类', 'all_items' => '全部产品分类',
				'parent_item' => '上级产品分类', 'add_new_item' => '添加产品分类',
				'edit_item' => '编辑产品分类', 'search_items' => '搜索产品分类',
			],
			'hierarchical' => true, 'public' => true, 'show_in_rest' => true,
			'show_admin_column' => true, 'rewrite' => false, 'capabilities' => [ 'assign_terms' => 'edit_pages' ],
		] );
	}

	public static function data( int $id ): array {
		$data = [];
		foreach ( self::META as $field => $key ) {
			$value = get_post_meta( $id, $key, true );
			if ( $field === 'specs' || $field === 'gallery' ) {
				$data[ $field ] = is_array( $value ) ? $value : [];
			} else {
				$data[ $field ] = is_string( $value ) ? $value : '';
			}
		}
		return $data;
	}

	public static function category_filter( string $type ): void {
		if ( $type !== self::TYPE ) return;
		echo '<label for="lt-product-category" class="screen-reader-text">产品分类</label>';
		wp_dropdown_categories( [
			'taxonomy' => self::TAXONOMY, 'name' => self::TAXONOMY, 'id' => 'lt-product-category',
			'value_field' => 'slug', 'hierarchical' => true, 'hide_empty' => false,
			'show_option_none' => '全部产品分类', 'option_none_value' => '',
			'selected' => get_query_var( self::TAXONOMY, '' ),
		] );
	}

	public static function thumbnail_id( int $id ): int {
		$cover = get_post_thumbnail_id( $id );
		if ( $cover ) return $cover;
		$gallery = get_post_meta( $id, self::META['gallery'], true );
		return (int) ( $gallery[0] ?? 0 );
	}

	public static function columns( array $columns ): array {
		$columns['lt_sku'] = '型号';
		$columns['lt_price'] = '价格';
		return $columns;
	}

	public static function column( string $name, int $id ): void {
		if ( $name === 'lt_sku' ) echo esc_html( get_post_meta( $id, self::META['sku'], true ) );
		if ( $name === 'lt_price' ) {
			$price = get_post_meta( $id, self::PRICE, true );
			echo $price === '' ? '询价' : '¥' . esc_html( $price );
		}
	}

	public static function assets( string $hook ): void {
		if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) || get_current_screen()->post_type !== self::TYPE ) return;
		wp_enqueue_media();
		$path = 'assets/admin/products';
		wp_enqueue_style( 'lt-products-admin', LITHEME_URI . $path . '.css', [], (string) filemtime( LITHEME_DIR . '/' . $path . '.css' ) );
		wp_enqueue_script( 'lt-products-admin', LITHEME_URI . $path . '.js', [ 'media-editor' ], (string) filemtime( LITHEME_DIR . '/' . $path . '.js' ), true );
	}

	public static function meta_box(): void {
		add_meta_box( 'lt-product', '产品资料', [ self::class, 'render' ], self::TYPE, 'normal', 'high' );
	}

	private static function spec_row( string $name = '', string $value = '' ): void {
		?>
		<div class="lt-spec">
			<input type="text" name="lt_product[names][]" aria-label="参数名" placeholder="参数名，如材质" value="<?php echo esc_attr( $name ); ?>">
			<input type="text" name="lt_product[values][]" aria-label="参数值" placeholder="参数值，如铝合金" value="<?php echo esc_attr( $value ); ?>">
			<button type="button" class="button-link-delete" data-action="remove-spec">移除</button>
		</div>
		<?php
	}

	private static function photo( int $id = 0 ): void {
		$image = $id ? wp_get_attachment_image( $id, 'thumbnail' ) : '<img alt="">';
		if ( ! $image ) return;
		?>
		<li>
			<?php echo $image; ?>
			<input type="hidden" name="lt_product[gallery][]" value="<?php echo $id; ?>">
			<div>
				<button type="button" class="button-link" data-action="earlier" aria-label="前移图片"><span class="dashicons dashicons-arrow-left-alt2"></span></button>
				<button type="button" class="button-link" data-action="later" aria-label="后移图片"><span class="dashicons dashicons-arrow-right-alt2"></span></button>
				<button type="button" class="button-link-delete" data-action="remove-photo" aria-label="移除图片"><span class="dashicons dashicons-trash"></span></button>
			</div>
		</li>
		<?php
	}

	public static function render( \WP_Post $post ): void {
		$data = self::data( $post->ID );
		?>
		<div class="lt-product-editor">
			<div class="lt-product-basics">
				<label>型号 / SKU<input name="lt_product[sku]" class="widefat" type="text" value="<?php echo esc_attr( $data['sku'] ); ?>"></label>
				<label>价格（元）<input name="lt_product[price]" class="widefat" type="text" inputmode="decimal" pattern="[0-9]+([.][0-9]{1,2})?" placeholder="留空显示询价" value="<?php echo esc_attr( $data['price'] ); ?>"></label>
			</div>
			<fieldset>
				<legend>规格参数</legend>
				<div class="lt-specs">
					<?php foreach ( $data['specs'] as $row ) self::spec_row( $row['name'], $row['value'] ); ?>
					<?php if ( ! $data['specs'] ) self::spec_row(); ?>
				</div>
				<template id="lt-spec-row"><?php self::spec_row(); ?></template>
				<button type="button" class="button" data-action="add-spec">添加参数</button>
			</fieldset>
			<p role="alert" class="lt-product-error"></p>
			<fieldset>
				<legend>产品相册</legend>
				<p class="description">封面在「产品封面」中设置。相册图片按以下顺序展示，移除不会删除媒体文件。</p>
				<ol class="lt-product-photos"><?php foreach ( $data['gallery'] as $id ) self::photo( $id ); ?></ol>
				<template id="lt-photo"><?php self::photo(); ?></template>
				<button type="button" class="button" data-action="add-photos">选择图片</button>
			</fieldset>
		</div>
		<?php
		// Keep the nonce last so a truncated POST cannot overwrite a partial gallery.
		wp_nonce_field( 'lt_product_' . $post->ID, 'lt_product_nonce', false );
	}

	private static function fields( mixed $input ): array {
		$price = $input['price'] ?? null;
		$sku = $input['sku'] ?? null;
		$names = $input['names'] ?? [];
		$values = $input['values'] ?? [];
		$images = $input['gallery'] ?? [];
		if ( ! is_string( $price ) || ! is_string( $sku ) || ! is_array( $names ) || ! is_array( $values ) ||
			array_keys( $names ) !== array_keys( $values ) || ! is_array( $images ) ) {
			wp_die( '产品资料不完整，请返回检查。', '', [ 'response' => 422, 'back_link' => true ] );
		}
		$price = trim( $price );
		if ( $price !== '' && ! preg_match( '/^[0-9]+(?:\.[0-9]{1,2})?$/D', $price ) ) {
			wp_die( '价格应为非负金额，最多两位小数，也可留空。', '', [ 'response' => 422, 'back_link' => true ] );
		}
		$specs = [];
		foreach ( $names as $i => $name ) {
			if ( ! is_string( $name ) || ! is_string( $values[ $i ] ) ) {
				wp_die( '产品参数格式错误，请返回检查。', '', [ 'response' => 422, 'back_link' => true ] );
			}
			$name = sanitize_text_field( $name );
			$value = sanitize_text_field( $values[ $i ] );
			if ( $name === '' && $value === '' ) continue;
			if ( $name === '' || $value === '' ) {
				wp_die( '请同时填写参数名和参数值。', '', [ 'response' => 422, 'back_link' => true ] );
			}
			$specs[] = compact( 'name', 'value' );
		}
		$gallery = [];
		foreach ( $images as $image ) {
			$id = filter_var( $image, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
			if ( ! $id || get_post_type( $id ) !== 'attachment' || ! wp_attachment_is_image( $id ) || ! current_user_can( 'read_post', $id ) ) {
				wp_die( '相册中有不可用的图片，请移除或重新选择。', '', [ 'response' => 422, 'back_link' => true ] );
			}
			$gallery[ $id ] = $id;
		}
		return [ 'sku' => sanitize_text_field( $sku ), 'price' => $price, 'specs' => $specs, 'gallery' => array_values( $gallery ) ];
	}

	public static function save( int $id ): void {
		if ( ! isset( $_POST['lt_product'] ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
			|| wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ) return;
		$nonce = $_POST['lt_product_nonce'] ?? '';
		if ( ! is_string( $nonce ) || ! wp_verify_nonce( wp_unslash( $nonce ), 'lt_product_' . $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( '未保存产品资料，请刷新后重试。', '', [ 'response' => 403, 'back_link' => true ] );
		}
		$data = self::fields( wp_unslash( $_POST['lt_product'] ) );
		$previous = self::data( $id );
		foreach ( self::META as $field => $key ) {
			$value = $data[ $field ];
			if ( $previous[ $field ] === $value ) continue;
			$saved = $value === '' || $value === []
				? delete_post_meta( $id, $key )
				: update_post_meta( $id, $key, wp_slash( $value ) );
			if ( ! $saved ) wp_die( '产品资料未能全部保存，请刷新并核对。', '', [ 'response' => 500, 'back_link' => true ] );
		}
	}
}
