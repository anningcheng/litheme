<?php
/**
 * Site header: announcement, utility bar, brand, navigation and actions.
 *
 * `.header` keeps a constant height and `.header-panel` shrinks inside it on
 * scroll, so the page below never jumps.
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Core\{Account,NavWalker,Settings,Theme};
use Litheme\Support\{Color,Html,Icons};

$lt_wide  = Settings::get( 'header_fluid' ) === '1' ? 'container-fluid' : 'container';
$lt_news  = trim( Settings::get( 'top_news' ) );
$lt_links = Theme::topbar_links();
$lt_tel   = trim( Settings::get( 'topbar_tel' ) );
$lt_btn   = Settings::get( 'header_btn_link' );
$lt_cta   = Settings::get( 'header_btn' ) !== '' && ! empty( $lt_btn['url'] )
	? '<a class="header-cta header-cta--' . esc_attr( Settings::get( 'header_btn_style' ) ) . '" ' . Html::link_attrs( $lt_btn ) . '><span>' . esc_html( Settings::get( 'header_btn' ) ) . '</span></a>'
	: '';

$lt_link_html = '';
foreach ( $lt_links as $lt_link ) {
	$lt_link_html .= '<li><a ' . Html::link_attrs( $lt_link['link'] ) . '>' . esc_html( $lt_link['title'] ) . '</a>';
	if ( $lt_link['badge'] !== '' ) {
		$lt_link_html .= '<span class="menu-item-flag"' . ( $lt_link['badge_bg'] ? ' style="background:' . esc_attr( Color::solid( $lt_link['badge_bg'] ) ) . '"' : '' ) . '>' . esc_html( $lt_link['badge'] ) . '</span>';
	}
	$lt_link_html .= '</li>';
}
$lt_tel_html = $lt_tel === '' ? '' : '<span class="topbar-tel">' . esc_html( Settings::get( 'topbar_text' ) ) . ' <a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $lt_tel ) ) . '">' . esc_html( $lt_tel ) . '</a></span>';

if ( $lt_news !== '' ) :
	$lt_news_bg = Color::css_background( Settings::get( 'top_news_bg' ) );
	?>
	<div class="top-news"<?php echo $lt_news_bg ? ' style="background:' . esc_attr( $lt_news_bg ) . '"' : ''; ?>>
		<div class="container"><?php echo esc_html( $lt_news ); ?></div>
		<button type="button" class="top-news-close" aria-label="关闭通告"><?php echo Icons::render( 'x' ); ?></button>
	</div>
<?php endif; ?>
<header id="header" class="header">
	<div class="header-panel <?php echo esc_attr( $lt_wide ); ?>">
		<?php if ( Theme::has_topbar() ) : ?>
			<div class="topbar">
				<ul class="topbar-links"><?php echo $lt_link_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></ul>
				<?php echo $lt_tel_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
			</div>
		<?php endif; ?>
		<div class="header-wrap">
			<?php echo Theme::mobile_menu_toggle( 1 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG button. ?>
			<div class="logo"><?php echo litheme_brand(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?></div>
			<nav id="lt-module-nav" class="<?php echo esc_attr( NavWalker::nav_menu_classes() ); ?>" aria-label="主导航">
				<?php
				if ( has_nav_menu( 'primary' ) ) {
					wp_nav_menu(
						array(
							'theme_location' => 'primary',
							'depth'          => 3,
							'container'      => false,
							'menu_class'     => NavWalker::primary_ul_classes(),
							'fallback_cb'    => false,
							'walker'         => new NavWalker(),
						)
					);
				} else {
					echo '<ul class="' . esc_attr( NavWalker::primary_ul_classes() ) . '">';
					echo '<li class="menu-item menu-item-style-0' . ( is_front_page() && ! Account::active() ? ' active' : '' ) . '"><a href="' . esc_url( home_url( '/' ) ) . '">首页</a></li>';
					$lt_about = get_page_by_path( 'about-litheme' );
					if ( $lt_about ) {
						echo '<li class="menu-item menu-item-style-0' . ( is_page( $lt_about->ID ) ? ' active' : '' ) . '"><a href="' . esc_url( get_permalink( $lt_about ) ) . '">关于</a></li>';
					}
					echo '</ul>';
				}
				if ( $lt_link_html || $lt_tel_html || $lt_cta ) {
					echo '<div class="nav-extra">' . ( $lt_link_html ? '<ul class="topbar-links">' . $lt_link_html . '</ul>' : '' ) . $lt_tel_html . $lt_cta . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				}
				?>
			</nav>
			<div class="navbar-action">
				<?php if ( Settings::get( 'color_switch' ) === '1' ) : ?>
					<details class="lt-appearance" hidden>
						<summary class="header-icon" aria-label="切换显示模式" title="切换显示模式"><?php echo Icons::render( 'sun' ) . Icons::render( 'moon' ); ?></summary>
						<div role="group" aria-label="显示模式">
							<?php foreach ( [ 'light' => [ 'sun', '浅色' ], 'dark' => [ 'moon', '深色' ], 'auto' => [ 'monitor', '跟随系统' ] ] as $lt_mode => [ $lt_icon, $lt_label ] ) : ?>
								<button type="button" data-lt-mode="<?php echo esc_attr( $lt_mode ); ?>"><?php echo Icons::render( $lt_icon ) . esc_html( $lt_label ) . Icons::render( 'check' ); ?></button>
							<?php endforeach; ?>
						</div>
					</details>
				<?php endif; ?>
				<?php if ( Settings::get( 'header_search' ) === '1' ) : ?>
					<button type="button" class="header-icon search-icon" aria-label="搜索" aria-haspopup="dialog"><?php echo Icons::render( 'search' ); ?></button>
				<?php endif; ?>
				<?php if ( Settings::get( 'header_login' ) === '1' ) : ?>
					<a class="header-icon header-login" href="<?php echo esc_url( Account::entry_url() ); ?>" aria-label="<?php echo is_user_logged_in() ? '用户中心' : '登录'; ?>"><?php echo Icons::render( 'user' ); ?><span><?php echo is_user_logged_in() ? '我的' : '登录'; ?></span></a>
				<?php endif; ?>
				<?php echo $lt_cta; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
				<?php echo Theme::mobile_menu_toggle( 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG button. ?>
			</div>
		</div>
	</div>
</header>
<?php if ( Settings::get( 'header_search' ) === '1' ) : ?>
	<dialog class="lt-search" aria-label="站内搜索">
		<div class="lt-search__head"><strong>站内搜索</strong><button type="button" class="lt-search__close" aria-label="关闭搜索"><?php echo Icons::render( 'x' ); ?></button></div>
		<?php get_search_form(); ?>
		<?php get_template_part( 'templates/search-hot' ); ?>
	</dialog>
<?php endif; ?>
