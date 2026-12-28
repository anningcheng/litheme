# Litheme / Aurora Builder

Litheme 是一个 WordPress 企业建站主题，包含可视化页面搭建器、商城/会员系统与可选的 SaaS 落地页平台。本仓库同时包含主题前端（`aurora-builder/`）与独立工作台前端（`aurora-studio/`）。

## 目录

| 目录 | 说明 |
| --- | --- |
| `aurora-builder/` | WordPress 主题：PHP 服务、模板、样式、前端源码及编译产物 |
| `aurora-builder/inc/Core/` | 核心层：页面树、渲染器、设置、账户、REST 等 |
| `aurora-builder/inc/Commerce/` | 商城层：订单、支付、钱包、内容权益、后台运营等 |
| `aurora-builder/inc/Saas/` | 可选 SaaS 落地页平台 |
| `aurora-builder/src/` | 主题前台 TypeScript/Vue/SCSS 源码 |
| `aurora-studio/src/` | 可视化搭建工作台 Vue 3 前端 |
| `aurora-studio/scripts/` | 打包与工作空间校验脚本 |
| `aurora-studio/tests/php/` | 无第三方依赖的 PHP 自动化测试 |

## 近期重构说明

### 1. 源码注释中文化

第一方源码中的英文说明性注释已翻译为简体中文；代码、字符串、配置和格式未变。`phpcs`/`eslint` 等机器指令、PHPDoc 标签、URL、代码标识符保持原样。

### 2. PHP 分层重构

- 启动入口 `inc/bootstrap.php` 拆成三个域 Provider：
  - `Core\Provider`（17 个核心服务）
  - `Commerce\Provider`（20 个商城服务）
  - `Saas\Provider`（15 个 SaaS 服务）
- `Core\Account` 通过 `AccountSectionProvider` 接口注入用户中心分区，不再直接依赖 Commerce/SaaS；商城提供 4 个账号 Provider，SaaS 提供 `AccountSections`。
- 大型 PHP 文件全部拆到 800 行以内，主要包括：
  - `Commerce\Admin` → `Admin\Data`、`Admin\Actions`、`Admin\Support`、`Admin\UserProfile`
  - `Commerce\Content` → `Content\Parser`、`Content\Renderer`、`Content\AdminUi`
  - `Commerce\Orders` → `Orders\Creation`、`Orders\Fulfillment`、`Orders\Support`、`Orders\OrderRepository`
  - `Commerce\Storefront` → `Storefront\View`、`Urls`、`Presenter`、`Support` 与各 Controller
  - `Saas\Rest` → `Rest\Routes\*`（10 个路由组）与 `Rest\Controllers\*`（10 个控制器）
  - `Saas\Templates`、`Saas\Landings`、`Saas\Moderation`、`Saas\AiService` 的职责拆分
- `Core\Settings::schema()` 拆成 `Core\Settings\*.php` 13 个分组文件（219 个字段）。

### 3. 数据访问 Repository

为五个核心域提供统一的数据访问入口：

- `Commerce\Orders\OrderRepository`
- `Commerce\Wallet\WalletRepository`
- `Saas\Workspaces\WorkspaceRepository`
- `Saas\Landings\LandingRepository`
- `Saas\Settlements\SettlementRepository`

### 4. AI 构造能力支持普通页面搭建器

原先只服务 SaaS 落地页的 AI 能力已复用到普通页面搭建器：

- 新增 REST 接口：`POST /litheme/v1/pages/{id}/ai/generate`、`POST /litheme/v1/pages/{id}/ai/rewrite`
- `Saas\AiService::generate_site_page()` 与 `rewrite_site_node()` 在 `site` 作用域校验模块，允许普通页面专属模块
- 普通页面 `BuilderApp` 顶部增加“AI 助手”，支持一键生页与区块改写（不再显示仅属于落地页的换肤/翻译）
- SaaS 工作台的原有 AI 能力保持不变

### 5. 测试与架构护栏

- `aurora-studio/scripts/check-architecture.mjs`：Core 不得引用 Commerce；Core->SaaS 与 Support 历史引用白名单；模板不得直接使用 `$wpdb`；新增文件不得超过 800 行；历史超大文件只可缩小不可增长。
- `aurora-studio/tests/php/run-tests.php`：PHP 纯函数、Settings schema、订单状态、Repository 等测试。
- 可用命令（在 `aurora-studio/` 目录执行）：

```bash
npm run typecheck       # 工作台与主题前台 TypeScript 检查
npm run test:php        # PHP 自动化测试
npm run check:architecture
npm run build           # 重新生成 aurora-builder/assets/build
npm run check:all       # 完整校验
```

环境要求：WordPress 6.4+、PHP 8.1+、Node.js 20+。

### 6. 商城后台 Vue 3 重写与商品 CPT 化

- 商城运营后台（概览、订单、商品与卡密、会员方案、代金券、推广与提现、用户分组）由 `aurora-studio/src/views/commerce/CommerceApp.vue` 的 Vue 3 + Naive UI 应用统一渲染；入口仍沿用 `lt-commerce*` 页面，`aurora-builder/inc/Commerce/Admin.php` 只输出挂载点并加载 Vite 构建产物。
- 新增 `litheme/v1/commerce-admin/data` 与 `litheme/v1/commerce-admin/action` REST 接口（`aurora-builder/inc/Commerce/Admin/Rest.php`），复用 `Commerce\Admin\Data` / `Actions` 的既有数据与校验，由 `manage_options` 权限保护。
- 商城商品迁移为 WordPress 自定义文章类型 `lt_commerce_product`（`Commerce\Products\ProductPostType`），字段以 `_lt_shop_*` post meta 保存，列表/搜索/编辑均复用 WordPress 原生后台；数据访问统一走 `Commerce\Products\ProductRepository`，`Shop`、订单创建、履约、销量累计等全部改为读取 CPT。
- `Commerce\Installer` 数据库版本升至 `1.2.0`，会把旧 `lt_c_products` 表数据迁入 CPT（尽量沿用原 ID，必要时改写订单/卡密引用）；旧表仅作为迁移来源保留。

## 维护备注

- `Saas\Config::enabled()` 保留 `lt_saas_enabled` 旧选项与 `lt_saas_db_version` 回退，用于兼容升级站点，不要删除。
- 已清理历史开发阶段的“第 N 阶段”注释及无引用的 `Config::default_max_landings()` 旧默认值方法。
- 构建产物 `aurora-builder/assets/build/` 由 `aurora-studio` 的 `npm run build` 生成，提交前请确认已同步。
