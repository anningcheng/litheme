<?php
use Litheme\Core\{Docs,Settings};
use Litheme\Support\Icons;

defined( 'ABSPATH' ) || exit;

$lt_roots = Docs::children();
if ( ! $lt_roots && ! empty( $args['search_in_banner'] ) ) return;
$lt_showcase = Settings::get( 'visual_style' ) === 'showcase';
$lt_current = is_singular( Docs::TYPE ) ? get_queried_object_id() : 0;
$lt_tree = static function ( array $docs, int $parent = 0 ) use ( &$lt_tree, $lt_current, $lt_showcase ): void {
	?>
	<ul <?php if ( $lt_showcase && $parent ) echo 'id="lt-doc-branch-' . $parent . '"'; ?>>
		<?php foreach ( $docs as $lt_doc ) : ?>
			<?php
			$lt_children = Docs::children( $lt_doc->ID );
			$lt_title = get_the_title( $lt_doc ) ?: '无标题文档';
			?>
			<li>
				<a href="<?php echo esc_url( get_permalink( $lt_doc ) ); ?>" <?php if ( $lt_doc->ID === $lt_current ) echo 'aria-current="page"'; ?>>
					<?php echo Icons::render( $lt_children ? 'book' : 'file-text' ); ?>
					<span><?php echo esc_html( $lt_title ); ?></span>
				</a>
				<?php if ( $lt_showcase && $lt_children ) : ?>
					<button type="button" aria-label="<?php echo esc_attr( $lt_title . '的子目录' ); ?>" aria-controls="lt-doc-branch-<?php echo (int) $lt_doc->ID; ?>" hidden><?php echo Icons::render( 'chevron-down' ); ?></button>
				<?php endif; ?>
				<?php if ( $lt_children ) $lt_tree( $lt_children, $lt_doc->ID ); ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php
};
?>
<aside class="lt-doc-sidebar">
	<?php if ( empty( $args['search_in_banner'] ) ) echo Docs::search_form( get_search_query( false ) ); ?>
	<?php if ( $lt_roots ) : ?>
		<details class="lt-doc-tree">
			<summary><?php echo Icons::render( 'list-tree' ); ?>文档目录<?php echo Icons::render( 'chevron-down' ); ?></summary>
			<nav aria-label="文档目录">
				<a href="<?php echo esc_url( get_post_type_archive_link( Docs::TYPE ) ); ?>" <?php if ( ! $lt_current && get_search_query( false ) === '' ) echo 'aria-current="page"'; ?>>
					<?php echo Icons::render( 'library' ); ?>全部文档
				</a>
				<?php $lt_tree( $lt_roots ); ?>
			</nav>
		</details>
	<?php endif; ?>
</aside>
