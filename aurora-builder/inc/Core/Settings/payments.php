<?php
/**
 * 主题设置分组数据：用户与商业 / 支付方式（payments）。
 *
 * 由 Settings::schema() 按原顺序加载并合并。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

return array(
			array(
				'id'          => 'payments',
				'category'    => '用户与商业',
				'title'       => '支付方式',
				'description' => '统一管理国内微信/支付宝/虎皮椒/易支付与海外 PayPal/Stripe 收款通道',
				'icon'        => 'credit-card',
				'fields'      => array(
					'pay_wallet'               => array(
						'name' => 'pay_wallet', 'section' => '统一支付开关', 'label' => '钱包余额支付',
						'type' => 'toggle', 'default' => '1',
						'description' => '站内商城、会员与落地页收款共用此处开关。开启哪些支付方式，收银台就自动显示哪些。',
					),
					'pay_wechat'               => array(
						'name' => 'pay_wechat', 'section' => '统一支付开关', 'label' => '微信支付（官方商户）',
						'type' => 'toggle', 'default' => '0',
						'description' => '需要微信支付商户号、API v3 密钥、商户私钥及平台证书。',
					),
					'pay_alipay'               => array(
						'name' => 'pay_alipay', 'section' => '统一支付开关', 'label' => '支付宝（官方开放平台）',
						'type' => 'toggle', 'default' => '0',
						'description' => '需要开放平台应用 AppID、应用私钥和支付宝公钥，支持沙箱。',
					),
					'pay_hupijiao_wechat'      => array(
						'name' => 'pay_hupijiao_wechat', 'section' => '统一支付开关', 'label' => '虎皮椒 · 微信个人支付',
						'type' => 'toggle', 'default' => '0',
					),
					'pay_hupijiao_alipay'      => array(
						'name' => 'pay_hupijiao_alipay', 'section' => '统一支付开关', 'label' => '虎皮椒 · 支付宝个人支付',
						'type' => 'toggle', 'default' => '0',
					),
					'pay_epay'                 => array(
						'name' => 'pay_epay', 'section' => '统一支付开关', 'label' => '易支付',
						'type' => 'toggle', 'default' => '0',
						'description' => '支持对接兼容易支付协议的第三方聚合支付站点。',
					),
					'pay_paypal'               => array(
						'name' => 'pay_paypal', 'section' => '统一支付开关', 'label' => 'PayPal（海外美元）',
						'type' => 'toggle', 'default' => '0',
						'description' => '使用 PayPal Orders v2 收款，按下方汇率将人民币金额换算为美元。',
					),
					'pay_stripe'               => array(
						'name' => 'pay_stripe', 'section' => '统一支付开关', 'label' => 'Stripe（全球信用卡 / Apple Pay）',
						'type' => 'toggle', 'default' => '0',
						'description' => '适合外贸与海外落地页收款，支持 Visa / Mastercard / Apple Pay。',
					),
					'wechatpay_appid'          => array(
						'name' => 'wechatpay_appid', 'section' => '微信支付（官方商户）', 'label' => 'AppID',
						'type' => 'text', 'default' => '',
						'description' => '已绑定微信支付商户号的公众号或开放平台应用 AppID。',
						'condition' => array( 'field' => 'pay_wechat', 'op' => 'eq', 'value' => '1' ),
					),
					'wechatpay_mchid'          => array(
						'name' => 'wechatpay_mchid', 'section' => '微信支付（官方商户）', 'label' => '商户号 MchID',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'pay_wechat', 'op' => 'eq', 'value' => '1' ),
					),
					'wechatpay_serial'         => array(
						'name' => 'wechatpay_serial', 'section' => '微信支付（官方商户）', 'label' => '商户证书序列号',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'pay_wechat', 'op' => 'eq', 'value' => '1' ),
					),
					'wechatpay_private_key'    => array(
						'name' => 'wechatpay_private_key', 'section' => '微信支付（官方商户）', 'label' => '商户私钥（apiclient_key.pem 内容）',
						'type' => 'textarea', 'default' => '',
						'description' => '仅保存在本站数据库，不会输出到前台。请勿填写带口令的私钥。',
						'condition' => array( 'field' => 'pay_wechat', 'op' => 'eq', 'value' => '1' ),
					),
					'wechatpay_v3_key'         => array(
						'name' => 'wechatpay_v3_key', 'section' => '微信支付（官方商户）', 'label' => 'API v3 密钥',
						'type' => 'text', 'default' => '',
						'description' => '32 位 APIv3 密钥，用于解密支付回调通知。',
						'condition' => array( 'field' => 'pay_wechat', 'op' => 'eq', 'value' => '1' ),
					),
					'wechatpay_platform_serial' => array(
						'name' => 'wechatpay_platform_serial', 'section' => '微信支付（官方商户）', 'label' => '微信支付平台证书序列号',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'pay_wechat', 'op' => 'eq', 'value' => '1' ),
					),
					'wechatpay_platform_cert'  => array(
						'name' => 'wechatpay_platform_cert', 'section' => '微信支付（官方商户）', 'label' => '微信支付平台证书（PEM 公钥证书内容）',
						'type' => 'textarea', 'default' => '',
						'description' => '用于验证微信支付回调签名，请填写当前有效的平台证书。',
						'condition' => array( 'field' => 'pay_wechat', 'op' => 'eq', 'value' => '1' ),
					),
					'alipay_app_id'            => array(
						'name' => 'alipay_app_id', 'section' => '支付宝（官方开放平台）', 'label' => '应用 AppID',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'pay_alipay', 'op' => 'eq', 'value' => '1' ),
					),
					'alipay_private_key'       => array(
						'name' => 'alipay_private_key', 'section' => '支付宝（官方开放平台）', 'label' => '应用私钥（RSA2）',
						'type' => 'textarea', 'default' => '',
						'description' => '可填写完整 PEM，或支付宝工具生成的一行 Base64 私钥。',
						'condition' => array( 'field' => 'pay_alipay', 'op' => 'eq', 'value' => '1' ),
					),
					'alipay_public_key'        => array(
						'name' => 'alipay_public_key', 'section' => '支付宝（官方开放平台）', 'label' => '支付宝公钥（RSA2）',
						'type' => 'textarea', 'default' => '',
						'description' => '用于验证支付宝回调签名，不是应用公钥。',
						'condition' => array( 'field' => 'pay_alipay', 'op' => 'eq', 'value' => '1' ),
					),
					'alipay_mode'              => array(
						'name' => 'alipay_mode', 'section' => '支付宝（官方开放平台）', 'label' => '运行环境',
						'type' => 'select', 'default' => 'sandbox',
						'options' => array( 'sandbox' => '沙箱', 'live' => '正式环境' ),
						'condition' => array( 'field' => 'pay_alipay', 'op' => 'eq', 'value' => '1' ),
					),
					'hupijiao_appid'           => array(
						'name' => 'hupijiao_appid', 'section' => '虎皮椒个人支付', 'label' => '通用 AppID（旧配置回退）',
						'type' => 'text', 'default' => '',
						'description' => '可留空。如需同时启用微信和支付宝，请分别填写下方两个通道的 AppID。',
					),
					'hupijiao_secret'          => array(
						'name' => 'hupijiao_secret', 'section' => '虎皮椒个人支付', 'label' => '通用 AppSecret（旧配置回退）',
						'type' => 'text', 'default' => '',
					),
					'hupijiao_gateway'         => array(
						'name' => 'hupijiao_gateway', 'section' => '虎皮椒个人支付', 'label' => '接口地址',
						'type' => 'text', 'default' => 'https://api.xunhupay.com/payment/do.html',
					),
					'hupijiao_wechat_appid'    => array(
						'name' => 'hupijiao_wechat_appid', 'section' => '虎皮椒个人支付', 'label' => '微信通道 AppID',
						'type' => 'text', 'default' => '',
					),
					'hupijiao_wechat_secret'   => array(
						'name' => 'hupijiao_wechat_secret', 'section' => '虎皮椒个人支付', 'label' => '微信通道 AppSecret',
						'type' => 'text', 'default' => '',
					),
					'hupijiao_alipay_appid'    => array(
						'name' => 'hupijiao_alipay_appid', 'section' => '虎皮椒个人支付', 'label' => '支付宝通道 AppID',
						'type' => 'text', 'default' => '',
					),
					'hupijiao_alipay_secret'   => array(
						'name' => 'hupijiao_alipay_secret', 'section' => '虎皮椒个人支付', 'label' => '支付宝通道 AppSecret',
						'type' => 'text', 'default' => '',
					),
					'epay_url'                 => array(
						'name' => 'epay_url', 'section' => '易支付', 'label' => '易支付站点地址',
						'type' => 'text', 'default' => '',
						'description' => '填写易支付站点根地址，例如 https://pay.example.com/，无需填写 submit.php。',
						'condition' => array( 'field' => 'pay_epay', 'op' => 'eq', 'value' => '1' ),
					),
					'epay_pid'                 => array(
						'name' => 'epay_pid', 'section' => '易支付', 'label' => '商户 PID',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'pay_epay', 'op' => 'eq', 'value' => '1' ),
					),
					'epay_key'                 => array(
						'name' => 'epay_key', 'section' => '易支付', 'label' => '商户密钥',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'pay_epay', 'op' => 'eq', 'value' => '1' ),
					),
					'epay_channel'             => array(
						'name' => 'epay_channel', 'section' => '易支付', 'label' => '支付通道',
						'type' => 'select', 'default' => 'alipay',
						'options' => array( 'alipay' => '支付宝', 'wxpay' => '微信支付', 'qqpay' => 'QQ 钱包' ),
						'condition' => array( 'field' => 'pay_epay', 'op' => 'eq', 'value' => '1' ),
					),
					'paypal_client_id'         => array(
						'name' => 'paypal_client_id', 'section' => 'PayPal', 'label' => 'Client ID',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'pay_paypal', 'op' => 'eq', 'value' => '1' ),
					),
					'paypal_secret'            => array(
						'name' => 'paypal_secret', 'section' => 'PayPal', 'label' => 'Client Secret',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'pay_paypal', 'op' => 'eq', 'value' => '1' ),
					),
					'paypal_mode'              => array(
						'name' => 'paypal_mode', 'section' => 'PayPal', 'label' => '运行环境',
						'type' => 'select', 'default' => 'sandbox',
						'options' => array( 'sandbox' => 'Sandbox 沙箱', 'live' => 'Live 正式环境' ),
						'condition' => array( 'field' => 'pay_paypal', 'op' => 'eq', 'value' => '1' ),
					),
					'paypal_exchange_rate'     => array(
						'name' => 'paypal_exchange_rate', 'section' => 'PayPal', 'label' => '换算汇率（1 美元 = 多少人民币）',
						'type' => 'number', 'min' => 0.1, 'max' => 100, 'step' => 0.01, 'default' => 7.2,
						'description' => '用于 PayPal 美元换算及外贸落地页美元商品标价折算人民币。',
						'condition' => array( 'field' => 'pay_paypal', 'op' => 'eq', 'value' => '1' ),
					),
					'paypal_brand_name'        => array(
						'name' => 'paypal_brand_name', 'section' => 'PayPal', 'label' => 'PayPal 品牌名称',
						'type' => 'text', 'default' => '',
						'description' => '显示在 PayPal 支付页，留空使用站点名称。',
						'condition' => array( 'field' => 'pay_paypal', 'op' => 'eq', 'value' => '1' ),
					),
					'stripe_secret_key'        => array(
						'name' => 'stripe_secret_key', 'section' => 'Stripe 国际收款', 'label' => 'Secret Key (sk_live_... / sk_test_...)',
						'type' => 'text', 'default' => '',
						'description' => '在 Stripe Dashboard → Developers → API keys 获取。',
						'condition' => array( 'field' => 'pay_stripe', 'op' => 'eq', 'value' => '1' ),
					),
					'stripe_webhook_secret'    => array(
						'name' => 'stripe_webhook_secret', 'section' => 'Stripe 国际收款', 'label' => 'Webhook Signing Secret (whsec_...)',
						'type' => 'text', 'default' => '',
						'description' => '回调地址：站点首页后接 ?lt_payment=notify&gateway=stripe。',
						'condition' => array( 'field' => 'pay_stripe', 'op' => 'eq', 'value' => '1' ),
					),
				),
			),
);
