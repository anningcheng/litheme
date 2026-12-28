<?php
namespace Litheme\Core;

defined( 'ABSPATH' ) || exit;

/** 用户中心分区扩展契约：业务模块通过它注入菜单、视图数据与表单处理。 */
interface AccountSectionProvider {
	/** @return string[] 会员分区键。 */
	public function member_sections(): array;

	/** @return string[] 访客分区键。 */
	public function guest_sections(): array;

	/**
	 * 返回菜单项映射：分区键 => [icon, label, group, url, full, order?, badge?]。
	 *
	 * @return array<string,array>
	 */
	public function menu_items( int $user_id ): array;

	/** 返回会员分区视图数据；不处理该分区时返回 null。 */
	public function member_view( string $section, int $user_id, int $page, array $context ): ?array;

	/** 返回任意分区视图的附加字段。 */
	public function view_extras( string $section, int $user_id, int $page, array $data, array $context ): array;

	/** 返回访客分区视图的附加字段。 */
	public function guest_view( string $section, array $context ): array;

	/**
	 * 处理分区 POST；返回 null 表示不处理。
	 *
	 * 返回数组可包含：error、notice、saved、redirect、json_thread、old、
	 * send_code（发送验证码结果）或 guest_success（logged_in|registered）。
	 */
	public function handle_post( string $section, int $user_id, string $action, array $context ): ?array;
}
