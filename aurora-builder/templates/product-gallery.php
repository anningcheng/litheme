<?php
use Litheme\Support\{Icons,Media};

defined( 'ABSPATH' ) || exit;

$lt_images = [];
foreach ( $args['images'] as $lt_id ) {
	$lt_url = $lt_id ? Media::url( $lt_id ) : '';
	if ( $lt_url ) $lt_images[] = [ 'id' => $lt_id, 'url' => $lt_url ];
}
?>
<div class="lt-product-gallery" role="group" aria-label="产品相册">
	<div class="lt-product-stage">
		<?php if ( ! $lt_images ) : ?>
			<?php echo Icons::render( 'package' ); ?>
		<?php endif; ?>
		<?php foreach ( $lt_images as $lt_index => $lt_image ) : ?>
			<a href="<?php echo esc_url( $lt_image['url'] ); ?>" data-lt-lightbox aria-label="放大第 <?php echo $lt_index + 1; ?> 张产品图" <?php if ( $lt_index ) echo 'hidden'; ?>>
				<?php echo litheme_image( $lt_image['id'], '', [ 'size' => 'large', 'loading' => $lt_index ? 'lazy' : 'eager' ] ); ?>
				<?php echo Icons::render( 'zoom-in' ); ?>
			</a>
		<?php endforeach; ?>
	</div>
	<?php if ( count( $lt_images ) > 1 ) : ?>
		<div class="lt-product-thumbs">
			<?php foreach ( $lt_images as $lt_index => $lt_image ) : ?>
				<a href="<?php echo esc_url( $lt_image['url'] ); ?>" aria-label="查看第 <?php echo $lt_index + 1; ?> 张产品图" <?php if ( ! $lt_index ) echo 'aria-current="true"'; ?>>
					<?php echo litheme_image( $lt_image['id'], '', [ 'size' => 'product-small' ] ); ?>
				</a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
