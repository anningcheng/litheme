<?php
/**
 * 通过 GitHub Releases 一键更新主题。
 *
 * 对于带有 Update URI 头的主题，WordPress 会调用 update_themes_{hostname}
 * 并自行限制检查频率，因此这里不保留额外缓存。
 *
 * @package Litheme
 */

namespace Litheme\Core;

defined( 'ABSPATH' ) || exit;

final class Updater {

	private const REPO = 'anningcheng/litheme';
	private const URI  = 'https://github.com/' . self::REPO;
	// 发布 zip 包的顶层文件夹。WordPress 会安装到该文件夹中。
	private const DIR = 'aurora-builder';

	/**
	 * 注册更新检查。
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_filter( 'update_themes_github.com', array( self::class, 'check' ), 10, 3 );
	}

	/**
	 * 向 WordPress 提供最新发布版本，由 WordPress 比较版本号。
	 *
	 * @param array|false $update     先前回调找到的更新信息。
	 * @param array       $theme      主题头信息。
	 * @param string      $stylesheet 主题目录名。
	 * @return array|false
	 */
	public static function check( $update, $theme, $stylesheet ) {
		if ( self::URI !== ( $theme['UpdateURI'] ?? '' ) || self::DIR !== $stylesheet || self::is_linked( $stylesheet ) ) {
			return $update;
		}
		// 使用发布附件而不是 api.github.com：该 API 对每个 IP 每小时只允许
		// 60 次匿名请求，共享主机很快就会耗尽配额。
		$response = wp_remote_get( self::URI . '/releases/latest/download/update.json', array( 'timeout' => 8 ) );
		if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return $update;
		}
		$manifest = json_decode( wp_remote_retrieve_body( $response ), true );
		return self::from_manifest( is_array( $manifest ) ? $manifest : array() ) ?? $update;
	}

	/**
	 * 将 aurora-studio/scripts/pack-theme.mjs 生成的 update.json 转换为
	 * WordPress 更新数据。zip URL 在这里拼接，绝不从文件中读取。
	 *
	 * @param array $manifest 解码后的 update.json。
	 * @return array|null 当版本号缺失或格式错误时返回 null。
	 */
	public static function from_manifest( array $manifest ): ?array {
		$version = $manifest['version'] ?? '';
		if ( ! is_string( $version ) || ! preg_match( '/^\d+\.\d+\.\d+$/D', $version ) ) {
			return null;
		}
		$data = array(
			'theme'   => self::DIR,
			'version' => $version,
			'url'     => self::URI . '/releases/tag/v' . $version,
			'package' => self::URI . '/releases/download/v' . $version . '/litheme-' . $version . '.zip',
		);
		foreach ( array( 'requires', 'requires_php', 'tested' ) as $key ) {
			if ( is_string( $manifest[ $key ] ?? null ) ) {
				$data[ $key ] = $manifest[ $key ];
			}
		}
		return $data;
	}

	/**
	 * 判断主题文件夹是否是指向开发检出的链接。更新它会删除
	 * 链接背后的源文件。
	 *
	 * @param string $stylesheet 主题目录名。
	 * @return bool
	 */
	private static function is_linked( string $stylesheet ): bool {
		$root = realpath( get_theme_root( $stylesheet ) );
		$dir  = realpath( get_theme_root( $stylesheet ) . '/' . $stylesheet );
		return ! $root || ! $dir || $dir !== $root . DIRECTORY_SEPARATOR . $stylesheet;
	}
}
