<?php
/**
 * Curated Landing Page Template Library (Slice 2).
 *
 * Stores platform & custom full-page templates in `lt_s_templates` and ships
 * 6 curated flagship industry landing templates ready for 1-click cloning.
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Templates {

	public static function boot(): void {
		if ( ! Config::enabled() ) {
			return;
		}
		add_action( 'init', array( self::class, 'maybe_seed' ), 15 );
	}

	/**
	 * Seed the 6 built-in curated templates once table exists and is empty.
	 */
	public static function maybe_seed(): void {
		global $wpdb;
		if ( ! Installer::ready() ) {
			return;
		}
		$table = Config::table( 'templates' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return;
		}
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		if ( $count > 0 ) {
			return;
		}
		self::seed_defaults();
	}

	public static function seed_defaults(): void {
		global $wpdb;
		$table = Config::table( 'templates' );
		$now   = Config::now();
		foreach ( self::builtin_catalog() as $i => $tpl ) {
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s LIMIT 1", $tpl['slug'] ) );
			if ( $exists ) {
				continue;
			}
			$wpdb->insert(
				$table,
				array(
					'slug'        => $tpl['slug'],
					'title'       => $tpl['title'],
					'summary'     => $tpl['summary'],
					'category'    => $tpl['category'],
					'industry'    => $tpl['industry'],
					'locale'      => $tpl['locale'],
					'tier'        => $tpl['tier'],
					'cover_url'   => '',
					'demo_url'    => '',
					'tree_json'   => wp_json_encode( $tpl['modules'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
					'tokens_json' => wp_json_encode( $tpl['tokens'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
					'chrome_json' => wp_json_encode( $tpl['chrome'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
					'tags_json'   => wp_json_encode( $tpl['tags'], JSON_UNESCAPED_UNICODE ),
					'uses_count'  => 0,
					'status'      => 'active',
					'sort_order'  => $i + 1,
					'created_at'  => $now,
				),
				array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s' )
			);
		}
	}

	/**
	 * List active templates with optional category/search filters.
	 *
	 * @return array<int,array>
	 */
	public static function list_all( string $category = '', string $search = '' ): array {
		global $wpdb;
		self::maybe_seed();
		$table  = Config::table( 'templates' );
		$where  = array( "status = 'active'" );
		$params = array();

		if ( '' !== $category && 'all' !== $category ) {
			$where[]  = 'category = %s';
			$params[] = sanitize_key( $category );
		}
		$search = trim( $search );
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(title LIKE %s OR summary LIKE %s OR industry LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$sql  = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY sort_order ASC, id ASC';
		$rows = $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_results( $sql );
		return array_map( array( self::class, 'format' ), $rows ?: array() );
	}

	public static function get( int $id ): ?array {
		global $wpdb;
		if ( $id <= 0 ) {
			return null;
		}
		$table = Config::table( 'templates' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND status = 'active' LIMIT 1", $id ) );
		return $row ? self::format( $row, true ) : null;
	}

	/**
	 * Clone a template into a workspace as a new editable landing page.
	 *
	 * @return array|WP_Error
	 */
	public static function clone_to_workspace( int $template_id, int $workspace_id, int $user_id, string $custom_name = '' ): array|WP_Error {
		global $wpdb;
		$tpl = self::get( $template_id );
		if ( ! $tpl ) {
			return new WP_Error( 'lt_template_not_found', '模板不存在或已下架。', array( 'status' => 404 ) );
		}
		$name = trim( sanitize_text_field( $custom_name ) );
		if ( '' === $name ) {
			$name = $tpl['title'];
		}

		$created = Landings::create(
			$workspace_id,
			$user_id,
			array(
				'name'    => $name,
				'slug'    => $tpl['slug'] . '-' . substr( bin2hex( random_bytes( 3 ) ), 0, 6 ),
				'locale'  => $tpl['locale'],
				'modules' => $tpl['modules'],
			)
		);
		if ( is_wp_error( $created ) ) {
			return $created;
		}

		$updated = Landings::update(
			$workspace_id,
			(int) $created['id'],
			array(
				'tokens' => $tpl['tokens'],
				'chrome' => $tpl['chrome'],
				'seo'    => array(
					'title'       => $name,
					'description' => $tpl['summary'],
					'ogImage'     => '',
					'noindex'     => false,
				),
			)
		);

		$table = Config::table( 'templates' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET uses_count = uses_count + 1 WHERE id = %d", $template_id ) );

		return is_wp_error( $updated ) ? $created : $updated;
	}

	private static function format( object $row, bool $include_tree = false ): array {
		$tokens = json_decode( (string) ( $row->tokens_json ?? '{}' ), true );
		$chrome = json_decode( (string) ( $row->chrome_json ?? '{}' ), true );
		$tags   = json_decode( (string) ( $row->tags_json ?? '[]' ), true );
		$dto    = array(
			'id'        => (int) $row->id,
			'slug'      => (string) $row->slug,
			'title'     => (string) $row->title,
			'summary'   => (string) $row->summary,
			'category'  => (string) $row->category,
			'industry'  => (string) $row->industry,
			'locale'    => (string) $row->locale,
			'tier'      => (string) $row->tier,
			'usesCount' => (int) $row->uses_count,
			'tags'      => is_array( $tags ) ? $tags : array(),
			'tokens'    => is_array( $tokens ) ? $tokens : Landings::default_tokens(),
			'chrome'    => is_array( $chrome ) ? $chrome : Landings::default_chrome(),
		);
		if ( $include_tree ) {
			$tree           = json_decode( (string) ( $row->tree_json ?? '[]' ), true );
			$dto['modules'] = is_array( $tree ) ? $tree : array();
		}
		return $dto;
	}

	private static function pad( int $pc = 76, int $tab = 56, int $mob = 40 ): array {
		return array(
			'pc'     => array( 'top' => $pc, 'right' => 0, 'bottom' => $pc, 'left' => 0, 'unit' => 'px', 'linked' => false ),
			'tablet' => array( 'top' => $tab, 'right' => 0, 'bottom' => $tab, 'left' => 0, 'unit' => 'px', 'linked' => false ),
			'mobile' => array( 'top' => $mob, 'right' => 0, 'bottom' => $mob, 'left' => 0, 'unit' => 'px', 'linked' => false ),
		);
	}

	/**
	 * 6 flagship curated industry templates covering domestic & global scenarios.
	 *
	 * @return array<int,array>
	 */
	private static function builtin_catalog(): array {
		$center = array( 'pc' => 'center', 'tablet' => 'center', 'mobile' => 'center' );
		$sec    = static fn( string $id, array $mods, mixed $bg = '#ffffff', string $anchor = '', int $py = 76 ): array => array(
			'id'       => $id,
			'type'     => 'section',
			'settings' => array(
				'anchor'     => $anchor,
				'background' => $bg,
				'padding'    => self::pad( $py, max( 40, $py - 20 ), max( 32, $py - 32 ) ),
				'modules'    => $mods,
			),
		);

		return array(
			array(
				'slug'     => 'ai-saas-launch',
				'title'    => 'AI / SaaS 旗舰发布页',
				'summary'  => '深海极光首屏 + 粘性分屏讲解 + 关键数据 + 月/年付定价 + FAQ + 转化弹窗，适合软件与 AI 工具发布。',
				'category' => 'saas',
				'industry' => 'AI & SaaS',
				'locale'   => 'zh-CN',
				'tier'     => 'free',
				'tags'     => array( 'AI 产品', '粘性分屏', '价格对比', '转化弹窗' ),
				'tokens'   => array_merge( Landings::default_tokens(), array( 'primary' => '#2563eb', 'primaryHover' => '#1d4ed8', 'accent' => '#0ea5e9', 'colorMode' => 'light' ) ),
				'chrome'   => array_merge( Landings::default_chrome(), array( 'headerMode' => 'minimal', 'brandName' => 'NovaAI', 'ctaLabel' => '免费开始', 'ctaUrl' => '#pricing', 'stickyCtaEnabled' => true, 'stickyCtaText' => '限时开放 Pro 14 天免费试用', 'stickyCtaLabel' => '立即试用', 'stickyCtaUrl' => '#pricing' ) ),
				'modules'  => array(
					$sec(
						't1_hero',
						array(
							array(
								'id'       => 't1_h1',
								'type'     => 'heading',
								'settings' => array(
									'title'         => '让 AI 团队 10 倍速交付高转化产品',
									'subtitle'      => '把需求整理、页面设计、数据归因与上线部署收进同一条极速工作流，5 分钟从想法到公网成交。',
									'tag'           => 'h1',
									'align'         => $center,
									'textColor'     => '#ffffff',
									'subtitleColor' => '#cbd5e1',
									'fontSize'      => array( 'pc' => 54, 'tablet' => 42, 'mobile' => 30 ),
								),
							),
							array(
								'id'       => 't1_cta',
								'type'     => 'button-group',
								'settings' => array(
									'align' => $center,
									'items' => array(
										array( 'title' => '免费创建工作空间', 'link' => array( 'url' => '#pricing', 'newTab' => false, 'nofollow' => false ), 'variant' => 'fill' ),
										array( 'title' => '查看核心流程', 'link' => array( 'url' => '#workflow', 'newTab' => false, 'nofollow' => false ), 'textColor' => '#ffffff', 'variant' => 'outline' ),
									),
								),
							),
						),
						array( 'mode' => 'gradient', 'color' => '#09152b', 'from' => '#050c1a', 'to' => '#163b7a', 'angle' => 145 ),
						'top',
						104
					),
					$sec(
						't1_stats',
						array(
							array(
								'id'       => 't1_nums',
								'type'     => 'stats-counter',
								'settings' => array(
									'columns' => array( 'pc' => '4', 'tablet' => '2', 'mobile' => '2' ),
									'items'   => array(
										array( 'title' => '活跃增长团队', 'value' => 1200, 'suffix' => '+' ),
										array( 'title' => '平均转化率提升', 'value' => 38, 'suffix' => '%' ),
										array( 'title' => '边缘首屏加载', 'value' => 240, 'suffix' => 'ms' ),
										array( 'title' => '系统可用性', 'value' => 99, 'suffix' => '.9%' ),
									),
								),
							),
						),
						'#f8fafc',
						'',
						48
					),
					$sec(
						't1_sticky',
						array(
							array(
								'id'       => 't1_stick_mod',
								'type'     => 'sticky-showcase',
								'settings' => array(
									'title'    => '三步跑通高转化增长闭环',
									'subtitle' => '专为独立开发者与增长团队打磨的现代工作流',
								),
							),
						),
						'#ffffff',
						'workflow',
						84
					),
					$sec(
						't1_pricing',
						array(
							array(
								'id'       => 't1_price_mod',
								'type'     => 'pricing',
								'settings' => array( 'title' => '按增长阶段灵活升级', 'align' => $center ),
							),
						),
						'#f8fafc',
						'pricing',
						80
					),
					$sec(
						't1_faq',
						array(
							array(
								'id'       => 't1_acc',
								'type'     => 'accordion',
								'settings' => array(
									'title' => '常见问题',
									'items' => array(
										array( 'title' => '可以绑定自己的独立域名吗？', 'text' => '支持一键 CNAME 绑定任意自有域名，并自动签发与续期 HTTPS 证书。' ),
										array( 'title' => '支持导出静态源码吗？', 'text' => '专业版及以上支持一键打包下载纯 HTML/CSS/JS 静态源码包，无平台锁定风险。' ),
									),
								),
							),
							array(
								'id'       => 't1_pop',
								'type'     => 'popup-modal',
								'settings' => array( 'trigger' => 'button', 'buttonLabel' => '预约 1 对 1 产品演示' ),
							),
						),
						'#ffffff',
						'faq',
						72
					),
				),
			),
			array(
				'slug'     => 'b2b-export-lead',
				'title'    => 'Global B2B 外贸询盘页',
				'summary'  => '专为出海工厂与外贸 B2B 设计的英文高信任度询盘落地页：实力指标、生产流程、核心能力与报价引导。',
				'category' => 'b2b',
				'industry' => 'Manufacturing & Export',
				'locale'   => 'en-US',
				'tier'     => 'free',
				'tags'     => array( '外贸出海', 'B2B 询盘', 'English', '工厂实力' ),
				'tokens'   => array_merge( Landings::default_tokens(), array( 'primary' => '#0f766e', 'primaryHover' => '#115e59', 'accent' => '#0284c7', 'colorMode' => 'light' ) ),
				'chrome'   => array_merge( Landings::default_chrome(), array( 'headerMode' => 'minimal', 'brandName' => 'Apex Precision Mfg.', 'ctaLabel' => 'Request Quote', 'ctaUrl' => '#quote' ) ),
				'modules'  => array(
					$sec(
						't2_hero',
						array(
							array(
								'id'       => 't2_h1',
								'type'     => 'heading',
								'settings' => array(
									'title'         => 'ISO-Certified OEM Manufacturing Partner for Global Brands',
									'subtitle'      => 'Direct factory pricing, 15-day rapid prototyping, and strict 100% QC inspection delivered worldwide.',
									'tag'           => 'h1',
									'align'         => $center,
									'textColor'     => '#ffffff',
									'subtitleColor' => '#ccfbf1',
									'fontSize'      => array( 'pc' => 48, 'tablet' => 38, 'mobile' => 28 ),
								),
							),
							array(
								'id'       => 't2_btns',
								'type'     => 'button-group',
								'settings' => array(
									'align' => $center,
									'items' => array(
										array( 'title' => 'Get Factory Quote in 24h', 'link' => array( 'url' => '#quote', 'newTab' => false, 'nofollow' => false ), 'variant' => 'fill' ),
										array( 'title' => 'Our Capabilities', 'link' => array( 'url' => '#cap', 'newTab' => false, 'nofollow' => false ), 'textColor' => '#ffffff', 'variant' => 'outline' ),
									),
								),
							),
						),
						array( 'mode' => 'gradient', 'color' => '#062c2b', 'from' => '#042f2e', 'to' => '#0f766e', 'angle' => 140 ),
						'',
						96
					),
					$sec(
						't2_cap',
						array(
							array(
								'id'       => 't2_feat',
								'type'     => 'feature-grid',
								'settings' => array(
									'title'   => 'Core Manufacturing Strengths',
									'align'   => $center,
									'columns' => array( 'pc' => '4', 'tablet' => '2', 'mobile' => '1' ),
									'items'   => array(
										array( 'title' => 'ISO 9001 & CE', 'desc' => 'Full compliance documentation for EU & US markets.', 'icon' => 'shield-check' ),
										array( 'title' => 'Low MOQ Start', 'desc' => 'Flexible pilot batches from 100 units.', 'icon' => 'package' ),
										array( 'title' => '15-Day Samples', 'desc' => 'In-house tooling & CNC prototyping lab.', 'icon' => 'clock' ),
										array( 'title' => 'DDP Shipping', 'desc' => 'Door-to-door air & sea freight handled.', 'icon' => 'globe' ),
									),
								),
							),
						),
						'#ffffff',
						'cap',
						76
					),
					$sec(
						't2_proc',
						array(
							array(
								'id'       => 't2_steps',
								'type'     => 'process-steps',
								'settings' => array(
									'title'   => 'How We Fulfill Your Order',
									'align'   => $center,
									'columns' => array( 'pc' => '4', 'tablet' => '2', 'mobile' => '1' ),
									'items'   => array(
										array( 'title' => '1. Spec Review', 'desc' => 'Share drawings or target specs.' ),
										array( 'title' => '2. Fast Sample', 'desc' => 'Approve physical sample in 2 weeks.' ),
										array( 'title' => '3. Mass QC', 'desc' => 'Automated production + QA report.' ),
										array( 'title' => '4. Global Delivery', 'desc' => 'Insured DDP freight to your door.' ),
									),
								),
							),
						),
						'#f8fafc',
						'quote',
						76
					),
				),
			),
			array(
				'slug'     => 'course-digital-sales',
				'title'    => '课程 / 数字商品高转化销售页',
				'summary'  => '限时倒计时 + 痛点与收获清单 + 学员真实评价 + 套餐对比，专为知识博主、独立课程与模板作者打造。',
				'category' => 'commerce',
				'industry' => 'Creator & Education',
				'locale'   => 'zh-CN',
				'tier'     => 'free',
				'tags'     => array( '知识付费', '倒计时', '课程销售', '高转化' ),
				'tokens'   => array_merge( Landings::default_tokens(), array( 'primary' => '#7c3aed', 'primaryHover' => '#6d28d9', 'accent' => '#ec4899', 'colorMode' => 'light' ) ),
				'chrome'   => array_merge( Landings::default_chrome(), array( 'headerMode' => 'none', 'stickyCtaEnabled' => true, 'stickyCtaText' => '早鸟特惠即将截止 · 立省 ¥300', 'stickyCtaLabel' => '立即加入课程', 'stickyCtaUrl' => '#enroll' ) ),
				'modules'  => array(
					$sec(
						't3_hero',
						array(
							array(
								'id'       => 't3_h1',
								'type'     => 'heading',
								'settings' => array(
									'title'         => '从 0 到 1 打造年入百万的独立数字产品',
									'subtitle'      => '8 周实战训练营 + 全套可商用源码模板 + 终身社群答疑，帮你少走 2 年弯路。',
									'tag'           => 'h1',
									'align'         => $center,
									'textColor'     => '#ffffff',
									'subtitleColor' => '#e9d5ff',
									'fontSize'      => array( 'pc' => 50, 'tablet' => 38, 'mobile' => 28 ),
								),
							),
							array(
								'id'       => 't3_cd',
								'type'     => 'countdown',
								'settings' => array( 'title' => '早鸟优惠倒计时' ),
							),
						),
						array( 'mode' => 'gradient', 'color' => '#2e1065', 'from' => '#1e1b4b', 'to' => '#6d28d9', 'angle' => 145 ),
						'',
						92
					),
					$sec(
						't3_list',
						array(
							array(
								'id'       => 't3_chk',
								'type'     => 'checklist',
								'settings' => array(
									'items' => array(
										array( 'text' => '完整需求验证方法：上线前 7 天拿到首批付费种子用户', 'checked' => true ),
										array( 'text' => '高转化落地页与定价心理拆解，直接套用 10+ 模板', 'checked' => true ),
										array( 'text' => '国内外支付、SEO 与冷启动流量增长全流程实操', 'checked' => true ),
									),
								),
							),
							array(
								'id'       => 't3_rev',
								'type'     => 'testimonials',
								'settings' => array( 'title' => '往期学员真实反馈', 'align' => $center ),
							),
						),
						'#ffffff',
						'',
						72
					),
					$sec(
						't3_price',
						array(
							array(
								'id'       => 't3_p',
								'type'     => 'pricing',
								'settings' => array( 'title' => '选择适合你的学习版本', 'align' => $center ),
							),
						),
						'#faf5ff',
						'enroll',
						76
					),
				),
			),
			array(
				'slug'     => 'waitlist-early-access',
				'title'    => '产品内测 Waitlist 预约页',
				'summary'  => '极简暗夜风 + 打字机动态标题 + 矢量动效卡片 + 路线图时间线 + 预约弹窗，适合新产品冷启动收集种子用户。',
				'category' => 'saas',
				'industry' => 'Startup Launch',
				'locale'   => 'zh-CN',
				'tier'     => 'free',
				'tags'     => array( '深色模式', '冷启动', 'Waitlist', '动效' ),
				'tokens'   => array_merge( Landings::default_tokens(), array( 'primary' => '#3b82f6', 'primaryHover' => '#2563eb', 'colorMode' => 'dark', 'canvas' => '#090d16', 'ink' => '#f8fafc' ) ),
				'chrome'   => array_merge( Landings::default_chrome(), array( 'headerMode' => 'minimal', 'brandName' => 'Pulse Lab', 'ctaLabel' => '加入候补名单', 'ctaUrl' => '#join' ) ),
				'modules'  => array(
					$sec(
						't4_hero',
						array(
							array(
								'id'       => 't4_tw',
								'type'     => 'typewriter',
								'settings' => array( 'prefix' => '下一代智能工作台，为 ', 'suffix' => ' 而生' ),
							),
							array(
								'id'       => 't4_mot',
								'type'     => 'lottie-motion',
								'settings' => array(
									'badge'    => 'EARLY ACCESS · 限量 500 席',
									'title'    => '抢先体验即将发布的核心引擎',
									'subtitle' => '现在加入候补名单，正式发布当日即可解锁 50% 创始会员永久折扣。',
								),
							),
							array(
								'id'       => 't4_pop',
								'type'     => 'popup-modal',
								'settings' => array(
									'trigger'     => 'button',
									'buttonLabel' => '立即预约创始内测名额',
									'title'       => '锁定创始会员早鸟席位',
								),
							),
						),
						'#090d16',
						'join',
						88
					),
					$sec(
						't4_tl',
						array(
							array(
								'id'       => 't4_time',
								'type'     => 'timeline',
								'settings' => array( 'title' => '产品发布路线图' ),
							),
						),
						'#0f172a',
						'roadmap',
						72
					),
				),
			),
			array(
				'slug'     => 'event-webinar-reg',
				'title'    => '发布会 / 线上峰会报名页',
				'summary'  => '活动倒计时 + 议程时间线 + 亮点卡片 + 弹窗快速报名，适合产品发布会、行业沙龙与直播课引流。',
				'category' => 'event',
				'industry' => 'Events & Webinar',
				'locale'   => 'zh-CN',
				'tier'     => 'free',
				'tags'     => array( '发布会', '活动报名', '时间线', '倒计时' ),
				'tokens'   => array_merge( Landings::default_tokens(), array( 'primary' => '#e11d48', 'primaryHover' => '#be123c', 'accent' => '#f97316', 'colorMode' => 'light' ) ),
				'chrome'   => array_merge( Landings::default_chrome(), array( 'headerMode' => 'minimal', 'brandName' => '2026 Growth Summit', 'ctaLabel' => '免费报名', 'ctaUrl' => '#reg' ) ),
				'modules'  => array(
					$sec(
						't5_hero',
						array(
							array(
								'id'       => 't5_h1',
								'type'     => 'heading',
								'settings' => array(
									'title'         => '2026 AI 增长与出海实战峰会',
									'subtitle'      => '12 位一线操盘手深度拆解：高转化落地页、AI 自动化获客与全球化变现增长案例。',
									'tag'           => 'h1',
									'align'         => $center,
									'textColor'     => '#ffffff',
									'subtitleColor' => '#ffe4e6',
									'fontSize'      => array( 'pc' => 50, 'tablet' => 38, 'mobile' => 28 ),
								),
							),
							array(
								'id'       => 't5_pop',
								'type'     => 'popup-modal',
								'settings' => array( 'trigger' => 'button', 'buttonLabel' => '0 元领取直播席位与回放资料' ),
							),
						),
						array( 'mode' => 'gradient', 'color' => '#4c0519', 'from' => '#1f0914', 'to' => '#be123c', 'angle' => 145 ),
						'reg',
						96
					),
					$sec(
						't5_agenda',
						array(
							array(
								'id'       => 't5_tl',
								'type'     => 'timeline',
								'settings' => array( 'title' => '全天干货议程' ),
							),
						),
						'#ffffff',
						'agenda',
						76
					),
				),
			),
			array(
				'slug'     => 'agency-studio-pro',
				'title'    => '高端咨询 / 品牌工作室轻官网',
				'summary'  => '编辑杂志感浅色展陈风格：图文案例、服务流程、关键数据、客户背书与预约联系。',
				'category' => 'agency',
				'industry' => 'Agency & Consulting',
				'locale'   => 'zh-CN',
				'tier'     => 'free',
				'tags'     => array( '工作室', '轻官网', '杂志字体', '高客单' ),
				'tokens'   => array_merge( Landings::default_tokens(), array( 'primary' => '#0f172a', 'primaryHover' => '#334155', 'fontStyle' => 'editorial', 'colorMode' => 'light' ) ),
				'chrome'   => array_merge( Landings::default_chrome(), array( 'headerMode' => 'minimal', 'brandName' => 'Atelier Studio', 'ctaLabel' => '预约咨询', 'ctaUrl' => '#contact' ) ),
				'modules'  => array(
					$sec(
						't6_hero',
						array(
							array(
								'id'       => 't6_h1',
								'type'     => 'heading',
								'settings' => array(
									'title'     => '为高增长品牌打造具有辨识度的数字旗舰',
									'subtitle'  => '集品牌策略、视觉系统与增长落地页于一体，帮助 B2B 与消费品牌建立长期信任壁垒。',
									'tag'       => 'h1',
									'align'     => $center,
									'textColor' => '#0f172a',
									'fontSize'  => array( 'pc' => 50, 'tablet' => 38, 'mobile' => 28 ),
								),
							),
							array(
								'id'       => 't6_btns',
								'type'     => 'button-group',
								'settings' => array(
									'align' => $center,
									'items' => array(
										array( 'title' => '预约 30 分钟诊断', 'link' => array( 'url' => '#contact', 'newTab' => false, 'nofollow' => false ), 'variant' => 'fill' ),
										array( 'title' => '浏览精选案例', 'link' => array( 'url' => '#cases', 'newTab' => false, 'nofollow' => false ), 'variant' => 'outline' ),
									),
								),
							),
						),
						'#f8fafc',
						'',
						96
					),
					$sec(
						't6_cases',
						array(
							array(
								'id'       => 't6_split',
								'type'     => 'showcase-split',
								'settings' => array(),
							),
						),
						'#ffffff',
						'cases',
						76
					),
					$sec(
						't6_voices',
						array(
							array(
								'id'       => 't6_test',
								'type'     => 'testimonials',
								'settings' => array( 'title' => '合作伙伴评价', 'align' => $center ),
							),
						),
						'#f8fafc',
						'contact',
						72
					),
				),
			),
		);
	}
}
