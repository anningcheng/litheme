<?php
namespace Litheme\Modules\Dynamic;

use Litheme\Core\Products;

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
			'categoryFilter'=>self::field('分类切换与总数','toggle','0',[
				'section'=>'数据来源','description'=>'访客可切换已选的多个分类。未指定分类时，列出有内容的分类。'
			]),
			'number'=>self::number('显示数量',6,1,48,'篇')+['section'=>'数据来源'],
			'pagination'=>self::field('分页','toggle','0',['section'=>'数据来源'])
		];
	}

	private static function category_name(int $id, string $taxonomy, int $selected): string {
		$terms = $taxonomy === 'category' ? get_the_category($id) : get_the_terms($id,$taxonomy);
		if (!is_array($terms) || !$terms) return '';
		$names = array_column($terms,'name','term_id');
		return $names[$selected] ?? reset($names);
	}

	private static function category_tabs(array $s,string $id,array $categories,bool $products): array {
		if (empty($s['categoryFilter']) || count($categories) === 1) return ['',0];
		$terms = get_categories([
			'taxonomy'=>$products ? Products::TAXONOMY : 'category',
			'include'=>$categories,'hide_empty'=>!$categories,
			// Product tax_query includes children, whereas category__in matches direct assignments.
			'hierarchical'=>$products,
		]);
		$options = array_column($terms,'name','term_id');
		if (!$options) return ['',0];
		$key = 'lt_cat_'.$id;
		$requested = $_GET[$key] ?? '';
		$active = is_string($requested) && isset($options[$requested]) ? (int)$requested : 0;
		$tabs = '<nav class="lt-feed-categories" aria-label="'.esc_attr(($s['title'] ?: static::LABEL).'分类').'">';
		foreach ([0=>'全部']+$options as $term=>$label) {
			$url = add_query_arg(['lt_page_'.$id=>false,$key=>$term ?: false]).'#lt-node-'.$id;
			$tabs .= '<a href="'.esc_url($url).'"'.($term === $active ? ' aria-current="true"' : '').'>'.esc_html($label).'</a>';
		}
		return [$tabs.'</nav>',$active];
	}

	private static function posts(array $s,string $id): array {
		$products = ($s['source'] ?? 'post') === 'product';
		$categories = array_map('intval',$products ? $s['productCategories'] : $s['categories']);
		$filter = !empty($s['categoryFilter']);
		$key = 'lt_page_'.$id;
		$page = $s['pagination'] && is_string($_GET[$key] ?? null) ? min(10000,max(1,absint($_GET[$key]))) : 1;
		[$tabs,$active] = self::category_tabs($s,$id,$categories,$products);
		if ($active) $categories = [$active];
		if ($products) {
			$source = ['post_type'=>Products::TYPE,'orderby'=>$s['productOrder']==='menu_order' ? ['menu_order'=>'ASC','date'=>'DESC','ID'=>'DESC'] : $s['productOrder']];
			if ($categories) $source['tax_query'] = [['taxonomy'=>Products::TAXONOMY,'terms'=>$categories]];
		} else {
			$source = ['post_type'=>'post','category__in'=>$categories,'orderby'=>$s['order'],'order'=>'DESC'];
		}
		$args = $source + [
			'post_status'=>'publish','ignore_sticky_posts'=>true,'has_password'=>false,
			'posts_per_page'=>$s['number'],'paged'=>$page,'no_found_rows'=>!$s['pagination'] && !$filter,
		];
		$query = new \WP_Query($args);
		// An old page link can fall outside a category after content is unpublished.
		if ($page > 1 && !$query->posts) {
			$args['paged'] = $page = 1;
			$query = new \WP_Query($args);
		}
		$links = '';
		if ($s['pagination'] && $query->max_num_pages>1) {
			$base = str_replace($key.'=987654321',$key.'=%#%',add_query_arg($key,987654321));
			$links = '<nav class="lt-pagination">'.paginate_links(['base'=>$base,'current'=>$page,'total'=>$query->max_num_pages,'add_fragment'=>'#lt-node-'.$id]).'</nav>';
		}
		if ($filter) {
			$more = litheme_more_link($s['more']);
			$s['more'] = self::LINK;
			$unit = static::ID === 'product-showcase' ? '款' : '篇';
			$total = '<span class="lt-feed-total" role="status">共 <b>'.(int)$query->found_posts.'</b> '.$unit.'</span>';
			$header = '<div class="lt-feed-head">'.litheme_section_header($s).$tabs.$total.$more.'</div>';
		} else {
			$header = litheme_section_header($s);
		}
		return [$query->posts,$links,$header,$active];
	}
}
