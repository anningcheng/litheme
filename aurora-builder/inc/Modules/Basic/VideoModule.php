<?php
namespace Litheme\Modules\Basic;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class VideoModule extends AbstractModule {
	protected const ID = 'video';
	protected const LABEL = '视频播放器';
	protected const ICON = 'video';

	private static function hls(string $url): bool { return (bool)preg_match('/\.m3u8(?:[?#]|$)/i',$url); }
	private static function embed(string $url): string {
		$host = strtolower((string)wp_parse_url($url,PHP_URL_HOST));
		$path = (string)wp_parse_url($url,PHP_URL_PATH);
		parse_str((string)wp_parse_url($url,PHP_URL_QUERY),$query);
		if (in_array($host,['youtube.com','www.youtube.com','m.youtube.com','youtu.be'],true)) {
			$v = $query['v'] ?? basename($path);
			if (is_string($v) && preg_match('/^[\w-]{11}$/D',$v)) return 'https://www.youtube-nocookie.com/embed/'.$v;
		}
		if (in_array($host,['www.bilibili.com','bilibili.com','m.bilibili.com'],true) && preg_match('~/video/(BV\w+)~',$path,$m)) return 'https://player.bilibili.com/player.html?autoplay=0&bvid='.$m[1];
		if ($host==='v.qq.com' && preg_match('~/(\w+)\.html$~',$path,$m)) return 'https://v.qq.com/txp/iframe/player.html?vid='.$m[1];
		return '';
	}

	public function assets(array $s): array {
		$a = parent::assets($s);
		if (self::hls($s['url']) || self::embed($s['url'])) $a['js'][] = 'lt-video';
		return $a;
	}

	protected function content(): array {
		return [
			'url'=>self::field('视频地址','upload','',['description'=>'支持 MP4、HLS、哔哩哔哩、腾讯视频和 YouTube']),
			'poster'=>self::field('封面图','media',self::MEDIA),
			'title'=>self::field('视频标题','text','视频')
		];
	}

	protected function style(): array {
		return ['ratio'=>self::field('宽高比','ratio','16:9')];
	}

	public function render(array $s, array $c, Renderer $r): string {
		$url = $s['url'];
		if (!$url) return '';
		$embed = self::embed($url);
		$poster = esc_url(Media::url($s['poster']));
		$ratio = str_replace(':','/',$s['ratio']);
		if ($embed) {
			$video = '<iframe title="'.esc_attr($s['title']).'" loading="lazy" src="'.esc_url($embed).'" allowfullscreen></iframe>';
			if ($poster) $video = '<button type="button" data-lt-play="'.esc_url($embed).'"><img src="'.$poster.'" alt="'.esc_attr($s['title']).'">'.Icons::render('play').'</button>';
		} else {
			$attr = self::hls($url) ? 'data-lt-hls' : 'src';
			$video = '<video controls playsinline preload="metadata" poster="'.$poster.'" '.$attr.'="'.esc_url($url).'"></video>';
		}
		return '<div class="lt-video" style="aspect-ratio:'.$ratio.'">'.$video.'</div>';
	}
}
