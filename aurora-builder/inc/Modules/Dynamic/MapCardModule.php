<?php
namespace Litheme\Modules\Dynamic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class MapCardModule extends AbstractModule {
	protected const ID = 'map-card';
	protected const LABEL = '地图与地址卡片';
	protected const ICON = 'map-pin';

	protected function content(): array {
		return [
			'title'=>self::field('门店名称','text','联系我们'),'address'=>self::field('详细地址'),
			'provider'=>self::choice('地图服务',['amap'=>'高德','baidu'=>'百度','static'=>'静态图片'],'amap'),
			'embed'=>self::field('地图嵌入网址','upload','',['description'=>'仅支持高德或百度官方 HTTPS 地图页面']),
			'image'=>self::field('静态地图','media',self::MEDIA),
			'link'=>self::field('自定义导航链接','link',self::LINK)
		];
	}

	protected function style(): array {
		return self::surface();
	}

	public function render(array $s, array $c, Renderer $r): string {
		$q = rawurlencode($s['address']);
		$link = $s['link'];
		$provider = $s['provider'];
		$html = Media::img($s['image'],$s['address']);
		if ($provider !== 'static') {
			$amap = $provider==='amap';
			if (!$link['url'] && $q) $link = ['url'=>$amap ? 'https://uri.amap.com/search?keyword='.$q : 'https://map.baidu.com/search/'.$q,'newTab'=>true];
			$host = wp_parse_url($s['embed'],PHP_URL_HOST);
			if (str_starts_with($s['embed'],'https://') && in_array($host,$amap ? ['www.amap.com','uri.amap.com','m.amap.com','ditu.amap.com'] : ['map.baidu.com','api.map.baidu.com'],true)) {
				$html = '<iframe loading="lazy" title="门店地图" referrerpolicy="no-referrer" sandbox="allow-scripts allow-same-origin" src="'.esc_url($s['embed']).'"></iframe>';
			}
		}
		return '<div class="lt-map">'.$html.'<address><h3>'.esc_html($s['title']).'</h3><p>'.Icons::render('map-pin').esc_html($s['address']).'</p>'.litheme_more_link($link,'打开导航').'</address></div>';
	}
}
