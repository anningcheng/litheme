<?php
namespace Litheme\Commerce\Storefront;

defined( 'ABSPATH' ) || exit;

/** 商城前台的共享模板上下文、渲染与提示页辅助（模板仍通过 Storefront::context() 读取）。 */
final class View {
	/** @var array<string,mixed> 传递给当前商城模板的数据。 */
	private static array $context = [];

	/** 返回当前渲染上下文，供 Storefront::context() 提供给模板。 */
	public static function context(): array {
		return self::$context;
	}

	public static function default_actions(): array {
		$actions = [ [ 'label' => '返回商城', 'url' => Urls::shop_url(), 'primary' => true ] ];
		$orders  = Urls::account_url( 'orders' );
		if ( is_user_logged_in() && $orders !== '' ) {
			$actions[] = [ 'label' => '我的订单', 'url' => $orders, 'primary' => false ];
		} else {
			$actions[] = [ 'label' => '查询订单', 'url' => Urls::lookup_url(), 'primary' => false ];
		}
		return $actions;
	}

	/**
	 * @param array<int,array{label:string,url:string,primary?:bool}> $actions
	 * @param array<string,mixed>                                     $extra
	 */
	public static function notice( string $title, string $message, int $status = 400, array $actions = [], array $extra = [] ): void {
		self::render(
			'notice.php',
			array_merge(
				[
					'eyebrow' => '提示',
					'title'   => $title,
					'message' => $message,
					'tone'    => 'error',
					'actions' => $actions ?: self::default_actions(),
					'hint'    => '',
				],
				$extra
			),
			$title,
			$status,
			[ 'lt-commerce--notice' ],
			true
		);
	}

	public static function page_missing( string $message = '' ): void {
		self::notice(
			'页面不存在',
			$message !== '' ? $message : '你访问的页面不存在，可能已下架或链接有误。',
			404,
			[
				[ 'label' => '返回商城', 'url' => Urls::shop_url(), 'primary' => true ],
				[ 'label' => '查询订单', 'url' => Urls::lookup_url(), 'primary' => false ],
			],
			[ 'eyebrow' => '404', 'tone' => 'warn' ]
		);
	}

	public static function order_missing(): void {
		self::notice(
			'订单不存在',
			'订单不存在，或你无权查看该订单。请核对订单号与访问链接后重试。',
			404,
			self::default_actions(),
			[ 'eyebrow' => '订单', 'tone' => 'warn' ]
		);
	}

	public static function service_unavailable( string $message = '商城服务暂不可用，请稍后再试。' ): void {
		self::notice(
			'服务暂不可用',
			$message,
			503,
			[
				[ 'label' => '返回商城', 'url' => Urls::shop_url(), 'primary' => true ],
				[ 'label' => '返回首页', 'url' => home_url( '/' ), 'primary' => false ],
			],
			[ 'eyebrow' => '商城', 'tone' => 'warn' ]
		);
	}

	public static function render( string $template, array $context, string $title, int $status = 200, array $body_classes = [], bool $private = true ): void {
		self::$context = $context;
		status_header( $status );
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$full = $site !== '' ? $title . ' · ' . $site : $title;
		add_filter( 'pre_get_document_title', static fn() => $full, 30 );
		add_filter(
			'body_class',
			static function ( array $classes ) use ( $body_classes ): array {
				return array_merge( $classes, [ 'lt-commerce-active' ], $body_classes );
			}
		);
		if ( $private ) {
			add_filter( 'wp_robots', 'wp_robots_no_robots' );
		}
		$file = LITHEME_DIR . '/templates/commerce/' . $template;
		add_filter( 'template_include', static fn() => $file, 99 );
	}
}
