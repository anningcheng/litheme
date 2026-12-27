<?php
/**
 * Default post loop card (Module style, used by archives & default-posts module).
 *
 * @package Litheme
 */

use Litheme\Core\Settings;
use Litheme\Support\Icons;

defined( 'ABSPATH' ) || exit;

$lt_showcase = Settings::get( 'visual_style' ) === 'showcase';
$lt_compact = $lt_showcase && litheme_current_view() === 'list';
$lt_post = get_post_type() === 'post';

?>
<li class="post-item">
	<?php if ( ! $lt_compact && has_post_thumbnail() ) : ?>
		<div class="item-img">
			<a href="<?php the_permalink(); ?>" title="<?php echo esc_attr( get_the_title() ); ?>"<?php echo litheme_link_target(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
				<?php the_post_thumbnail( 'default', array( 'loading' => 'lazy', 'decoding' => 'async' ) ); ?>
			</a>
		</div>
	<?php endif; ?>
	<div class="item-content">
		<h2 class="item-title">
			<a href="<?php the_permalink(); ?>"<?php echo litheme_link_target(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
				<?php the_title(); ?>
			</a>
		</h2>
		<?php if ( ! $lt_compact ) : ?>
			<div class="item-excerpt"><?php the_excerpt(); ?></div>
		<?php endif; ?>
		<div class="item-meta">
			<?php if ( is_search() ) : ?>
				<span class="lt-result-type"><?php echo esc_html( get_post_type_object( get_post_type() )->labels->singular_name ); ?></span>
			<?php endif; ?>
			<?php if ( $lt_showcase ) : ?>
				<?php if ( $lt_post && get_the_category() ) : ?>
					<span><?php echo Icons::render( 'folder-open' ); ?> <?php the_category( '、' ); ?></span>
				<?php endif; ?>
				<time datetime="<?php echo esc_attr( get_post_time( 'c' ) ); ?>"><?php echo Icons::render( 'calendar' ); ?> <?php the_time( get_option( 'date_format' ) ); ?></time>
				<?php if ( $lt_post && ! $lt_compact && ! post_password_required() && Settings::get( 'comments_open' ) === '1' && get_comments_number() ) : ?>
					<a class="lt-comment-count" href="<?php echo esc_url( get_permalink() . '#comments' ); ?>"<?php echo litheme_link_target(); ?>><?php echo Icons::render( 'message-circle' ); ?> <?php echo esc_html( number_format_i18n( get_comments_number() ) ); ?> 条评论</a>
				<?php endif; ?>
			<?php else : ?>
				<?php the_category( ', ' ); ?>
				<span class="item-meta-li date"<?php echo ! $lt_post ? ' style="margin-left:0;"' : ''; ?>><?php the_time( get_option( 'date_format' ) ); ?></span>
			<?php endif; ?>
		</div>
	</div>
</li>
