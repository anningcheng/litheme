<?php
use Litheme\Core\{Products,Settings};

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div class="container breadcrumb-wrap"><?php litheme_breadcrumb(); ?></div>
<main class="container wrap">
	<?php while ( have_posts() ) : the_post(); ?>
		<?php if ( post_password_required() ) : ?>
			<h1 class="entry-title"><?php the_title(); ?></h1>
			<?php the_content(); ?>
		<?php else : ?>
			<?php
			$lt_product = Products::data( get_the_ID() );
			$lt_showcase = Settings::get( 'visual_style' ) === 'showcase';
			$lt_terms = wp_get_post_terms( get_the_ID(), Products::TAXONOMY );
			$lt_images = array_unique( [ get_post_thumbnail_id(), ...$lt_product['gallery'] ] );
			?>
			<article class="lt-product">
				<div class="lt-product-overview">
					<?php get_template_part( 'templates/product-gallery', null, [ 'images' => $lt_images ] ); ?>
					<div class="lt-product-info">
						<?php if ( $lt_terms && ! is_wp_error( $lt_terms ) ) : ?>
							<nav class="lt-product-categories" aria-label="所属产品分类">
								<?php foreach ( $lt_terms as $lt_term ) : ?>
									<?php $lt_link = get_term_link( $lt_term ); if ( is_wp_error( $lt_link ) ) continue; ?>
									<a href="<?php echo esc_url( $lt_link ); ?>"><?php echo esc_html( $lt_term->name ); ?></a>
								<?php endforeach; ?>
							</nav>
						<?php endif; ?>
						<h1><?php the_title(); ?></h1>
						<?php if ( get_post()->post_excerpt !== '' ) : ?>
							<div class="lt-product-summary"><?php the_excerpt(); ?></div>
						<?php endif; ?>
						<p class="lt-product-price"><?php echo esc_html( $lt_product['price'] !== '' ? '¥' . $lt_product['price'] : '价格面议' ); ?></p>
						<?php if ( $lt_product['sku'] !== '' || $lt_product['specs'] ) : ?>
							<?php if ( $lt_showcase ) : ?><h2 class="lt-spec-title">产品参数</h2><?php endif; ?>
							<dl class="lt-product-specs" aria-label="产品参数">
								<?php if ( $lt_product['sku'] !== '' ) : ?>
									<dt>型号</dt><dd><?php echo esc_html( $lt_product['sku'] ); ?></dd>
								<?php endif; ?>
								<?php foreach ( $lt_product['specs'] as $lt_spec ) : ?>
									<dt><?php echo esc_html( $lt_spec['name'] ); ?></dt><dd><?php echo esc_html( $lt_spec['value'] ); ?></dd>
								<?php endforeach; ?>
							</dl>
						<?php endif; ?>
						<?php get_template_part( 'templates/product-inquiry' ); ?>
					</div>
				</div>
				<?php if ( trim( get_post()->post_content ) !== '' ) : ?>
					<section class="lt-product-description">
						<h2>产品介绍</h2>
						<div class="entry-content"><?php the_content(); ?></div>
						<?php litheme_pagination(); ?>
					</section>
				<?php endif; ?>
			</article>
		<?php endif; ?>
	<?php endwhile; ?>
</main>
<?php get_footer(); ?>
