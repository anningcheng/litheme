<?php
/**
 * Site footer: brand, link columns, contact, QR code, friend links and filing
 * information. Without configured columns it falls back to real site content.
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Core\{Preview,Settings};
use Litheme\Support\{Html,Icons,Sanitizer};

$lt_name    = get_bloginfo( 'name' );
$lt_simple  = Settings::get( 'footer_style' ) === '1';
$lt_text    = trim( Settings::get( 'footer_text' ) ) ?: get_bloginfo( 'description' );
$lt_bar     = Settings::get( 'footer_bar' ) && ! Preview::is_active() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
$lt_classes = 'footer' . ( Settings::get( 'footer_color' ) === '1' ? ' footer--light' : ' footer--dark' ) . ( $lt_simple ? ' footer-simple' : '' ) . ( $lt_bar ? ' width-footer-bar' : '' );
$lt_copy    = strtr( trim( Settings::get( 'footer_copyright' ) ) ?: 'Copyright © %YEAR% %SITE_NAME%', array( '%YEAR%' => wp_date( 'Y' ), '%SITE_NAME%' => $lt_name ) );

$lt_columns = array();
foreach ( Settings::get( 'footer_columns' ) as $lt_col ) {
	$lt_items = array();
	foreach ( $lt_col['links'] as $lt_row ) {
		if ( $lt_row['title'] !== '' && $lt_row['link']['url'] ) {
			$lt_items[] = '<a ' . Html::link_attrs( $lt_row['link'] ) . '>' . esc_html( $lt_row['title'] ) . '</a>';
		}
	}
	if ( $lt_items ) {
		$lt_columns[] = array( $lt_col['title'], $lt_items );
	}
}
if ( ! $lt_columns && ! $lt_simple ) {
	$lt_pages = has_nav_menu( 'footer' ) ? array() : get_pages( array( 'number' => 5, 'sort_column' => 'menu_order,post_title', 'parent' => 0 ) );
	if ( has_nav_menu( 'footer' ) ) {
		$lt_columns[] = array( '快速导航', array_map( static fn( $i ) => '<a href="' . esc_url( $i->url ) . '">' . esc_html( $i->title ) . '</a>', wp_get_nav_menu_items( get_nav_menu_locations()['footer'] ) ?: array() ) );
	} elseif ( $lt_pages ) {
		$lt_columns[] = array( '快速导航', array_map( static fn( $p ) => '<a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a>', $lt_pages ) );
	}
	$lt_posts = get_posts( array( 'numberposts' => 5 ) );
	if ( $lt_posts ) {
		$lt_columns[] = array( '最新文章', array_map( static fn( $p ) => '<a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a>', $lt_posts ) );
	}
}

$lt_contact = array();
foreach ( array( 'contact_tel' => 'phone', 'contact_email' => 'mail', 'contact_time' => 'clock', 'contact_address' => 'map-pin' ) as $lt_key => $lt_icon ) {
	$lt_value = trim( Settings::get( $lt_key ) );
	if ( $lt_value === '' ) {
		continue;
	}
	$lt_html = esc_html( $lt_value );
	if ( $lt_key === 'contact_tel' ) {
		$lt_html = '<a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $lt_value ) ) . '">' . $lt_html . '</a>';
	} elseif ( $lt_key === 'contact_email' && is_email( $lt_value ) ) {
		$lt_html = '<a href="mailto:' . esc_attr( $lt_value ) . '">' . $lt_html . '</a>';
	}
	$lt_contact[] = '<li>' . Icons::render( $lt_icon ) . '<span>' . $lt_html . '</span></li>';
}
$lt_contact_btn = Settings::get( 'contact_btn_url' );
$lt_qr          = Settings::get( 'footer_qr' );
?>
<footer class="<?php echo esc_attr( $lt_classes ); ?>">
	<div class="container">
		<?php if ( ! $lt_simple ) : ?>
			<div class="footer-main">
				<?php if ( is_active_sidebar( 'footer' ) ) : ?>
					<div class="footer-widget"><?php dynamic_sidebar( 'footer' ); ?></div>
				<?php else : ?>
					<div class="footer-brand">
						<div class="logo"><?php echo litheme_brand( true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?></div>
						<?php if ( $lt_text !== '' ) : ?>
							<p><?php echo nl2br( esc_html( $lt_text ) ); ?></p>
						<?php endif; ?>
						<div class="footer-social">
							<?php foreach ( Settings::get( 'footer_socials' ) as $lt_soc ) : ?>
								<?php if ( $lt_soc['type'] === '1' && ( $lt_img = Sanitizer::image_url( $lt_soc['target'] ) ) ) : ?>
									<span class="sns-wx" tabindex="0" role="img" aria-label="二维码"><?php echo Icons::render( $lt_soc['icon'] ); ?><span style="background-image:url(<?php echo esc_url( $lt_img ); ?>)"></span></span>
								<?php elseif ( $lt_soc['type'] === '0' && ( $lt_attrs = Html::link_attrs( $lt_soc['target'] ) ) ) : ?>
									<a <?php echo $lt_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?> aria-label="<?php echo esc_attr( wp_parse_url( $lt_soc['target'], PHP_URL_HOST ) ?: '社交链接' ); ?>"><?php echo Icons::render( $lt_soc['icon'] ); ?></a>
								<?php endif; ?>
							<?php endforeach; ?>
						</div>
					</div>
					<?php foreach ( $lt_columns as [$lt_title, $lt_items] ) : ?>
						<nav class="footer-col" aria-label="<?php echo esc_attr( $lt_title ?: '页脚链接' ); ?>">
							<h3 class="widget-title"><?php echo esc_html( $lt_title ); ?></h3>
							<ul><li><?php echo implode( '</li><li>', $lt_items ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></li></ul>
						</nav>
					<?php endforeach; ?>
				<?php endif; ?>
				<?php if ( $lt_contact || ! empty( $lt_contact_btn['url'] ) ) : ?>
					<div class="footer-contact">
						<h3 class="widget-title"><?php echo esc_html( Settings::get( 'contact_title' ) ?: '联系我们' ); ?></h3>
						<ul><?php echo implode( '', $lt_contact ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></ul>
						<?php if ( ! empty( $lt_contact_btn['url'] ) ) : ?>
							<a class="contact-btn" <?php echo Html::link_attrs( $lt_contact_btn ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?>><?php echo esc_html( Settings::get( 'contact_btn' ) ?: '在线咨询' ); ?></a>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<?php if ( $lt_qr ) : ?>
					<figure class="footer-qr"><?php echo litheme_image( $lt_qr, Settings::get( 'footer_qr_text' ) ?: '二维码' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?><figcaption><?php echo esc_html( Settings::get( 'footer_qr_text' ) ); ?></figcaption></figure>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php $lt_friends = Settings::get( 'show_bookmarks' ) === '1' && is_front_page() && ! is_paged() ? get_bookmarks( array( 'hide_invisible' => 1 ) ) : array(); ?>
		<?php if ( $lt_friends ) : ?>
			<div class="footer-friends">
				<strong>友情链接</strong>
				<?php foreach ( $lt_friends as $lt_link ) : ?>
					<a href="<?php echo esc_url( $lt_link->link_url ); ?>"<?php echo $lt_link->link_target ? ' target="' . esc_attr( $lt_link->link_target ) . '"' : ''; ?> rel="<?php echo esc_attr( trim( 'noopener ' . $lt_link->link_rel ) ); ?>"<?php echo $lt_link->link_description ? ' title="' . esc_attr( $lt_link->link_description ) . '"' : ''; ?>><?php echo esc_html( $lt_link->link_name ); ?></a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<div class="footer-bottom">
			<p>
				<?php echo nl2br( esc_html( $lt_copy ) ); ?>
				<?php if ( Settings::get( 'footer_icp' ) !== '' ) : ?>
					<a href="https://beian.miit.gov.cn/" target="_blank" rel="noopener nofollow"><?php echo esc_html( Settings::get( 'footer_icp' ) ); ?></a>
				<?php endif; ?>
				<?php if ( Settings::get( 'footer_police' ) !== '' ) : ?>
					<a href="https://beian.mps.gov.cn/" target="_blank" rel="noopener nofollow"><?php echo Icons::render( 'shield-check' ), esc_html( Settings::get( 'footer_police' ) ); ?></a>
				<?php endif; ?>
			</p>
			<?php
			// With no custom columns the footer menu already fills the first column.
			if ( has_nav_menu( 'footer' ) && ( $lt_simple || Settings::get( 'footer_columns' ) ) ) {
				wp_nav_menu( array( 'theme_location' => 'footer', 'container' => false, 'depth' => 1, 'menu_class' => 'footer-menu', 'fallback_cb' => false ) );
			}
			?>
		</div>
	</div>
</footer>
