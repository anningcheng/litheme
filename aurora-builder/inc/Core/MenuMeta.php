<?php
/**
 * WordPress Menu Admin ("外观 → 菜单") visual extension fields.
 *
 * Adds full Module-compatible MegaMenu controls to every menu item using the
 * standard WordPress `wp_nav_menu_item_custom_fields` hook (no fragile core
 * walker override needed):
 *  - Icon slug or uploaded image URL
 *  - 6 Dropdown MegaMenu layout styles (`0`..`5`, top-level items)
 *  - Navigation item description (shown in styles 4 & 5)
 *  - Extra top-level style: Badge (`flag`) or CTA Button (`btn`) with colors/radius
 *
 * @package Litheme
 */

namespace Litheme\Core;
use Litheme\Support\Sanitizer;

defined( 'ABSPATH' ) || exit;

final class MenuMeta {

	private const FIELDS = ['image','style','desc','adv_style','btn_color','btn_bg','btn_radius','flag_text','flag_color','flag_bg'];

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'wp_nav_menu_item_custom_fields', array( self::class, 'render_fields' ), 10, 4 );
		add_action( 'wp_update_nav_menu_item', array( self::class, 'save_fields' ), 10, 2 );
		add_filter( 'wp_setup_nav_menu_item', array( self::class, 'hydrate_item' ), 20 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
	}

	/**
	 * Enqueue compact admin CSS/JS + media picker on nav-menus.php only.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue_assets( string $hook ): void {
		if ( 'nav-menus.php' !== $hook ) {
			return;
		}
		wp_enqueue_media();
		$css_v = file_exists( LITHEME_DIR . '/assets/css/menu-meta.css' ) ? (string) filemtime( LITHEME_DIR . '/assets/css/menu-meta.css' ) : LITHEME_VERSION;
		$js_v  = file_exists( LITHEME_DIR . '/assets/js/menu-meta.js' ) ? (string) filemtime( LITHEME_DIR . '/assets/js/menu-meta.js' ) : LITHEME_VERSION;
		wp_enqueue_style( 'lt-menu-meta', LITHEME_URI . 'assets/css/menu-meta.css', array(), $css_v );
		wp_enqueue_script( 'lt-menu-meta', LITHEME_URI . 'assets/js/menu-meta.js', [], $js_v, true );
	}

	/**
	 * Attach custom meta properties onto menu item objects.
	 *
	 * @param object $item Menu item object.
	 * @return object
	 */
	public static function hydrate_item( $item ) {
		if ( ! is_object( $item ) || empty( $item->ID ) ) {
			return $item;
		}
		$id = (int) $item->ID;
		foreach ( self::FIELDS as $prop ) {
			$val = get_post_meta( $id, '_lt_menu_' . $prop, true );
			$item->{'lt_' . $prop} = is_scalar( $val ) ? (string) $val : '';
		}
		return $item;
	}

	/**
	 * Render visual MegaMenu configuration controls inside each menu item box.
	 *
	 * @param int      $item_id Menu item ID.
	 * @param \WP_Post $item    Menu item object.
	 * @param int      $depth   Depth.
	 * @param object   $args    Menu args.
	 * @return void
	 */
	public static function render_fields( $item_id, $item, $depth, $args ): void {
		$id         = (int) $item_id;
		$image      = isset( $item->lt_image ) ? (string) $item->lt_image : '';
		$style      = isset( $item->lt_style ) ? (string) $item->lt_style : '';
		$desc       = isset( $item->lt_desc ) ? (string) $item->lt_desc : '';
		$adv_style  = isset( $item->lt_adv_style ) ? (string) $item->lt_adv_style : '';
		$btn_color  = isset( $item->lt_btn_color ) ? (string) $item->lt_btn_color : '';
		$btn_bg     = isset( $item->lt_btn_bg ) ? (string) $item->lt_btn_bg : '';
		$btn_radius = isset( $item->lt_btn_radius ) ? (string) $item->lt_btn_radius : '0';
		$flag_text  = isset( $item->lt_flag_text ) ? (string) $item->lt_flag_text : '';
		$flag_color = isset( $item->lt_flag_color ) ? (string) $item->lt_flag_color : '';
		$flag_bg    = isset( $item->lt_flag_bg ) ? (string) $item->lt_flag_bg : '';

		$styles = array(
			''  => array( 'label' => '默认列表', 'svg' => '<rect x="10" y="6" width="40" height="28" rx="3" fill="#e2e8f0"/><rect x="15" y="12" width="30" height="4" rx="1" fill="#64748b"/><rect x="15" y="20" width="24" height="4" rx="1" fill="#94a3b8"/>' ),
			'1' => array( 'label' => '多列平铺', 'svg' => '<rect x="4" y="6" width="52" height="28" rx="3" fill="#e2e8f0"/><rect x="9" y="12" width="12" height="16" rx="2" fill="#64748b"/><rect x="24" y="12" width="12" height="16" rx="2" fill="#94a3b8"/><rect x="39" y="12" width="12" height="16" rx="2" fill="#94a3b8"/>' ),
			'2' => array( 'label' => '分栏导航', 'svg' => '<rect x="4" y="6" width="52" height="28" rx="3" fill="#e2e8f0"/><rect x="9" y="11" width="18" height="4" rx="1" fill="#0f766e"/><rect x="9" y="18" width="18" height="3" rx="1" fill="#94a3b8"/><rect x="9" y="24" width="14" height="3" rx="1" fill="#94a3b8"/><rect x="33" y="11" width="18" height="4" rx="1" fill="#0f766e"/><rect x="33" y="18" width="18" height="3" rx="1" fill="#94a3b8"/>' ),
			'3' => array( 'label' => '通栏菜单', 'svg' => '<rect x="2" y="6" width="56" height="28" rx="2" fill="#e2e8f0"/><rect x="7" y="12" width="10" height="16" rx="2" fill="#64748b"/><rect x="20" y="12" width="10" height="16" rx="2" fill="#64748b"/><rect x="33" y="12" width="10" height="16" rx="2" fill="#64748b"/><rect x="46" y="12" width="8" height="16" rx="2" fill="#94a3b8"/>' ),
			'4' => array( 'label' => '图文简介', 'svg' => '<rect x="4" y="6" width="52" height="28" rx="3" fill="#e2e8f0"/><circle cx="13" cy="16" r="4" fill="#0f766e"/><rect x="20" y="12" width="12" height="3" rx="1" fill="#475569"/><rect x="20" y="17" width="10" height="2" rx="1" fill="#94a3b8"/><circle cx="38" cy="16" r="4" fill="#0f766e"/><rect x="45" y="12" width="8" height="3" rx="1" fill="#475569"/>' ),
			'5' => array( 'label' => '分类切换', 'svg' => '<rect x="2" y="6" width="56" height="28" rx="3" fill="#e2e8f0"/><rect x="4" y="8" width="14" height="24" rx="2" fill="#0f766e" opacity="0.22"/><rect x="22" y="11" width="15" height="8" rx="2" fill="#64748b"/><rect x="40" y="11" width="15" height="8" rx="2" fill="#94a3b8"/><rect x="22" y="22" width="15" height="8" rx="2" fill="#94a3b8"/>' ),
		);
		?>
		<div class="lt-menu-meta" data-lt-menu-id="<?php echo (int) $id; ?>">
			<div class="lt-menu-meta__title">Litheme 菜单高级配置</div>

			<p class="lt-menu-meta__row">
				<label for="lt-menu-image-<?php echo (int) $id; ?>">图标 / 图片</label>
				<span class="lt-menu-meta__media">
					<input type="text" id="lt-menu-image-<?php echo (int) $id; ?>" name="lt_menu_image[<?php echo (int) $id; ?>]" value="<?php echo esc_attr( $image ); ?>" placeholder="layers / star / 图片 URL" class="widefat lt-menu-image-input">
					<button type="button" class="button button-small lt-menu-upload-btn">选择图片</button>
				</span>
			</p>

			<p class="lt-menu-meta__row lt-menu-meta__sub-only">
				<label for="lt-menu-desc-<?php echo (int) $id; ?>">导航简介（图文简介 / 分类切换 子菜单展示）</label>
				<textarea id="lt-menu-desc-<?php echo (int) $id; ?>" name="lt_menu_desc[<?php echo (int) $id; ?>]" rows="2" class="widefat" placeholder="可选，简短介绍该导航指向的栏目或产品"><?php echo esc_textarea( $desc ); ?></textarea>
			</p>

			<div class="lt-menu-meta__row lt-menu-meta__top-only">
				<label>下拉菜单风格（仅一级菜单）</label>
				<div class="lt-menu-style-grid">
					<?php foreach ( $styles as $val => $meta ) : ?>
						<label class="lt-menu-style-card<?php echo $style === (string) $val ? ' is-selected' : ''; ?>">
							<input type="radio" name="lt_menu_style[<?php echo (int) $id; ?>]" value="<?php echo esc_attr( (string) $val ); ?>" <?php checked( $style, (string) $val ); ?>>
							<svg viewBox="0 0 60 40" width="60" height="40" aria-hidden="true"><?php echo $meta['svg']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></svg>
							<span><?php echo esc_html( $meta['label'] ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="lt-menu-meta__row lt-menu-meta__top-only">
				<label for="lt-menu-adv-<?php echo (int) $id; ?>">一级菜单附加样式</label>
				<select id="lt-menu-adv-<?php echo (int) $id; ?>" name="lt_menu_adv_style[<?php echo (int) $id; ?>]" class="widefat lt-menu-adv-select">
					<option value="" <?php selected( $adv_style, '' ); ?>>无（普通导航链接）</option>
					<option value="flag" <?php selected( $adv_style, 'flag' ); ?>>角标提示（如 HOT / NEW）</option>
					<option value="btn" <?php selected( $adv_style, 'btn' ); ?>>行动按钮（CTA 样式）</option>
				</select>
			</div>

			<div class="lt-menu-meta__group lt-menu-meta__top-only lt-menu-adv-flag"<?php echo 'flag' === $adv_style ? '' : ' style="display:none"'; ?>>
				<p class="lt-menu-meta__row">
					<label>角标文字</label>
					<input type="text" name="lt_menu_flag_text[<?php echo (int) $id; ?>]" value="<?php echo esc_attr( $flag_text ); ?>" placeholder="如 NEW / 推荐" class="widefat">
				</p>
				<div class="lt-menu-meta__colors">
					<label>
						<span>角标文字色</span>
						<input type="text" name="lt_menu_flag_color[<?php echo (int) $id; ?>]" value="<?php echo esc_attr( $flag_color ); ?>" placeholder="#ffffff">
					</label>
					<label>
						<span>角标背景色</span>
						<input type="text" name="lt_menu_flag_bg[<?php echo (int) $id; ?>]" value="<?php echo esc_attr( $flag_bg ); ?>" placeholder="#ef4444">
					</label>
				</div>
			</div>

			<div class="lt-menu-meta__group lt-menu-meta__top-only lt-menu-adv-btn"<?php echo 'btn' === $adv_style ? '' : ' style="display:none"'; ?>>
				<div class="lt-menu-meta__colors">
					<label>
						<span>按钮文字色</span>
						<input type="text" name="lt_menu_btn_color[<?php echo (int) $id; ?>]" value="<?php echo esc_attr( $btn_color ); ?>" placeholder="#ffffff">
					</label>
					<label>
						<span>按钮背景色</span>
						<input type="text" name="lt_menu_btn_bg[<?php echo (int) $id; ?>]" value="<?php echo esc_attr( $btn_bg ); ?>" placeholder="#0f766e">
					</label>
				</div>
				<p class="lt-menu-meta__row">
					<label class="lt-menu-checkbox">
						<input type="checkbox" name="lt_menu_btn_radius[<?php echo (int) $id; ?>]" value="1" <?php checked( $btn_radius, '1' ); ?>>
						<span>使用胶囊圆角按钮</span>
					</label>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Persist submitted menu item extension metadata.
	 *
	 * @param int $menu_id Menu ID.
	 * @param int $item_id Menu item ID.
	 * @return void
	 */
	public static function save_fields( $menu_id, $item_id ): void {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}
		$id = (int) $item_id;
		if (!isset($_POST['lt_menu_image'][$id])) return;

		$map = array(
			'image'      => 'lt_menu_image',
			'style'      => 'lt_menu_style',
			'desc'       => 'lt_menu_desc',
			'adv_style'  => 'lt_menu_adv_style',
			'btn_color'  => 'lt_menu_btn_color',
			'btn_bg'     => 'lt_menu_btn_bg',
			'flag_text'  => 'lt_menu_flag_text',
			'flag_color' => 'lt_menu_flag_color',
			'flag_bg'    => 'lt_menu_flag_bg',
		);

		foreach ( $map as $prop => $post_key ) {
			if ( ! isset( $_POST[ $post_key ] ) || ! is_array( $_POST[ $post_key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WP nav-menus nonce already verified before action fires.
				continue;
			}
			$raw = isset( $_POST[ $post_key ][ $id ] ) ? wp_unslash( $_POST[ $post_key ][ $id ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$val = self::sanitize_field( $prop, (string) $raw );
			if ( '' === $val ) {
				delete_post_meta( $id, '_lt_menu_' . $prop );
			} else {
				update_post_meta( $id, '_lt_menu_' . $prop, $val );
			}
		}

		// Checkbox for button radius.
		$radius = ! empty( $_POST['lt_menu_btn_radius'][ $id ] ) ? '1' : '0'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		update_post_meta( $id, '_lt_menu_btn_radius', $radius );
	}

	/**
	 * Sanitize one menu meta field.
	 *
	 * @param string $prop  Property name.
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function sanitize_field( string $prop, string $value ): string {
		$value = trim( $value );
		switch ( $prop ) {
			case 'image':
				return isset(\Litheme\Support\Icons::all()[$value]) ? $value : Sanitizer::image_url($value);
			case 'style':
				return in_array( $value, array( '', '1', '2', '3', '4', '5' ), true ) ? $value : '';
			case 'adv_style':
				return in_array( $value, array( '', 'flag', 'btn' ), true ) ? $value : '';
			case 'btn_color':
			case 'flag_color':
				return \Litheme\Support\Color::solid( $value );
			case 'btn_bg':
			case 'flag_bg':
				return \Litheme\Support\Color::solid( $value );
			case 'desc':
				return sanitize_textarea_field( $value );
			default:
				return sanitize_text_field( $value );
		}
	}
}
