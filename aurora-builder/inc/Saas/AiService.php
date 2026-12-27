<?php
/**
 * AI-Native Landing Page Generator, Block Rewriter, Token Designer & Translator (Slice 4).
 *
 * Uses OpenAI-compatible Structured JSON endpoints when configured via env/options
 * (supports OpenAI, DeepSeek, Gemini OpenAI-compat, OpenRouter, Claude proxy),
 * validates every output deterministically via Tree::validate() in landing scope,
 * and falls back cleanly to a structured industry synthesizer in zero-key dev mode.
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
		// Invoked via SaaS REST routes.
	}

	/**
	 * Compact LLM-friendly module catalog derived dynamically from ModuleRegistry.
	 *
	 * @return array<int,array>
	 */
	public static function compact_catalog(): array {
		$out = array();
		foreach ( self::CORE_AI_MODULES as $id ) {
			$mod = ModuleRegistry::get( $id );
			if ( ! $mod || ! ModuleRegistry::allowed_in_scope( $id, 'landing' ) ) {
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

	/**
	 * Generate a full multi-section native editable landing page from a prompt.
	 *
	 * @return array|WP_Error
	 */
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
		$ok   = self::reserve_credits( $workspace_id, $cost );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$engine   = 'heuristic-demo';
		$model    = 'litheme-structured-v1';
		$usage    = array( 'prompt' => 0, 'completion' => 0 );
		$draft    = null;

		$api_key = self::api_key();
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
			$draft = self::synthesize_landing( $prompt, $industry, $locale, $tone );
		}

		// Deterministic validation in strict landing scope (with fallback on error).
		try {
			$tree = Context::run(
				$workspace_id,
				true,
				static fn(): array => Tree::validate( $draft['modules'], false )
			);
		} catch ( InvalidArgumentException $e ) {
			$fallback = self::synthesize_landing( $prompt, $industry, $locale, $tone );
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

		self::log_ledger( $workspace_id, $user_id, $landing_id, 'generate_page', $model, $usage['prompt'], $usage['completion'], -$cost, 'ok' );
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

	/**
	 * Rewrite copy inside one selected ModuleNode for higher conversion or A/B variants.
	 *
	 * @return array|WP_Error
	 */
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
		$ok   = self::reserve_credits( $workspace_id, $cost );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$engine    = 'heuristic-demo';
		$model     = 'litheme-rewriter-v1';
		$usage     = array( 'prompt' => 0, 'completion' => 0 );
		$rewritten = null;

		if ( '' !== self::api_key() ) {
			$llm = self::call_llm_json(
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
			$rewritten = self::heuristic_rewrite( $node, $goal, $locale );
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
				static fn(): array => Tree::validate( array( self::heuristic_rewrite( $node, $goal, $locale ) ), false )
			)[0];
		}

		self::log_ledger( $workspace_id, $user_id, $landing_id, 'rewrite_block', $model, $usage['prompt'], $usage['completion'], -$cost, 'ok' );
		$ws = Workspaces::get( $workspace_id );

		return array(
			'engine'           => $engine,
			'model'            => $model,
			'node'             => $final_node,
			'creditsRemaining' => $ws ? (int) $ws['aiCredits'] : 0,
		);
	}

	/**
	 * Generate WCAG-checked Design Tokens from brand prompt or seed color.
	 *
	 * @return array|WP_Error
	 */
	public static function generate_tokens(
		int $workspace_id,
		int $user_id,
		string $brand_desc,
		string $base_color = '',
		int $landing_id = 0
	): array|WP_Error {
		$cost = 1;
		$ok   = self::reserve_credits( $workspace_id, $cost );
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

		self::log_ledger( $workspace_id, $user_id, $landing_id, 'design_tokens', 'litheme-tokens-v1', 0, 0, -$cost, 'ok' );
		$ws = Workspaces::get( $workspace_id );

		return array(
			'tokens'           => $tokens,
			'css'              => Landings::compile_tokens_css( $tokens ),
			'onPrimary'        => Landings::contrast_color( $primary ),
			'creditsRemaining' => $ws ? (int) $ws['aiCredits'] : 0,
		);
	}

	/**
	 * Translate a landing page into a target locale and materialize a new locale variant.
	 *
	 * @return array|WP_Error
	 */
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
		$ok   = self::reserve_credits( $workspace_id, $cost );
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

		if ( '' !== self::api_key() ) {
			$llm = self::call_llm_json(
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
			$translated_tree = self::heuristic_translate_tree( $source_tree, $target_locale );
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

		// Create or update locale variant 'A'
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

		self::log_ledger( $workspace_id, $user_id, $landing_id, 'translate', $model, 0, 0, -$cost, 'ok' );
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

	/**
	 * @return array<int,array>
	 */
	public static function ledger( int $workspace_id, int $limit = 30 ): array {
		global $wpdb;
		$tbl  = Config::table( 'ai_ledger' );
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$tbl} WHERE workspace_id = %d ORDER BY id DESC LIMIT %d", $workspace_id, max( 1, min( 100, $limit ) ) )
		);
		$out  = array();
		foreach ( $rows ?: array() as $r ) {
			$out[] = array(
				'id'           => (int) $r->id,
				'action'       => (string) $r->action,
				'model'        => (string) $r->model,
				'creditsDelta' => (int) $r->credits_delta,
				'orderId'      => (int) ( $r->order_id ?? 0 ),
				'status'       => (string) $r->status,
				'createdAt'    => (string) $r->created_at,
			);
		}
		return $out;
	}

	public static function configured(): bool {
		return '' !== self::api_key();
	}

	/**
	 * Reusable structured JSON LLM caller for generation, rewriting, translation and moderation.
	 *
	 * @return array{model:string,data:array,usage:array{prompt:int,completion:int}}|WP_Error
	 */
	public static function call_structured_json( string $system, string $user ): array|WP_Error {
		if ( '' === self::api_key() ) {
			return new WP_Error( 'lt_ai_not_configured', '尚未配置 AI 接口密钥。' );
		}
		return self::call_llm_json( $system, $user );
	}

	private static function api_key(): string {
		$from_settings = trim( (string) \Litheme\Core\Settings::get( 'saas_ai_api_key', '' ) );
		if ( '' !== $from_settings ) {
			return $from_settings;
		}
		$env = getenv( 'LITHEME_AI_API_KEY' );
		if ( is_string( $env ) && '' !== trim( $env ) ) {
			return trim( $env );
		}
		return trim( (string) get_option( 'lt_saas_ai_api_key', '' ) );
	}

	/** Reads project the same monthly grant that the next locked balance change persists. */
	public static function monthly_balance( object $workspace, array $tier ): array {
		$month   = gmdate( 'Y-m' );
		$monthly = max( 0, (int) $tier['monthlyAiCredits'] );
		$prior   = (string) $workspace->ai_month;
		$granted = (int) $workspace->ai_month_quota;
		$pack    = (int) $workspace->ai_pack_balance;
		$total   = (int) $workspace->ai_credits_balance;

		// v1.7 stored the monthly grant marker in an option. Never reissue an already used grant.
		if ( '' === $prior && get_option( 'lt_saas_ai_month_' . $workspace->id ) === $month ) {
			$prior   = $month;
			$granted = match ( $tier['tierCode'] ) {
				'admin' => 9999,
				'vip'   => 300,
				default => Config::default_ai_credits(),
			};
		}
		if ( $prior !== $month ) {
			$total   = $pack + $monthly;
			$granted = $monthly;
		} elseif ( $monthly > $granted ) {
			// An upgrade grants only the difference. Switching back and forth cannot refill credits.
			$total  += $monthly - $granted;
			$granted = $monthly;
		}
		return array(
			'ai_month'           => $month,
			'ai_month_quota'     => $granted,
			'ai_pack_balance'    => max( $pack, min( 0, $total ) ),
			'ai_credits_balance' => $total,
		);
	}

	private static function reserve_credits( int $workspace_id, int $cost ): true|WP_Error {
		global $wpdb;
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		$tbl  = Config::table( 'workspaces' );
		$tier = QuotaGuard::tier_for_workspace( $workspace_id );
		try {
			return Db::tx(
				static function () use ( $wpdb, $tbl, $workspace_id, $tier, $cost ) {
					$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE id = %d FOR UPDATE", $workspace_id ) );
					if ( ! $row ) {
						throw new \RuntimeException( '读取工作空间失败。' );
					}
					$fields = self::monthly_balance( $row, $tier );
					$enough = $fields['ai_credits_balance'] >= $cost;
					if ( $enough ) {
						// Consume expiring credits first, then the purchased balance.
						$fields['ai_credits_balance'] -= $cost;
						$fields['ai_pack_balance']     = min( $fields['ai_pack_balance'], $fields['ai_credits_balance'] );
					}
					$fields['updated_at'] = Config::now();
					if ( false === $wpdb->update( $tbl, $fields, array( 'id' => $workspace_id ) ) ) {
						throw new \RuntimeException( '更新 AI 点数失败。' );
					}
					return $enough ? true : new WP_Error( 'lt_insufficient_ai_credits', 'AI 点数不足，可购买加油包、升级会员或等待下月刷新。', array( 'status' => 403 ) );
				}
			);
		} catch ( \RuntimeException $e ) {
			return new WP_Error( 'lt_db_error', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	private static function log_ledger(
		int $workspace_id,
		int $user_id,
		int $landing_id,
		string $action,
		string $model,
		int $prompt_tokens,
		int $completion_tokens,
		int $credits_delta,
		string $status,
		string $error_code = ''
	): void {
		global $wpdb;
		$wpdb->insert(
			Config::table( 'ai_ledger' ),
			array(
				'workspace_id'      => $workspace_id,
				'user_id'           => $user_id,
				'landing_id'        => $landing_id,
				'action'            => $action,
				'model'             => $model,
				'prompt_tokens'     => $prompt_tokens,
				'completion_tokens' => $completion_tokens,
				'credits_delta'     => $credits_delta,
				'status'            => $status,
				'error_code'        => $error_code,
				'created_at'        => Config::now(),
			),
			array( '%d', '%d', '%d', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s' )
		);
	}

	private static function call_llm_generate( string $prompt, string $industry, string $locale, string $tone ): array|WP_Error {
		$system = 'You are a flagship landing page architect. Return strictly valid JSON with keys: '
			. 'title (string), tokens (primary, primaryHover, accent, colorMode, fontStyle), '
			. 'chrome (headerMode, brandName, ctaLabel, ctaUrl, stickyCtaEnabled, stickyCtaText, stickyCtaLabel), '
			. 'and modules (array of valid Litheme ModuleNode objects using ONLY types in the catalog).';
		$user   = wp_json_encode(
			array(
				'prompt'   => $prompt,
				'industry' => $industry,
				'locale'   => $locale,
				'tone'     => $tone,
				'catalog'  => self::compact_catalog(),
			),
			JSON_UNESCAPED_UNICODE
		);
		return self::call_llm_json( $system, (string) $user );
	}

	private static function call_llm_json( string $system, string $user ): array|WP_Error {
		$base_setting  = trim( (string) \Litheme\Core\Settings::get( 'saas_ai_base_url', '' ) );
		$model_setting = trim( (string) \Litheme\Core\Settings::get( 'saas_ai_model', '' ) );
		$base  = rtrim( (string) ( $base_setting ?: getenv( 'LITHEME_AI_BASE_URL' ) ?: get_option( 'lt_saas_ai_base_url', 'https://api.openai.com/v1' ) ), '/' );
		$model = (string) ( $model_setting ?: getenv( 'LITHEME_AI_MODEL' ) ?: get_option( 'lt_saas_ai_model', 'gpt-4o-mini' ) );
		$resp  = wp_remote_post(
			$base . '/chat/completions',
			array(
				'timeout' => 35,
				'headers' => array(
					'Authorization' => 'Bearer ' . self::api_key(),
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'           => $model,
						'temperature'     => 0.7,
						'response_format' => array( 'type' => 'json_object' ),
						'messages'        => array(
							array( 'role' => 'system', 'content' => $system ),
							array( 'role' => 'user', 'content' => $user ),
						),
					)
				),
			)
		);
		if ( is_wp_error( $resp ) || 200 !== wp_remote_retrieve_response_code( $resp ) ) {
			return new WP_Error( 'lt_ai_upstream_error', 'AI 模型服务暂时不可用。' );
		}
		$body    = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		$content = (string) ( $body['choices'][0]['message']['content'] ?? '' );
		$data    = json_decode( $content, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'lt_ai_parse_error', 'AI 返回结构无法解析。' );
		}
		return array(
			'model' => $model,
			'data'  => $data,
			'usage' => array(
				'prompt'     => (int) ( $body['usage']['prompt_tokens'] ?? 0 ),
				'completion' => (int) ( $body['usage']['completion_tokens'] ?? 0 ),
			),
		);
	}

	/**
	 * High-craft deterministic multi-section landing page synthesizer for instant
	 * zero-config generation and LLM failure fallback.
	 */
	private static function synthesize_landing( string $prompt, string $industry, string $locale, string $tone ): array {
		$en      = str_starts_with( strtolower( $locale ), 'en' );
		$uid     = substr( bin2hex( random_bytes( 3 ) ), 0, 5 );
		$center  = array( 'pc' => 'center', 'tablet' => 'center', 'mobile' => 'center' );
		$short   = mb_substr( $prompt, 0, 42 );
		$pad_big = array(
			'pc'     => array( 'top' => 96, 'right' => 0, 'bottom' => 96, 'left' => 0, 'unit' => 'px', 'linked' => false ),
			'tablet' => array( 'top' => 72, 'right' => 0, 'bottom' => 72, 'left' => 0, 'unit' => 'px', 'linked' => false ),
			'mobile' => array( 'top' => 52, 'right' => 0, 'bottom' => 52, 'left' => 0, 'unit' => 'px', 'linked' => false ),
		);
		$pad_std = array(
			'pc'     => array( 'top' => 76, 'right' => 0, 'bottom' => 76, 'left' => 0, 'unit' => 'px', 'linked' => false ),
			'tablet' => array( 'top' => 56, 'right' => 0, 'bottom' => 56, 'left' => 0, 'unit' => 'px', 'linked' => false ),
			'mobile' => array( 'top' => 40, 'right' => 0, 'bottom' => 40, 'left' => 0, 'unit' => 'px', 'linked' => false ),
		);

		$palette_map = array(
			'b2b'      => array( '#0f766e', '#115e59', '#042f2e' ),
			'commerce' => array( '#7c3aed', '#6d28d9', '#1e1b4b' ),
			'event'    => array( '#e11d48', '#be123c', '#2a0814' ),
			'agency'   => array( '#0f172a', '#334155', '#090d16' ),
		);
		$pal = $palette_map[ strtolower( $industry ) ] ?? array( '#2563eb', '#1d4ed8', '#071325' );

		return array(
			'title'   => $short,
			'tokens'  => array_merge(
				Landings::default_tokens(),
				array(
					'primary'      => $pal[0],
					'primaryHover' => $pal[1],
					'colorMode'    => 'bold' === $tone ? 'dark' : 'light',
				)
			),
			'chrome'  => array_merge(
				Landings::default_chrome(),
				array(
					'headerMode'       => 'minimal',
					'brandName'        => mb_substr( $short, 0, 20 ),
					'ctaLabel'         => $en ? 'Get Started' : '立即开始',
					'ctaUrl'           => '#pricing',
					'stickyCtaEnabled' => true,
					'stickyCtaText'    => $en ? 'Launch faster with ' . $short : $short . ' · 立即开启增长体验',
					'stickyCtaLabel'   => $en ? 'Start Free' : '免费试用',
					'stickyCtaUrl'     => '#pricing',
				)
			),
			'modules' => array(
				array(
					'id'       => "ai_{$uid}_hero",
					'type'     => 'section',
					'settings' => array(
						'background' => array( 'mode' => 'gradient', 'color' => $pal[2], 'from' => $pal[2], 'to' => $pal[0], 'angle' => 145 ),
						'padding'    => $pad_big,
						'modules'    => array(
							array(
								'id'       => "ai_{$uid}_h1",
								'type'     => 'heading',
								'settings' => array(
									'title'         => $short,
									'subtitle'      => $en
										? 'Built for high-converting teams: launch, capture qualified leads, and scale globally in minutes.'
										: '围绕「' . $short . '」打造的高转化全链路方案，让每一位访客 3 秒看懂核心价值并立即行动。',
									'tag'           => 'h1',
									'align'         => $center,
									'textColor'     => '#ffffff',
									'subtitleColor' => '#e2e8f0',
									'fontSize'      => array( 'pc' => 52, 'tablet' => 40, 'mobile' => 30 ),
								),
							),
							array(
								'id'       => "ai_{$uid}_btns",
								'type'     => 'button-group',
								'settings' => array(
									'align' => $center,
									'items' => array(
										array( 'title' => $en ? 'Start Free Trial' : '立即免费体验', 'link' => array( 'url' => '#pricing', 'newTab' => false, 'nofollow' => false ), 'variant' => 'fill' ),
										array( 'title' => $en ? 'See How It Works' : '查看核心能力', 'link' => array( 'url' => '#features', 'newTab' => false, 'nofollow' => false ), 'textColor' => '#ffffff', 'variant' => 'outline' ),
									),
								),
							),
						),
					),
				),
				array(
					'id'       => "ai_{$uid}_feat_sec",
					'type'     => 'section',
					'settings' => array(
						'anchor'     => 'features',
						'background' => '#ffffff',
						'padding'    => $pad_std,
						'modules'    => array(
							array(
								'id'       => "ai_{$uid}_feat",
								'type'     => 'feature-grid',
								'settings' => array(
									'title'   => $en ? 'Why Teams Switch to Us' : '核心价值与差异化优势',
									'align'   => $center,
									'columns' => array( 'pc' => '3', 'tablet' => '2', 'mobile' => '1' ),
									'items'   => $en
										? array(
											array( 'title' => '10x Faster Launch', 'desc' => 'Go from brief to live page in minutes without engineering bottlenecks.', 'icon' => 'zap' ),
											array( 'title' => 'Conversion First', 'desc' => 'Structured hero, social proof, sticky showcase, and high-intent CTAs.', 'icon' => 'target' ),
											array( 'title' => 'Global Edge Speed', 'desc' => 'Static HTML delivery under 300ms for higher ROAS on every click.', 'icon' => 'globe' ),
										)
										: array(
											array( 'title' => '极速交付上线', 'desc' => '跳过繁琐研发周期，数分钟内从想法直接变成高颜值线上增长页。', 'icon' => 'zap' ),
											array( 'title' => '全链路转化设计', 'desc' => '首屏钩子、场景拆解、客户背书与定价对比环环相扣。', 'icon' => 'target' ),
											array( 'title' => '全球极速打开', 'desc' => '纯静态轻量化编译，广告投流点击毫秒直达不流失。', 'icon' => 'globe' ),
										),
								),
							),
						),
					),
				),
				array(
					'id'       => "ai_{$uid}_sticky_sec",
					'type'     => 'section',
					'settings' => array(
						'background' => '#f8fafc',
						'padding'    => $pad_std,
						'modules'    => array(
							array(
								'id'       => "ai_{$uid}_sticky",
								'type'     => 'sticky-showcase',
								'settings' => array(
									'title'    => $en ? 'Built Around Real Workflows' : '一步步拆解落地效果',
									'subtitle' => $en ? 'Every touchpoint engineered for clarity and trust' : '清晰直观的场景化呈现，打消客户决策顾虑',
								),
							),
						),
					),
				),
				array(
					'id'       => "ai_{$uid}_price_sec",
					'type'     => 'section',
					'settings' => array(
						'anchor'     => 'pricing',
						'background' => '#ffffff',
						'padding'    => $pad_std,
						'modules'    => array(
							array(
								'id'       => "ai_{$uid}_price",
								'type'     => 'pricing',
								'settings' => array( 'title' => $en ? 'Simple, Predictable Pricing' : '清晰透明的方案定价', 'align' => $center ),
							),
						),
					),
				),
				array(
					'id'       => "ai_{$uid}_faq_sec",
					'type'     => 'section',
					'settings' => array(
						'background' => '#f8fafc',
						'padding'    => $pad_std,
						'modules'    => array(
							array(
								'id'       => "ai_{$uid}_faq",
								'type'     => 'accordion',
								'settings' => array(
									'title' => $en ? 'Frequently Asked Questions' : '常见问题解答',
									'items' => $en
										? array(
											array( 'title' => 'How quickly can we get started?', 'text' => 'You can launch your first production page in under 5 minutes with zero setup.' ),
											array( 'title' => 'Can we cancel or upgrade anytime?', 'text' => 'Yes, plans are flexible with instant self-serve upgrades and no lock-in.' ),
										)
										: array(
											array( 'title' => '上线需要多久？', 'text' => '选择模板或由 AI 生成后，5 分钟即可完成修改并发布至线上。' ),
											array( 'title' => '后续可以随时调整内容或升级方案吗？', 'text' => '支持随时可视化修改并一键发布，历史版本可秒级回滚。' ),
										),
								),
							),
						),
					),
				),
			),
		);
	}

	private static function heuristic_rewrite( array $node, string $goal, string $locale ): array {
		$en     = str_starts_with( strtolower( $locale ), 'en' );
		$prefix = match ( $goal ) {
			'more_concise' => '',
			'more_trust'   => $en ? 'Trusted by Industry Leaders · ' : '行业领先团队信赖 · ',
			'ab_variant'   => $en ? 'New: ' : '限时升级：',
			default        => $en ? 'Boost Results Now — ' : '立即提升转化：',
		};
		$s = $node['settings'];
		if ( ! empty( $s['title'] ) && is_string( $s['title'] ) ) {
			$clean      = preg_replace( '/^(立即提升转化：|行业领先团队信赖 · |限时升级：|Boost Results Now — |Trusted by Industry Leaders · |New: )/u', '', $s['title'] );
			$s['title'] = 'more_concise' === $goal ? mb_substr( (string) $clean, 0, 22 ) : $prefix . $clean;
		}
		if ( ! empty( $s['subtitle'] ) && is_string( $s['subtitle'] ) && 'more_conversion' === $goal ) {
			$s['subtitle'] = rtrim( $s['subtitle'], '。.' ) . ( $en ? ' — Start free today with zero risk.' : '—— 零门槛立即体验，3 分钟见证转化提升。' );
		}
		$node['settings'] = $s;
		return $node;
	}

	private static function heuristic_translate_tree( array $nodes, string $target_locale ): array {
		$tag  = '[' . $target_locale . '] ';
		$walk = static function ( array $list ) use ( &$walk, $tag ): array {
			foreach ( $list as &$node ) {
				if ( ! is_array( $node['settings'] ?? null ) ) {
					continue;
				}
				foreach ( array( 'title', 'subtitle', 'text', 'description', 'buttonLabel', 'ctaLabel' ) as $k ) {
					if ( isset( $node['settings'][ $k ] ) && is_string( $node['settings'][ $k ] ) && '' !== trim( $node['settings'][ $k ] ) && ! str_starts_with( $node['settings'][ $k ], '[' ) ) {
						$node['settings'][ $k ] = $tag . $node['settings'][ $k ];
					}
				}
				if ( is_array( $node['settings']['modules'] ?? null ) ) {
					$node['settings']['modules'] = $walk( $node['settings']['modules'] );
				}
				if ( is_array( $node['settings']['grids'] ?? null ) ) {
					foreach ( $node['settings']['grids'] as &$col ) {
						if ( is_array( $col ) ) {
							$col = $walk( $col );
						}
					}
				}
				if ( is_array( $node['settings']['tabs'] ?? null ) ) {
					foreach ( $node['settings']['tabs'] as &$panel ) {
						if ( is_array( $panel ) ) {
							$panel = $walk( $panel );
						}
					}
				}
			}
			return $list;
		};
		return $walk( $nodes );
	}
}
