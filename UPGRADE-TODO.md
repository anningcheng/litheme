# Litheme / Aurora Builder 3.x 后续升级开发需求清单

> 本文档面向日常迭代开发使用，按版本里程碑拆分为可独立排期、可验收的任务卡片。  
> **当前基线（已完成并验证）**：3.3.0（商城 DB Schema `1.1.0`、SaaS DB Schema `1.8.0`）——核心主站 + 可视化构造器 + 可选站内落地页 SaaS（全套 V3.1 会员体系融合、V3.2 变现与外贸多语言 SEO/运营工具、V3.3 混合风控自动打款与财务对账已落地并通过验收）。

---

## 一、2 月免费预览版发版前检查（收尾项）

- [x] **文档同步与 5 分钟上手指南**
  - 文件：`aurora-builder/README.md`、`aurora-builder/CHANGELOG.md`
  - 内容：补充「后台开启落地页平台 → 配置支付方式 → 设置会员权限与审核模式 → 发布落地页」4 步图文/文字说明；明确说明默认纯主站体验、SaaS 按需开启。
- [x] **WP 后台订单列表增加「标记退款」操作入口**
  - 文件：`aurora-builder/inc/Commerce/Admin.php`、`aurora-builder/templates/admin-commerce.php`
  - 内容：接入已实现的 `Orders::mark_refunded( $order_id, $reason )`；管理员点击退款后自动触发 `lt_order_refunded` 钩子完成落地页分账取消或钱包扣回，并在订单详情展示退款原因与冲正状态。
- [x] **后台「落地页平台 (SaaS)」首次开启自检提示**
  - 文件：`aurora-studio/src/views/settings/SettingsApp.vue`、`aurora-builder/inc/Saas/Rest.php`
  - 内容：在 SaaS 设置组顶部显示当前就绪状态条（已开通支付方式数量 / 审核模式 / 固定链接形态），减少站长漏配导致的排查成本。

---

## 二、V3.1 — 会员体系 × 创作者权益深度融合（高优先级）

### 2.1 N 档会员方案绑定专属落地页权益
- [x] **数据库与接口扩展**
  - 文件：`aurora-builder/inc/Commerce/Installer.php`、`aurora-builder/inc/Commerce/Memberships.php`
  - 需求：在 `lt_plans` 表新增 `saas_meta` JSON 字段（或独立列），每个会员方案可独立配置：
    - `max_pages`（可建落地页上限，`-1` 不限）
    - `commission_rate`（平台服务费率 `0-80%`）
    - `monthly_ai_credits`（每月自动刷新 AI 点数）
    - `skip_review`（是否免人工审核）
    - `remove_badge`（是否隐藏落地页底部品牌角标）
    - `pro_templates`（是否解锁高级行业模板）
- [x] **配额引擎接入多档方案**
  - 文件：`aurora-builder/inc/Saas/QuotaGuard.php`、`aurora-builder/inc/Saas/Moderation.php`、`aurora-builder/inc/Saas/StaticCompiler.php`
  - 需求：`QuotaGuard::tier_for_workspace()` 优先读取用户当前有效 `Memberships::active_for_user()` 的 `plan['saas_meta']`，未配置字段再回退到主题设置全局 VIP 默认值。
- [x] **后台会员方案编辑页与前台权益对比页**
  - 文件：`aurora-builder/templates/admin-commerce.php`、`aurora-builder/templates/account/membership.php`
  - 需求：后台支持逐方案配置上述 6 项特权；前台会员中心用同一张权益对比表清晰呈现「主站内容特权（全站折扣/付费资源）」+「落地页创作者特权（页数/低抽成/月度 AI 额度/去角标）」。

### 2.2 AI 加油包与页面扩容包（复用现有商城）
- [x] **商品交付类型扩展**
  - 文件：`aurora-builder/inc/Commerce/Shop.php`、`aurora-builder/inc/Commerce/Orders.php`、`aurora-builder/inc/Saas/Workspaces.php`
  - 需求：支持在站内商城创建「AI 点数加油包」商品，用户支付成功后通过 `lt_order_paid` 自动给个人工作空间叠加 `ai_credits_balance` 并写 `ai_ledger` 充值流水。

### 2.3 会员到期提醒与平滑降级
- [x] **到期前自动提醒**
  - 文件：`aurora-builder/inc/Commerce/Memberships.php`、`aurora-builder/inc/Core/Notifications.php`
  - 需求：WP-Cron 每日扫描 7 天 / 3 天 / 1 天内到期的有效订阅，发送站内通知与续费提醒邮件（防重复推送）。
- [x] **平滑降级策略**
  - 文件：`aurora-builder/inc/Saas/QuotaGuard.php`、`aurora-builder/inc/Saas/Landings.php`
  - 需求：会员过期后**绝不粗暴下架已上线落地页**，仅限制继续新建超出免费额度的页面并恢复常规抽成费率，在工作台顶部提示一键续费。

### 2.4 推广返佣联动 VIP 升级
- [x] **创作者邀请裂变**
  - 文件：`aurora-builder/inc/Commerce/Referrals.php`
  - 需求：确认并强化 `membership` 订单参与邀请返佣（支持设置会员订单专属返佣比例），在工作台侧栏或个人中心提供专属推广链接。

---

## 三、V3.2 — 落地页变现场景与外贸/国内运营增强

### 3.1 页内收款卡片进阶（多规格 + 优惠码 + 邮件交付）
- [x] **多规格/多档位收款**
  - 文件：`aurora-builder/inc/Modules/Conversion/CheckoutEmbedModule.php`、`aurora-builder/inc/Saas/Settlements.php`、`aurora-builder/src/ts/modules/conversion.ts`
  - 需求：单个收款卡片支持配置 1–3 个套餐档位（如标准版/专业版/团队版）、单档库存限量与倒计时截止自动停售；服务端按 `skuIndex` 读取真实价格防篡改。
- [x] **订单支付成功自动发送交付邮件**
  - 文件：`aurora-builder/inc/Saas/Settlements.php`、`aurora-builder/inc/Commerce/Orders.php`
  - 需求：落地页订单支付成功后，自动向 `buyer_email` 发送含订单号、商品名称、交付文本和下载链接的 HTML 邮件回执（重点解决游客下单与外贸买家留存凭证痛点）。
- [x] **关联站内卡密池自动发卡**
  - 文件：`aurora-builder/inc/Modules/Conversion/CheckoutEmbedModule.php`、`aurora-builder/inc/Saas/Settlements.php`
  - 需求：收款卡片可选绑定站内卡密商品 ID，实现一客一码/激活码自动发放。

### 3.2 模板生态与外贸多语言 SEO
- [x] **扩充至 12+ 套高转化行业模板 + 站长沉淀模板**
  - 文件：`aurora-builder/inc/Saas/Templates.php`、`aurora-studio/src/views/saas/TemplatesView.vue`
  - 需求：补充外贸工厂验厂、软件授权销售、线下沙龙、私域引流、跨境 DTC 单品页等模板；管理员可将任意落地页一键「存为全站模板」并支持标记 `VIP 专属`。
- [x] **外贸多语言 `hreflang` 与公开页 Sitemap**
  - 文件：`aurora-builder/inc/Saas/StaticCompiler.php`、`aurora-builder/inc/Saas/Router.php`
  - 需求：多语言静态编译自动注入 `<link rel="alternate" hreflang="en-US" ...>` 与 `canonical`；为未设置 `noindex` 的已上线落地页自动输出 `/lp-sitemap.xml`（兼容普通参数路由）。

### 3.3 运营效率工具
- [x] **定时上线 / 定时下线**
  - 文件：`aurora-builder/inc/Saas/Landings.php`、`aurora-builder/inc/Saas/Router.php`
  - 需求：支持设置 `publish_at` / `expire_at`，到期自动展示「活动已结束」友好页并停止接收下单与留资。
- [x] **表单提交自动邮件回复访客**
  - 文件：`aurora-builder/inc/Modules/Conversion/LeadFormModule.php`、`aurora-builder/inc/Saas/Leads.php`
  - 需求：访客提交留资表单并填写邮箱后，可选自动发送一封带资料下载链接或预约确认的回复邮件。
- [x] **审核队列效率提升**
  - 文件：`aurora-studio/src/views/saas/ReviewsView.vue`、`aurora-builder/inc/Saas/Moderation.php`
  - 需求：支持快捷驳回原因标签（如「含夸大宣传」「缺少售后说明」「图片不清晰」）、审核历史记录查看与批量通过。

---

## 四、V3.3 — 资金风控、财务报表与自动打款闭环

### 4.1 混合风控自动提现（复用 `saas_withdraw_mode = auto`）
- [x] **自动打款风控规则引擎**
  - 文件：`aurora-builder/inc/Core/Settings.php`、`aurora-builder/inc/Commerce/Wallet.php`
  - 需求：新增配置项「自动打款单笔上限（默认 ¥200）」「单日自动打款笔数上限」「首次提现强制人工复核」；命中规则自动转人工审核，未命中则进入自动打款队列。
- [x] **打款通道抽象与首批接入**
  - 新增：`aurora-builder/inc/Commerce/Payouts/`（`PayoutGatewayInterface.php`、`AlipayTransfer.php`、`WeChatTransfer.php`）
  - 需求：
    - 支付宝单笔转账到支付宝账户（`alipay.fund.trans.uni.transfer`），带幂等 `out_biz_no` 与失败自动退回冻结余额；
    - 微信商家转账到零钱（v3 API），带批次状态轮询与对账回调；
    - 保留手动打款与 PayPal 批付兼容。

### 4.2 平台经营与创作者财务对账
- [x] **站长端「落地页资金总览」面板**
  - 文件：`aurora-builder/inc/Commerce/Admin.php`、`aurora-builder/templates/admin-commerce.php`
  - 需求：汇总展示平台累计落地页成交额、平台服务费收入、冷静期待结算池、已提现/待审核提现金额、待补缴退款冲正台账。
- [x] **月度 CSV 对账单导出**
  - 文件：`aurora-builder/inc/Saas/Settlements.php`、`aurora-studio/src/views/saas/EarningsView.vue`
  - 需求：创作者在「订单与收益」页一键导出按月汇总的成交、服务费、净收益与退款扣回 CSV（带 UTF-8 BOM 防 Excel 乱码）。

---

## 五、开发约定与发版验收门禁

每次完成上述需求提交前，统一执行以下验证确保零回归：

```bash
# 1. 全量 PHP 语法 + 两端 TypeScript 类型检查 + 生产依赖安全审计
npm --prefix aurora-studio run check:all

# 2. 双端构建 + 主题打包 + SHA-256 逐文件完整性校验
npm --prefix aurora-studio run pack
```

- 严禁将开发草稿、测试脚本、外部参考主题放入 `aurora-builder/`；历史归档统一留在 `_archive/`。
- 所有金额一律以 **整数分（cents）** 存储与计算，钱包入账/扣回必须带唯一 `idempotency_key`。
- 所有面向公开访客的新增接口必须配套 IP 限流与严格的输入校验。
