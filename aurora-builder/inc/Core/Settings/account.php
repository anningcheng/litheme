<?php
/**
 * 主题设置分组数据：用户与商业 / 用户与登录（account）。
 *
 * 由 Settings::schema() 按原顺序加载并合并。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

return array(
			array(
				'id'          => 'account',
				'category'    => '用户与商业',
				'title'       => '用户与登录',
				'description' => '独立用户中心、手机号短信验证、扫码登录与社交互动',
				'icon'        => 'users',
				'fields'      => array(
					'account_enabled'          => array(
						'name' => 'account_enabled', 'section' => '独立用户中心', 'label' => '启用独立用户中心',
						'type' => 'toggle', 'default' => '1',
						'description' => '关闭后，登录和个人资料入口返回 WordPress 原生页面。页头入口在「页头与导航」中设置。',
					),
					'account_avatar'           => array(
						'name' => 'account_avatar', 'section' => '独立用户中心', 'label' => '允许上传头像',
						'type' => 'toggle', 'default' => '1',
						'condition' => array( 'field' => 'account_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'account_notifications'    => array(
						'name' => 'account_notifications', 'section' => '独立用户中心', 'label' => '启用系统通知',
						'type' => 'toggle', 'default' => '1',
						'condition' => array( 'field' => 'account_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'account_favorites'        => array(
						'name' => 'account_favorites', 'section' => '独立用户中心', 'label' => '启用文章收藏',
						'type' => 'toggle', 'default' => '1',
						'condition' => array( 'field' => 'account_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'account_phone_login'      => array(
						'name' => 'account_phone_login', 'section' => '手机号与短信', 'label' => '启用手机号验证码登录',
						'type' => 'toggle', 'default' => '0',
						'description' => '用户需先在账号安全中绑定手机号，或通过手机号注册。',
					),
					'account_phone_register'   => array(
						'name' => 'account_phone_register', 'section' => '手机号与短信', 'label' => '启用手机号注册',
						'type' => 'toggle', 'default' => '0',
						'description' => '仍遵循 WordPress「设置 → 常规 → 成员资格」开关；注册后自动登录。',
					),
					'sms_provider'             => array(
						'name' => 'sms_provider', 'section' => '手机号与短信', 'label' => '短信服务商',
						'type' => 'select', 'default' => 'test',
						'options' => array( 'test' => '测试模式（仅非生产环境）', 'aliyun' => '阿里云短信', 'tencent' => '腾讯云短信' ),
						'description' => '测试模式不会真实发送，验证码只在非生产环境页面显示，供本地联调使用。',
					),
					'sms_sign_name'            => array(
						'name' => 'sms_sign_name', 'section' => '手机号与短信', 'label' => '短信签名',
						'type' => 'text', 'default' => '',
					),
					'sms_template_code'        => array(
						'name' => 'sms_template_code', 'section' => '手机号与短信', 'label' => '验证码模板 Code / TemplateId',
						'type' => 'text', 'default' => '',
						'description' => '模板需包含一个验证码变量（阿里云 ${code} / 腾讯云 {1}）。',
					),
					'sms_aliyun_key'           => array(
						'name' => 'sms_aliyun_key', 'section' => '手机号与短信', 'label' => '阿里云 AccessKey ID',
						'type' => 'text', 'default' => '',
					),
					'sms_aliyun_secret'        => array(
						'name' => 'sms_aliyun_secret', 'section' => '手机号与短信', 'label' => '阿里云 AccessKey Secret',
						'type' => 'text', 'default' => '',
					),
					'sms_tencent_secret_id'    => array(
						'name' => 'sms_tencent_secret_id', 'section' => '手机号与短信', 'label' => '腾讯云 SecretId',
						'type' => 'text', 'default' => '',
					),
					'sms_tencent_secret_key'   => array(
						'name' => 'sms_tencent_secret_key', 'section' => '手机号与短信', 'label' => '腾讯云 SecretKey',
						'type' => 'text', 'default' => '',
					),
					'sms_tencent_sdk_app_id'   => array(
						'name' => 'sms_tencent_sdk_app_id', 'section' => '手机号与短信', 'label' => '腾讯云短信 SdkAppId',
						'type' => 'text', 'default' => '',
					),
					'sms_tencent_app_id'       => array(
						'name' => 'sms_tencent_app_id', 'section' => '手机号与短信', 'label' => '腾讯云 AppID',
						'type' => 'text', 'default' => '',
					),
					'sms_tencent_region'       => array(
						'name' => 'sms_tencent_region', 'section' => '手机号与短信', 'label' => '腾讯云地域',
						'type' => 'text', 'default' => 'ap-guangzhou',
					),
					'account_qr_login'         => array(
						'name' => 'account_qr_login', 'section' => '扫码与微信登录', 'label' => '启用扫码登录',
						'type' => 'toggle', 'default' => '1',
						'description' => '手机扫描二维码并在已登录状态下确认，即可让电脑端登录。',
					),
					'account_wechat_login'     => array(
						'name' => 'account_wechat_login', 'section' => '扫码与微信登录', 'label' => '启用微信公众号扫码关注登录',
						'type' => 'toggle', 'default' => '0',
						'description' => '需认证服务号、配置服务器 URL 与 Token。首次扫码的微信用户会自动创建一个本站订阅者账号。',
					),
					'wechat_mp_appid'          => array(
						'name' => 'wechat_mp_appid', 'section' => '扫码与微信登录', 'label' => '公众号 AppID',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'account_wechat_login', 'op' => 'eq', 'value' => '1' ),
					),
					'wechat_mp_secret'         => array(
						'name' => 'wechat_mp_secret', 'section' => '扫码与微信登录', 'label' => '公众号 AppSecret',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'account_wechat_login', 'op' => 'eq', 'value' => '1' ),
					),
					'wechat_mp_token'          => array(
						'name' => 'wechat_mp_token', 'section' => '扫码与微信登录', 'label' => '服务器配置 Token',
						'type' => 'text', 'default' => '',
						'description' => '必须与微信公众平台「服务器配置」中的 Token 完全一致。回调地址：站点首页后接 ?lt_wechat=callback。',
						'condition' => array( 'field' => 'account_wechat_login', 'op' => 'eq', 'value' => '1' ),
					),
					'wechat_mp_qr_expire'      => array(
						'name' => 'wechat_mp_qr_expire', 'section' => '扫码与微信登录', 'label' => '公众号二维码有效期（秒）',
						'type' => 'number', 'min' => 60, 'max' => 1800, 'step' => 30, 'default' => 300,
						'condition' => array( 'field' => 'account_wechat_login', 'op' => 'eq', 'value' => '1' ),
					),
					'social_follow'            => array(
						'name' => 'social_follow', 'section' => '社交互动', 'label' => '启用用户关注',
						'type' => 'toggle', 'default' => '1',
					),
					'social_messages'          => array(
						'name' => 'social_messages', 'section' => '社交互动', 'label' => '启用用户私信',
						'type' => 'toggle', 'default' => '1',
					),
				),
			),
);
