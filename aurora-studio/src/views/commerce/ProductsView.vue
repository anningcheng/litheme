<script setup lang="ts">
/**
 * 商品与卡密：商品列表、库存与卡密管理。
 * 商品主体已迁移为 WordPress 自定义文章类型，新增/编辑入口指向 WordPress 商品管理。
 */
import { computed, onMounted, ref } from 'vue'
import { NAlert, NButton, NInput, NPagination, NPopconfirm, NSelect, NSpin, useMessage } from 'naive-ui'
import { commerceAction, commerceData, formatDateTime, formatMoney } from '@/services/commerceAdmin'
import { commercePageHref, deliveryLabels } from './commerceUi'
import StatCard from './StatCard.vue'

const message = useMessage()

const initial = new URLSearchParams(window.location.search)
const queryView = initial.get('view') || ''
const queryProductId = initial.get('product_id') || ''
const queryStatus = initial.get('status') || ''
const queryType = initial.get('type') || ''
const querySearch = initial.get('q') || ''
const queryPaged = initial.get('paged') || ''

const loading = ref(true)
const error = ref('')
const data = ref<any>(null)
const busy = ref(false)

const searchInput = ref(querySearch)
const statusFilter = ref(queryStatus)
const typeFilter = ref(queryType)
const cardSearchInput = ref(querySearch)
const cardStatusFilter = ref(queryStatus)

const importCards = ref('')
const importBatch = ref('')

const productAdminUrl = computed(() => window.LithemeStudio?.productAdminUrl || '')
const productNewUrl = computed(() => window.LithemeStudio?.productNewUrl || '')
const cardStats = computed<Record<string, any>>(() => data.value?.card_stats || {})

const pageCount = computed(() => {
  const total = Number(data.value?.total || 0)
  const per = Number(data.value?.per_page || 20)
  return Math.max(1, Math.ceil(total / per))
})

const hasListFilters = computed(() => Boolean(data.value?.search || data.value?.status || data.value?.type))

const statusOptions = [
  { label: '全部状态', value: '' },
  { label: '上架中', value: 'active' },
  { label: '已下架', value: 'inactive' },
]

const typeOptions = [
  { label: '全部交付方式', value: '' },
  { label: '卡密交付', value: 'cards' },
  { label: '内容交付', value: 'content' },
  { label: 'AI 点数加油包', value: 'ai_credits' },
  { label: '落地页扩容包', value: 'page_bonus' },
]

const cardStatusOptions = [
  { label: '全部状态', value: '' },
  { label: '可用', value: 'available' },
  { label: '已预留', value: 'reserved' },
  { label: '已售出', value: 'sold' },
  { label: '已禁用', value: 'disabled' },
]

const cardStatusLabels: Record<string, string> = {
  available: '可用',
  reserved: '已预留',
  sold: '已售出',
  disabled: '已禁用',
}

const cardStatusTones: Record<string, string> = {
  available: 'success',
  reserved: 'warning',
  sold: 'info',
  disabled: 'neutral',
}

const importPlaceholder = 'LT-XXXX-0001----SECRET-0001\nLT-XXXX-0002----SECRET-0002\n仅卡号也可以单独一行'

function pageHref(page: string, params: Record<string, string | number | undefined> = {}): string {
  const url = new URL(commercePageHref(page, params))
  url.hash = ''
  return url.href
}

function inventoryHref(productId: number | string): string {
  return pageHref('lt-commerce-products', { view: 'inventory', product_id: productId })
}

function badgeClass(tone: string): string {
  return `ltc-badge ltc-badge--${tone}`
}

function deliveryBadge(type: string): string {
  return badgeClass(type === 'cards' ? 'info' : 'violet')
}

function fmtNum(value: unknown): string {
  return Number(value || 0).toLocaleString('zh-CN')
}

function stockText(item: any): string {
  if (item.stock === null || item.stock === undefined) return '—'
  if (item.delivery_type !== 'cards' && Number(item.stock_limit) < 0) return '不限'
  return String(Math.max(0, Number(item.stock)))
}

function stockHasUnit(item: any): boolean {
  if (item.stock === null || item.stock === undefined) return false
  return item.delivery_type === 'cards' || Number(item.stock_limit) >= 0
}

async function load(): Promise<void> {
  loading.value = true
  error.value = ''
  try {
    data.value = await commerceData('products', {
      view: queryView,
      product_id: queryProductId,
      status: queryStatus,
      type: queryType,
      q: querySearch,
      paged: queryPaged,
    })
  } catch (e: any) {
    error.value = e?.message || '加载失败'
  } finally {
    loading.value = false
  }
}

function goFromResult(res: { page?: string; args?: Record<string, unknown> }): void {
  if (!res.page) {
    void load()
    return
  }
  const params: Record<string, string | number | undefined> = {}
  for (const [key, value] of Object.entries(res.args || {})) {
    if (value !== null && value !== undefined && value !== '') params[key] = String(value)
  }
  window.location.href = pageHref(res.page, params)
}

async function runAction(action: string, payload: Record<string, any>): Promise<void> {
  if (busy.value) return
  busy.value = true
  try {
    const res = await commerceAction(action, payload)
    message.success(res.message || '操作成功')
    goFromResult(res)
  } catch (e: any) {
    message.error(e?.message || '操作失败')
  } finally {
    busy.value = false
  }
}

function applyListFilters(): void {
  window.location.href = pageHref('lt-commerce-products', {
    status: statusFilter.value || undefined,
    type: typeFilter.value || undefined,
    q: searchInput.value.trim() || undefined,
  })
}

function goListPage(page: number): void {
  window.location.href = pageHref('lt-commerce-products', {
    status: queryStatus || undefined,
    type: queryType || undefined,
    q: querySearch || undefined,
    paged: page > 1 ? page : undefined,
  })
}

function applyCardFilters(): void {
  window.location.href = pageHref('lt-commerce-products', {
    view: 'inventory',
    product_id: queryProductId,
    status: cardStatusFilter.value || undefined,
    q: cardSearchInput.value.trim() || undefined,
  })
}

function goCardPage(page: number): void {
  window.location.href = pageHref('lt-commerce-products', {
    view: 'inventory',
    product_id: queryProductId,
    status: data.value?.card_status || undefined,
    q: data.value?.card_search || undefined,
    paged: page > 1 ? page : undefined,
  })
}

function submitImport(): void {
  const product = data.value?.product
  if (!product) return
  if (!importCards.value.trim()) {
    message.warning('请至少输入一条卡密。')
    return
  }
  void runAction('import_cards', {
    product_id: product.id,
    cards: importCards.value,
    batch_no: importBatch.value.trim(),
    status: data.value?.card_status || '',
    q: data.value?.card_search || '',
    paged: data.value?.paged || '',
  })
}

function disableCard(card: any): void {
  const product = data.value?.product
  if (!product) return
  void runAction('disable_card', {
    product_id: product.id,
    card_id: card.id,
    status: data.value?.card_status || '',
    q: data.value?.card_search || '',
    paged: data.value?.paged || '',
  })
}

function deleteProduct(item: any): void {
  void runAction('delete_product', {
    product_id: item.id,
    status: queryStatus,
    type: queryType,
    q: querySearch,
    paged: queryPaged,
  })
}

onMounted(load)
</script>

<template>
  <div>
    <n-alert v-if="error" type="error" :title="error" style="margin-bottom: 12px" />
    <n-spin :show="loading">
      <template v-if="data && data.mode === 'inventory'">
        <a class="ltc-backlink" :href="pageHref('lt-commerce-products')">← 返回商品列表</a>

        <n-alert v-if="data.missing_service" type="warning" :title="`${data.missing_service}尚未加载`" style="margin-bottom: 12px">
          当前无法读取库存数据，请检查相关模块是否启用。
        </n-alert>
        <div v-else-if="data.missing || !data.product" class="ltc-card ltc-empty">
          <strong>未找到该商品</strong>
          <p>商品可能已被删除，请返回商品列表重新选择。</p>
          <n-button type="primary" tag="a" :href="pageHref('lt-commerce-products')">返回商品列表</n-button>
        </div>

        <template v-else>
          <section class="ltc-card">
            <div class="ltc-card__head" style="margin-bottom: 0">
              <div>
                <p class="ltc-eyebrow">INVENTORY · PRODUCT #{{ data.product.id }}</p>
                <h1 class="ltc-page-title">{{ data.product.title }} · 库存与卡密</h1>
                <div class="ltc-actions" style="margin-top: 6px">
                  <span :class="deliveryBadge(data.product.delivery_type)">{{ deliveryLabels[data.product.delivery_type] || data.product.delivery_type }}</span>
                  <span :class="badgeClass(data.product.status === 'active' ? 'success' : 'neutral')">
                    {{ data.product.status === 'active' ? '上架中' : '已下架' }}
                  </span>
                  <span class="ltc-muted ltc-small">售价 {{ formatMoney(data.product.price) }}</span>
                </div>
              </div>
              <div class="ltc-actions">
                <n-button size="small" type="primary" tag="a" :href="productAdminUrl">在 WordPress 编辑商品</n-button>
                <n-button size="small" tag="a" :href="pageHref('lt-commerce-products')">返回列表</n-button>
              </div>
            </div>
          </section>

          <template v-if="data.product.delivery_type === 'cards'">
            <div class="ltc-stat-grid">
              <StatCard label="可售库存" :value="fmtNum(data.stock)" sub="可被下单的可用卡密" />
              <StatCard label="可用卡密" :value="fmtNum(cardStats.available)" sub="尚未售出且未禁用" />
              <StatCard label="已预留" :value="fmtNum(cardStats.reserved)" sub="待支付订单锁定中" />
              <StatCard label="已售出" :value="fmtNum(cardStats.sold)" :sub="`累计销量 ${data.product.sales || 0} 件`" />
              <StatCard label="已禁用" :value="fmtNum(cardStats.disabled)" sub="不会再次售出的卡密" />
              <StatCard label="全部卡密" :value="fmtNum(cardStats.all)" sub="含所有状态" />
            </div>

            <section class="ltc-card">
              <div class="ltc-card__head">
                <div><h2>导入卡密</h2><p>批量补充库存，重复卡号会自动跳过</p></div>
              </div>
              <div class="ltc-form-grid ltc-form-grid--one">
                <div class="ltc-field">
                  <label for="ltc-import-cards">卡密内容 <span class="ltc-req">*</span></label>
                  <n-input
                    id="ltc-import-cards"
                    v-model:value="importCards"
                    type="textarea"
                    :rows="8"
                    :placeholder="importPlaceholder"
                  />
                  <p class="ltc-help">
                    每行一条：<code>卡号----卡密</code> 或仅 <code>卡号</code>。空行忽略，库内与批次内重复卡号会跳过。
                  </p>
                </div>
                <div class="ltc-field">
                  <label for="ltc-import-batch">批次号（可选）</label>
                  <n-input id="ltc-import-batch" v-model:value="importBatch" :maxlength="64" placeholder="留空自动生成，例如 B20260101A1B2" />
                  <p class="ltc-help">用于区分进货批次，最多 64 个字符。</p>
                </div>
              </div>
              <div class="ltc-actions" style="margin-top: 12px">
                <n-button type="primary" :loading="busy" @click="submitImport">导入卡密</n-button>
              </div>
            </section>

            <section class="ltc-card">
              <div class="ltc-card__head">
                <div><h2>卡密库存</h2><p>共 {{ data.total || 0 }} 张符合条件的卡密</p></div>
              </div>
              <div class="ltc-toolbar">
                <n-input
                  v-model:value="cardSearchInput"
                  size="small"
                  placeholder="卡号 / 批次号"
                  clearable
                  style="width: 220px"
                  @keyup.enter="applyCardFilters"
                />
                <n-select v-model:value="cardStatusFilter" size="small" :options="cardStatusOptions" style="width: 120px" />
                <n-button size="small" type="primary" @click="applyCardFilters">筛选</n-button>
                <n-button
                  v-if="data.card_search || data.card_status"
                  size="small"
                  quaternary
                  tag="a"
                  :href="inventoryHref(data.product.id)"
                >
                  重置
                </n-button>
              </div>
              <div v-if="!data.cards || !data.cards.length" class="ltc-empty">
                <strong>暂无符合条件的卡密</strong>
                <span v-if="data.card_search || data.card_status">尝试调整筛选条件或重置。</span>
                <span v-else>在上方粘贴卡密并导入，即可开始销售。</span>
              </div>
              <div v-else class="ltc-table-wrap">
                <table class="ltc-table">
                  <thead>
                    <tr>
                      <th>卡号</th>
                      <th>卡密</th>
                      <th>批次</th>
                      <th>状态</th>
                      <th>关联订单 / 时间</th>
                      <th>操作</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="card in data.cards" :key="card.id">
                      <td><code class="ltc-mono">{{ card.card_no || '—' }}</code></td>
                      <td><code class="ltc-mono">{{ card.card_secret || '—' }}</code></td>
                      <td>{{ card.batch_no || '—' }}</td>
                      <td>
                        <span :class="badgeClass(cardStatusTones[card.status] || 'neutral')">{{ cardStatusLabels[card.status] || card.status }}</span>
                      </td>
                      <td>
                        <template v-if="Number(card.order_id) > 0">
                          <span>订单 #{{ card.order_id }}</span>
                        </template>
                        <span v-if="card.reserved_until" class="ltc-muted ltc-small" style="display: block">
                          预留至 {{ formatDateTime(card.reserved_until) }}
                        </span>
                        <span v-if="card.sold_at" class="ltc-muted ltc-small" style="display: block">
                          售出 {{ formatDateTime(card.sold_at) }}
                        </span>
                        <span
                          v-if="!card.order_id && !card.reserved_until && !card.sold_at"
                          class="ltc-muted ltc-small"
                        >导入 {{ formatDateTime(card.created_at) }}</span>
                      </td>
                      <td>
                        <n-popconfirm v-if="card.status === 'available'" @positive-click="disableCard(card)">
                          <template #trigger>
                            <n-button size="tiny" type="error" secondary :loading="busy">禁用</n-button>
                          </template>
                          确认禁用该卡密？禁用后它不会再被售出或分配给订单，此操作不可撤销。
                        </n-popconfirm>
                        <span v-else class="ltc-muted">—</span>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <div v-if="pageCount > 1" class="ltc-pagination">
                <n-pagination :page="Number(data.paged) || 1" :page-count="pageCount" @update:page="goCardPage" />
              </div>
            </section>
          </template>

          <template v-else>
            <div class="ltc-stat-grid">
              <StatCard
                label="可售库存"
                :value="Number(data.stock) < 0 ? '不限' : fmtNum(data.stock)"
                sub="按库存上限与销量实时计算"
              />
              <StatCard label="累计销量" :value="fmtNum(data.product.sales)" sub="已支付并完成履约的数量" />
              <StatCard
                label="库存上限"
                :value="Number(data.product.stock_limit) < 0 ? '不限' : fmtNum(data.product.stock_limit)"
                sub="可在 WordPress 商品编辑中修改"
              />
              <StatCard
                label="交付方式"
                :value="deliveryLabels[data.product.delivery_type] || data.product.delivery_type"
                :sub="data.product.delivery_type === 'content' ? '付款后展示固定内容' : '付款后发放至个人工作空间'"
              />
            </div>
            <section class="ltc-card">
              <div class="ltc-card__head">
                <div>
                  <h2>商品库存说明</h2>
                  <p>此商品无需导入卡密，库存由「库存上限 − 累计销量」计算</p>
                </div>
                <n-button size="small" tag="a" :href="productAdminUrl">前往 WordPress 编辑</n-button>
              </div>
              <div class="ltc-callout">
                <strong>当前库存：{{ Number(data.stock) < 0 ? '不限' : fmtNum(data.stock) + ' 件' }}</strong>
                <p class="ltc-muted" style="margin: 4px 0 0">
                  买家每次付款都会使销量增加对应数量；库存上限设为 -1 时不限制销量。如需补充可售数量，请提高库存上限。
                </p>
              </div>
              <h3 class="ltc-section-title" style="margin-top: 14px">交付内容预览（仅管理员可见）</h3>
              <template v-if="data.product.delivery_type === 'ai_credits' || data.product.delivery_type === 'page_bonus'">
                <p>每份 {{ data.product.delivery_content }} {{ data.product.delivery_type === 'ai_credits' ? '点' : '页' }}</p>
              </template>
              <pre v-else-if="data.product.delivery_content" class="ltc-pre">{{ data.product.delivery_content }}</pre>
              <p v-else class="ltc-muted">尚未填写交付内容，请编辑商品补充，否则买家付款后无法获得有效交付物。</p>
            </section>
          </template>
        </template>
      </template>

      <template v-else-if="data && data.mode === 'form'">
        <a class="ltc-backlink" :href="pageHref('lt-commerce-products')">← 返回商品列表</a>
        <n-alert v-if="data.missing_service" type="warning" :title="`${data.missing_service}尚未加载`" style="margin-bottom: 12px" />
        <div v-else-if="data.missing" class="ltc-card ltc-empty">
          <strong>未找到该商品</strong>
          <p>商品可能已被删除，请返回商品列表查看现有商品。</p>
          <n-button type="primary" tag="a" :href="pageHref('lt-commerce-products')">返回商品列表</n-button>
        </div>
        <section v-else class="ltc-card">
          <div class="ltc-card__head">
            <div>
              <p class="ltc-eyebrow">PRODUCT #{{ data.product?.id || 0 }}</p>
              <h2>商品信息已迁移至 WordPress 商品编辑器</h2>
              <p>商城商品现为 WordPress 自定义文章类型，商品名称、价格、交付方式与库存上限等请在 WordPress 商品管理页面编辑。</p>
            </div>
          </div>
          <p class="ltc-muted" style="font-size: 12px">
            原 Vue 商品编辑表单已停用，请使用 WordPress 的商品编辑界面；卡密库存仍在「商品与卡密 → 库存与卡密」中管理。
          </p>
          <div class="ltc-actions" style="margin-top: 12px">
            <n-button type="primary" tag="a" :href="productAdminUrl">前往 WordPress 商品管理</n-button>
            <n-button tag="a" :href="productNewUrl">新增商城商品</n-button>
            <n-button tag="a" :href="pageHref('lt-commerce-products')">返回商品列表</n-button>
            <n-button v-if="data.product?.id" tag="a" :href="inventoryHref(data.product.id)">管理卡密库存</n-button>
          </div>
        </section>
      </template>

      <template v-else-if="data">
        <div class="ltc-card" style="padding: 14px 16px">
          <div class="ltc-toolbar" style="margin-bottom: 0; justify-content: space-between">
            <div class="ltc-toolbar" style="margin-bottom: 0">
              <n-input
                v-model:value="searchInput"
                size="small"
                placeholder="商品名称 / 副标题"
                clearable
                style="width: 220px"
                @keyup.enter="applyListFilters"
              />
              <n-select v-model:value="statusFilter" size="small" :options="statusOptions" style="width: 120px" />
              <n-select v-model:value="typeFilter" size="small" :options="typeOptions" style="width: 150px" />
              <n-button size="small" type="primary" @click="applyListFilters">筛选</n-button>
              <n-button v-if="hasListFilters" size="small" quaternary tag="a" :href="pageHref('lt-commerce-products')">重置</n-button>
            </div>
            <n-button size="small" type="primary" tag="a" :href="productNewUrl">新增商品</n-button>
          </div>
        </div>

        <n-alert
          v-if="data.shop_ready === false"
          type="warning"
          title="商品服务尚未加载，库存数据暂不可用；列表仍可查看。"
          style="margin-bottom: 12px"
        />

        <section class="ltc-card">
          <div class="ltc-card__head">
            <div>
              <h2>商品列表</h2>
              <p>共 {{ data.total || 0 }} 个符合条件的商品</p>
            </div>
            <n-button size="small" tag="a" :href="productAdminUrl">WordPress 商品管理</n-button>
          </div>

          <div v-if="!data.products || !data.products.length" class="ltc-empty">
            <strong>还没有符合条件的商品</strong>
            <span v-if="hasListFilters">尝试调整筛选条件，或新增一个商品。</span>
            <span v-else>点击右上角「新增商品」创建第一个数字商品，也可以先在概览页补齐示例数据。</span>
          </div>
          <div v-else class="ltc-table-wrap">
            <table class="ltc-table">
              <thead>
                <tr>
                  <th>商品</th>
                  <th>交付方式</th>
                  <th>售价</th>
                  <th>库存 / 销量</th>
                  <th>状态</th>
                  <th>排序</th>
                  <th>操作</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in data.products" :key="item.id">
                  <td>
                    <div class="ltc-product-cell">
                      <img v-if="item.cover" class="ltc-thumb" :src="item.cover" alt="" loading="lazy" />
                      <span v-else class="ltc-thumb ltc-thumb--placeholder">无图</span>
                      <div>
                        <a class="ltc-strong ltc-title-link" :href="productAdminUrl">{{ item.title || '—' }}</a>
                        <span class="ltc-muted ltc-small" style="display: block">{{ item.subtitle || `ID #${item.id}` }}</span>
                      </div>
                    </div>
                  </td>
                  <td>
                    <span :class="deliveryBadge(item.delivery_type)">{{ deliveryLabels[item.delivery_type] || item.delivery_type }}</span>
                  </td>
                  <td class="ltc-num">
                    <span class="ltc-strong">{{ formatMoney(item.price) }}</span>
                    <span
                      v-if="Number(item.original_price) > Number(item.price)"
                      class="ltc-muted ltc-small"
                      style="display: block; text-decoration: line-through"
                    >{{ formatMoney(item.original_price) }}</span>
                  </td>
                  <td>
                    <span>
                      <strong>{{ stockText(item) }}</strong>
                      <template v-if="stockHasUnit(item)"> 件</template>
                    </span>
                    <span class="ltc-muted ltc-small" style="display: block">已售 {{ item.sales || 0 }} 件</span>
                  </td>
                  <td>
                    <span :class="badgeClass(item.status === 'active' ? 'success' : 'neutral')">
                      {{ item.status === 'active' ? '上架中' : '已下架' }}
                    </span>
                  </td>
                  <td class="ltc-num">{{ item.sort_order }}</td>
                  <td>
                    <div class="ltc-actions">
                      <n-button size="tiny" tag="a" :href="productAdminUrl">编辑商品</n-button>
                      <n-button size="tiny" tag="a" :href="inventoryHref(item.id)">
                        {{ item.delivery_type === 'cards' ? '管理卡密库存' : '库存说明' }}
                      </n-button>
                      <n-popconfirm @positive-click="deleteProduct(item)">
                        <template #trigger>
                          <n-button size="tiny" type="error" secondary :loading="busy">删除</n-button>
                        </template>
                        确认删除该商品？未售出（含预留）的卡密会一并清理，待支付订单将无法履约；已售卡密与历史订单保留。此操作不可撤销。
                      </n-popconfirm>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="pageCount > 1" class="ltc-pagination">
            <n-pagination :page="Number(data.paged) || 1" :page-count="pageCount" @update:page="goListPage" />
          </div>
        </section>
      </template>

      <div v-else-if="!loading && !error" class="ltc-empty">加载中…</div>
    </n-spin>
  </div>
</template>

<style scoped>
.ltc-backlink {
  display: inline-block;
  margin: 0 0 10px;
  font-size: 12px;
  color: #2563eb;
  text-decoration: none;
}
.ltc-backlink:hover { text-decoration: underline; }

.ltc-page-title {
  margin: 0;
  font-size: 22px;
  line-height: 1.3;
  font-weight: 700;
  color: #0f172a;
}

.ltc-product-cell { display: flex; align-items: center; gap: 10px; }
.ltc-thumb {
  flex: 0 0 auto;
  width: 42px;
  height: 42px;
  border: 1px solid #e2e8f0;
  border-radius: 8px;
  background: #f8fafc;
  object-fit: cover;
}
.ltc-thumb--placeholder {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 10px;
  color: #94a3b8;
}
.ltc-title-link { color: #1d4ed8; text-decoration: none; }
.ltc-title-link:hover { text-decoration: underline; }

.ltc-callout {
  padding: 10px 12px;
  border: 1px solid #dbeafe;
  border-radius: 8px;
  background: #eff6ff;
  font-size: 12px;
}
</style>
