<?php
/**
 * One-click theme updates from GitHub Releases.
 *
 * WordPress calls update_themes_{hostname} for themes with an Update URI header
 * and throttles the checks itself, so no extra cache is kept here.
 *
 * @package Litheme
 */

namespace Litheme\Core;

defined( 'ABSPATH' ) || exit;

final class Updater {

	private const REPO = 'anningcheng/litheme';
	private const URI  = 'https://github.com/' . self::REPO;
	// Top-level folder of the release zip. WordPress installs into this folder.
	private const DIR = 'aurora-builder';

	/**
	 * Register the update check.
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_filter( 'update_themes_github.com', array( self::class, 'check' ), 10, 3 );
	}

	/**
	 * Supply the latest release to WordPress, which compares the versions.
	 *
	 * @param array|false $update     Update found by an earlier callback.
	 * @param array       $theme      Theme headers.
	 * @param string      $stylesheet Theme directory name.
	 * @return array|false
	 */
	public static function check( $update, $theme, $stylesheet ) {
		if ( self::URI !== ( $theme['UpdateURI'] ?? '' ) || self::DIR !== $stylesheet || self::is_linked( $stylesheet ) ) {
			return $update;
		}
		// A release asset, not api.github.com: the API allows only 60 anonymous
		// requests per hour and IP, which shared hosts use up quickly.
		$response = wp_remote_get( self::URI . '/releases/latest/download/update.json', array( 'timeout' => 8 ) );
		if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return $update;
		}
		$manifest = json_decode( wp_remote_retrieve_body( $response ), true );
		return self::from_manifest( is_array( $manifest ) ? $manifest : array() ) ?? $update;
	}

	/**
	 * Convert the update.json written by aurora-studio/scripts/pack-theme.mjs to
	 * WordPress update data. The zip URL is built here, never read from the file.
	 *
	 * @param array $manifest Decoded update.json.
	 * @return array|null Null when the version is missing or malformed.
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
	 * Whether the theme folder is a link to a development checkout. Updating it
	 * would delete the source files behind the link.
	 *
	 * @param string $stylesheet Theme directory name.
	 * @return bool
	 */
	private static function is_linked( string $stylesheet ): bool {
		$root = realpath( get_theme_root( $stylesheet ) );
		$dir  = realpath( get_theme_root( $stylesheet ) . '/' . $stylesheet );
		return ! $root || ! $dir || $dir !== $root . DIRECTORY_SEPARATOR . $stylesheet;
	}
}
