<?php
/**
 * 商城商品 WordPress 自定义文章类型（CPT）注册与后台编辑界面。
 *
 * @package Litheme
 */

namespace Litheme\Commerce\Products;

use Litheme\Commerce\Money;
use Litheme\Commerce\Shop;

defined( 'ABSPATH' ) || exit;

/**
 * 把「商城商品」注册为 WordPress 原生文章类型：列表、搜索、编辑器、媒体与修订均复用 WP 能力。
 */
final class ProductPostType {

	private static bool $saving = false;

	public static function boot(): void {
		add_action( 'init', array( self::class, 'register' ), 5 );
		add_action( 'add_meta_boxes_' . ProductRepository::TYPE, array( self::class, 'add_meta_boxes' ) );
		add_action( 'save_post_' . ProductRepository::TYPE, array( self::class, 'save' ), 10, 2 );
		add_action( 'admin_notices', array( self::class, 'render_notices' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_filter( 'manage_' . ProductRepository::TYPE . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . ProductRepository::TYPE . '_posts_custom_column', array( self::class, 'column' ), 10, 2 );
		add_filter( 'manage_edit-' . ProductRepository::TYPE . '_sortable_columns', array( self::class, 'sortable_columns' ) );
		add_action( 'pre_get_posts', array( self::class, 'pre_get_posts' ) );
		add_filter( 'post_updated_messages', array( self::class, 'updated_messages' ) );
		add_filter( 'display_post_states', array( self::class, 'post_states' ), 10, 2 );
	}

	public static function register(): void {
		register_post_type(
			ProductRepository::TYPE,
			array(
				'labels'             => array(
					'name'                  => '商城商品',
					'singular_name'         => '商城商品',
					'menu_name'             => '商城商品',
					'all_items'             => '全部商城商品',
					'add_new'               => '新增商品',
					'add_new_item'          => '新增商城商品',
					'edit_item'             => '编辑商城商品',
					'new_item'              => '新商城商品',
					'view_item'             => '查看商城商品',
					'search_items'          => '搜索商城商品',
					'not_found'             => '没有找到商城商品。',
					'not_found_in_trash'    => '回收站中没有商城商品。',
					'featured_image'        => '商品封面',
					'set_featured_image'    => '设置商品封面',
					'remove_featured_image' => '移除商品封面',
					'use_featured_image'    => '用作商品封面',
				),
				'public'             => false,
				'show_ui'            => true,
				'show_in_menu'       => 'lt-commerce',
				'show_in_admin_bar'  => false,
				'show_in_rest'       => false,
				'menu_icon'          => 'dashicons-cart',
				'supports'           => array( 'title', 'editor', 'thumbnail' ),
				'capability_type'    => 'post',
				'map_meta_cap'       => true,
				'rewrite'            => false,
				'query_var'          => false,
				'has_archive'        => false,
			)
		);
	}

	public static function add_meta_boxes(): void {
		add_meta_box(
			'lt-shop-product-settings',
			'商城商品设置',
			array( self::class, 'render_meta_box' ),
			ProductRepository::TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * 输出商品设置表单。字段名统一使用 lt_shop[...]。
	 *
	 * @param \WP_Post $post 当前商品。
	 */
	public static function render_meta_box( \WP_Post $post ): void {
		$product = ProductRepository::to_product( $post );
		wp_nonce_field( 'lt_shop_product_' . $post->ID, 'lt_shop_product_nonce', false );
		$types = array(
			'cards'      => '卡密交付（导入卡密库存）',
			'content'    => '内容交付（固定内容 / 多次可售）',
			'ai_credits' => 'AI 点数加油包',
			'page_bonus' => '落地页扩容包',
		);
		?>
		<table class="form-table lt-shop-product-form" role="presentation">
			<tbody>
			<tr>
				<th scope="row"><label for="lt-shop-subtitle">副标题</label></th>
				<td><input type="text" class="regular-text" id="lt-shop-subtitle" name="lt_shop[subtitle]" value="<?php echo esc_attr( (string) $product['subtitle'] ); ?>" maxlength="190" placeholder="一句话卖点，可留空"></td>
			</tr>
			<tr>
				<th scope="row"><label for="lt-shop-price">售价（元）</label></th>
				<td><input type="text" class="regular-text" id="lt-shop-price" name="lt_shop[price]" value="<?php echo esc_attr( Money::plain( (int) $product['price'] ) ); ?>" inputmode="decimal" autocomplete="off" required> <span class="description">按元填写，最多两位小数。</span></td>
			</tr>
			<tr>
				<th scope="row"><label for="lt-shop-original-price">原价（元）</label></th>
				<td><input type="text" class="regular-text" id="lt-shop-original-price" name="lt_shop[original_price]" value="<?php echo esc_attr( Money::plain( (int) $product['original_price'] ) ); ?>" inputmode="decimal" autocomplete="off"> <span class="description">填 0 或留空表示不设置划线价。</span></td>
			</tr>
			<tr>
				<th scope="row"><label for="lt-shop-delivery-type">交付方式</label></th>
				<td>
					<select id="lt-shop-delivery-type" name="lt_shop[delivery_type]">
						<?php foreach ( $types as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, (string) $product['delivery_type'] ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="lt-shop-delivery-content">交付内容 / 权益数量</label></th>
				<td>
					<textarea id="lt-shop-delivery-content" name="lt_shop[delivery_content]" class="large-text" rows="5"><?php echo esc_textarea( (string) $product['delivery_content'] ); ?></textarea>
					<p class="description">内容交付模式填写买家可见的固定内容；权益包模式填写每份权益数量（1–999999 的整数）。</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="lt-shop-stock-limit">库存上限</label></th>
				<td><input type="number" id="lt-shop-stock-limit" name="lt_shop[stock_limit]" value="<?php echo (int) $product['stock_limit']; ?>" min="-1" step="1"> <span class="description">-1 表示不限量；卡密商品以可用卡密数量为准。</span></td>
			</tr>
			<tr>
				<th scope="row"><label for="lt-shop-max-per-order">每单限购</label></th>
				<td><input type="number" id="lt-shop-max-per-order" name="lt_shop[max_per_order]" value="<?php echo (int) $product['max_per_order']; ?>" min="1" max="1000" step="1"></td>
			</tr>
			<tr>
				<th scope="row"><label for="lt-shop-cover">封面 URL</label></th>
				<td><input type="url" class="regular-text" id="lt-shop-cover" name="lt_shop[cover]" value="<?php echo esc_attr( (string) $product['cover'] ); ?>" maxlength="500" placeholder="https://example.com/cover.jpg"> <span class="description">留空时使用特色图片（商品封面）。</span></td>
			</tr>
			<tr>
				<th scope="row"><label for="lt-shop-sort-order">排序值</label></th>
				<td><input type="number" id="lt-shop-sort-order" name="lt_shop[sort_order]" value="<?php echo (int) $product['sort_order']; ?>" step="1"> <span class="description">数值越小越靠前。</span></td>
			</tr>
			<tr>
				<th scope="row">累计销量</th>
				<td><strong><?php echo esc_html( number_format_i18n( (int) $product['sales'] ) ); ?></strong> 件 <span class="description">由支付履约自动累计，不在此修改。</span></td>
			</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * save_post 回调：校验 nonce 后把 lt_shop 字段写回商品。
	 *
	 * @param int      $post_id 文章 ID。
	 * @param \WP_Post $post    文章对象。
	 */
	public static function save( int $post_id, $post ): void {
		if ( self::$saving || ! isset( $_POST['lt_shop'] ) || ! is_array( $_POST['lt_shop'] ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$nonce = isset( $_POST['lt_shop_product_nonce'] ) && is_string( $_POST['lt_shop_product_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['lt_shop_product_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'lt_shop_product_' . $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$input = wp_unslash( $_POST['lt_shop'] );
		$price = Money::parse( isset( $input['price'] ) ? (string) $input['price'] : '' );
		$original = isset( $input['original_price'] ) && '' !== trim( (string) $input['original_price'] ) ? Money::parse( (string) $input['original_price'] ) : 0;
		if ( null === $price || null === $original ) {
			self::notice( '商品价格格式不正确，请填写非负金额（最多两位小数）。', 'error' );
			return;
		}
		$data = array(
			'id'               => $post_id,
			'subtitle'         => isset( $input['subtitle'] ) ? (string) $input['subtitle'] : '',
			'price'            => $price,
			'original_price'   => $original,
			'delivery_type'    => isset( $input['delivery_type'] ) ? (string) $input['delivery_type'] : 'cards',
			'delivery_content' => isset( $input['delivery_content'] ) ? (string) $input['delivery_content'] : '',
			'stock_limit'      => isset( $input['stock_limit'] ) ? (int) $input['stock_limit'] : -1,
			'max_per_order'    => isset( $input['max_per_order'] ) ? (int) $input['max_per_order'] : 10,
			'cover'            => isset( $input['cover'] ) ? (string) $input['cover'] : '',
			'sort_order'       => isset( $input['sort_order'] ) ? (int) $input['sort_order'] : 0,
			'status'           => 'publish' === get_post_status( $post_id ) ? 'active' : 'inactive',
		);
		self::$saving = true;
		$result = ProductRepository::save( $data );
		self::$saving = false;
		if ( is_wp_error( $result ) ) {
			self::notice( $result->get_error_message(), 'error' );
		}
	}

	private static function notice( string $message, string $type = 'success' ): void {
		set_transient( 'lt_shop_product_notice_' . get_current_user_id(), array( 'type' => $type, 'message' => $message ), 60 );
	}

	public static function render_notices(): void {
		if ( ! is_admin() ) {
			return;
		}
		$notice = get_transient( 'lt_shop_product_notice_' . get_current_user_id() );
		if ( ! is_array( $notice ) || empty( $notice['message'] ) ) {
			return;
		}
		delete_transient( 'lt_shop_product_notice_' . get_current_user_id() );
		$class = 'error' === ( $notice['type'] ?? '' ) ? 'notice-error' : 'notice-success';
		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( (string) $notice['message'] ) . '</p></div>';
	}

	public static function enqueue( string $hook_suffix = '' ): void {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ProductRepository::TYPE !== $screen->post_type ) {
			return;
		}
		$css = LITHEME_DIR . '/assets/css/admin-commerce-product.css';
		if ( is_file( $css ) ) {
			wp_enqueue_style( 'lt-commerce-product-admin', LITHEME_URI . 'assets/css/admin-commerce-product.css', array(), (string) filemtime( $css ) );
		}
	}

	public static function columns( array $columns ): array {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['lt_shop_price']    = '售价';
				$out['lt_shop_delivery'] = '交付方式';
				$out['lt_shop_stock']    = '库存 / 销量';
				$out['lt_shop_sort']     = '排序';
			}
		}
		return $out;
	}

	public static function column( string $name, int $post_id ): void {
		$product = ProductRepository::find( $post_id );
		if ( null === $product ) {
			return;
		}
		if ( 'lt_shop_price' === $name ) {
			echo esc_html( Money::format( (int) $product['price'] ) );
		}
		if ( 'lt_shop_delivery' === $name ) {
			echo esc_html( self::delivery_label( (string) $product['delivery_type'] ) );
		}
		if ( 'lt_shop_stock' === $name ) {
			$stock = (int) $product['stock_limit'];
			echo esc_html( 'cards' === $product['delivery_type'] ? '可用 ' . (int) Shop::stock( $post_id ) : ( $stock < 0 ? '不限' : (string) $stock ) );
			echo ' / 销量 ' . esc_html( number_format_i18n( (int) $product['sales'] ) );
		}
		if ( 'lt_shop_sort' === $name ) {
			echo (int) $product['sort_order'];
		}
	}

	public static function delivery_label( string $type ): string {
		$labels = array( 'cards' => '卡密交付', 'content' => '内容交付' ) + Shop::PACK_TYPES;
		return $labels[ $type ] ?? $type;
	}

	public static function sortable_columns( array $columns ): array {
		$columns['lt_shop_price'] = 'lt_shop_price';
		$columns['lt_shop_sort']  = 'lt_shop_sort';
		return $columns;
	}

	public static function pre_get_posts( $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || ProductRepository::TYPE !== $query->get( 'post_type' ) ) {
			return;
		}
		$orderby = $query->get( 'orderby' );
		if ( 'lt_shop_price' === $orderby ) {
			$query->set( 'meta_key', ProductRepository::META['price'] );
			$query->set( 'orderby', 'meta_value_num' );
		} elseif ( 'lt_shop_sort' === $orderby ) {
			$query->set( 'meta_key', ProductRepository::META['sort_order'] );
			$query->set( 'orderby', 'meta_value_num' );
		}
	}

	public static function post_states( array $states, $post ): array {
		if ( $post instanceof \WP_Post && ProductRepository::TYPE === $post->post_type && 'publish' === $post->post_status ) {
			$states['lt_shop_active'] = '上架中';
		}
		return $states;
	}

	public static function updated_messages( array $messages ): array {
		$messages[ ProductRepository::TYPE ] = array(
			0  => '',
			1  => '商城商品已更新。',
			2  => '商城商品已更新。',
			3  => '商城商品已删除。',
			4  => '商城商品已更新。',
			5  => '商城商品已更新。',
			6  => '商城商品已发布。',
			7  => '商城商品已保存。',
			8  => '商城商品已提交。',
			9  => '商城商品已排期。',
			10 => '商城商品草稿已保存。',
		);
		return $messages;
	}
}
