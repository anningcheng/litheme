<?php
/**
 * SaaS REST 控制器：租户隔离的媒体库。
 *
 * @package Litheme\Saas
 */

namespace Litheme\Saas\Rest\Controllers;

use Litheme\Saas\Config;
use Litheme\Saas\MediaVault;
use Litheme\Saas\Workspaces;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/** 处理媒体列表、上传与删除接口。 */
final class MediaController {

	public static function list_media( WP_REST_Request $request ): WP_REST_Response {
		$wid    = (int) $request['wid'];
		$limit  = (int) ( $request->get_param( 'limit' ) ?: 40 );
		$offset = (int) ( $request->get_param( 'offset' ) ?: 0 );
		$search = is_string( $request->get_param( 'search' ) ) ? (string) $request->get_param( 'search' ) : '';
		$res    = MediaVault::list_for_workspace( $wid, $limit, $offset, $search );
		$ws     = Workspaces::get( $wid );
		return new WP_REST_Response(
			array(
				'items'             => $res['items'],
				'total'             => $res['total'],
				'storageUsedBytes'  => $ws ? $ws['storageUsedBytes'] : 0,
				'storageLimitBytes' => $ws ? $ws['storageLimitBytes'] : Config::default_storage_quota_bytes(),
			),
			200
		);
	}

	public static function upload_media( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$files = $request->get_file_params();
		$file  = isset( $files['file'] ) && is_array( $files['file'] ) ? $files['file'] : array();
		$res   = MediaVault::upload( (int) $request['wid'], get_current_user_id(), $file );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$ws = Workspaces::get( (int) $request['wid'] );
		return new WP_REST_Response(
			array(
				'item'              => $res,
				'storageUsedBytes'  => $ws ? $ws['storageUsedBytes'] : 0,
				'storageLimitBytes' => $ws ? $ws['storageLimitBytes'] : Config::default_storage_quota_bytes(),
			),
			201
		);
	}

	public static function delete_media( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$res = MediaVault::delete( (int) $request['wid'], (int) $request['mid'] );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$ws = Workspaces::get( (int) $request['wid'] );
		return new WP_REST_Response(
			array(
				'deleted'           => true,
				'storageUsedBytes'  => $ws ? $ws['storageUsedBytes'] : 0,
				'storageLimitBytes' => $ws ? $ws['storageLimitBytes'] : Config::default_storage_quota_bytes(),
			),
			200
		);
	}
}
