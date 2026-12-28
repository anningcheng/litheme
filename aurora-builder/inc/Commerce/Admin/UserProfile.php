<?php
namespace Litheme\Commerce\Admin;

use Litheme\Commerce\Groups;

defined( 'ABSPATH' ) || exit;

/** WordPress 用户资料与列表中的商城用户分组扩展。 */
final class UserProfile {
	public static function profile_group_field( $user ): void {
		if ( ! current_user_can( self::CAP ) || ! class_exists( Groups::class ) ) {
			return;
		}
		$user_id = (int) ( $user->ID ?? 0 );
		if ( $user_id < 1 ) {
			return;
		}
		$groups  = Support::all_groups();
		$current = (int) get_user_meta( $user_id, '_lt_group_id', true );
		$ids     = array_map( static fn( $group ) => (int) $group['id'], $groups );
		if ( $current > 0 && ! in_array( $current, $ids, true ) ) {
			$current = 0;
		}
		wp_nonce_field( 'lt_commerce_user_group_' . $user_id, 'lt_commerce_user_group_nonce' );
		?>
		<h2>商城用户分组</h2>
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="lt-commerce-group-id">用户分组</label></th>
				<td>
					<select name="lt_commerce_group_id" id="lt-commerce-group-id">
						<option value="0" <?php selected( $current, 0 ); ?>>不指定（跟随默认组与会员方案）</option>
						<?php foreach ( $groups as $group ) : ?>
							<option value="<?php echo (int) $group['id']; ?>" <?php selected( $current, (int) $group['id'] ); ?>>
								<?php echo esc_html( $group['name'] . ( $group['is_default'] ? '（默认组）' : '' ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="description">显式分组优先于默认组；会员方案带来的分组权益仍然生效。选择“不指定”会清空该用户的显式分组。</p>
				</td>
			</tr>
		</table>
		<?php
	}

	public static function new_user_group_field( $type = 'add-new-user' ): void {
		if ( 'add-new-user' !== $type || ! current_user_can( self::CAP ) || ! class_exists( Groups::class ) ) {
			return;
		}
		$groups = Support::all_groups();
		wp_nonce_field( 'lt_commerce_user_group_new', 'lt_commerce_user_group_nonce' );
		?>
		<h2>商城用户分组</h2>
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="lt-commerce-group-id">用户分组</label></th>
				<td>
					<select name="lt_commerce_group_id" id="lt-commerce-group-id">
						<option value="0" selected>不指定（跟随默认组）</option>
						<?php foreach ( $groups as $group ) : ?>
							<option value="<?php echo (int) $group['id']; ?>">
								<?php echo esc_html( $group['name'] . ( $group['is_default'] ? '（默认组）' : '' ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="description">可在此直接为新用户指定商城分组，留空则跟随默认组。</p>
				</td>
			</tr>
		</table>
		<?php
	}

	public static function save_profile_group( $user_id ): void {
		$user_id = (int) $user_id;
		if ( $user_id < 1 || ! current_user_can( self::CAP ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		if ( ! isset( $_POST['lt_commerce_user_group_nonce'], $_POST['lt_commerce_group_id'] ) || ! is_string( $_POST['lt_commerce_user_group_nonce'] ) || ! is_scalar( $_POST['lt_commerce_group_id'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['lt_commerce_user_group_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'lt_commerce_user_group_' . $user_id ) ) {
			return;
		}
		if ( ! class_exists( Groups::class ) ) {
			return;
		}
		$group_id = absint( wp_unslash( (string) $_POST['lt_commerce_group_id'] ) );
		if ( $group_id > 0 && ! Support::get_group( $group_id ) ) {
			return;
		}
		Groups::assign( $user_id, $group_id );
	}

	public static function save_new_user_group( $user_id ): void {
		$user_id = (int) $user_id;
		if ( $user_id < 1 || ! current_user_can( self::CAP ) ) {
			return;
		}
		if ( ! isset( $_POST['lt_commerce_user_group_nonce'], $_POST['lt_commerce_group_id'] ) || ! is_string( $_POST['lt_commerce_user_group_nonce'] ) || ! is_scalar( $_POST['lt_commerce_group_id'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['lt_commerce_user_group_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'lt_commerce_user_group_new' ) ) {
			return;
		}
		if ( ! class_exists( Groups::class ) ) {
			return;
		}
		$group_id = absint( wp_unslash( (string) $_POST['lt_commerce_group_id'] ) );
		if ( $group_id > 0 && Support::get_group( $group_id ) ) {
			Groups::assign( $user_id, $group_id );
		}
	}

	public static function user_columns( array $columns ): array {
		if ( current_user_can( self::CAP ) ) {
			$columns['lt_group']  = '用户分组';
			$columns['lt_wallet'] = '钱包余额';
			$columns['lt_points'] = '积分';
		}
		return $columns;
	}

	public static function user_column_value( string $value, string $column, int $user_id ): string {
		if ( ! in_array( $column, array( 'lt_group', 'lt_wallet', 'lt_points' ), true ) || ! current_user_can( self::CAP ) ) {
			return $value;
		}
		if ( ! \Litheme\Commerce\Admin::ensure_installed() ) {
			return '—';
		}
		$user_id = (int) $user_id;

		if ( 'lt_group' === $column ) {
			static $groups_cache = null;
			if ( null === $groups_cache ) {
				$groups_cache = Support::all_groups();
			}
			$explicit = (int) get_user_meta( $user_id, '_lt_group_id', true );
			$group    = null;
			foreach ( $groups_cache as $candidate ) {
				if ( (int) $candidate['id'] === $explicit ) {
					$group = $candidate;
					break;
				}
			}
			$is_default = false;
			if ( ! $group ) {
				foreach ( $groups_cache as $candidate ) {
					if ( ! empty( $candidate['is_default'] ) ) {
						$group      = $candidate;
						$is_default = true;
						break;
					}
				}
			}
			if ( ! $group ) {
				return '—';
			}
			$color = sanitize_hex_color( (string) $group['badge_color'] ) ?: '#64748b';
			$label = (string) $group['name'] . ( $is_default ? '（默认）' : '' );
			return '<span style="display:inline-flex;align-items:center;gap:5px;white-space:nowrap"><span aria-hidden="true" style="width:8px;height:8px;border-radius:50%;background:' . esc_attr( $color ) . '"></span>' . esc_html( $label ) . '</span>';
		}

		global $wpdb;
		$wallets = Db::table( 'wallets' );
		$points  = Db::table( 'point_accounts' );
		$row     = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT (SELECT balance FROM {$wallets} WHERE user_id = %d) AS wallet_balance, (SELECT balance FROM {$points} WHERE user_id = %d) AS point_balance",
				$user_id,
				$user_id
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- 内部表名，值已预处理。
		$balances = array(
			'wallet' => (int) ( $row['wallet_balance'] ?? 0 ),
			'points' => (int) ( $row['point_balance'] ?? 0 ),
		);
		if ( 'lt_wallet' === $column ) {
			return esc_html( Money::format( $balances['wallet'] ) );
		}
		return esc_html( number_format_i18n( $balances['points'] ) );
	}
}
