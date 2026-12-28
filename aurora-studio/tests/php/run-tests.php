<?php
/**
 * 无第三方依赖的 PHP 自动化测试。
 *
 * 运行：php aurora-studio/tests/php/run-tests.php
 */

define( 'ABSPATH', '/' );

$GLOBALS['__tests'] = array( 'passed' => 0, 'failed' => 0 );

function lt_test( string $name, callable $callback ): void {
	try {
		$callback();
		$GLOBALS['__tests']['passed']++;
		echo "  PASS  {$name}\n";
	} catch ( \Throwable $e ) {
		$GLOBALS['__tests']['failed']++;
		echo "  FAIL  {$name}: {$e->getMessage()}\n";
	}
}

function lt_assert_same( mixed $expected, mixed $actual, string $message = '' ): void {
	if ( $expected !== $actual ) {
		throw new \RuntimeException(
			( $message !== '' ? $message . ' — ' : '' )
			. 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true )
		);
	}
}

function lt_assert_true( bool $condition, string $message = 'assertion failed' ): void {
	if ( ! $condition ) {
		throw new \RuntimeException( $message );
	}
}

// --- 最小 WordPress 运行桩：仅覆盖被测纯函数需要的函数与类。 ---
function wp_strip_all_tags( string $value ): string { return strip_tags( $value ); }
function sanitize_text_field( string $value ): string { return trim( strip_tags( $value ) ); }
function wp_json_encode( mixed $value ): string { return (string) json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); }
function esc_html( string $value ): string { return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' ); }
function esc_url_raw( string $value, array $protocols = null ): string { return $value; }
function wp_parse_url( string $url, int $component = -1 ): mixed { return parse_url( $url, $component ); }
function absint( mixed $value ): int { return abs( (int) $value ); }
function strip_shortcodes( string $text ): string { return (string) preg_replace( '/\[[^\]]*\]/', '', $text ); }
function wp_trim_words( string $text, int $num_words = 55, string $more = '…' ): string {
	$words = preg_split( '/\s+/u', trim( $text ) );
	return count( $words ) > $num_words ? implode( ' ', array_slice( $words, 0, $num_words ) ) . $more : $text;
}

$inc = dirname( __DIR__, 3 ) . '/aurora-builder/inc';

require $inc . '/Commerce/Money.php';
require $inc . '/Commerce/Db.php';
require $inc . '/Commerce/Orders/OrderRepository.php';
require $inc . '/Commerce/Wallet/WalletRepository.php';
require $inc . '/Saas/Config.php';
require $inc . '/Saas/Workspaces/WorkspaceRepository.php';
require $inc . '/Saas/Landings/LandingRepository.php';
require $inc . '/Saas/Settlements/SettlementRepository.php';
require $inc . '/Commerce/Content/Parser.php';
require $inc . '/Core/Settings.php';
require $inc . '/Core/ModuleRegistry.php';
require $inc . '/Commerce/Orders.php';
require $inc . '/Commerce/Products/ProductRepository.php';

echo "Money\n";
lt_test( 'parse 元金额为分，兼容逗号与人民币符号', function (): void {
	lt_assert_same( 990, \Litheme\Commerce\Money::parse( '9.90' ) );
	lt_assert_same( 12900, \Litheme\Commerce\Money::parse( '￥129' ) );
	lt_assert_same( 688, \Litheme\Commerce\Money::parse( '6.88' ) );
} );
lt_test( 'parse 拒绝负金额和超过两位小数', function (): void {
	lt_assert_same( null, \Litheme\Commerce\Money::parse( '-1' ) );
	lt_assert_same( null, \Litheme\Commerce\Money::parse( '1.234' ) );
	lt_assert_same( null, \Litheme\Commerce\Money::parse( 'abc' ) );
} );
lt_test( 'parse_signed/plain/format 往返一致', function (): void {
	lt_assert_same( -1250, \Litheme\Commerce\Money::parse_signed( '-12.50' ) );
	lt_assert_same( '12.50', \Litheme\Commerce\Money::plain( 1250 ) );
	lt_assert_same( '¥1,234.50', \Litheme\Commerce\Money::format( 123450 ) );
} );

echo "Content\\Parser\n";
lt_test( 'normalize_key / dom_id / clean_text', function (): void {
	lt_assert_same( 'hello-world', \Litheme\Commerce\Content\Parser::normalize_key( '  hello-world  ' ) );
	lt_assert_same( 'a-b-c', \Litheme\Commerce\Content\Parser::dom_id( 'a b/c' ) );
	lt_assert_same( '', \Litheme\Commerce\Content\Parser::clean_text( array( 'x' ) ) );
	lt_assert_same( '标题', \Litheme\Commerce\Content\Parser::clean_text( '  标题  ' ) );
} );
lt_test( 'content_key 显式 key 优先且稳定', function (): void {
	lt_assert_same( 'my-key', \Litheme\Commerce\Content\Parser::content_key( array( 'key' => ' my-key ' ) ) );
	$a = \Litheme\Commerce\Content\Parser::content_key( array( 'title' => 'T', 'price' => '1.00', 'teaser' => 'x' ) );
	$b = \Litheme\Commerce\Content\Parser::content_key( array( 'title' => 'T', 'price' => '1.00', 'teaser' => 'x' ) );
	lt_assert_same( $a, $b );
	lt_assert_true( str_starts_with( $a, 'b' ) && strlen( $a ) === 17 );
} );
lt_test( 'download_key / text_to_html / plain_text', function (): void {
	lt_assert_true( str_starts_with( \Litheme\Commerce\Content\Parser::download_key( array( 'file' => 'https://example.test/a.pdf' ) ), 'd' ) );
	lt_assert_same( '<p>A &amp; B</p>', \Litheme\Commerce\Content\Parser::text_to_html( 'A & B' ) );
	lt_assert_same( 'Hello…', \Litheme\Commerce\Content\Parser::plain_text( '<p>Hello world</p>', 1, 10 ) );
} );

echo "Settings\n";
lt_test( 'Settings::schema 保留 13 个分组与 219 个字段', function (): void {
	$schema = \Litheme\Core\Settings::schema();
	lt_assert_same( 13, count( $schema ) );
	$fields = 0;
	$names  = array();
	foreach ( $schema as $group ) {
		$fields += count( $group['fields'] );
		foreach ( array_keys( $group['fields'] ) as $name ) $names[] = $name;
	}
	lt_assert_same( 219, $fields );
	lt_assert_same( $fields, count( array_unique( $names ) ) );
} );

echo "Orders status labels\n";
lt_test( 'Orders status_label / fulfillment_label', function (): void {
	lt_assert_same( '待支付', \Litheme\Commerce\Orders::status_label( 'pending' ) );
	lt_assert_same( '已退款', \Litheme\Commerce\Orders::status_label( 'refunded' ) );
	lt_assert_same( '已履约', \Litheme\Commerce\Orders::fulfillment_label( 'done' ) );
	lt_assert_same( '未知状态', \Litheme\Commerce\Orders::status_label( 'nope' ) );
} );

echo "ModuleRegistry scope\n";
lt_test( 'ModuleRegistry::ids 区分 site 与 landing 作用域', function (): void {
	$site    = \Litheme\Core\ModuleRegistry::ids( 'site' );
	$landing = \Litheme\Core\ModuleRegistry::ids( 'landing' );
	lt_assert_same( 47, count( $site ) );
	lt_assert_same( 40, count( $landing ) );
	lt_assert_true( in_array( 'post-collection', $site, true ) );
	lt_assert_true( ! in_array( 'post-collection', $landing, true ) );
} );

echo "Repository table names\n";
$GLOBALS['wpdb'] = new class {
	public string $prefix = 'wp_';
	public function prepare( string $query, mixed ...$args ): string { return $query; }
	public function get_var( string $query ): mixed { return 0; }
	public function get_col( string $query ): array { return array(); }
	public function get_results( string $query ): array { return array(); }
	public function get_row( string $query ): mixed { return null; }
};

lt_test( 'OrderRepository 表名与表前缀', function (): void {
	lt_assert_same( 'wp_lt_c_orders', \Litheme\Commerce\Orders\OrderRepository::table() );
} );
lt_test( 'WalletRepository 表名白名单', function (): void {
	lt_assert_same( 'wp_lt_c_wallets', \Litheme\Commerce\Wallet\WalletRepository::table( 'wallets' ) );
	lt_assert_same( 'wp_lt_c_wallet_log', \Litheme\Commerce\Wallet\WalletRepository::table( 'wallet_log' ) );
	try {
		\Litheme\Commerce\Wallet\WalletRepository::table( 'not-a-table' );
		throw new \RuntimeException( 'expected InvalidArgumentException' );
	} catch ( \InvalidArgumentException $e ) {
		lt_assert_true( str_contains( $e->getMessage(), 'not-a-table' ) );
	}
} );
lt_test( 'Workspace/Landing/Settlement Repository 表名', function (): void {
	lt_assert_same( 'wp_lt_s_workspaces', \Litheme\Saas\Workspaces\WorkspaceRepository::table( 'workspaces' ) );
	lt_assert_same( 'wp_lt_s_landings', \Litheme\Saas\Landings\LandingRepository::table( 'landings' ) );
	lt_assert_same( 'wp_lt_s_settlements', \Litheme\Saas\Settlements\SettlementRepository::table() );
} );

echo "Repository read helpers\n";
lt_test( 'WalletRepository::balance 委托 wpdb 并返回整数', function (): void {
	$fake = new class {
		public string $prefix = 'wp_';
		public function prepare( string $query, mixed ...$args ): string { return $query . '|' . implode( ',', array_map( 'strval', $args ) ); }
		public function get_var( string $query ): mixed { return '1234'; }
	};
	$GLOBALS['wpdb'] = $fake;
	lt_assert_same( 1234, \Litheme\Commerce\Wallet\WalletRepository::balance( 7 ) );
	lt_assert_same( 0, \Litheme\Commerce\Wallet\WalletRepository::balance( 0 ) );
} );
lt_test( 'OrderRepository::expired_pending_ids 返回整数 ID 数组', function (): void {
	$GLOBALS['wpdb'] = new class {
		public string $prefix = 'wp_';
		public function prepare( string $query, mixed ...$args ): string { return $query; }
		public function get_col( string $query ): array { return array( '3', '8' ); }
	};
	lt_assert_same( array( 3, 8 ), \Litheme\Commerce\Orders\OrderRepository::expired_pending_ids( '2026-01-01 00:00:00' ) );
} );

echo "商城商品自定义文章类型\n";
lt_test( 'ProductRepository 常量与元数据键固定', function (): void {
	lt_assert_same( 'lt_commerce_product', \Litheme\Commerce\Products\ProductRepository::TYPE );
	lt_assert_same( '_lt_shop_price', \Litheme\Commerce\Products\ProductRepository::META['price'] );
	lt_assert_same( '_lt_shop_delivery_type', \Litheme\Commerce\Products\ProductRepository::META['delivery_type'] );
	lt_assert_same( '_lt_shop_legacy_id', \Litheme\Commerce\Products\ProductRepository::META['legacy_id'] );
} );

echo "\n";
$tests = $GLOBALS['__tests'];
echo sprintf( "PHP tests: %d passed, %d failed\n", $tests['passed'], $tests['failed'] );
exit( $tests['failed'] > 0 ? 1 : 0 );
