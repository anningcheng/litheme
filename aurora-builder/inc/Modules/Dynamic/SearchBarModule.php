<?php
namespace Litheme\Modules\Dynamic;

use Litheme\Core\{AbstractModule,PostFilters,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class SearchBarModule extends AbstractModule {
	protected const ID = 'search-bar';
	protected const LABEL = '站内搜索';
	protected const ICON = 'search';

	protected function content(): array {
		return ['placeholder'=>self::field('输入提示','text','输入关键词搜索'),'button'=>self::field('按钮文字','text','搜索')];
	}

	protected function style(): array {
		return self::surface();
	}

	public function render(array $s, array $c, Renderer $r): string {
		return '<form role="search" class="lt-search" action="'.esc_url(home_url('/')).'" method="get">'.
			'<select name="lt_scope" class="lt-search-scope" aria-label="搜索范围">'.PostFilters::type_options().'</select>'.
			'<input name="s" type="search" required maxlength="100" aria-label="关键词" placeholder="'.esc_attr($s['placeholder']).'">'.
			'<button type="submit" class="lt-btn">'.Icons::render('search').esc_html($s['button']).'</button></form>';
	}
}
