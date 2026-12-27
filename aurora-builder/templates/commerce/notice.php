<?php
/**
 * Generic commerce notice (errors, missing pages, service unavailable).
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Commerce\Storefront;
use Litheme\Support\Icons;

$ctx  = Storefront::context();
$tone = in_array( $ctx['tone'], [ 'error', 'warn', 'info', 'success' ], true ) ? $ctx['tone'] : 'error';
$icon = 'success' === $tone ? 'circle-check' : ( in_array( $tone, [ 'error', 'warn' ], true ) ? 'circle-alert' : 'info' );
get_header();
?>
<div class="lt-commerce lt-commerce--notice">
	<div class="container ltc-narrow">
		<section class="ltc-panel ltc-notice-card ltc-notice-card--<?php echo esc_attr( $tone ); ?>">
			<span class="ltc-notice-icon"><?php echo Icons::render( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<span class="ltc-eyebrow"><?php echo esc_html( $ctx['eyebrow'] ); ?></span>
			<h1><?php echo esc_html( $ctx['title'] ); ?></h1>
			<p class="ltc-lead"><?php echo esc_html( $ctx['message'] ); ?></p>
			<?php if ( ! empty( $ctx['hint'] ) ) : ?>
				<p class="ltc-fine"><?php echo esc_html( $ctx['hint'] ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $ctx['actions'] ) ) : ?>
				<div class="ltc-actions">
					<?php foreach ( $ctx['actions'] as $action ) : ?>
						<a class="ltc-btn<?php echo empty( $action['primary'] ) ? ' ltc-btn--ghost' : ''; ?>" href="<?php echo esc_url( $action['url'] ); ?>"><?php echo esc_html( $action['label'] ); ?></a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>
	</div>
</div>
<?php get_footer(); ?>
