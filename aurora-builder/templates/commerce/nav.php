<?php
/**
 * Shop navigation shared by the shop index and product detail pages.
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Support\Icons;

$nav = $ctx['nav'];
?>
<nav class="ltc-shop-nav" aria-label="商城导航">
	<div class="ltc-tabs">
		<?php foreach ( $nav['items'] as $item ) : ?>
			<a class="ltc-tab<?php echo $item['current'] ? ' is-current' : ''; ?>" href="<?php echo esc_url( $item['url'] ); ?>"<?php echo $item['current'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $item['label'] ); ?></a>
		<?php endforeach; ?>
	</div>
	<a class="ltc-nav-account" href="<?php echo esc_url( $nav['account_url'] ); ?>">
		<?php echo Icons::render( $nav['logged_in'] ? 'user-round' : 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span><?php echo esc_html( $nav['account_label'] ); ?></span>
	</a>
</nav>
