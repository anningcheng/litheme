<?php
namespace Litheme\Modules\Dynamic;

use Litheme\Core\{AbstractModule,Docs,Renderer};
use Litheme\Support\Icons;

final class DocCenterModule extends AbstractModule {
	protected const ID = 'doc-center';
	protected const LABEL = '文档中心';
	protected const ICON = 'book-open';

	protected function content(): array {
		return [
			'title' => self::field( '区块标题', 'text', '文档中心' ),
			'subtitle' => self::field( '副标题' ),
			'search' => self::field( '显示文档搜索', 'toggle', '1' ),
			'order' => self::choice( '展示内容', [ 'sections' => '顶级文档', 'recent' => '最近更新' ], 'sections' ),
			'number' => self::number( '显示数量', 6, 1, 24, '篇' ),
		];
	}

	protected function style(): array {
		return self::columns() + self::align();
	}

	public function render( array $s, array $c, Renderer $r ): string {
		$sections = $s['order'] === 'sections';
		$query = [
			'post_type' => Docs::TYPE, 'post_status' => 'publish', 'has_password' => false,
			'numberposts' => $s['number'], 'suppress_filters' => false,
			'orderby' => $sections ? Docs::ORDER : [ 'modified' => 'DESC', 'ID' => 'DESC' ],
		];
		if ( $sections ) $query['post_parent'] = 0;
		$docs = get_posts( $query );
		$html = litheme_section_header( $s );
		if ( $s['search'] ) $html .= Docs::search_form();
		$html .= '<div class="lt-grid">';
		foreach ( $docs as $doc ) {
			$html .= '<a href="' . esc_url( get_permalink( $doc ) ) . '"' . litheme_link_target() . '>' .
				Icons::render( $sections ? 'book' : 'file-text' ) . '<span>' . esc_html( get_the_title( $doc ) ?: '无标题文档' ) . '</span>' . Icons::render( 'chevron-right' ) . '</a>';
		}
		if ( ! $docs ) $html .= '<p>暂时没有公开文档。</p>';
		return $html . '</div><a class="lt-more-link" href="' . esc_url( get_post_type_archive_link( Docs::TYPE ) ) . '">全部文档' . Icons::render( 'arrow-right' ) . '</a>';
	}
}
