<?php
/**
 * 精选落地页模板库（第 2 阶段）。
 *
 * 将平台模板和自定义整页模板存储在 `lt_s_templates` 中。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use Litheme\Saas\Templates\BuiltinCatalog;

use Litheme\Core\Tree;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Templates {
	private const CATALOG_VERSION = '3.2';

	public static function boot(): void {
		if ( ! Config::enabled() ) {
			return;
		}
		add_action( 'init', array( self::class, 'maybe_seed' ), 15 );
	}

	/**
	 * 升级时回填缺失的 slug，不修改现有模板。
	 */
	public static function maybe_seed(): void {
		global $wpdb;
		if ( ! Installer::ready() || self::CATALOG_VERSION === get_option( 'lt_saas_catalog_version' ) ) {
			return;
		}
		$table = Config::table( 'templates' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return;
		}
		self::seed_defaults();
	}

	public static function seed_defaults(): void {
		global $wpdb;
		$table = Config::table( 'templates' );
		foreach ( BuiltinCatalog::builtin_catalog() as $i => $tpl ) {
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s LIMIT 1", $tpl['slug'] ) );
			if ( ! $exists && ! self::insert( self::with_capture( $tpl ), $i + 1 ) ) {
				return;
			}
		}
		update_option( 'lt_saas_catalog_version', self::CATALOG_VERSION );
	}

	private static function insert( array $tpl, int $order ): int {
		global $wpdb;
		$row = array(
			'slug'       => $tpl['slug'],
			'title'      => $tpl['title'],
			'summary'    => $tpl['summary'],
			'category'   => $tpl['category'],
			'industry'   => $tpl['industry'],
			'locale'     => $tpl['locale'],
			'tier'       => $tpl['tier'],
			'status'     => 'active',
			'sort_order' => $order,
			'created_at' => Config::now(),
		);
		foreach ( array( 'tree' => 'modules', 'tokens' => 'tokens', 'chrome' => 'chrome', 'tags' => 'tags' ) as $field => $key ) {
			$json = wp_json_encode( $tpl[ $key ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			if ( false === $json ) {
				return 0;
			}
			$row[ $field . '_json' ] = $json;
		}
		return $wpdb->insert( Config::table( 'templates' ), $row ) ? (int) $wpdb->insert_id : 0;
	}

	/** 在所有层级剥离履约和表单的私有配置，包括网格和选项卡中的内容。 */
	private static function strip_private_settings( array &$tree ): void {
		unset(
			$tree['deliveryContent'], $tree['deliveryUrl'], $tree['cardProductId'], $tree['couponCode'],
			$tree['couponPercent'], $tree['checkoutUrl'], $tree['autoReply'], $tree['replyMessage'],
			$tree['downloadUrl'], $tree['redirectUrl']
		);
		foreach ( $tree as &$child ) {
			if ( is_array( $child ) ) {
				self::strip_private_settings( $child );
			}
		}
	}

	public static function save_from_landing( array $params ): array|WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'lt_template_forbidden', '仅管理员可保存全站模板。', array( 'status' => 403 ) );
		}
		$id = $params['landingId'] ?? null;
		$title = is_string( $params['title'] ?? null ) ? trim( sanitize_text_field( $params['title'] ) ) : '';
		if ( ! is_int( $id ) || $id < 1 || '' === $title || mb_strlen( $title ) > 160 || ! is_bool( $params['vip'] ?? false ) ) {
			return new WP_Error( 'lt_template_invalid', '请检查落地页、模板名称和会员限制。', array( 'status' => 400 ) );
		}
		$landing = Landings::get( $id );
		if ( ! $landing || ! $landing['primaryPostId'] || 'banned' === $landing['status'] ) {
			return new WP_Error( 'lt_template_source', '落地页不存在、已封禁或缺少默认页面。', array( 'status' => 404 ) );
		}
		$tree = Context::run( $landing['workspaceId'], true, static fn(): array => Tree::load( $landing['primaryPostId'] ) );
		if ( ! $tree ) {
			return new WP_Error( 'lt_template_empty', '空白页面无法存为模板。', array( 'status' => 422 ) );
		}
		self::strip_private_settings( $tree );
		$template = array(
			'slug'     => 'site-' . Config::uuid(),
			'title'    => $title,
			'summary'  => '站长精选 · ' . $landing['defaultLocale'] . ' · ' . Tree::count_nodes( $tree ) . ' 个模块',
			'category' => 'site',
			'industry' => '站长精选',
			'locale'   => $landing['defaultLocale'],
			'tier'     => ! empty( $params['vip'] ) ? 'pro' : 'free',
			'modules'  => $tree,
			'chrome'   => $landing['chrome'],
			'tokens'   => $landing['tokens'],
			'tags'     => array( '全站模板' ),
		);
		$template_id = self::insert( $template, 0 );
		if ( ! $template_id ) {
			return new WP_Error( 'lt_template_failed', '全站模板保存失败，请稍后重试。', array( 'status' => 500 ) );
		}
		unset( $template['modules'] );
		return $template + array( 'id' => $template_id, 'usesCount' => 0 );
	}

	/**
	 * 列出启用状态的模板，支持可选的分类/搜索筛选。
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
		$sql  = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY sort_order ASC, id ASC';
		$rows = $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_results( $sql );
		$items = array_map( array( self::class, 'format' ), $rows ?: array() );
		$search = trim( $search );
		if ( '' === $search ) {
			return $items;
		}
		// 按模板升级前预置的安装实例所显示的相同标题与字段进行搜索。
		return array_values( array_filter( $items, static function ( array $item ) use ( $search ): bool {
			$text = implode( ' ', array( $item['title'], $item['summary'], $item['industry'], $item['locale'] ) );
			return false !== mb_stripos( $text, $search );
		} ) );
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
	 * 将模板克隆为工作空间内新的可编辑落地页。
	 *
	 * @return array|WP_Error
	 */
	public static function clone_to_workspace( int $template_id, int $workspace_id, int $user_id, string $custom_name = '', string $slug = '', string $brand = '' ): array|WP_Error {
		global $wpdb;
		$tpl = self::get( $template_id );
		if ( ! $tpl ) {
			return new WP_Error( 'lt_template_not_found', '模板不存在或已下架。', array( 'status' => 404 ) );
		}
		if ( 'pro' === $tpl['tier'] && ! QuotaGuard::has_feature( $workspace_id, 'pro_templates' ) ) {
			return new WP_Error( 'lt_pro_template_required', '当前工作空间未开通高级行业模板权益。', array( 'status' => 403 ) );
		}
		$name = trim( sanitize_text_field( $custom_name ) );
		if ( '' === $name ) {
			$name = $tpl['title'];
		}
		if ( '' !== $brand ) {
			$tpl['chrome']['brandName'] = $brand;
		}

		$created = Landings::create(
			$workspace_id,
			$user_id,
			array(
				'name'    => $name,
				'slug'    => $slug,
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
					'description' => $tpl['modules'][0]['settings']['modules'][0]['settings']['subtitle'] ?? $tpl['summary'],
					'ogImage'     => '',
					'noindex'     => false,
				),
			)
		);

		if ( is_wp_error( $updated ) ) {
			Landings::delete( $workspace_id, (int) $created['id'] );
			return $updated;
		}

		$table = Config::table( 'templates' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET uses_count = uses_count + 1 WHERE id = %d", $template_id ) );
		return $updated;
	}

	public static function preview( int $template_id, int $workspace_id ): string|WP_Error {
		$tpl = self::get( $template_id );
		if ( ! $tpl ) {
			return new WP_Error( 'lt_template_not_found', '模板不存在或已下架。', array( 'status' => 404 ) );
		}
		try {
			return Context::run( $workspace_id, true, static function () use ( $tpl, $workspace_id ): string {
				$tree = Tree::validate( $tpl['modules'], false );
				return StaticCompiler::compile_variant_html(
					array(
						'id'          => 0,
						'workspaceId' => $workspace_id,
						'name'        => $tpl['title'],
						'tokens'      => $tpl['tokens'],
						'chrome'      => $tpl['chrome'],
					),
					0, $tpl['locale'], 'A', array( 'preview_tree' => $tree )
				);
			} );
		} catch ( \InvalidArgumentException $e ) {
			return new WP_Error( 'lt_invalid_template', $e->getMessage(), array( 'status' => 422 ) );
		}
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
		// 较早的安装实例只预置一次。升级时仅更新未修改的内置模板，不重写已存储的模板。
		static $originals;
		$originals ??= array_column( BuiltinCatalog::builtin_catalog(), null, 'slug' );
		$original = $originals[ $dto['slug'] ] ?? null;
		if ( $include_tree || $original ) {
			$tree = json_decode( (string) ( $row->tree_json ?? '[]' ), true );
			$dto['modules'] = is_array( $tree ) ? $tree : array();
			if ( $original && array_replace( $dto, $original ) === $dto ) {
				$dto = self::with_capture( $dto );
			}
			if ( ! $include_tree ) {
				unset( $dto['modules'] );
			}
		}
		return $dto;
	}



	/** 保留原有的配色方案与首屏主视觉区域，并为每个主要操作提供真实可达的目标地址。 */
	private static function with_capture( array $tpl ): array {
		$english = 'en-US' === $tpl['locale'];
		$name = array( 'label' => $english ? 'Name' : '称呼', 'name' => 'name', 'required' => '1' );
		$email = array( 'label' => $english ? 'Work email' : '邮箱', 'name' => 'email', 'fieldType' => 'email', 'placeholder' => 'name@example.com', 'required' => '1' );
		$phone = array( 'label' => '联系电话', 'name' => 'phone', 'fieldType' => 'phone', 'required' => '1' );
		$details = array( 'name' => 'message', 'fieldType' => 'textarea', 'required' => '0' );
		$fields = array( $name, $email );
		$anchor = 'contact';
		$brand = $tpl['chrome']['brandName'];
		$section = 'feature-grid';
		$checkout = null;
		switch ( $tpl['slug'] ) {
			case 'factory-audit':
				$title = '外贸工厂验厂预约';
				$headline = 'See your production line before placing an order';
				$subtitle = 'Book an on-site audit or a live walkthrough of our machining, inspection and packing stations.';
				$action = 'Schedule a factory audit';
				$intro = 'Include your time zone and inspection checklist so our quality team can plan the visit.';
				$fields[] = array( 'label' => 'Company', 'name' => 'company' );
				$fields[] = array( 'label' => 'Visit type', 'name' => 'visit', 'fieldType' => 'select', 'options' => 'On-site audit,Live video tour', 'placeholder' => 'Choose a format' );
				$fields[] = array( 'label' => 'Preferred dates and audit scope', 'required' => '1' ) + $details;
				$section = 'process-steps';
				$benefits = array(
					array( 'file-text', 'Prepare', 'Request inspection reports and traceability records before the call.' ),
					array( 'eye', 'Inspect', 'Follow one sample from incoming materials through final inspection.' ),
					array( 'check', 'Follow up', 'Review findings and agree on a corrective action plan.' ),
				);
				break;
			case 'software-license':
				$title = '软件授权销售';
				$headline = '在本地批量整理照片和素材';
				$subtitle = '按拍摄日期归档、批量重命名、标记重复照片。素材保存在你的电脑上。';
				$action = '购买个人授权';
				$anchor = 'license';
				$benefits = array(
					array( 'layout-grid', '分类整理', '按项目、日期和设备生成文件夹。' ),
					array( 'eye', '预览改动', '执行前逐项核对新旧文件名。' ),
					array( 'history', '撤销操作', '记录每次批量操作，随时恢复原始名称。' ),
				);
				$checkout = array(
					'title' => '拾光整理器 · 个人授权', 'price' => '129', 'currency' => 'CNY', 'badge' => '单人使用',
					'subtitle' => '适用于一台 Windows 或 Mac 设备，购买时请填写接收授权的邮箱。', 'period' => '/ 年',
					'guarantee' => '更换设备前请先在旧设备解除绑定。',
				);
				break;
			case 'offline-salon':
				$title = '线下沙龙报名';
				$headline = '周六下午，一起把故事装订成册';
				$subtitle = '带来一篇短文和几张照片，跟着独立出版人完成一本手工小志。每场限 12 人，纸张与装订工具由工作室提供。';
				$action = '预约沙龙席位';
				$intro = '提交后由工作室电话确认场次和到店路线。';
				$fields = array( $name, $phone, array( 'label' => '到场人数', 'name' => 'seats', 'fieldType' => 'select', 'options' => '1 人,2 人,3 人' ) );
				$section = 'process-steps';
				$benefits = array(
					array( 'messages-square', '14:00 · 分享', '翻阅样书，认识纸张和常用装订方式。' ),
					array( 'pencil', '14:30 · 创作', '排版、折页、打孔，完成第一版样书。' ),
					array( 'package', '16:00 · 交流', '互相交换作品，带走装订材料包。' ),
				);
				break;
			case 'community-guide':
				$title = '私域引流与社群邀请';
				$headline = '和附近的跑友一起完成第一个五公里';
				$subtitle = '加入周末慢跑小组，每周收到路线、集合时间和领跑员的训练建议。';
				$action = '申请加入跑友群';
				$intro = '填写微信号和常跑区域，方便领跑员发出对应小组的邀请。';
				$fields = array( $name, array( 'label' => '微信号', 'name' => 'wechat' ), array( 'label' => '常跑区域', 'name' => 'district' ) );
				$benefits = array(
					array( 'calendar', '每周约跑', '每周公布集合点和路线图，按自己的时间参加。' ),
					array( 'users', '按配速分组', '慢跑和走跑交替都有领跑员带队。' ),
					array( 'messages-square', '跑后交流', '分享跑步记录，聊聊拉伸、装备和补给。' ),
				);
				break;
			case 'dtc-single-product':
				$title = '跨境 DTC 单品页';
				$headline = 'One desk planner, twelve weeks of focus';
				$subtitle = 'A printable planning kit for people who prefer to work on paper. Download once and print a new sheet each Monday.';
				$action = 'Get the planner';
				$anchor = 'buy';
				$benefits = array(
					array( 'calendar', 'Plan a quarter', 'Map your milestones across twelve weeks.' ),
					array( 'pencil', 'Set a daily focus', 'Keep one priority and three small tasks in view.' ),
					array( 'check', 'Review the week', 'Track progress and carry unfinished work forward.' ),
				);
				$checkout = array(
					'title' => 'Field Notes · Printable planner', 'price' => '19', 'currency' => 'USD', 'badge' => 'Digital edition',
					'subtitle' => 'PDF files in A4 and US Letter sizes. No physical shipment.', 'period' => '',
					'guarantee' => 'For personal use. Enter your email to receive your order details.',
				);
				break;
			case 'home-consultation':
				$title = '家装上门量房';
				$headline = '把收纳和采光放进同一张平面图';
				$subtitle = '预约设计师上门测量，结合家里的生活动线，找到最值得调整的空间。';
				$action = '预约上门量房';
				$intro = '留下所在区域与户型，设计师会来电确认具体地址和时间。';
				$fields = array( $name, $phone, array( 'label' => '所在区域', 'name' => 'district' ), $details + array( 'label' => '户型和改造需求' ) );
				$section = 'process-steps';
				$benefits = array(
					array( 'messages-square', '需求沟通', '了解家庭成员的生活习惯和改造预算。' ),
					array( 'layout-grid', '现场测量', '核对尺寸、承重位置和水电点位。' ),
					array( 'pencil', '平面提案', '比较两种布局的采光、动线和收纳容量。' ),
				);
				break;
			case 'ai-saas-launch':
				$title = '产品演示预约';
				$headline = '把客户反馈变成清晰的产品计划';
				$subtitle = '把散落在邮件、访谈和工单里的需求放在一起，和团队决定接下来做什么。';
				$action = '预约产品演示';
				$intro = '留下邮箱和团队需求，方便我们准备演示内容。';
				$fields[] = $details + array( 'label' => '想重点了解什么？（选填）' );
				$benefits = array(
					array( 'inbox', '集中收集', '将多个渠道的反馈放进同一个收件箱，保留客户原话。' ),
					array( 'tag', '整理需求', '按产品线和客户类型分组，合并重复建议。' ),
					array( 'calendar', '安排版本', '把选中的需求排进版本计划，随时查看进度。' ),
				);
				break;
			case 'b2b-export-lead':
				$title = '外贸报价询盘';
				$headline = 'Custom parts for your next production run';
				$subtitle = 'Send your material, quantity and delivery requirements for a manufacturing quote.';
				$action = 'Request a quote';
				$intro = 'We will reply by email to confirm the specifications and discuss pricing.';
				$fields[] = array( 'label' => 'Company (optional)', 'name' => 'company', 'required' => '0' );
				$fields[] = array( 'label' => 'Part specifications and quantities', 'required' => '1' ) + $details;
				$anchor = 'quote';
				$section = 'process-steps';
				$benefits = array(
					array( 'file-text', 'Specification review', 'Confirm dimensions, tolerances and materials with our team.' ),
					array( 'package', 'Sample approval', 'Inspect a prototype before committing to production.' ),
					array( 'truck', 'Production and shipping', 'Agree on inspection criteria and delivery dates.' ),
				);
				break;
			case 'course-digital-sales':
				$title = '课程试听申请';
				$headline = '用一堂课做出你的第一个产品页';
				$subtitle = '带上一个真实项目，跟着讲师梳理卖点、安排内容，在手机上检查最终效果。';
				$action = '申请试听';
				$brand = '造物课堂';
				$intro = '我们将通过电话确认试听时间和上课方式。';
				$fields = array( $name, $phone, array( 'label' => '方便的时段', 'name' => 'time', 'fieldType' => 'select', 'options' => '工作日上午,工作日下午,工作日晚上,周末' ) );
				$anchor = 'enroll';
				$benefits = array(
					array( 'pencil', '写首屏', '用客户熟悉的语言，讲清楚产品适合谁。' ),
					array( 'layout-grid', '排内容', '用现场案例练习组织产品介绍与常见问题。' ),
					array( 'smartphone', '做检查', '在手机上检查排版、按钮跳转与表单提交。' ),
				);
				break;
			case 'waitlist-early-access':
				$title = '内测候补名单';
				$headline = '让每一次会议都有下文';
				$subtitle = '从会议纪要中提取待办、负责人和截止日期，下一次开会前就能看到进度。';
				$action = '加入内测名单';
				$intro = '内测开放后，我们会将邀请发送到这个邮箱。';
				$fields = array( $email );
				$anchor = 'join';
				$benefits = array();
				break;
			case 'event-webinar-reg':
				$title = '线上活动报名';
				$headline = '从一次客户访谈开始做产品';
				$subtitle = '一场面向产品经理和创业者的线上分享。一起拆解访谈记录，练习从对话里找到值得解决的问题。';
				$brand = '产品公开课';
				$action = '报名线上分享';
				$intro = '活动时间和参会链接将通过邮件发送。';
				$fields[] = $details + array( 'label' => '想向嘉宾提问的问题（选填）' );
				$anchor = 'reg';
				$section = 'process-steps';
				$benefits = array(
					array( 'messages-square', '开场分享 · 15 分钟', '怎样设计一份不诱导答案的访谈提纲。' ),
					array( 'notebook', '案例练习 · 30 分钟', '从一段访谈中提取使用场景和决策依据。' ),
					array( 'mic', '现场问答 · 15 分钟', '带上你在用户研究中遇到的难题，与嘉宾讨论。' ),
				);
				break;
			case 'agency-studio-pro':
				$title = '工作室项目咨询';
				$headline = '为新品牌设计第一套视觉识别';
				$subtitle = '从品牌定位到包装与网站，我们与创始团队一起建立清晰、一致的品牌形象。';
				$action = '预约项目沟通';
				$intro = '介绍一下你的项目和期望时间，我们会通过邮件与你联系。';
				$fields[] = array( 'label' => '项目需求', 'required' => '1' ) + $details;
				$benefits = array(
					array( 'compass', '品牌定位', '梳理受众、品牌主张与沟通语言。' ),
					array( 'pen-tool', '视觉系统', '设计标识、字体、色彩和应用规范。' ),
					array( 'panels-top-left', '品牌落地', '为包装、官网与社交媒体延展设计。' ),
				);
				break;
			default:
				return $tpl;
		}

		$labels = $checkout ? array( '页内收款', $checkout['currency'], $checkout['title'] ) : array_column( $fields, 'label' );
		$tpl['title'] = $title;
		$tpl['summary'] = implode( '、', $labels );
		$tpl['tags'] = $labels;
		$tpl['chrome'] = array_replace( Landings::default_chrome(), array(
			'headerMode' => 'minimal', 'brandName' => $brand, 'ctaLabel' => $action, 'ctaUrl' => '#' . $anchor,
		) );
		$light = 'agency-studio-pro' === $tpl['slug'];
		$hero = $tpl['modules'][0];
		$hero['settings']['anchor'] = 'top';
		$hero['settings']['scene'] = $light ? 'mountain' : 'plain';
		$hero['settings']['modules'] = array(
			array( 'id' => 'intro', 'type' => 'heading', 'settings' => array(
				'title' => $headline, 'subtitle' => $subtitle, 'tag' => 'h1', 'align' => 'center',
				'fontSize' => array( 'pc' => 48, 'tablet' => 38, 'mobile' => 29 ),
				'textColor' => $light ? '#0f172a' : '#ffffff', 'subtitleColor' => $light ? '#334155' : '#e2e8f0',
			) ),
			array( 'id' => 'action', 'type' => 'button-group', 'settings' => array(
				'align' => 'center', 'margin' => array( 'top' => 26 ),
				'items' => array( array( 'title' => $action, 'link' => array( 'url' => '#' . $anchor ) ) ),
			) ),
		);
		$tpl['modules'] = array( $hero );
		if ( $benefits ) {
			$items = array_map( static fn( $row ) => array_combine( array( 'icon', 'title', 'text' ), $row ), $benefits );
			$tpl['modules'][] = array( 'id' => 'overview', 'type' => 'section', 'settings' => array(
				'padding' => BuiltinCatalog::pad( 60, 44, 32 ),
				'modules' => array( array( 'id' => 'details', 'type' => $section, 'settings' => array(
					'items' => $items, 'columns' => array( 'pc' => '3', 'tablet' => '3', 'mobile' => '1' ),
				) ) ),
			) );
		}
		if ( $checkout ) {
			$checkout['origPrice'] = '';
			$checkout['buttonLabel'] = $action;
			$checkout['features'] = array();
			$tpl['modules'][] = array( 'id' => 'purchase', 'type' => 'section', 'settings' => array(
				'anchor' => $anchor, 'background' => '#f1f5f9', 'padding' => BuiltinCatalog::pad( 56, 40, 28 ),
				'modules' => array( array( 'id' => 'product', 'type' => 'checkout-embed', 'settings' => $checkout ) ),
			) );
			return $tpl;
		}
		$tpl['modules'][] = array( 'id' => 'capture', 'type' => 'section', 'settings' => array(
			'anchor' => $anchor, 'background' => $benefits ? '#f1f5f9' : '#0f172a', 'padding' => BuiltinCatalog::pad( 56, 40, 28 ),
			'modules' => array( array( 'id' => 'request', 'type' => 'lead-form', 'settings' => array(
				'title' => $action, 'subtitle' => $intro, 'fields' => $fields, 'submitLabel' => $action,
				'successMessage' => $english ? 'Thank you. We received your request.' : '提交成功，我们已收到你的信息。',
				'privacyNote' => $english ? 'Your details will be used to respond to this inquiry.' : '所填信息用于本次联系。',
			) ) ),
		) );
		return $tpl;
	}

	/**
	 * 覆盖国内与全球场景的精选行业模板。
	 *
	 * @return array<int,array>
	 */

}
