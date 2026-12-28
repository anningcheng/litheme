<?php
namespace Litheme\Commerce\Admin;

use Litheme\Commerce\Admin\Data\CatalogData;
use Litheme\Commerce\Admin\Data\GrowthData;
use Litheme\Commerce\Admin\Data\OrdersData;
use Litheme\Commerce\Admin\Data\OverviewData;

defined( 'ABSPATH' ) || exit;

/** 商城运营后台各视图数据入口。 */
final class Data {
	public static function build( string $view ): array {
		return match ( $view ) {
			'orders' => OrdersData::build(),
			'products', 'plans', 'vouchers' => CatalogData::build( $view ),
			'affiliates', 'groups' => GrowthData::build( $view ),
			'overview' => OverviewData::build(),
			default => OverviewData::build(),
		};
	}
}
