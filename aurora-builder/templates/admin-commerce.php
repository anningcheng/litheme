<?php
/**
 * Litheme 商城运营管理后台页面。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

use Litheme\Commerce\Admin;
use Litheme\Commerce\Memberships;
use Litheme\Commerce\Money;
use Litheme\Commerce\Shop;

$view        = isset( $data['view'] ) && is_string( $data['view'] ) ? $data['view'] : 'overview';
$installed   = ! empty( $data['installed'] );
$fatal_error = isset( $data['fatal_error'] ) ? (string) $data['fatal_error'] : '';

$open_form = static function ( string $lt_action, array $hidden = array(), string $class = '', string $confirm = '' ): void {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lt-form ' . esc_attr( $class ) . '"';
	if ( '' !== $confirm ) {
		echo ' data-lt-confirm="' . esc_attr( $confirm ) . '"';
	}
	echo '>';
	echo '<input type="hidden" name="action" value="lt_commerce_action">';
	echo '<input type="hidden" name="lt_action" value="' . esc_attr( $lt_action ) . '">';
	foreach ( $hidden as $name => $value ) {
		echo '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '">';
	}
	wp_nonce_field( Admin::NONCE, Admin::NONCE_FIELD, false );
};

$close_form = static function (): void {
	echo '</form>';
};

$render_service_missing = static function ( string $service ): void {
	echo '<div class="lt-card lt-empty lt-empty--error">';
	echo '<span class="lt-empty__icon dashicons dashicons-warning" aria-hidden="true"></span>';
	echo '<h2>核心服务尚未加载</h2>';
	echo '<p>' . esc_html( $service ) . '尚未加载，请稍后刷新页面重试。</p>';
	echo '</div>';
};

$render_inline_error = static function ( string $message ): void {
	echo '<div class="lt-inline-alert lt-inline-alert--error" role="alert"><span class="dashicons dashicons-warning" aria-hidden="true"></span><span>' . esc_html( $message ) . '</span></div>';
};

$empty_table = static function ( int $colspan, string $title, string $description = '' ): void {
	echo '<tr class="lt-empty-row"><td colspan="' . (int) $colspan . '"><div class="lt-empty lt-empty--table">';
	echo '<span class="lt-empty__icon dashicons dashicons-portfolio" aria-hidden="true"></span>';
	echo '<strong>' . esc_html( $title ) . '</strong>';
	if ( '' !== $description ) {
		echo '<p>' . esc_html( $description ) . '</p>';
	}
	echo '</div></td></tr>';
};

$format_dt = static function ( $utc, string $format = 'Y-m-d H:i' ): string {
	return Admin::format_dt( is_string( $utc ) ? $utc : null, $format );
};

$order_tones = array(
	'pending'   => 'warning',
	'paid'      => 'success',
	'cancelled' => 'neutral',
	'refunded'  => 'info',
);
$fulfill_tones = array(
	'none'    => 'neutral',
	'pending' => 'warning',
	'done'    => 'success',
	'failed'  => 'danger',
);
$voucher_tones = array(
	'available' => 'success',
	'used'      => 'info',
	'disabled'  => 'neutral',
);
$withdraw_tones = array(
	'pending'    => 'warning',
	'queued'     => 'info',
	'processing' => 'warning',
	'paid'       => 'success',
	'rejected'   => 'danger',
);
$commission_tones = array(
	'available' => 'success',
	'pending'   => 'warning',
	'paid'      => 'info',
	'rejected'  => 'neutral',
);

$status_label = static function ( string $status ): string {
	$labels = array(
		'active'   => '上架中',
		'inactive' => '已下架',
	);
	return $labels[ $status ] ?? $status;
};

$delivery_label = static function ( string $type ): string {
	$labels = array(
		'cards'   => '卡密交付',
		'content' => '内容交付',
	) + Shop::PACK_TYPES;
	return $labels[ $type ] ?? $type;
};

$discount_text = static function ( int $rate ): string {
	if ( $rate >= 100 ) {
		return '无折扣';
	}
	$zhe = rtrim( rtrim( number_format( $rate / 10, 1, '.', '' ), '0' ), '.' );
	return $rate . '%（' . $zhe . ' 折）';
};

$normalize_hex = static function ( string $color ): string {
	$color = sanitize_hex_color( $color );
	if ( ! $color ) {
		return '#2563eb';
	}
	if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/i', $color, $matches ) ) {
		return '#' . $matches[1] . $matches[1] . $matches[2] . $matches[2] . $matches[3] . $matches[3];
	}
	return strtolower( $color );
};
?>
<?php if ( ! $installed || '' !== $fatal_error ) : ?>
	<div class="wrap lt-commerce">
		<div class="lt-page-head">
			<div>
				<p class="lt-eyebrow">LITHEME COMMERCE</p>
				<h1><?php echo esc_html( (string) ( $data['page_title'] ?? '商城运营' ) ); ?></h1>
				<p class="lt-page-sub">后台运营管理</p>
			</div>
		</div>
		<div class="lt-card lt-empty lt-empty--error">
			<span class="lt-empty__icon dashicons dashicons-warning" aria-hidden="true"></span>
			<h2><?php echo $installed ? '页面加载遇到问题' : '商城数据表尚未就绪'; ?></h2>
			<p>
				<?php
				echo esc_html(
					'' !== $fatal_error
						? $fatal_error
						: '商城数据表尚未完成初始化。请确认数据库账号具备建表权限，然后刷新本页重试。'
				);
				?>
			</p>
			<a class="button button-primary" href="<?php echo esc_url( Admin::page_url( $view ) ); ?>">重新加载</a>
		</div>
	</div>
	<?php return; ?>
<?php endif; ?>

<div class="wrap lt-commerce lt-commerce--<?php echo esc_attr( $view ); ?>">
<?php require __DIR__ . '/admin/commerce/' . $view . '.php'; ?>
</div>
