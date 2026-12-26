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
		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases/latest',
			array(
				'timeout' => 8,
				'headers' => array( 'Accept' => 'application/vnd.github+json' ),
			)
		);
		if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return $update;
		}
		$release = json_decode( wp_remote_retrieve_body( $response ), true );
		return self::from_release( is_array( $release ) ? $release : array() ) ?? $update;
	}

	/**
	 * Convert a GitHub release to WordPress update data.
	 *
	 * @param array $release Release returned by the GitHub API.
	 * @return array|null Null when the tag or the installable zip is missing.
	 */
	public static function from_release( array $release ): ?array {
		$tag = $release['tag_name'] ?? '';
		if ( ! is_string( $tag ) || ! preg_match( '/^v(\d+\.\d+\.\d+)$/', $tag, $match ) ) {
			return null;
		}
		$name    = 'litheme-' . $match[1] . '.zip';
		$package = self::URI . '/releases/download/' . $tag . '/' . $name;
		// Never fall back to GitHub's source zip: it is not an installable theme.
		$urls = array_column( (array) ( $release['assets'] ?? array() ), 'browser_download_url', 'name' );
		if ( ( $urls[ $name ] ?? '' ) !== $package ) {
			return null;
		}
		return array(
			'theme'   => self::DIR,
			'version' => $match[1],
			'url'     => self::URI . '/releases/tag/' . $tag,
			'package' => $package,
		);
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
