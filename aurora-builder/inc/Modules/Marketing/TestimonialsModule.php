<?php
namespace Litheme\Modules\Marketing;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class TestimonialsModule extends AbstractModule {
	protected const ID = 'testimonials';
	protected const LABEL = '客户评价';
	protected const ICON = 'quote';

	protected function content(): array {
		return self::heading()+['items'=>self::repeat('评价',[
			'name'=>self::field('姓名'),'subtitle'=>self::field('职务'),'text'=>self::field('评价','textarea'),
			'avatar'=>self::field('头像','media',self::MEDIA),'rating'=>self::number('评分',5,1,5,'星')
		],[['name'=>'林女士','text'=>'现在团队可以自己更新网站内容了。']])];
	}

	protected function style(): array {
		return ['layout'=>self::choice('展示方式',['quote'=>'大引号','cards'=>'五星卡片'],'cards','visual-radio')]+self::align();
	}

	public function render(array $s, array $c, Renderer $r): string {
		$out = '';
		foreach ($s['items'] as $row) {
			$avatar = Media::img($row['avatar'],$row['name'],['size'=>'thumbnail']) ?: esc_html(wp_html_excerpt($row['name'],1));
			$mark = $s['layout']==='quote' ? '“' : str_repeat('★',$row['rating']);
			$out .= '<blockquote class="lt-card"><b>'.$mark.'</b><p>'.esc_html($row['text']).'</p><footer><span>'.$avatar.'</span>'.esc_html($row['name'].'  '.$row['subtitle']).'</footer></blockquote>';
		}
		return litheme_section_header($s).'<div class="lt-grid lt-quotes lt-quotes-'.$s['layout'].'">'.$out.'</div>';
	}
}
