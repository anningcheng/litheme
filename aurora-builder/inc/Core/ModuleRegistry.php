<?php
namespace Litheme\Core;

final class ModuleRegistry {
	private const MAP = [
		'container' => \Litheme\Modules\Layout\ContainerModule::class,
		'grid' => \Litheme\Modules\Layout\GridModule::class,
		'saved-block' => \Litheme\Modules\Layout\SavedBlockModule::class,
		'section' => \Litheme\Modules\Layout\SectionModule::class,
		'sidebar-layout' => \Litheme\Modules\Layout\SidebarLayoutModule::class,
		'tabs' => \Litheme\Modules\Layout\TabsModule::class,
		'alert' => \Litheme\Modules\Basic\AlertModule::class,
		'button-group' => \Litheme\Modules\Basic\ButtonGroupModule::class,
		'checklist' => \Litheme\Modules\Basic\ChecklistModule::class,
		'code-embed' => \Litheme\Modules\Basic\CodeEmbedModule::class,
		'divider' => \Litheme\Modules\Basic\DividerModule::class,
		'gallery' => \Litheme\Modules\Basic\GalleryModule::class,
		'heading' => \Litheme\Modules\Basic\HeadingModule::class,
		'image' => \Litheme\Modules\Basic\ImageModule::class,
		'rich-text' => \Litheme\Modules\Basic\RichTextModule::class,
		'video' => \Litheme\Modules\Basic\VideoModule::class,
		'carousel' => \Litheme\Modules\Marketing\CarouselModule::class,
		'color-cards' => \Litheme\Modules\Marketing\ColorCardsModule::class,
		'feature-grid' => \Litheme\Modules\Marketing\FeatureGridModule::class,
		'logo-wall' => \Litheme\Modules\Marketing\LogoWallModule::class,
		'pricing' => \Litheme\Modules\Marketing\PricingModule::class,
		'process-steps' => \Litheme\Modules\Marketing\ProcessStepsModule::class,
		'showcase-split' => \Litheme\Modules\Marketing\ShowcaseSplitModule::class,
		'slider' => \Litheme\Modules\Marketing\SliderModule::class,
		'stats-counter' => \Litheme\Modules\Marketing\StatsCounterModule::class,
		'tab-showcase' => \Litheme\Modules\Marketing\TabShowcaseModule::class,
		'testimonials' => \Litheme\Modules\Marketing\TestimonialsModule::class,
		'timeline' => \Litheme\Modules\Marketing\TimelineModule::class,
		'accordion' => \Litheme\Modules\Dynamic\AccordionModule::class,
		'account' => \Litheme\Modules\Dynamic\AccountModule::class,
		'anchor-nav' => \Litheme\Modules\Dynamic\AnchorNavModule::class,
		'breadcrumb' => \Litheme\Modules\Dynamic\BreadcrumbModule::class,
		'countdown' => \Litheme\Modules\Dynamic\CountdownModule::class,
		'doc-center' => \Litheme\Modules\Dynamic\DocCenterModule::class,
		'map-card' => \Litheme\Modules\Dynamic\MapCardModule::class,
		'post-collection' => \Litheme\Modules\Dynamic\PostCollectionModule::class,
		'product-showcase' => \Litheme\Modules\Dynamic\ProductShowcaseModule::class,
		'search-bar' => \Litheme\Modules\Dynamic\SearchBarModule::class,
		'typewriter' => \Litheme\Modules\Dynamic\TypewriterModule::class,
		'popup-modal' => \Litheme\Modules\Conversion\PopupModalModule::class,
		'sticky-showcase' => \Litheme\Modules\Conversion\StickyShowcaseModule::class,
		'lottie-motion' => \Litheme\Modules\Conversion\LottieMotionModule::class,
		'lead-form' => \Litheme\Modules\Conversion\LeadFormModule::class,
		'wechat-lead' => \Litheme\Modules\Conversion\WechatLeadModule::class,
		'global-contact' => \Litheme\Modules\Conversion\GlobalContactModule::class,
		'checkout-embed' => \Litheme\Modules\Conversion\CheckoutEmbedModule::class,
		'waitlist-referral' => \Litheme\Modules\Conversion\WaitlistReferralModule::class,
	];

	/**
	 * 与宿主 WordPress 站点的文章、商品、文档、侧边栏或账号页面紧密耦合的模块。
	 * 在多租户 SaaS 落地页模式下会被禁用。
	 */
	private const SITE_ONLY = [
		'sidebar-layout',
		'post-collection',
		'product-showcase',
		'doc-center',
		'account',
		'search-bar',
		'breadcrumb',
	];

	public static function allowed_in_scope(string $id, string $scope = 'site'): bool {
		if (!isset(self::MAP[$id])) return false;
		if ($scope === 'landing' && in_array($id, self::SITE_ONLY, true)) return false;
		return true;
	}

	public static function get(string $id): ?AbstractModule {
		static $instances = [];
		if (!isset(self::MAP[$id])) return null;
		$class = self::MAP[$id];
		return $instances[$id] ??= new $class();
	}

	public static function definitions(string $scope = 'site'): array {
		$ids = self::ids( $scope );
		return array_map(fn($id)=>self::get($id)->to_array(),$ids);
	}

	/** 返回指定作用域可用的模块 ID。 */
	public static function ids( string $scope = 'site' ): array {
		return array_values( array_filter( array_keys( self::MAP ), fn( $id ) => self::allowed_in_scope( $id, $scope ) ) );
	}

	public static function count(string $scope = 'site'): int {
		if ($scope === 'landing') {
			return count(array_diff(array_keys(self::MAP), self::SITE_ONLY));
		}
		return count(self::MAP);
	}
}
