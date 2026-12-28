<?php
/**
 * 主题设置分组数据：用户与商业 / 落地页平台 (SaaS)（saas）。
 *
 * 由 Settings::schema() 按原顺序加载并合并。
 *
 * @package Litheme
 */

defined( 'ABSPATH' ) || exit;

return array(
			array(
				'id'          => 'saas',
				'category'    => '用户与商业',
				'title'       => '落地页平台 (SaaS)',
				'description' => '站内落地页业务总开关、会员准入门槛、AI/人工审核、交易抽成与提现策略',
				'icon'        => 'sparkles',
				'fields'      => array(
					'saas_enabled'             => array(
						'name' => 'saas_enabled', 'section' => '开关与准入门槛', 'label' => '开启站内落地页创作平台 (SaaS)',
						'type' => 'toggle', 'default' => '0',
						'description' => '默认关闭以保持纯主站体验；开启后将自动初始化数据表，站内用户可从个人中心进入「我的落地页」工作台制作推广页、外贸页、收款页与表单页。',
					),
					'saas_access_mode'         => array(
						'name' => 'saas_access_mode', 'section' => '开关与准入门槛', 'label' => '谁可以创建落地页',
						'type' => 'select', 'default' => 'all',
						'options' => array(
							'all'        => '所有注册用户（普通用户限额少，有效会员限额多）',
							'membership' => '仅限有效会员或指定用户组',
						),
						'description' => '管理员不受限制。选「仅限有效会员或指定用户组」时，未达标用户将看到升级会员引导。',
						'condition' => array( 'field' => 'saas_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_allowed_groups'      => array(
						'name' => 'saas_allowed_groups', 'section' => '开关与准入门槛', 'label' => '允许创建的用户分组 ID（选填）',
						'type' => 'text', 'default' => '',
						'description' => '多个分组 ID 用英文逗号隔开（如 2,3）。留空表示任意有效付费会员均可创建；填写后，属于这些分组的用户也可创建。',
						'condition' => array( 'field' => 'saas_access_mode', 'op' => 'eq', 'value' => 'membership' ),
					),
					'saas_free_max_pages'      => array(
						'name' => 'saas_free_max_pages', 'section' => '开关与准入门槛', 'label' => '普通注册用户落地页上限',
						'type' => 'number', 'min' => 1, 'max' => 500, 'step' => 1, 'default' => 3,
						'condition' => array( 'field' => 'saas_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_vip_max_pages'       => array(
						'name' => 'saas_vip_max_pages', 'section' => '开关与准入门槛', 'label' => '有效会员落地页上限（-1 为不限）',
						'type' => 'number', 'min' => -1, 'max' => 1000, 'step' => 1, 'default' => 30,
						'description' => '各项会员默认权益可在「商城运营 → 会员方案」中逐项覆盖。',
						'condition' => array( 'field' => 'saas_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_vip_monthly_ai_credits' => array(
						'name' => 'saas_vip_monthly_ai_credits', 'section' => '开关与准入门槛', 'label' => '有效会员每月 AI 点数',
						'type' => 'number', 'min' => 0, 'max' => 2147483647, 'step' => 1, 'default' => 300,
						'condition' => array( 'field' => 'saas_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_vip_remove_badge'    => array(
						'name' => 'saas_vip_remove_badge', 'section' => '开关与准入门槛', 'label' => '有效会员可隐藏品牌角标',
						'type' => 'toggle', 'default' => '1',
						'condition' => array( 'field' => 'saas_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_vip_pro_templates'   => array(
						'name' => 'saas_vip_pro_templates', 'section' => '开关与准入门槛', 'label' => '有效会员可使用高级模板',
						'type' => 'toggle', 'default' => '1',
						'condition' => array( 'field' => 'saas_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_allow_zip_export'    => array(
						'name' => 'saas_allow_zip_export', 'section' => '开关与准入门槛', 'label' => '允许用户导出静态源码 ZIP',
						'type' => 'toggle', 'default' => '0',
						'description' => '默认关闭以保留站内生态闭环；如需允许用户下载离线 HTML 包可开启。',
						'condition' => array( 'field' => 'saas_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_review_mode'         => array(
						'name' => 'saas_review_mode', 'section' => '上线审核（AI + 人工）', 'label' => '页面发布审核模式',
						'type' => 'select', 'default' => 'ai_then_manual',
						'options' => array(
							'manual'         => '人工审核（全部进入后台待审队列）',
							'ai_then_manual' => 'AI 初审 + 人工复核（低风险放行，疑似转人工，高风险拦截）',
							'ai_auto'        => 'AI 自动审核（通过即上线，高风险自动驳回）',
							'off'            => '免审直接上线（仅建议内部使用）',
						),
						'description' => '已上线页面修改后重新提交审核时，旧版线上页保持正常访问，审核通过后才替换上线。审核列表位于「商城运营 → 落地页审核」。',
						'condition' => array( 'field' => 'saas_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_vip_skip_review'     => array(
						'name' => 'saas_vip_skip_review', 'section' => '上线审核（AI + 人工）', 'label' => '有效会员免人工审核',
						'type' => 'toggle', 'default' => '0',
						'description' => '人工模式下，有效会员通过违禁词检查即可发布。仍保留 AI 风险复核与服务异常时的人工兜底。各会员方案可单独覆盖此设置。',
						'condition' => array( 'field' => 'saas_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_ai_base_url'         => array(
						'name' => 'saas_ai_base_url', 'section' => 'AI 服务接口（审核 / 建页 / 翻译共用）', 'label' => 'OpenAI 兼容接口地址',
						'type' => 'text', 'default' => 'https://api.openai.com/v1',
						'description' => '支持 OpenAI、DeepSeek、通义千问、OpenRouter 等兼容 /chat/completions 的接口。',
						'condition' => array( 'field' => 'saas_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_ai_api_key'          => array(
						'name' => 'saas_ai_api_key', 'section' => 'AI 服务接口（审核 / 建页 / 翻译共用）', 'label' => 'API Key',
						'type' => 'text', 'default' => '',
						'description' => '留空时将自动使用本地规则兜底（审核模式将安全转入人工队列）。',
						'condition' => array( 'field' => 'saas_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_ai_model'            => array(
						'name' => 'saas_ai_model', 'section' => 'AI 服务接口（审核 / 建页 / 翻译共用）', 'label' => '模型名称',
						'type' => 'text', 'default' => 'gpt-4o-mini',
						'description' => '例如 gpt-4o-mini、deepseek-chat、qwen-plus 等。',
						'condition' => array( 'field' => 'saas_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_payments_enabled'    => array(
						'name' => 'saas_payments_enabled', 'section' => '落地页收款、分润与提现', 'label' => '允许落地页使用站内支付收款',
						'type' => 'toggle', 'default' => '1',
						'description' => '前提需在「支付方式」中至少开通一种收款通道。访客付款后款项由平台代收，扣除抽成后自动结算至创作者钱包。',
						'condition' => array( 'field' => 'saas_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_commission_rate'     => array(
						'name' => 'saas_commission_rate', 'section' => '落地页收款、分润与提现', 'label' => '普通用户平台抽成比例（%）',
						'type' => 'number', 'min' => 0, 'max' => 80, 'step' => 1, 'default' => 5,
						'condition' => array( 'field' => 'saas_payments_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_vip_commission_rate' => array(
						'name' => 'saas_vip_commission_rate', 'section' => '落地页收款、分润与提现', 'label' => '有效会员平台抽成比例（%）',
						'type' => 'number', 'min' => 0, 'max' => 80, 'step' => 1, 'default' => 2,
						'condition' => array( 'field' => 'saas_payments_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_settle_days'         => array(
						'name' => 'saas_settle_days', 'section' => '落地页收款、分润与提现', 'label' => '收益结算冷静期（天，0 为即时入账）',
						'type' => 'number', 'min' => 0, 'max' => 30, 'step' => 1, 'default' => 0,
						'description' => '设为 0 时订单付款成功立即入账创作者钱包；设为 3~7 天可防范退款纠纷。',
						'condition' => array( 'field' => 'saas_payments_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_withdraw_enabled'    => array(
						'name' => 'saas_withdraw_enabled', 'section' => '落地页收款、分润与提现', 'label' => '允许创作者从钱包申请提现',
						'type' => 'toggle', 'default' => '1',
						'description' => '最低提现金额复用「会员与商城 → 钱包最低提现金额」，后台审批统一在「商城运营 → 推广与提现」处理。',
						'condition' => array( 'field' => 'saas_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_withdraw_mode'       => array(
						'name' => 'saas_withdraw_mode', 'section' => '落地页收款、分润与提现', 'label' => '提现打款方式',
						'type' => 'select', 'default' => 'manual',
						'options' => array(
							'manual' => '手动审核打款（推荐，后台核对后线下打款并标记）',
							'auto'   => '按风控规则自动打款，其余转人工审核',
						),
						'description' => '自动打款适用于本站钱包，需开启对应通道并确保 WP-Cron 正常运行。银行卡与 PayPal 由管理员核对后打款。',
						'condition' => array( 'field' => 'saas_withdraw_enabled', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_withdraw_auto_limit' => array(
						'name' => 'saas_withdraw_auto_limit', 'section' => '落地页收款、分润与提现', 'label' => '自动打款单笔上限（元）',
						'type' => 'number', 'min' => 0, 'max' => 100000, 'step' => 1, 'default' => 200,
						'condition' => array( 'field' => 'saas_withdraw_mode', 'op' => 'eq', 'value' => 'auto' ),
					),
					'saas_withdraw_daily_limit' => array(
						'name' => 'saas_withdraw_daily_limit', 'section' => '落地页收款、分润与提现', 'label' => '单日自动打款笔数上限',
						'type' => 'number', 'min' => 0, 'max' => 10000, 'step' => 1, 'default' => 10,
						'description' => '按站点时区统计全站当日入队笔数，含失败记录。设为 0 时全部人工审核。',
						'condition' => array( 'field' => 'saas_withdraw_mode', 'op' => 'eq', 'value' => 'auto' ),
					),
					'saas_withdraw_first_review' => array(
						'name' => 'saas_withdraw_first_review', 'section' => '落地页收款、分润与提现', 'label' => '首次提现强制人工复核',
						'type' => 'toggle', 'default' => '1',
						'description' => '用户尚无已打款记录时，所有提现申请都转人工审核。',
						'condition' => array( 'field' => 'saas_withdraw_mode', 'op' => 'eq', 'value' => 'auto' ),
					),
					'saas_withdraw_alipay' => array(
						'name' => 'saas_withdraw_alipay', 'section' => '落地页收款、分润与提现', 'label' => '允许支付宝自动打款',
						'type' => 'toggle', 'default' => '0',
						'description' => '将实际转出资金。需开通单笔转账，使用「支付方式」中的正式应用、应用私钥及支付宝公钥证书对应的公钥。请填写证书模式所需的两个 SN。',
						'condition' => array( 'field' => 'saas_withdraw_mode', 'op' => 'eq', 'value' => 'auto' ),
					),
					'alipay_app_cert_sn' => array(
						'name' => 'alipay_app_cert_sn', 'section' => '落地页收款、分润与提现', 'label' => '支付宝应用公钥证书 SN（app_cert_sn）',
						'type' => 'text', 'default' => '',
						'condition' => array( 'field' => 'saas_withdraw_alipay', 'op' => 'eq', 'value' => '1' ),
					),
					'alipay_root_cert_sn' => array(
						'name' => 'alipay_root_cert_sn', 'section' => '落地页收款、分润与提现', 'label' => '支付宝根证书 SN（alipay_root_cert_sn）',
						'type' => 'text', 'default' => '',
						'description' => '使用支付宝官方工具或 SDK 计算的 SN，多个根证书以英文下划线连接。',
						'condition' => array( 'field' => 'saas_withdraw_alipay', 'op' => 'eq', 'value' => '1' ),
					),
					'saas_withdraw_wechat' => array(
						'name' => 'saas_withdraw_wechat', 'section' => '落地页收款、分润与提现', 'label' => '允许微信商家转账到零钱',
						'type' => 'toggle', 'default' => '0',
						'description' => '将实际转出资金。需开通微信支付 v3 商家转账到零钱批次接口，收款用户须绑定同一 AppID 的公众号。单笔达到 2000 元转人工。HTTPS 固定链接可接收回调，其余站点使用轮询查单。',
						'condition' => array( 'field' => 'saas_withdraw_mode', 'op' => 'eq', 'value' => 'auto' ),
					),
					'wechatpay_transfer_scene' => array(
						'name' => 'wechatpay_transfer_scene', 'section' => '落地页收款、分润与提现', 'label' => '微信转账场景 ID',
						'type' => 'text', 'default' => '',
						'description' => '填写微信商户平台核准的场景 ID，留空使用商户默认场景。',
						'condition' => array( 'field' => 'saas_withdraw_wechat', 'op' => 'eq', 'value' => '1' ),
					),
				),
			),
);
