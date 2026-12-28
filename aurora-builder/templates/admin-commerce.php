<?php
/**
 * Litheme 商城运营管理后台页面（Vue 3 + Naive UI 应用挂载点）。
 *
 * 数据与动作均由 /litheme/v1/commerce-admin/* REST 接口提供。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

$view      = isset( $data['view'] ) && is_string( $data['view'] ) ? $data['view'] : 'overview';
$installed = ! empty( $data['installed'] );

if ( ! $installed ) :
	?>
	<div class="wrap lt-commerce">
		<h1>商城数据表尚未就绪</h1>
		<div class="notice notice-error"><p>商城数据表尚未完成初始化。请确认数据库账号具备建表权限，然后刷新本页重试。</p></div>
		<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=lt-commerce' ) ); ?>">重新加载</a>
	</div>
	<?php
	return;
endif;
?>
<div class="wrap lt-commerce lt-commerce--<?php echo esc_attr( $view ); ?>">
	<div id="lt-admin-app" data-screen="commerce" data-view="<?php echo esc_attr( $view ); ?>"></div>
	<noscript><p>商城运营后台需要启用 JavaScript。</p></noscript>
</div>
