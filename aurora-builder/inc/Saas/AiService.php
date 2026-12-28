<?php
namespace Litheme\Saas;

use InvalidArgumentException;
use Litheme\Core\ModuleRegistry;
use Litheme\Core\Tree;
use Litheme\Saas\Ai\Client;
use Litheme\Saas\Ai\Credits;
use Litheme\Saas\Ai\Fallback;
use Litheme\Support\Sanitizer;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * AI 原生页面生成器、区块文案改写器、设计令牌设计器与翻译器。
 *
 * 配置环境变量/选项后使用兼容 OpenAI 的结构化 JSON 接口
 * （支持 OpenAI、DeepSeek、Gemini 的 OpenAI 兼容接口、OpenRouter、Claude 代理），
 * 通过 Tree::validate() 在落地页作用域内对每次输出进行确定性校验，
 * 并在无密钥开发模式下平稳回退到结构化的行业内容合成器。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use InvalidArgumentException;
use Litheme\Commerce\Db;
use Litheme\Core\ModuleRegistry;
use Litheme\Core\Tree;
use Litheme\Support\Sanitizer;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class AiService {

	private const CORE_AI_MODULES = array(
		'section',
		'grid',
		'heading',
		'rich-text',
		'button-group',
		'image',
		'checklist',
		'feature-grid',
		'showcase-split',
		'process-steps',
		'stats-counter',
		'pricing',
		'testimonials',
		'accordion',
		'sticky-showcase',
		'popup-modal',
	);


	public static function boot(): void {
		// 通过 SaaS REST 路由调用。
	}

	public static function compact_catalog( string $scope = 'landing' ): array {
		$out = array();
		$ids = 'site' === $scope ? ModuleRegistry::ids( 'site' ) : self::CORE_AI_MODULES;
		foreach ( $ids as $id ) {
			$mod = ModuleRegistry::get( $id );
			if ( ! $mod || ! ModuleRegistry::allowed_in_scope( $id, $scope ) ) {
				continue;
			}
			$fields = array();
			foreach ( $mod->fields() as $key => $f ) {
				if ( in_array( $key, array( 'margin', 'padding', 'customClass', 'zIndex', 'hideOn', 'border', 'shadow' ), true ) ) {
					continue;
				}
				$desc = array( 'type' => $f['type'] ?? 'text' );
				if ( ! empty( $f['options'] ) && is_array( $f['options'] ) ) {
					$desc['options'] = array_keys( $f['options'] );
				}
				if ( ! empty( $f['itemFields'] ) && is_array( $f['itemFields'] ) ) {
					$desc['itemKeys'] = array_keys( $f['itemFields'] );
				}
				$fields[ $key ] = $desc;
			}
			$out[] = array(
				'id'          => $mod->id(),
				'label'       => $mod->label(),
				'isContainer' => ! empty( $mod->to_array()['isContainer'] ),
				'fields'      => $fields,
			);
		}
		return $out;
	}

	public static function generate_page(
		int $workspace_id,
		int $user_id,
		string $prompt,
		string $industry = 'SaaS',
		string $locale = 'zh-CN',
		string $tone = 'professional',
		int $landing_id = 0
	): array|WP_Error {
		$prompt = trim( sanitize_textarea_field( $prompt ) );
		if ( mb_strlen( $prompt ) < 4 ) {
			return new WP_Error( 'lt_invalid_prompt', '请至少输入 4 个字的产品或活动描述。', array( 'status' => 400 ) );
		}
		$cost = 3;
		$ok   = Credits::reserve_credits( $workspace_id, $cost );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$engine   = 'heuristic-demo';
		$model    = 'litheme-structured-v1';
		$usage    = array( 'prompt' => 0, 'completion' => 0 );
		$draft    = null;

		$api_key = Credits::api_key();
		if ( '' !== $api_key ) {
			$llm = self::call_llm_generate( $prompt, $industry, $locale, $tone );
			if ( ! is_wp_error( $llm ) ) {
				$draft  = $llm['data'];
				$engine = 'llm';
				$model  = $llm['model'];
				$usage  = $llm['usage'];
			}
		}

		if ( ! is_array( $draft ) || empty( $draft['modules'] ) ) {
			$draft = Fallback::synthesize_landing( $prompt, $industry, $locale, $tone );
		}

		// 在严格的落地页作用域内进行确定性校验（出错时回退）。
		try {
			$tree = Context::run(
				$workspace_id,
				true,
				static fn(): array => Tree::validate( $draft['modules'], false )
			);
		} catch ( InvalidArgumentException $e ) {
			$fallback = Fallback::synthesize_landing( $prompt, $industry, $locale, $tone );
			$tree     = Context::run(
				$workspace_id,
				true,
				static fn(): array => Tree::validate( $fallback['modules'], false )
			);
			$draft    = $fallback;
			$engine   = 'heuristic-fallback';
		}

		$tokens = array_merge( Landings::default_tokens(), is_array( $draft['tokens'] ?? null ) ? $draft['tokens'] : array() );
		$chrome = array_merge( Landings::default_chrome(), is_array( $draft['chrome'] ?? null ) ? $draft['chrome'] : array() );
		$title  = mb_substr( sanitize_text_field( (string) ( $draft['title'] ?? $prompt ) ), 0, 80 );

		Credits::log_ledger( $workspace_id, $user_id, $landing_id, 'generate_page', $model, $usage['prompt'], $usage['completion'], -$cost, 'ok' );
		$ws = Workspaces::get( $workspace_id );

		return array(
			'engine'           => $engine,
			'model'            => $model,
			'title'            => $title,
			'tokens'           => $tokens,
			'chrome'           => $chrome,
			'modules'          => $tree,
			'creditsRemaining' => $ws ? (int) $ws['aiCredits'] : 0,
		);
	}

	public static function rewrite_node(
		int $workspace_id,
		int $user_id,
		array $node,
		string $goal = 'more_conversion',
		string $locale = 'zh-CN',
		int $landing_id = 0
	): array|WP_Error {
		if ( empty( $node['id'] ) || empty( $node['type'] ) || ! is_array( $node['settings'] ?? null ) ) {
			return new WP_Error( 'lt_invalid_node', '无效的目标模块节点。', array( 'status' => 400 ) );
		}
		$cost = 1;
		$ok   = Credits::reserve_credits( $workspace_id, $cost );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$engine    = 'heuristic-demo';
		$model     = 'litheme-rewriter-v1';
		$usage     = array( 'prompt' => 0, 'completion' => 0 );
		$rewritten = null;

		if ( '' !== Credits::api_key() ) {
			$llm = Client::call_llm_json(
				'You are an expert conversion copywriter. Rewrite ONLY the human-readable text strings inside the given Litheme ModuleNode JSON to match the goal (' . $goal . ') in locale ' . $locale . '. Keep exact node id, type, structure, icons, links and styles unchanged. Return the updated ModuleNode JSON.',
				wp_json_encode( $node, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
			);
			if ( ! is_wp_error( $llm ) && ! empty( $llm['data']['type'] ) ) {
				$rewritten = $llm['data'];
				$engine    = 'llm';
				$model     = $llm['model'];
				$usage     = $llm['usage'];
			}
		}

		if ( ! is_array( $rewritten ) ) {
			$rewritten = Fallback::heuristic_rewrite( $node, $goal, $locale );
		}

		try {
			$validated = Context::run(
				$workspace_id,
				true,
				static fn(): array => Tree::validate( array( $rewritten ), false )
			);
			$final_node = $validated[0];
		} catch ( InvalidArgumentException $e ) {
			$final_node = Context::run(
				$workspace_id,
				true,
				static fn(): array => Tree::validate( array( Fallback::heuristic_rewrite( $node, $goal, $locale ) ), false )
			)[0];
		}

		Credits::log_ledger( $workspace_id, $user_id, $landing_id, 'rewrite_block', $model, $usage['prompt'], $usage['completion'], -$cost, 'ok' );
		$ws = Workspaces::get( $workspace_id );

		return array(
			'engine'           => $engine,
			'model'            => $model,
			'node'             => $final_node,
			'creditsRemaining' => $ws ? (int) $ws['aiCredits'] : 0,
		);
	}

	public static function generate_tokens(
		int $workspace_id,
		int $user_id,
		string $brand_desc,
		string $base_color = '',
		int $landing_id = 0
	): array|WP_Error {
		$cost = 1;
		$ok   = Credits::reserve_credits( $workspace_id, $cost );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$desc = strtolower( $brand_desc );
		$dark = str_contains( $desc, 'dark' ) || str_contains( $desc, '暗' ) || str_contains( $desc, '黑' ) || str_contains( $desc, '科技' ) || str_contains( $desc, 'ai' );

		$primary = Sanitizer::color( $base_color, '' );
		if ( '' === $primary ) {
			if ( str_contains( $desc, '绿' ) || str_contains( $desc, '外贸' ) || str_contains( $desc, '环保' ) || str_contains( $desc, 'health' ) ) {
				$primary = '#0f766e';
			} elseif ( str_contains( $desc, '紫' ) || str_contains( $desc, '创意' ) || str_contains( $desc, '课程' ) ) {
				$primary = '#7c3aed';
			} elseif ( str_contains( $desc, '红' ) || str_contains( $desc, '活动' ) || str_contains( $desc, '促销' ) ) {
				$primary = '#e11d48';
			} elseif ( str_contains( $desc, '奢' ) || str_contains( $desc, '咨询' ) || str_contains( $desc, 'luxury' ) ) {
				$primary = '#0f172a';
			} else {
				$primary = '#2563eb';
			}
		}

		$tokens = array_merge(
			Landings::default_tokens(),
			array(
				'colorMode'    => $dark ? 'dark' : 'light',
				'primary'      => $primary,
				'primaryHover' => $primary,
				'accent'       => $dark ? '#38bdf8' : '#0ea5e9',
				'canvas'       => $dark ? '#090d16' : '#ffffff',
				'ink'          => $dark ? '#f8fafc' : '#0f172a',
				'fontStyle'    => ( str_contains( $desc, '杂志' ) || str_contains( $desc, '咨询' ) || str_contains( $desc, 'editorial' ) ) ? 'editorial' : 'sans',
				'radiusM'      => ( str_contains( $desc, '硬朗' ) || str_contains( $desc, '工业' ) ) ? '4px' : '10px',
				'radiusL'      => ( str_contains( $desc, '圆润' ) || str_contains( $desc, '柔和' ) ) ? '20px' : '14px',
			)
		);

		Credits::log_ledger( $workspace_id, $user_id, $landing_id, 'design_tokens', 'litheme-tokens-v1', 0, 0, -$cost, 'ok' );
		$ws = Workspaces::get( $workspace_id );

		return array(
			'tokens'           => $tokens,
			'css'              => Landings::compile_tokens_css( $tokens ),
			'onPrimary'        => Landings::contrast_color( $primary ),
			'creditsRemaining' => $ws ? (int) $ws['aiCredits'] : 0,
		);
	}

	public static function translate_landing(
		int $workspace_id,
		int $user_id,
		int $landing_id,
		string $target_locale
	): array|WP_Error {
		global $wpdb;
		$target_locale = trim( $target_locale );
		if ( ! preg_match( '/^[a-z]{2}(?:-[A-Z]{2})?$/', $target_locale ) ) {
			return new WP_Error( 'lt_invalid_locale', '无效的目标语言代码（如 en-US、ja-JP）。', array( 'status' => 400 ) );
		}
		$landing = Landings::get( $landing_id, $workspace_id );
		if ( ! $landing || empty( $landing['primaryPostId'] ) ) {
			return new WP_Error( 'lt_landing_not_found', '落地页不存在。', array( 'status' => 404 ) );
		}

		$cost = 2;
		$ok   = Credits::reserve_credits( $workspace_id, $cost );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$source_tree = Context::run(
			$workspace_id,
			true,
			static fn(): array => Tree::load( (int) $landing['primaryPostId'] )
		);

		$translated_tree = null;
		$engine          = 'heuristic-demo';
		$model           = 'litheme-translator-v1';

		if ( '' !== Credits::api_key() ) {
			$llm = Client::call_llm_json(
				'Translate all user-visible text fields in this Litheme module tree JSON into locale ' . $target_locale . '. Preserve exact IDs, module types, URLs, icons and non-text settings. Return JSON: {"modules":[...]}.',
				wp_json_encode( array( 'modules' => $source_tree ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
			);
			if ( ! is_wp_error( $llm ) && is_array( $llm['data']['modules'] ?? null ) ) {
				$translated_tree = $llm['data']['modules'];
				$engine          = 'llm';
				$model           = $llm['model'];
			}
		}

		if ( ! is_array( $translated_tree ) ) {
			$translated_tree = Fallback::heuristic_translate_tree( $source_tree, $target_locale );
		}

		try {
			$clean_tree = Context::run(
				$workspace_id,
				true,
				static fn(): array => Tree::validate( $translated_tree, false )
			);
		} catch ( InvalidArgumentException $e ) {
			$clean_tree = $source_tree;
		}

		// 创建或更新语言区域变体 'A'
		$variants_tbl = Config::table( 'variants' );
		$existing     = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$variants_tbl} WHERE landing_id = %d AND locale = %s AND variant_key = 'A' LIMIT 1",
				$landing_id,
				$target_locale
			)
		);

		if ( $existing ) {
			$target_post_id = (int) $existing->wp_post_id;
		} else {
			$target_post_id = (int) wp_insert_post(
				array(
					'post_type'   => Config::CPT_LANDING,
					'post_status' => 'publish',
					'post_title'  => $landing['name'] . ' (' . $target_locale . ')',
					'post_author' => $user_id,
				),
				true
			);
			$now = Config::now();
			$wpdb->insert(
				$variants_tbl,
				array(
					'landing_id'     => $landing_id,
					'wp_post_id'     => $target_post_id,
					'locale'         => $target_locale,
					'variant_key'    => 'A',
					'label'          => $target_locale . ' 翻译版',
					'traffic_weight' => 100,
					'is_control'     => 1,
					'status'         => 'active',
					'created_at'     => $now,
					'updated_at'     => $now,
				),
				array( '%d', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
			);
			update_post_meta( $target_post_id, Landings::META_WORKSPACE, $workspace_id );
			update_post_meta( $target_post_id, Landings::META_LANDING, $landing_id );
			update_post_meta( $target_post_id, Landings::META_VARIANT, 'A' );
			update_post_meta( $target_post_id, Tree::REVISION_KEY, 1 );
		}

		Context::run(
			$workspace_id,
			true,
			static function () use ( $target_post_id, $clean_tree ): void {
				Tree::save( $target_post_id, $clean_tree );
			}
		);

		Credits::log_ledger( $workspace_id, $user_id, $landing_id, 'translate', $model, 0, 0, -$cost, 'ok' );
		$ws = Workspaces::get( $workspace_id );

		return array(
			'engine'           => $engine,
			'locale'           => $target_locale,
			'wpPostId'         => $target_post_id,
			'previewUrl'       => Landings::preview_url( $target_post_id ),
			'landing'          => Landings::get( $landing_id, $workspace_id ),
			'creditsRemaining' => $ws ? (int) $ws['aiCredits'] : 0,
		);
	}

	public static function call_structured_json( string $system, string $user ): array|WP_Error {
		if ( '' === Credits::api_key() ) {
			return new WP_Error( 'lt_ai_not_configured', '尚未配置 AI 接口密钥。' );
		}
		return Client::call_llm_json( $system, $user );
	}

	public static function generate_site_page( int $post_id, int $user_id, string $prompt, string $industry = 'website', string $locale = 'zh-CN', string $tone = 'professional' ): array|WP_Error {
		$prompt = trim( sanitize_textarea_field( $prompt ) );
		if ( mb_strlen( $prompt ) < 4 ) {
			return new WP_Error( 'lt_invalid_prompt', '请至少输入 4 个字的产品或活动描述。', array( 'status' => 400 ) );
		}
		$engine = 'heuristic-demo';
		$model  = 'litheme-structured-v1';
		$usage  = array( 'prompt' => 0, 'completion' => 0 );
		$draft  = null;
		if ( '' !== Credits::api_key() ) {
			$llm = self::call_llm_generate( $prompt, $industry, $locale, $tone, 'site' );
			if ( ! is_wp_error( $llm ) ) {
				$draft  = $llm['data'];
				$engine = 'llm';
				$model  = $llm['model'];
				$usage  = $llm['usage'];
			}
		}
		if ( ! is_array( $draft ) || empty( $draft['modules'] ) ) {
			$draft = Fallback::synthesize_landing( $prompt, $industry, $locale, $tone );
		}
		try {
			$tree = Context::run( 0, false, static fn(): array => Tree::validate( $draft['modules'], false ) );
		} catch ( InvalidArgumentException $e ) {
			$fallback = Fallback::synthesize_landing( $prompt, $industry, $locale, $tone );
			try {
				$tree = Context::run( 0, false, static fn(): array => Tree::validate( $fallback['modules'], false ) );
			} catch ( InvalidArgumentException $error ) {
				return new WP_Error( 'lt_ai_generate_failed', $error->getMessage(), array( 'status' => 422 ) );
			}
			$draft  = $fallback;
			$engine = 'heuristic-fallback';
		}
		$title = mb_substr( sanitize_text_field( (string) ( $draft['title'] ?? $prompt ) ), 0, 80 );
		return array( 'engine' => $engine, 'model' => $model, 'title' => $title, 'modules' => $tree );
	}

	public static function rewrite_site_node( int $post_id, int $user_id, array $node, string $goal = 'more_conversion', string $locale = 'zh-CN' ): array|WP_Error {
		if ( empty( $node['id'] ) || empty( $node['type'] ) || ! is_array( $node['settings'] ?? null ) ) {
			return new WP_Error( 'lt_invalid_node', '无效的目标模块节点。', array( 'status' => 400 ) );
		}
		$engine    = 'heuristic-demo';
		$model     = 'litheme-rewriter-v1';
		$usage     = array( 'prompt' => 0, 'completion' => 0 );
		$rewritten = null;
		if ( '' !== Credits::api_key() ) {
			$llm = Client::call_llm_json(
				'You are an expert conversion copywriter. Rewrite ONLY the human-readable text strings inside the given Litheme ModuleNode JSON to match the goal (' . $goal . ') in locale ' . $locale . '. Keep exact node id, type, structure, icons, links and styles unchanged. Return the updated ModuleNode JSON.',
				wp_json_encode( $node, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
			);
			if ( ! is_wp_error( $llm ) && ! empty( $llm['data']['type'] ) ) {
				$rewritten = $llm['data'];
				$engine    = 'llm';
				$model     = $llm['model'];
				$usage     = $llm['usage'];
			}
		}
		if ( ! is_array( $rewritten ) ) {
			$rewritten = Fallback::heuristic_rewrite( $node, $goal, $locale );
		}
		try {
			$validated = Context::run( 0, false, static fn(): array => Tree::validate( array( $rewritten ), false ) );
			$final_node = $validated[0];
		} catch ( InvalidArgumentException $e ) {
			try {
				$final_node = Context::run( 0, false, static fn(): array => Tree::validate( array( Fallback::heuristic_rewrite( $node, $goal, $locale ) ), false ) )[0];
			} catch ( InvalidArgumentException $error ) {
				return new WP_Error( 'lt_ai_rewrite_failed', $error->getMessage(), array( 'status' => 422 ) );
			}
		}
		return array( 'engine' => $engine, 'model' => $model, 'node' => $final_node );
	}

	private static function call_llm_generate( string $prompt, string $industry, string $locale, string $tone, string $scope = 'landing' ): array|WP_Error {
		$architect = 'site' === $scope ? 'corporate website page' : 'flagship landing page';
		$system = 'You are a ' . $architect . ' architect. Return strictly valid JSON with keys: '
			. 'title (string), tokens (primary, primaryHover, accent, colorMode, fontStyle), '
			. 'chrome (headerMode, brandName, ctaLabel, ctaUrl, stickyCtaEnabled, stickyCtaText, stickyCtaLabel), '
			. 'and modules (array of valid Litheme ModuleNode objects using ONLY types in the catalog).';
		$user   = wp_json_encode(
			array(
				'prompt'   => $prompt,
				'industry' => $industry,
				'locale'   => $locale,
				'tone'     => $tone,
				'catalog'  => self::compact_catalog( $scope ),
			),
			JSON_UNESCAPED_UNICODE
		);
		return Client::call_llm_json( $system, (string) $user );
	}

	public static function ledger( int $workspace_id, int $limit = 30 ): array {
		return Credits::ledger( $workspace_id, $limit );
	}

	public static function configured(): bool {
		return Credits::configured();
	}

	public static function monthly_balance( object $workspace, array $tier ): array {
		return Credits::monthly_balance( $workspace, $tier );
	}
}
