<?php
namespace Litheme\Core;

defined( 'ABSPATH' ) || exit;

final class Assets {

	public static function boot(): void {
		add_action('init',[self::class,'register_scripts']);
		add_action('wp_enqueue_scripts',[self::class,'enqueue_frontend'],20);
		add_filter('script_loader_tag',[self::class,'script_loader_tag'],10,2);
	}

	/** Changes with the file, so browsers never keep an outdated copy. */
	private static function version(string $file): string {
		return (string)filemtime(LITHEME_DIR.'/'.$file);
	}

	public static function register_scripts(): void {
		foreach (['tabs','lightbox','interactions','counter','countdown','typewriter','anchor','video','slider'] as $name) {
			wp_register_script('lt-'.$name,LITHEME_URI.'assets/js/modules/'.$name.'.js',[],LITHEME_VERSION,['strategy'=>'defer','in_footer'=>true]);
		}
		wp_register_script('lt-preview',LITHEME_URI.'assets/js/preview.js',[],self::version('assets/js/preview.js'),true);
	}

	public static function enqueue_frontend(): void {
		wp_enqueue_style('lt-base',LITHEME_URI.'assets/css/base.css',[],self::version('assets/css/base.css'));
		wp_enqueue_style('lt-chrome',LITHEME_URI.'assets/css/chrome.css',['lt-base'],self::version('assets/css/chrome.css'));
		wp_add_inline_style('lt-base',Settings::css());
		$id = get_queried_object_id();
		if (is_page() && get_page_template_slug($id)==='page-builder.php') {
			if (Settings::get('disable_block_css') === '1') {
				foreach (['wp-block-library','wp-block-library-theme','classic-theme-styles','global-styles'] as $handle) wp_dequeue_style($handle);
			}
			$assets = get_post_meta($id,'_lt_used_assets',true);
			$css = get_post_meta($id,'_lt_compiled_css',true);
			if (($assets['version'] ?? '') !== LITHEME_CACHE_VERSION) {
				$page = Renderer::compile(Tree::load($id));
				$assets = $page['assets'];
				$css = $page['css'];
			}
			if (!Preview::is_active() && $css) wp_add_inline_style('lt-base',$css);
		} elseif (is_singular() && Settings::get('post_img_lightbox') === '1') {
			wp_enqueue_script('lt-lightbox');
		}
		wp_enqueue_script('lt-core',LITHEME_URI.'assets/js/core.js',[],self::version('assets/js/core.js'),['strategy'=>'defer','in_footer'=>true]);
		$config = ['assets'=>LITHEME_URI.'assets/'];
		if (Preview::is_active() || in_array('lt-slider',$assets['js'] ?? [],true)) {
			$config['slider'] = LITHEME_URI.'assets/build/'.self::manifest_entry('src/slider.ts')['file'];
		}
		wp_localize_script('lt-core','LithemeFront',$config);
		foreach ($assets['js'] ?? [] as $handle) wp_enqueue_script($handle);
		if (is_singular() && comments_open() && get_option('thread_comments') && Settings::get('comments_open') === '1') wp_enqueue_script('comment-reply');
	}

	public static function script_loader_tag( string $tag, string $handle ): string {
		if ( 'lt-admin' === $handle ) {
			$updated = preg_replace(
				'/<script(?![^>]*\btype=)(?=[^>]*\bid=["\']lt-admin-js["\'])/i',
				'<script type="module"',
				$tag,
				1
			);
			if ( is_string( $updated ) ) {
				$tag = $updated;
			}
			return $tag;
		}

		return is_string( $tag ) ? $tag : '';
	}

	/**
	 * Read a Vite manifest entry.
	 *
	 * @param string $key Manifest source key, e.g. assets/src/admin/main.ts.
	 * @return array|null
	 */
	public static function manifest_entry( string $key ): ?array {
		$file = LITHEME_DIR . '/assets/build/.vite/manifest.json';
		if ( ! is_readable( $file ) ) {
			return null;
		}
		$manifest = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local build file.
		if ( ! is_array( $manifest ) || empty( $manifest[ $key ] ) || ! is_array( $manifest[ $key ] ) ) {
			return null;
		}
		return $manifest[ $key ];
	}

	/**
	 * Build script descriptors for the iframe preview loader.
	 *
	 * @param string[] $handles Registered handles.
	 * @return array<int,array{handle:string,src:string}>
	 */
	public static function script_descriptors( array $handles ): array {
		$registered = wp_scripts()->registered;
		$out        = array();
		foreach ( $handles as $handle ) {
			if ( empty( $registered[ $handle ] ) ) {
				continue;
			}
			$script = $registered[ $handle ];
			$src    = (string) $script->src;
			if ( '' === $src ) {
				continue;
			}
			if ( null !== $script->ver && '' !== $script->ver ) {
				$src = add_query_arg( 'ver', $script->ver, $src );
			}
			$out[] = array(
				'handle' => $handle,
				'src'    => $src,
			);
		}
		return $out;
	}
}
