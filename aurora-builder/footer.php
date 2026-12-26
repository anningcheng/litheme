<?php
/**
 * Closes the page: footer (templates/site-footer.php), floating action bar and
 * mobile bottom bar.
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Core\Preview;
use Litheme\Support\Sanitizer;
use Litheme\Core\Settings;

$lt_footer_bar     = Settings::get( 'footer_bar', array() );
$lt_has_footer_bar = is_array( $lt_footer_bar ) && count( $lt_footer_bar ) > 0 && ! Preview::is_active();
?>
</div><!-- #wrap -->

<?php litheme_chrome( 'footer' ); ?>

<?php
$lt_show_action = '1' === (string) Settings::get( 'show_action_bar', '1' ) && ! Preview::is_active();
if ( $lt_show_action ) :
	$lt_action_style  = (string) Settings::get( 'action_style', '0' );
	$lt_action_cstyle = (string) Settings::get( 'action_cstyle', '0' );
	$lt_action_pos    = (string) Settings::get( 'action_pos', '0' );
	$lt_action_bottom = Sanitizer::length( Settings::get( 'action_bottom', '80px' ), '80px' );
	$lt_action_items  = Settings::get( 'action_items', array() );
	$lt_show_share    = '1' === (string) Settings::get( 'show_share', '0' );
	$lt_show_gotop    = '1' === (string) Settings::get( 'show_gotop', '1' );
	$lt_has_items     = ( is_array( $lt_action_items ) && count( $lt_action_items ) > 0 ) || $lt_show_share || $lt_show_gotop;
	if ( $lt_has_items ) :
		?>
		<div class="action action-style-<?php echo esc_attr( $lt_action_style ); ?> action-color-<?php echo esc_attr( $lt_action_cstyle ); ?> action-pos-<?php echo esc_attr( $lt_action_pos ); ?>" style="bottom:<?php echo esc_attr( $lt_action_bottom ); ?>;">
			<?php
			if ( is_array( $lt_action_items ) ) :
				foreach ( $lt_action_items as $lt_item ) :
					if ( ! is_array( $lt_item ) || empty( $lt_item['icon'] ) ) {
						continue;
					}
					$lt_icon   = (string) $lt_item['icon'];
					$lt_title  = isset( $lt_item['title'] ) ? (string) $lt_item['title'] : '';
					$lt_type   = isset( $lt_item['type'] ) ? (string) $lt_item['type'] : '0';
					$lt_target = isset( $lt_item['target'] ) ? (string) $lt_item['target'] : '';
					if ( '0' === $lt_type && '' !== $lt_target ) :
						?>
						<a class="action-item" <?php echo \Litheme\Support\Html::link_attrs( $lt_target ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> aria-label="<?php echo esc_attr( $lt_title ?: '快捷链接' ); ?>">
							<?php echo \Litheme\Support\Icons::render($lt_icon, 'action-item-icon'); ?>
							<?php if ( '1' === $lt_action_style && '' !== $lt_title ) : ?>
								<span><?php echo esc_html( $lt_title ); ?></span>
							<?php endif; ?>
						</a>
					<?php else : ?>
						<div class="action-item" tabindex="0">
							<?php echo \Litheme\Support\Icons::render($lt_icon, 'action-item-icon'); ?>
							<?php if ( '1' === $lt_action_style && '' !== $lt_title ) : ?>
								<span><?php echo esc_html( $lt_title ); ?></span>
							<?php endif; ?>
							<?php if ( '' !== $lt_target ) : ?>
								<div class="action-item-inner action-item-type-<?php echo esc_attr( $lt_type ); ?>">
									<?php
									if ( '1' === $lt_type ) {
										echo litheme_image( $lt_target, $lt_title ?: '二维码', ['class'=>'action-item-img'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									} else {
										echo wp_kses_post( wpautop( esc_html( $lt_target ) ) );
									}
									?>
								</div>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				<?php endforeach; ?>
			<?php endif; ?>
			<?php if ( $lt_show_share ) : ?>
				<div class="action-item lt-share" role="button" tabindex="0" aria-label="分享">
					<?php echo \Litheme\Support\Icons::render('share', 'action-item-icon'); ?>
					<?php if ( '1' === $lt_action_style ) : ?>
						<span>分享</span>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( $lt_show_gotop ) : ?>
				<div class="action-item gotop lt-top" role="button" tabindex="0" aria-label="返回顶部">
					<?php echo \Litheme\Support\Icons::render('arrow-up', 'action-item-icon'); ?>
					<?php if ( '1' === $lt_action_style ) : ?>
						<span>顶部</span>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	<?php endif; ?>
<?php endif; ?>

<?php if ( $lt_has_footer_bar ) : ?>
	<div class="footer-bar">
		<?php foreach ( $lt_footer_bar as $lt_fb ) : ?>
			<?php
			if ( ! is_array( $lt_fb ) ) {
				continue;
			}
			$fb_icon  = isset( $lt_fb['icon'] ) ? (string) $lt_fb['icon'] : '';
			$fb_title = isset( $lt_fb['title'] ) ? (string) $lt_fb['title'] : '';
			$fb_type  = isset( $lt_fb['type'] ) ? (string) $lt_fb['type'] : '0';
			$fb_url   = isset( $lt_fb['url'] ) ? (string) $lt_fb['url'] : '';
			$fb_bg    = ! empty( $lt_fb['bg'] ) ? \Litheme\Support\Color::solid( (string) $lt_fb['bg'] ) : '';
			$fb_color = ! empty( $lt_fb['color'] ) ? \Litheme\Support\Color::solid( (string) $lt_fb['color'] ) : '';
			?>
			<div class="fb-item<?php echo '' === $fb_icon ? ' fb-item-no-icon' : ''; ?>"<?php echo '' !== $fb_bg ? ' style="background-color:' . esc_attr( $fb_bg ) . ';"' : ''; ?>>
				<?php if ( '0' === $fb_type || '1' === $fb_type ) : ?>
					<a <?php echo \Litheme\Support\Html::link_attrs( $fb_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo '1' === $fb_type ? ' class="lt-footer-bar-qrcode"' : ''; ?><?php echo '' !== $fb_color ? ' style="color:' . esc_attr( $fb_color ) . ';"' : ''; ?>>
						<?php if ( '' !== $fb_icon ) : ?><?php echo \Litheme\Support\Icons::render($fb_icon, 'fb-item-icon'); ?><?php endif; ?>
						<span><?php echo esc_html( $fb_title ); ?></span>
					</a>
				<?php elseif ( '2' === $fb_type ) : ?>
					<a href="#" data-text="<?php echo esc_attr($fb_url); ?>" class="lt-footer-bar-copy"<?php echo '' !== $fb_color ? ' style="color:' . esc_attr( $fb_color ) . ';"' : ''; ?>>
						<?php if ( '' !== $fb_icon ) : ?><?php echo \Litheme\Support\Icons::render($fb_icon, 'fb-item-icon'); ?><?php endif; ?>
						<span><?php echo esc_html( $fb_title ); ?></span>
					</a>
				<?php else : ?>
					<a href="#" data-text="<?php echo esc_attr($fb_url); ?>" class="lt-footer-bar-text"<?php echo '' !== $fb_color ? ' style="color:' . esc_attr( $fb_color ) . ';"' : ''; ?>>
						<?php if ( '' !== $fb_icon ) : ?><?php echo \Litheme\Support\Icons::render($fb_icon, 'fb-item-icon'); ?><?php endif; ?>
						<span><?php echo esc_html( $fb_title ); ?></span>
					</a>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
<?php endif; ?>

<?php wp_footer(); ?>
</body>
</html>
