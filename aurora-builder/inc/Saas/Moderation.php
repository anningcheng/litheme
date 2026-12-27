<?php
/**
 * Landing Page Content Moderation (AI Pre-Screen + Manual Admin Review Queue).
 *
 * Ensures user-created landing pages pass compliance checks before going live
 * on the host site domain, while keeping previously approved static releases
 * online during subsequent re-reviews.
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas;

use Litheme\Core\Notifications;
use Litheme\Core\Tree;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Moderation {

	public const REJECTION_REASONS = array( '含夸大宣传', '缺少售后说明', '图片不清晰' );

	private const HARD_REJECT_PATTERNS = array(
		'/(?:javascript|vbscript)\s*:/i'                           => '包含不安全的脚本协议链接',
		'/(?:博彩|赌博|六合彩|时时彩|私彩|洗钱|代开发票|迷药|枪支弹药)/u' => '命中高风险违禁词',
		'/(?:钓鱼网站|盗号|木马下载|色情视频|裸聊)/u'                  => '命中高风险违规内容',
	);

	public static function boot(): void {
		if ( ! Config::enabled() ) {
			return;
		}
		add_action( 'admin_menu', array( self::class, 'register_admin_menu' ), 25 );
		add_action( 'admin_post_lt_saas_review_action', array( self::class, 'handle_admin_post' ) );
	}

	public static function register_admin_menu(): void {
		$pending = self::pending_count();
		$label   = $pending > 0
			? sprintf( '落地页审核 <span class="awaiting-mod">%d</span>', $pending )
			: '落地页审核';
		add_submenu_page(
			\Litheme\Commerce\Admin::MENU,
			'落地页审核',
			$label,
			'manage_options',
			'lt-saas-reviews',
			array( self::class, 'render_admin_page' )
		);
	}

	public static function pending_count(): int {
		global $wpdb;
		if ( ! Installer::ready() ) {
			return 0;
		}
		$tbl = Config::table( 'landings' );
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tbl} WHERE review_status = 'pending' AND status != 'banned'" );
	}

	/**
	 * Whether a publish action by $user_id requires review under current site policy.
	 */
	public static function needs_review( int $user_id ): bool {
		if ( $user_id > 0 && user_can( $user_id, 'manage_options' ) ) {
			return false;
		}
		$mode = Config::review_mode();
		return 'off' !== $mode && ( 'manual' !== $mode || ! QuotaGuard::skip_review_for_user( $user_id ) );
	}

	/**
	 * Unified entry point for publishing a landing page:
	 *  - Direct static release if review is bypassed/disabled or AI auto-approves
	 *  - Pending manual review queue if manual or AI flags for human review
	 *  - Immediate rejection with reasons if hard rule or AI rejects
	 *
	 * @return array|WP_Error
	 */
	public static function submit_or_publish( int $workspace_id, int $landing_id, int $user_id ): array|WP_Error {
		global $wpdb;
		$landing = Landings::get( $landing_id, $workspace_id );
		if ( ! $landing ) {
			return new WP_Error( 'lt_landing_not_found', '落地页不存在。', array( 'status' => 404 ) );
		}
		if ( 'banned' === $landing['status'] ) {
			return new WP_Error( 'lt_landing_banned', '该落地页已被管理员违规下架，无法发布。', array( 'status' => 403 ) );
		}
		if ( empty( $landing['primaryPostId'] ) || ! Context::run( $workspace_id, true, static fn(): array => Tree::load( (int) $landing['primaryPostId'] ) ) ) {
			return new WP_Error( 'lt_landing_empty', '默认页面没有内容，请在编辑器中添加模块后再提交。', array( 'status' => 422 ) );
		}

		$now = Config::now();
		$tbl = Config::table( 'landings' );

		$mode = Config::review_mode();
		if ( 'off' === $mode || user_can( $user_id, 'manage_options' ) ) {
			$release = StaticCompiler::publish_release( $workspace_id, $landing_id, $user_id );
			if ( is_wp_error( $release ) ) {
				return $release;
			}
			$wpdb->update(
				$tbl,
				array(
					'review_status' => 'approved',
					'review_note'   => '',
					'reviewed_by'   => $user_id,
					'reviewed_at'   => $now,
					'updated_at'    => $now,
				),
				array( 'id' => $landing_id, 'workspace_id' => $workspace_id ),
				array( '%s', '%s', '%d', '%s', '%s' ),
				array( '%d', '%d' )
			);
			return $release + array(
				'submittedForReview' => false,
				'reviewStatus'       => 'approved',
			);
		}

		$snapshot   = self::extract_content_snapshot( $landing );
		$evaluation = self::evaluate_content( $snapshot, $mode, $user_id );
		$decision   = (string) $evaluation['decision']; // approve | review | reject
		$risk_score = (int) $evaluation['riskScore'];
		$reasons    = is_array( $evaluation['reasons'] ) ? $evaluation['reasons'] : array();
		$note       = implode( '；', array_slice( $reasons, 0, 5 ) );

		self::log_review( $landing_id, $workspace_id, $user_id, $mode, $decision, $risk_score, $reasons, 0, $note );

		if ( 'approve' === $decision ) {
			$release = StaticCompiler::publish_release( $workspace_id, $landing_id, $user_id );
			if ( is_wp_error( $release ) ) {
				return $release;
			}
			$wpdb->update(
				$tbl,
				array(
					'review_status' => 'approved',
					'review_note'   => $note ?: 'AI 自动审核通过',
					'submitted_at'  => $now,
					'reviewed_by'   => 0,
					'reviewed_at'   => $now,
					'updated_at'    => $now,
				),
				array( 'id' => $landing_id, 'workspace_id' => $workspace_id ),
				array( '%s', '%s', '%s', '%d', '%s', '%s' ),
				array( '%d', '%d' )
			);
			return $release + array(
				'submittedForReview' => false,
				'reviewStatus'       => 'approved',
				'reviewMessage'      => '审核通过，页面已发布。',
			);
		}

		if ( 'reject' === $decision ) {
			$next_status = 'published' === $landing['status'] ? 'published' : 'rejected';
			$wpdb->update(
				$tbl,
				array(
					'status'        => $next_status,
					'review_status' => 'rejected',
					'review_note'   => mb_substr( $note ?: '内容未通过合规审核，请修改后重试。', 0, 480 ),
					'submitted_at'  => $now,
					'reviewed_by'   => 0,
					'reviewed_at'   => $now,
					'updated_at'    => $now,
				),
				array( 'id' => $landing_id, 'workspace_id' => $workspace_id ),
				array( '%s', '%s', '%s', '%s', '%d', '%s', '%s' ),
				array( '%d', '%d' )
			);
			self::notify_creator( $landing, '落地页审核未通过', '你的落地页「' . $landing['name'] . '」未通过内容审核：' . ( $note ?: '请检查页面文案与链接后重新提交。' ) );
			return new WP_Error(
				'lt_review_rejected',
				'内容审核未通过：' . ( $note ?: '请修改违规文案或链接后重新提交。' ),
				array(
					'status'       => 422,
					'reviewStatus' => 'rejected',
					'reasons'      => $reasons,
				)
			);
		}

		// Queue for manual admin review. Keep already-published release online until approved.
		$next_status = 'published' === $landing['status'] ? 'published' : 'pending_review';
		$wpdb->update(
			$tbl,
			array(
				'status'        => $next_status,
				'review_status' => 'pending',
				'review_note'   => mb_substr( $note, 0, 480 ),
				'submitted_at'  => $now,
				'updated_at'    => $now,
			),
			array( 'id' => $landing_id, 'workspace_id' => $workspace_id ),
			array( '%s', '%s', '%s', '%s', '%s' ),
			array( '%d', '%d' )
		);

		return array(
			'landingId'          => $landing_id,
			'submittedForReview' => true,
			'reviewStatus'       => 'pending',
			'reviewMessage'      => 'published' === $landing['status']
				? '新版内容已提交人工审核，审核通过前线上将继续展示上一版内容。'
				: '页面已提交审核，审核通过后将自动编译上线。',
			'publicUrl'          => $landing['publicUrl'],
		);
	}

	/**
	 * Admin manual approval: compile & publish latest content live.
	 *
	 * @return array|WP_Error
	 */
	public static function approve( int $landing_id, int $reviewer_id, string $note = '', mixed $pending_review_id = null ): array|WP_Error {
		global $wpdb;
		$landing = Landings::get( $landing_id );
		if ( ! $landing ) {
			return new WP_Error( 'lt_landing_not_found', '落地页不存在。', array( 'status' => 404 ) );
		}
		// A batch must never restore a banned page or approve a replacement submission.
		if ( null !== $pending_review_id ) {
			$reviews = Config::table( 'reviews' );
			$latest  = $wpdb->get_row( $wpdb->prepare( "SELECT id, decision FROM {$reviews} WHERE landing_id = %d ORDER BY id DESC LIMIT 1", $landing_id ) );
			if ( 'pending' !== $landing['reviewStatus'] || 'banned' === $landing['status'] || ! $latest
				|| 'review' !== $latest->decision || $pending_review_id !== (int) $latest->id ) {
				return new WP_Error( 'lt_review_changed', '审核状态或提交内容已变化，请重新预览后再操作。', array( 'status' => 409 ) );
			}
		}
		$now = Config::now();
		$tbl = Config::table( 'landings' );
		// Temporarily lift banned status if admin explicitly re-approves.
		if ( 'banned' === $landing['status'] ) {
			$wpdb->update( $tbl, array( 'status' => 'pending_review', 'updated_at' => $now ), array( 'id' => $landing_id ), array( '%s', '%s' ), array( '%d' ) );
		}
		$release = StaticCompiler::publish_release( (int) $landing['workspaceId'], $landing_id, $reviewer_id );
		if ( is_wp_error( $release ) ) {
			return $release;
		}
		$clean_note = mb_substr( trim( sanitize_text_field( $note ) ), 0, 480 );
		$wpdb->update(
			$tbl,
			array(
				'status'        => 'published',
				'review_status' => 'approved',
				'review_note'   => $clean_note,
				'reviewed_by'   => $reviewer_id,
				'reviewed_at'   => $now,
				'updated_at'    => $now,
			),
			array( 'id' => $landing_id ),
			array( '%s', '%s', '%s', '%d', '%s', '%s' ),
			array( '%d' )
		);
		self::log_review( $landing_id, (int) $landing['workspaceId'], 0, 'manual', 'approve', 0, $clean_note ? array( $clean_note ) : array(), $reviewer_id, $clean_note );
		self::notify_creator( $landing, '落地页审核已通过', '你的落地页「' . $landing['name'] . '」已审核通过并发布：' . $landing['publicUrl'] );
		return array(
			'landing' => Landings::get( $landing_id ),
			'release' => $release,
		);
	}

	/**
	 * Admin manual rejection with reason.
	 *
	 * @return array|WP_Error
	 */
	public static function reject( int $landing_id, int $reviewer_id, string $reason ): array|WP_Error {
		global $wpdb;
		$landing = Landings::get( $landing_id );
		if ( ! $landing ) {
			return new WP_Error( 'lt_landing_not_found', '落地页不存在。', array( 'status' => 404 ) );
		}
		$reason      = mb_substr( trim( sanitize_text_field( $reason ) ), 0, 480 ) ?: '内容不符合平台审核规范，请调整后重新提交。';
		$now         = Config::now();
		$next_status = 'published' === $landing['status'] && ! empty( $landing['activeReleaseId'] ) ? 'published' : 'rejected';
		$wpdb->update(
			Config::table( 'landings' ),
			array(
				'status'        => $next_status,
				'review_status' => 'rejected',
				'review_note'   => $reason,
				'reviewed_by'   => $reviewer_id,
				'reviewed_at'   => $now,
				'updated_at'    => $now,
			),
			array( 'id' => $landing_id ),
			array( '%s', '%s', '%s', '%d', '%s', '%s' ),
			array( '%d' )
		);
		self::log_review( $landing_id, (int) $landing['workspaceId'], 0, 'manual', 'reject', 80, array( $reason ), $reviewer_id, $reason );
		self::notify_creator( $landing, '落地页审核未通过', '你的落地页「' . $landing['name'] . '」未通过审核，原因：' . $reason );
		return array( 'landing' => Landings::get( $landing_id ) );
	}

	/**
	 * Take down a live landing page immediately due to violation.
	 *
	 * @return array|WP_Error
	 */
	public static function ban( int $landing_id, int $reviewer_id, string $reason ): array|WP_Error {
		global $wpdb;
		$landing = Landings::get( $landing_id );
		if ( ! $landing ) {
			return new WP_Error( 'lt_landing_not_found', '落地页不存在。', array( 'status' => 404 ) );
		}
		$reason = mb_substr( trim( sanitize_text_field( $reason ) ), 0, 480 ) ?: '违反平台合规规范，已强制下架。';
		$now    = Config::now();
		$wpdb->update(
			Config::table( 'landings' ),
			array(
				'status'        => 'banned',
				'review_status' => 'rejected',
				'review_note'   => $reason,
				'reviewed_by'   => $reviewer_id,
				'reviewed_at'   => $now,
				'updated_at'    => $now,
			),
			array( 'id' => $landing_id ),
			array( '%s', '%s', '%s', '%d', '%s', '%s' ),
			array( '%d' )
		);
		self::log_review( $landing_id, (int) $landing['workspaceId'], 0, 'manual', 'ban', 100, array( $reason ), $reviewer_id, $reason );
		self::notify_creator( $landing, '落地页已违规下架', '你的落地页「' . $landing['name'] . '」因违规已下架，原因：' . $reason );
		return array( 'landing' => Landings::get( $landing_id ) );
	}

	/**
	 * Query moderation queue for admin UI and REST API.
	 *
	 * @return array<int,array>
	 */
	public static function list_queue( string $filter = 'pending', int $limit = 50 ): array {
		global $wpdb;
		$tbl     = Config::table( 'landings' );
		$rev_tbl = Config::table( 'reviews' );
		$ws_tbl  = Config::table( 'workspaces' );
		$limit   = max( 1, min( 200, $limit ) );

		$where = match ( $filter ) {
			'pending'   => "l.review_status = 'pending' AND l.status != 'banned'",
			'published' => "l.status = 'published'",
			'rejected'  => "(l.review_status = 'rejected' OR l.status = 'rejected')",
			'banned'    => "l.status = 'banned'",
			default     => '1 = 1',
		};

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.*, w.owner_user_id, w.name AS workspace_name
				 FROM {$tbl} l
				 LEFT JOIN {$ws_tbl} w ON w.id = l.workspace_id
				 WHERE {$where}
				 ORDER BY (l.review_status = 'pending') DESC, COALESCE(l.submitted_at, l.updated_at) DESC
				 LIMIT %d",
				$limit
			)
		);

		$out = array();
		foreach ( $rows ?: array() as $row ) {
			$landing = Landings::get( (int) $row->id );
			if ( ! $landing ) {
				continue;
			}
			$owner_id = (int) ( $row->owner_user_id ?: $row->created_by );
			$user     = $owner_id > 0 ? get_userdata( $owner_id ) : null;
			$history  = $wpdb->get_results(
				$wpdb->prepare( "SELECT id, decision, reviewer_id, risk_score, note, reasons_json, created_at FROM {$rev_tbl} WHERE landing_id = %d ORDER BY id DESC LIMIT 20", (int) $row->id )
			);
			$latest  = $history[0] ?? null;
			$reasons = $latest && is_string( $latest->reasons_json ) ? json_decode( $latest->reasons_json, true ) : array();

			$out[] = array(
				'id'            => (int) $row->id,
				'name'          => (string) $row->name,
				'slug'          => (string) $row->slug,
				'status'        => (string) $row->status,
				'reviewStatus'  => (string) ( $row->review_status ?? 'none' ),
				'reviewNote'    => (string) ( $row->review_note ?? '' ),
				'submittedAt'   => (string) ( $row->submitted_at ?: $row->updated_at ),
				'publicUrl'     => $landing['publicUrl'],
				'previewUrl'    => $landing['previewUrl'],
				'creatorId'     => $owner_id,
				'creatorName'   => $user ? (string) $user->display_name : '用户 #' . $owner_id,
				'creatorEmail'  => $user ? (string) $user->user_email : '',
				'riskScore'     => $latest ? (int) $latest->risk_score : 0,
				'lastDecision'  => $latest ? (string) $latest->decision : '',
				'lastReasons'   => is_array( $reasons ) ? $reasons : array(),
				'history'       => array_map( static fn( object $entry ): array => array(
					'id'         => (int) $entry->id,
					'decision'   => (string) $entry->decision,
					'reviewerId' => (int) $entry->reviewer_id,
					'riskScore'  => (int) $entry->risk_score,
					'note'       => (string) $entry->note,
					'createdAt'  => (string) $entry->created_at,
				), $history ?: array() ),
			);
		}
		return $out;
	}

	/**
	 * Process the small, synchronous batch from the WordPress admin form.
	 */
	private static function approve_selected( array $selection, int $reviewer_id ): array|WP_Error {
		if ( ! $selection || count( $selection ) > 10 ) {
			return new WP_Error( 'lt_review_selection', '请勾选 1 至 10 个待审核页面。' );
		}
		$failed = array();
		foreach ( $selection as $id => $review_id ) {
			if ( ! is_int( $id ) || $id < 1 || ! is_string( $review_id ) || ! ctype_digit( $review_id ) ) {
				return new WP_Error( 'lt_review_selection', '待审核页面标识无效。' );
			}
		}
		foreach ( $selection as $id => $review_id ) {
			$result = self::approve( $id, $reviewer_id, '', (int) $review_id );
			if ( is_wp_error( $result ) ) {
				$failed[] = '#' . $id . ' ' . $result->get_error_message();
			}
		}
		return $failed ? new WP_Error( 'lt_batch_incomplete', '以下页面未通过批量操作：' . implode( '；', $failed ) ) : array();
	}

	/**
	 * Handle approve/reject/ban actions from WP Admin moderation screen.
	 */
	public static function handle_admin_post(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '无权执行审核操作。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'lt_saas_review_action', '_lt_review_nonce' );

		$action = isset( $_POST['review_action'] ) ? sanitize_key( wp_unslash( $_POST['review_action'] ) ) : '';
		$lid    = isset( $_POST['landing_id'] ) ? absint( $_POST['landing_id'] ) : 0;
		$note   = isset( $_POST['review_note'] ) ? sanitize_text_field( wp_unslash( $_POST['review_note'] ) ) : '';
		$filter = isset( $_POST['filter'] ) ? sanitize_key( wp_unslash( $_POST['filter'] ) ) : 'pending';
		$uid    = get_current_user_id();

		$res = match ( $action ) {
			'approve' => self::approve( $lid, $uid, $note, isset( $_POST['pending_review_id'] ) ? (int) $_POST['pending_review_id'] : null ),
			'batch'   => self::approve_selected( is_array( $_POST['selected'] ?? null ) ? $_POST['selected'] : array(), $uid ),
			'reject'  => self::reject( $lid, $uid, $note ),
			'ban'     => self::ban( $lid, $uid, $note ),
			default   => new WP_Error( 'invalid_action', '无效的审核操作。' ),
		};

		$msg = is_wp_error( $res ) ? 'error:' . $res->get_error_message() : 'ok:' . $action;
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'   => 'lt-saas-reviews',
					'filter' => $filter,
					'notice' => rawurlencode( $msg ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render WP Admin moderation screen (`商城运营 → 落地页审核`).
	 */
	public static function render_admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '无权访问落地页审核。', '', array( 'response' => 403 ) );
		}
		$filter = isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : 'pending'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $filter, array( 'pending', 'published', 'rejected', 'banned', 'all' ), true ) ) {
			$filter = 'pending';
		}
		$items  = self::list_queue( $filter, 80 );
		$notice = isset( $_GET['notice'] ) ? sanitize_text_field( wp_unslash( $_GET['notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs   = array(
			'pending'   => '待审核 (' . self::pending_count() . ')',
			'published' => '已发布',
			'rejected'  => '已驳回',
			'banned'    => '已下架',
			'all'       => '全部',
		);
		$mode_labels = array(
			'manual'         => '人工审核',
			'ai_then_manual' => 'AI 初审 + 人工复核',
			'ai_auto'        => 'AI 自动审核',
			'off'            => '免审直接上线',
		);
		$decision_labels = array( 'review' => '转人工', 'approve' => '通过', 'reject' => '驳回', 'ban' => '违规下架' );
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline">落地页内容审核</h1>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=lt-settings' ) ); ?>" class="page-title-action">审核与 SaaS 设置</a>
			<p class="description">
				当前审核模式：<strong><?php echo esc_html( $mode_labels[ Config::review_mode() ] ?? Config::review_mode() ); ?></strong>
				· AI 接口状态：<strong><?php echo AiService::configured() ? '已配置' : '未配置（AI 初审将安全转入人工队列）'; ?></strong>
			</p>

			<?php if ( '' !== $notice ) : ?>
				<?php $is_err = str_starts_with( $notice, 'error:' ); ?>
				<div class="notice notice-<?php echo $is_err ? 'error' : 'success'; ?> is-dismissible">
					<p><?php echo esc_html( $is_err ? substr( $notice, 6 ) : '审核操作已生效。' ); ?></p>
				</div>
			<?php endif; ?>

			<ul class="subsubsub">
				<?php
				$idx = 0;
				foreach ( $tabs as $key => $label ) :
					$idx++;
					$url = add_query_arg( array( 'page' => 'lt-saas-reviews', 'filter' => $key ), admin_url( 'admin.php' ) );
					?>
					<li>
						<a href="<?php echo esc_url( $url ); ?>" class="<?php echo $filter === $key ? 'current' : ''; ?>"><?php echo esc_html( $label ); ?></a><?php echo $idx < count( $tabs ) ? ' | ' : ''; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<br class="clear">
			<?php if ( 'pending' === $filter && $items ) : ?>
				<form id="lt-review-batch" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('确认通过并发布所选待审核页面？');">
					<input type="hidden" name="action" value="lt_saas_review_action">
					<?php wp_nonce_field( 'lt_saas_review_action', '_lt_review_nonce' ); ?>
					<button type="submit" name="review_action" value="batch" class="button">批量通过并发布（最多 10 页）</button>
				</form>
			<?php endif; ?>
			<datalist id="lt-review-reasons">
				<?php foreach ( self::REJECTION_REASONS as $reason ) : ?>
					<option value="<?php echo esc_attr( $reason ); ?>"></option>
				<?php endforeach; ?>
			</datalist>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th style="width:22%">落地页 / 路径</th>
						<th style="width:15%">创作者</th>
						<th style="width:12%">当前状态</th>
						<th style="width:23%">AI 初审 / 审核备注</th>
						<th style="width:28%">操作</th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $items ) ) : ?>
					<tr><td colspan="5">当前筛选下暂无落地页记录。</td></tr>
				<?php else : ?>
					<?php foreach ( $items as $item ) : ?>
						<?php $pending_id = 'pending' === $item['reviewStatus'] && 'review' === $item['lastDecision'] ? $item['history'][0]['id'] : 0; ?>
						<tr>
							<td>
								<?php if ( 'pending' === $filter && $pending_id ) : ?>
									<input type="checkbox" form="lt-review-batch" name="selected[<?php echo (int) $item['id']; ?>]" value="<?php echo (int) $pending_id; ?>" aria-label="<?php echo esc_attr( '选择页面 ' . $item['name'] ); ?>">
								<?php endif; ?>
								<strong><?php echo esc_html( $item['name'] ); ?></strong><br>
								<code>/p/<?php echo esc_html( $item['slug'] ); ?></code><br>
								<a href="<?php echo esc_url( $item['previewUrl'] ); ?>" target="_blank" rel="noopener">沙盒预览 ↗</a>
								<?php if ( 'published' === $item['status'] ) : ?>
									· <a href="<?php echo esc_url( $item['publicUrl'] ); ?>" target="_blank" rel="noopener">线上页 ↗</a>
								<?php endif; ?>
							</td>
							<td>
								<?php echo esc_html( $item['creatorName'] ); ?><br>
								<small><?php echo esc_html( $item['creatorEmail'] ); ?></small><br>
								<small style="color:#64748b"><?php echo esc_html( $item['submittedAt'] ); ?></small>
							</td>
							<td>
								<code><?php echo esc_html( $item['status'] ); ?></code><br>
								<small>审核：<?php echo esc_html( $item['reviewStatus'] ); ?></small>
							</td>
							<td>
								<?php if ( $item['riskScore'] > 0 ) : ?>
									<strong>风险分：<?php echo (int) $item['riskScore']; ?></strong><br>
								<?php endif; ?>
								<?php echo esc_html( $item['reviewNote'] ?: ( ! empty( $item['lastReasons'] ) ? implode( '；', $item['lastReasons'] ) : '—' ) ); ?>
								<?php if ( $item['history'] ) : ?>
									<details>
										<summary>审核历史（最近 20 条）</summary>
										<?php foreach ( $item['history'] as $entry ) : ?>
											<p>
												<?php echo esc_html( $entry['createdAt'] . ' UTC · ' . ( $entry['reviewerId'] ? '审核员 #' . $entry['reviewerId'] : '系统' ) . ' · ' . ( $decision_labels[ $entry['decision'] ] ?? $entry['decision'] ) ); ?>
												<br><?php echo esc_html( $entry['note'] ); ?>
											</p>
										<?php endforeach; ?>
									</details>
								<?php endif; ?>
							</td>
							<td>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;flex-direction:column;gap:6px">
									<input type="hidden" name="action" value="lt_saas_review_action">
									<input type="hidden" name="landing_id" value="<?php echo (int) $item['id']; ?>">
									<input type="hidden" name="filter" value="<?php echo esc_attr( $filter ); ?>">
									<?php if ( $pending_id ) : ?>
										<input type="hidden" name="pending_review_id" value="<?php echo (int) $pending_id; ?>">
									<?php endif; ?>
									<?php wp_nonce_field( 'lt_saas_review_action', '_lt_review_nonce' ); ?>
									<input type="text" list="lt-review-reasons" name="review_note" value="" maxlength="480" placeholder="选择或填写审核说明、驳回原因" class="regular-text" style="width:100%">
									<div style="display:flex;gap:6px;flex-wrap:wrap">
										<button type="submit" name="review_action" value="approve" class="button button-primary button-small">通过并发布</button>
										<button type="submit" name="review_action" value="reject" class="button button-small">驳回</button>
										<?php if ( 'banned' !== $item['status'] ) : ?>
											<button type="submit" name="review_action" value="ban" class="button button-link-delete button-small" onclick="return confirm('确认强制下架该落地页？');">违规下架</button>
										<?php endif; ?>
									</div>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	private static function extract_content_snapshot( array $landing ): array {
		$texts  = array( (string) $landing['name'] );
		$links  = array();
		$prices = array();

		$seo = is_array( $landing['seo'] ?? null ) ? $landing['seo'] : array();
		if ( ! empty( $seo['title'] ) ) {
			$texts[] = (string) $seo['title'];
		}
		if ( ! empty( $seo['description'] ) ) {
			$texts[] = (string) $seo['description'];
		}

		$walk = static function ( array $nodes ) use ( &$walk, &$texts, &$links, &$prices ): void {
			foreach ( $nodes as $n ) {
				if ( ! is_array( $n ) ) {
					continue;
				}
				$s = is_array( $n['settings'] ?? null ) ? $n['settings'] : array();
				foreach ( $s as $k => $v ) {
					if ( in_array( $k, array( 'modules', 'grids', 'tabs' ), true ) ) {
						continue;
					}
					if ( is_string( $v ) && '' !== trim( $v ) ) {
						$clean = trim( wp_strip_all_tags( $v ) );
						if ( str_contains( strtolower( (string) $k ), 'url' ) || preg_match( '#^(?:https?|javascript|vbscript):#i', $clean ) ) {
							$links[] = $clean;
						} elseif ( mb_strlen( $clean ) >= 2 ) {
							$texts[] = mb_substr( $clean, 0, 300 );
						}
					} elseif ( is_array( $v ) ) {
						if ( isset( $v['url'] ) && is_string( $v['url'] ) && '' !== trim( $v['url'] ) ) {
							$links[] = trim( $v['url'] );
						}
						foreach ( $v as $sub ) {
							if ( is_array( $sub ) ) {
								foreach ( $sub as $sk => $sv ) {
									if ( is_string( $sv ) && '' !== trim( $sv ) ) {
										$texts[] = mb_substr( trim( wp_strip_all_tags( $sv ) ), 0, 200 );
									} elseif ( is_array( $sv ) && ! empty( $sv['url'] ) && is_string( $sv['url'] ) ) {
										$links[] = trim( $sv['url'] );
									}
								}
							}
						}
					}
				}
				if ( 'checkout-embed' === ( $n['type'] ?? '' ) ) {
					$prices[] = array(
						'title'    => (string) ( $s['title'] ?? '' ),
						'currency' => (string) ( $s['currency'] ?? 'CNY' ),
						'price'    => (string) ( $s['price'] ?? '' ),
					);
				}
				if ( is_array( $s['modules'] ?? null ) ) {
					$walk( $s['modules'] );
				}
				if ( is_array( $s['grids'] ?? null ) ) {
					foreach ( $s['grids'] as $col ) {
						if ( is_array( $col ) ) {
							$walk( $col );
						}
					}
				}
				if ( is_array( $s['tabs'] ?? null ) ) {
					foreach ( $s['tabs'] as $panel ) {
						if ( is_array( $panel ) ) {
							$walk( $panel );
						}
					}
				}
			}
		};

		foreach ( $landing['variants'] as $v ) {
			if ( 'paused' === ( $v['status'] ?? 'active' ) ) {
				continue;
			}
			$tree = Context::run( (int) $landing['workspaceId'], true, static fn(): array => Tree::load( (int) $v['wpPostId'] ) );
			$walk( $tree );
		}

		return array(
			'name'   => (string) $landing['name'],
			'texts'  => array_slice( array_values( array_unique( $texts ) ), 0, 80 ),
			'links'  => array_slice( array_values( array_unique( $links ) ), 0, 40 ),
			'prices' => $prices,
		);
	}

	/**
	 * Deterministic rule check + optional LLM structured compliance audit.
	 *
	 * @return array{decision:string,riskScore:int,reasons:array<int,string>}
	 */
	private static function evaluate_content( array $snapshot, string $mode, int $user_id ): array {
		$joined  = implode( "\n", array_merge( $snapshot['texts'], $snapshot['links'] ) );
		$reasons = array();
		foreach ( self::HARD_REJECT_PATTERNS as $regex => $label ) {
			if ( preg_match( $regex, $joined ) ) {
				$reasons[] = $label;
			}
		}
		if ( ! empty( $reasons ) ) {
			return array(
				'decision'  => 'reject',
				'riskScore' => 95,
				'reasons'   => $reasons,
			);
		}

		if ( 'manual' === $mode ) {
			if ( QuotaGuard::skip_review_for_user( $user_id ) ) {
				return array(
					'decision'  => 'approve',
					'riskScore' => 0,
					'reasons'   => array( '已通过规则检查，按会员方案免人工审核。' ),
				);
			}
			return array(
				'decision'  => 'review',
				'riskScore' => 10,
				'reasons'   => array( '站点当前为人工审核模式，已进入后台待审队列。' ),
			);
		}

		// AI review modes: call configured OpenAI-compatible model, or safely route to human queue if unconfigured/unavailable.
		if ( ! AiService::configured() ) {
			return array(
				'decision'  => 'review',
				'riskScore' => 20,
				'reasons'   => array( 'AI 审核接口未配置，已自动转入人工审核队列。' ),
			);
		}

		$system = 'You are a strict web content safety & compliance auditor for a landing page platform. '
			. 'Inspect the provided landing page text, links, and checkout items for fraud, phishing, gambling, pornography, illegal goods, malware, or deceptive impersonation. '
			. 'Return ONLY valid JSON: {"decision":"approve"|"review"|"reject","riskScore":0-100,"reasons":["short Chinese reason"]}. '
			. 'Use "approve" for legitimate business, SaaS, education, foreign trade B2B, event, or consulting pages (riskScore <= 25). '
			. 'Use "review" for borderline/uncertain claims (riskScore 26-70). Use "reject" for clearly illegal/fraudulent/abusive pages (riskScore >= 71).';
		$llm = AiService::call_structured_json( $system, (string) wp_json_encode( $snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		if ( is_wp_error( $llm ) || ! is_array( $llm['data'] ?? null ) ) {
			return array(
				'decision'  => 'review',
				'riskScore' => 25,
				'reasons'   => array( 'AI 审核服务暂不可用，已安全转入人工审核队列。' ),
			);
		}

		$data     = $llm['data'];
		$decision = in_array( $data['decision'] ?? '', array( 'approve', 'review', 'reject' ), true ) ? (string) $data['decision'] : 'review';
		$score    = max( 0, min( 100, (int) ( $data['riskScore'] ?? 30 ) ) );
		$ai_reasons = array();
		if ( is_array( $data['reasons'] ?? null ) ) {
			foreach ( array_slice( $data['reasons'], 0, 5 ) as $r ) {
				if ( is_scalar( $r ) && '' !== trim( (string) $r ) ) {
					$ai_reasons[] = mb_substr( sanitize_text_field( (string) $r ), 0, 120 );
				}
			}
		}

		if ( 'ai_then_manual' === $mode && 'approve' === $decision && $score > 25 ) {
			$decision = 'review';
		}
		if ( 'ai_auto' === $mode && 'review' === $decision && $score <= 45 ) {
			$decision = 'approve';
		}

		return array(
			'decision'  => $decision,
			'riskScore' => $score,
			'reasons'   => $ai_reasons,
		);
	}

	private static function log_review(
		int $landing_id,
		int $workspace_id,
		int $submitter_id,
		string $mode,
		string $decision,
		int $risk_score,
		array $reasons,
		int $reviewer_id,
		string $note
	): void {
		global $wpdb;
		$wpdb->insert(
			Config::table( 'reviews' ),
			array(
				'landing_id'   => $landing_id,
				'workspace_id' => $workspace_id,
				'submitter_id' => $submitter_id,
				'mode'         => mb_substr( sanitize_key( $mode ), 0, 24 ),
				'decision'     => mb_substr( sanitize_key( $decision ), 0, 20 ),
				'risk_score'   => max( 0, min( 100, $risk_score ) ),
				'reasons_json' => wp_json_encode( $reasons, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'reviewer_id'  => $reviewer_id,
				'note'         => mb_substr( sanitize_text_field( $note ), 0, 500 ),
				'created_at'   => Config::now(),
			),
			array( '%d', '%d', '%d', '%s', '%s', '%d', '%s', '%d', '%s', '%s' )
		);
	}

	private static function notify_creator( array $landing, string $title, string $message ): void {
		if ( ! class_exists( Notifications::class ) ) {
			return;
		}
		$ws       = Workspaces::get( (int) ( $landing['workspaceId'] ?? 0 ) );
		$owner_id = $ws ? (int) ( $ws['ownerUserId'] ?? 0 ) : 0;
		if ( $owner_id > 0 ) {
			Notifications::send( $owner_id, $title, $message );
		}
	}
}
