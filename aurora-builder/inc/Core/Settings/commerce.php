<?php
/**
 * 主题设置分组数据：用户与商业 / 会员与商城（commerce）。
 *
 * 由 Settings::schema() 按原顺序加载并合并。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

return array(
			array(
				'id'          => 'commerce',
				'category'    => '用户与商业',
				'title'       => '会员与商城',
				'description' => '订单交易、付费会员、积分体系、推广返佣与提现规则',
				'icon'        => 'shopping-bag',
				'fields'      => array(
					'commerce_anonymous'       => array(
						'name' => 'commerce_anonymous', 'section' => '交易与订单', 'label' => '允许匿名下单',
						'type' => 'toggle', 'default' => '1',
						'description' => '开启后，访客可购买卡密、落地页商品或文章付费权益；结算前需填写邮箱。会员订阅仍需登录。',
					),
					'commerce_order_expire'    => array(
						'name' => 'commerce_order_expire', 'section' => '交易与订单', 'label' => '待支付订单有效期（分钟）',
						'type' => 'number', 'min' => 5, 'max' => 1440, 'step' => 5, 'default' => 30,
						'description' => '超时未支付的订单自动取消，并释放已预留的卡密库存。',
					),
					'membership_enabled'       => array(
						'name' => 'membership_enabled', 'section' => '会员与积分', 'label' => '启用付费会员订阅',
						'type' => 'toggle', 'default' => '1',
						'description' => '会员方案在「商城运营 → 会员方案」中维护。有效会员可享商城折扣、用户分组权限，以及落地页更高配额与更低抽成。',
					),
					'points_enabled'           => array(
						'name' => 'points_enabled', 'section' => '会员与积分', 'label' => '启用积分',
						'type' => 'toggle', 'default' => '1',
						'description' => '订单付款后按消费金额发放积分，可在用户中心兑换为钱包余额。',
					),
					'points_earn_rate'         => array(
						'name' => 'points_earn_rate', 'section' => '会员与积分', 'label' => '消费奖励（每消费 1 元获得积分）',
						'type' => 'number', 'min' => 0, 'max' => 100, 'step' => 1, 'default' => 1,
						'condition' => array( 'field' => 'points_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'points_exchange_rate'     => array(
						'name' => 'points_exchange_rate', 'section' => '会员与积分', 'label' => '兑换汇率（多少积分兑 1 元）',
						'type' => 'number', 'min' => 1, 'max' => 10000, 'step' => 1, 'default' => 100,
						'condition' => array( 'field' => 'points_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'points_min_exchange'      => array(
						'name' => 'points_min_exchange', 'section' => '会员与积分', 'label' => '最低兑换积分',
						'type' => 'number', 'min' => 1, 'max' => 100000, 'step' => 1, 'default' => 100,
						'condition' => array( 'field' => 'points_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'affiliate_enabled'        => array(
						'name' => 'affiliate_enabled', 'section' => '推广与提现', 'label' => '启用推广佣金',
						'type' => 'toggle', 'default' => '1',
						'description' => '用户注册后获得专属邀请码。被邀请人付款后，按订单实付金额计算佣金并自动进入邀请人钱包。',
					),
					'affiliate_rate'           => array(
						'name' => 'affiliate_rate', 'section' => '推广与提现', 'label' => '佣金比例（%）',
						'type' => 'number', 'min' => 0, 'max' => 50, 'step' => 1, 'default' => 10,
						'condition' => array( 'field' => 'affiliate_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'affiliate_membership_rate' => array(
						'name' => 'affiliate_membership_rate', 'section' => '推广与提现', 'label' => '会员订单佣金比例（%）',
						'type' => 'number', 'min' => -1, 'max' => 50, 'step' => 1, 'default' => -1,
						'description' => '适用于会员开通和续费。填 -1 沿用通用比例，填 0 关闭会员返佣。',
						'condition' => array( 'field' => 'affiliate_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'affiliate_require_invite' => array(
						'name' => 'affiliate_require_invite', 'section' => '推广与提现', 'label' => '注册必须填写邀请码',
						'type' => 'toggle', 'default' => '0',
						'description' => '开启后，通过邮箱或手机号注册都需要有效的邀请码。请先确保已有用户可生成邀请码。',
						'condition' => array( 'field' => 'affiliate_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'affiliate_invite_bonus'   => array(
						'name' => 'affiliate_invite_bonus', 'section' => '推广与提现', 'label' => '邀请注册奖励积分',
						'type' => 'number', 'min' => 0, 'max' => 100000, 'step' => 10, 'default' => 0,
						'description' => '每成功邀请一位新用户注册，赠送给邀请人的积分。',
						'condition' => array( 'field' => 'affiliate_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'affiliate_cookie_days'    => array(
						'name' => 'affiliate_cookie_days', 'section' => '推广与提现', 'label' => '邀请链接归因天数',
						'type' => 'number', 'min' => 1, 'max' => 365, 'step' => 1, 'default' => 30,
						'condition' => array( 'field' => 'affiliate_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'affiliate_min_withdraw'   => array(
						'name' => 'affiliate_min_withdraw', 'section' => '推广与提现', 'label' => '钱包最低提现金额（元）',
						'type' => 'number', 'min' => 0, 'max' => 100000, 'step' => 1, 'default' => 10,
						'description' => '同时适用于推广佣金与落地页收款收益提现，提现审核统一在「商城运营 → 推广与提现」中处理。',
					),
				),
			),
);
