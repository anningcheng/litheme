<?php
namespace Litheme\Modules\Dynamic;

trait PostQuery {
	protected static function source_fields(): array {
		static $options;
		if ($options===null) {
			$options = [];
			foreach (get_categories(['hide_empty'=>false]) as $cat) $options[$cat->term_id] = $cat->name;
		}
		return self::heading()+[
			'categories'=>self::field('文章分类','select-multi',[],['options'=>$options,'section'=>'数据来源']),
			'order'=>self::choice('排序',['date'=>'最新','comment_count'=>'热门评论','rand'=>'随机'],'date')+['section'=>'数据来源'],
			'number'=>self::number('显示数量',6,1,48,'篇')+['section'=>'数据来源'],
			'pagination'=>self::field('分页','toggle','0',['section'=>'数据来源'])
		];
	}

	public function assets(array $s): array {
		$assets = parent::assets($s);
		if ($s['layout']==='carousel') $assets['js'][] = 'lt-slider';
		return $assets;
	}

	private static function posts(array $s,string $id): array {
		$key = 'lt_page_'.$id;
		$page = $s['pagination'] && isset($_GET[$key]) ? min(10000,max(1,absint($_GET[$key]))) : 1;
		$query = new \WP_Query([
			'post_type'=>'post','post_status'=>'publish','ignore_sticky_posts'=>true,'has_password'=>false,
			'posts_per_page'=>$s['number'],'paged'=>$page,'no_found_rows'=>!$s['pagination'],
			'category__in'=>array_map('intval',$s['categories']),'orderby'=>$s['order'],'order'=>'DESC',
		]);
		$links = '';
		if ($s['pagination'] && $query->max_num_pages>1) {
			$base = str_replace('987654321','%#%',add_query_arg($key,987654321));
			$links = '<nav class="lt-pagination">'.paginate_links(['base'=>$base,'current'=>$page,'total'=>$query->max_num_pages]).'</nav>';
		}
		return [$query->posts,$links];
	}
}
