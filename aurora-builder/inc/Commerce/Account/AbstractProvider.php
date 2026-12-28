<?php
namespace Litheme\Commerce\Account;

use Litheme\Commerce\Money;
use Litheme\Commerce\Referrals;
use Litheme\Core\Account;
use Litheme\Core\AccountSectionProvider;
use Litheme\Core\Settings;

defined( 'ABSPATH' ) || exit;

/** 商城账号分区 Provider 的共享辅助方法。 */
abstract class AbstractProvider implements AccountSectionProvider {
	public function member_sections(): array { return []; }
	public function guest_sections(): array { return []; }
	public function menu_items( int $user_id ): array { return []; }
	public function member_view( string $section, int $user_id, int $page, array $context ): ?array { return null; }
	public function view_extras( string $section, int $user_id, int $page, array $data, array $context ): array { return []; }
	public function guest_view( string $section, array $context ): array { return []; }
	public function handle_post( string $section, int $user_id, string $action, array $context ): ?array { return null; }

	protected static function service( string $name ): bool {
		return class_exists( 'Litheme\\Commerce\\' . $name );
	}

	/** 调用商城/社交服务，且避免缺失或损坏的功能导致整站不可用。 */
	protected static function call( string $class, string $method, array $args = [] ) {
		$fqcn = 'Litheme\\Commerce\\' . $class;
		if ( ! class_exists( $fqcn ) || ! method_exists( $fqcn, $method ) ) {
			return new \WP_Error( 'lt_unavailable', '相关服务暂时不可用，请稍后重试。' );
		}
		try {
			return $fqcn::$method( ...$args );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'lt_failed', '服务暂时不可用，请稍后重试。' );
		}
	}

	protected static function val( $row, string $key, $default = '' ) {
		if ( is_array( $row ) ) return $row[ $key ] ?? $default;
		if ( is_object( $row ) ) return $row->$key ?? $default;
		return $default;
	}

	protected static function money( int $cents ): string {
		if ( class_exists( Money::class ) ) return Money::format( $cents );
		return '¥' . number_format( $cents / 100, 2 );
	}

	protected static function setting_money( string $key, float $default_yuan ): int {
		$raw = Settings::get( $key, (string) $default_yuan );
		if ( class_exists( Money::class ) ) {
			$parsed = Money::parse( $raw );
			if ( $parsed !== null ) return $parsed;
		}
		return (int) round( (float) $raw * 100 );
	}

	protected static function date_label( $value, string $format = 'Y-m-d H:i' ): string {
		if ( is_numeric( $value ) && (int) $value > 0 ) return wp_date( $format, (int) $value );
		if ( ! is_string( $value ) || $value === '' || str_starts_with( $value, '0000' ) ) return '';
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}$/', $value ) ) {
			return get_date_from_gmt( str_replace( 'T', ' ', $value ), $format );
		}
		return $value;
	}

	protected static function url( string $section = 'profile', int $page = 1, array $extra = [] ): string {
		return Account::url( $section, $page, $extra );
	}

	protected static function page_param( string $section ): string {
		return match ( $section ) {
			'favorites' => 'favorites_page',
			'notifications' => 'inbox_page',
			default => 'lt_page',
		};
	}

	protected static function page_number( string $section ): int {
		$raw = $_GET[ self::page_param( $section ) ] ?? 1;
		if ( ! is_string( $raw ) && ! is_int( $raw ) ) return 1;
		$page = filter_var( $raw, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
		return $page === false ? 1 : (int) $page;
	}

	/** @return array{page:int,pages:int,prev:string,next:string} */
	protected static function paginate( string $section, int $page, int $pages, array $extra = [] ): array {
		return [
			'page' => $page,
			'pages' => $pages,
			'prev' => $page > 1 ? self::url( $section, $page - 1, $extra ) : '',
			'next' => $page < $pages ? self::url( $section, $page + 1, $extra ) : '',
		];
	}

	protected static function field( string $key ): string {
		return is_string( $_POST[ $key ] ?? null ) ? wp_unslash( $_POST[ $key ] ) : '';
	}

	protected static function affiliate_enabled(): bool {
		if ( self::service( 'Referrals' ) && method_exists( Referrals::class, 'enabled' ) ) {
			try {
				return (bool) Referrals::enabled();
			} catch ( \Throwable $e ) {
				return false;
			}
		}
		return (string) Settings::get( 'affiliate_enabled', '1' ) === '1';
	}
}
