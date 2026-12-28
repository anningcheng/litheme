<script setup lang="ts">
/** 商城订单管理：订单列表（状态筛选 / 搜索 / 分页）与订单详情（取消、退款、分账冲正）。 */
import { computed, onMounted, ref } from 'vue'
import { NAlert, NButton, NCheckbox, NInput, NPagination, NPopconfirm, NSpin, useMessage } from 'naive-ui'
import { commerceAction, commerceData, formatDateTime, formatMoney } from '@/services/commerceAdmin'
import {
  commercePageHref,
  deliveryLabels,
  fulfillmentLabels,
  fulfillmentTones,
  itemTypeLabels,
  labelOf,
  orderStatusLabels,
  orderStatusTones,
} from './commerceUi'

const message = useMessage()

const initial = new URLSearchParams(window.location.search)
const queryOrderNo = initial.get('order_no') || ''
const queryStatus = initial.get('status') || ''
const querySearch = initial.get('q') || ''
const queryPaged = initial.get('paged') || ''

const loading = ref(true)
const error = ref('')
const data = ref<any>(null)
const busy = ref(false)
const searchInput = ref(querySearch)
const refundReason = ref('')
const refundConfirmed = ref(false)

const order = computed<any>(() => data.value?.order || null)

const meta = computed<Record<string, any>>(() => {
  const raw = order.value?.meta
  if (raw && typeof raw === 'object' && !Array.isArray(raw)) return raw as Record<string, any>
  if (typeof raw === 'string' && raw.trim()) {
    try {
      const parsed = JSON.parse(raw)
      return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : {}
    } catch {
      return {}
    }
  }
  return {}
})

const metaText = computed(() => {
  const raw = order.value?.meta
  if (raw === null || raw === undefined || raw === '') return ''
  if (typeof raw === 'string') {
    const trimmed = raw.trim()
    if (!trimmed) return ''
    try {
      return JSON.stringify(JSON.parse(trimmed), null, 2)
    } catch {
      return raw
    }
  }
  if (typeof raw === 'object') return JSON.stringify(raw, null, 2)
  return String(raw)
})

const settlementLabels: Record<string, string> = {
  cancelled: '待结算分账已取消',
  reversed: '已从创作者钱包扣回',
  clawback_pending: '钱包余额不足，待补缴冲正（已暂停创作者提现）',
  pending: '分账待结算',
  settled: '分账已入账',
}
const settlementLabel = computed(() => settlementLabels[data.value?.settlement_status] || data.value?.settlement_status || '')

const tabs = computed(() => {
  const counts = data.value?.counts || {}
  return [
    { value: '', label: '全部', count: counts.all || 0 },
    { value: 'pending', label: '待支付', count: counts.pending || 0 },
    { value: 'paid', label: '已支付', count: counts.paid || 0 },
    { value: 'cancelled', label: '已取消', count: counts.cancelled || 0 },
    { value: 'refunded', label: '已退款', count: counts.refunded || 0 },
  ]
})

const pageCount = computed(() => {
  const total = Number(data.value?.total || 0)
  const per = Number(data.value?.per_page || 20)
  return Math.max(1, Math.ceil(total / per))
})

const cardsEmptyText = computed(() => {
  const o = order.value || {}
  if (o.status === 'pending') return '订单尚未支付，支付成功并完成履约后会自动发放卡密。'
  if (o.status === 'cancelled') return '订单已取消，未发放卡密。'
  if (o.fulfillment === 'failed') return '履约失败，尚未发卡。请查看元数据中的失败原因并人工处理。'
  return '本订单暂无分配卡密。若为内容交付商品，请查看上方内容交付物。'
})

function pageHref(page: string, params: Record<string, string | number | undefined> = {}): string {
  const url = new URL(commercePageHref(page, params))
  url.hash = ''
  return url.href
}

function detailHref(orderNo: string): string {
  return pageHref('lt-commerce-orders', { order_no: orderNo })
}

function badgeClass(tone: string): string {
  return `ltc-badge ltc-badge--${tone}`
}

async function load(): Promise<void> {
  loading.value = true
  error.value = ''
  try {
    data.value = await commerceData('orders', {
      status: queryStatus,
      q: querySearch,
      paged: queryPaged,
      order_no: queryOrderNo,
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

function submitSearch(): void {
  window.location.href = pageHref('lt-commerce-orders', {
    status: queryStatus || undefined,
    q: searchInput.value.trim() || undefined,
  })
}

function goPage(page: number): void {
  window.location.href = pageHref('lt-commerce-orders', {
    status: queryStatus || undefined,
    q: querySearch || undefined,
    paged: page > 1 ? page : undefined,
  })
}

function cancelRow(row: any): void {
  void runAction('cancel_order', {
    order_id: row.id,
    order_no: row.order_no,
    from: 'list',
    status: queryStatus,
    q: querySearch,
    paged: queryPaged,
  })
}

function cancelDetail(): void {
  if (!order.value) return
  void runAction('cancel_order', {
    order_id: order.value.id,
    order_no: order.value.order_no,
    from: 'detail',
  })
}

function submitRefund(): void {
  if (!order.value) return
  const reason = refundReason.value.trim()
  if (!reason) {
    message.warning('请填写退款原因。')
    return
  }
  if (!refundConfirmed.value) {
    message.warning('请先确认已通过原支付渠道向买家完成全额退款。')
    return
  }
  void runAction('refund_order', {
    order_id: order.value.id,
    order_no: order.value.order_no,
    refund_reason: reason,
    refund_confirmed: '1',
  })
}

function retryClawback(): void {
  if (!order.value) return
  void runAction('retry_clawback', {
    order_id: order.value.id,
    order_no: order.value.order_no,
  })
}

onMounted(load)
</script>

<template>
  <div>
    <n-alert v-if="error" type="error" :title="error" style="margin-bottom: 12px" />
    <n-spin :show="loading">
      <template v-if="data && data.mode === 'detail'">
        <a class="ltc-backlink" :href="pageHref('lt-commerce-orders')">← 返回订单列表</a>

        <n-alert v-if="data.missing_service" type="warning" :title="`${data.missing_service}尚未加载`" style="margin-bottom: 12px">
          当前无法读取订单详情，请检查相关模块是否启用。
        </n-alert>
        <n-alert v-else-if="data.error" type="error" :title="data.error" style="margin-bottom: 12px" />

        <div v-else-if="data.order_missing || !order" class="ltc-card ltc-empty">
          <strong>订单不存在</strong>
          <p>该订单可能已被删除，或订单号输入有误。</p>
          <n-button type="primary" tag="a" :href="pageHref('lt-commerce-orders')">返回订单列表</n-button>
        </div>

        <template v-else>
          <section class="ltc-card">
            <div class="ltc-card__head" style="margin-bottom: 0">
              <div>
                <p class="ltc-eyebrow">ORDER #{{ order.order_no }}</p>
                <h1 class="ltc-page-title">订单详情</h1>
                <div class="ltc-actions" style="margin-top: 8px">
                  <span :class="badgeClass(orderStatusTones[order.status] || 'neutral')">{{ orderStatusLabels[order.status] || order.status }}</span>
                  <span :class="badgeClass(fulfillmentTones[order.fulfillment] || 'neutral')">{{ fulfillmentLabels[order.fulfillment] || order.fulfillment }}</span>
                  <span class="ltc-muted ltc-small">下单于 {{ formatDateTime(order.created_at) }}</span>
                </div>
              </div>
              <div class="ltc-actions">
                <n-popconfirm v-if="order.status === 'pending'" @positive-click="cancelDetail">
                  <template #trigger>
                    <n-button size="small" type="error" secondary :loading="busy">取消待支付订单</n-button>
                  </template>
                  确认取消该待支付订单？预留卡密会被释放，此操作不会产生扣款或退款。
                </n-popconfirm>
                <n-button size="small" tag="a" :href="pageHref('lt-commerce-orders')">返回订单列表</n-button>
              </div>
            </div>
          </section>

          <div class="ltc-detail-grid">
            <div>
              <section class="ltc-card">
                <div class="ltc-card__head">
                  <div><h2>商品与金额</h2><p>订单中的商品信息及费用构成</p></div>
                </div>
                <div class="ltc-order-item">
                  <div class="ltc-order-item__icon">{{ order.item_type === 'membership' ? '★' : '🛒' }}</div>
                  <div style="flex: 1; min-width: 0">
                    <strong>{{ order.title || '—' }}</strong>
                    <div class="ltc-muted ltc-small">
                      {{ labelOf(itemTypeLabels, order.item_type) }} · 商品 / 项目 ID {{ order.item_id || 0 }}
                      <template v-if="order.item_key"> · 标识 <code>{{ order.item_key }}</code></template>
                    </div>
                  </div>
                  <div class="ltc-order-item__qty">× {{ order.quantity || 1 }}</div>
                </div>
                <dl class="ltc-summary-list">
                  <div><dt>原价合计</dt><dd>{{ formatMoney(order.amount) }}</dd></div>
                  <div><dt>优惠金额</dt><dd class="ltc-discount">− {{ formatMoney(order.discount_amount) }}</dd></div>
                  <div class="ltc-summary-list__total"><dt>应付金额</dt><dd>{{ formatMoney(order.payable_amount) }}</dd></div>
                  <div><dt>已付金额</dt><dd>{{ formatMoney(order.paid_amount) }}</dd></div>
                </dl>
              </section>

              <section v-if="order.item_type === 'workspace_pack'" class="ltc-card">
                <div class="ltc-card__head">
                  <div><h2>{{ deliveryLabels[order.item_key] || order.item_key }}</h2></div>
                </div>
                <p style="margin: 0 0 6px">
                  个人工作空间 #{{ meta.workspace_id ?? '—' }} · 本单共 {{ meta.pack_units ?? '—' }} {{ order.item_key === 'ai_credits' ? '点' : '页' }}
                </p>
                <p v-if="order.status === 'refunded'" class="ltc-muted" style="margin: 0">
                  {{ order.fulfillment === 'done' ? '已扣回本单权益。' : '本单未发放权益，无需扣回。' }}
                </p>
              </section>

              <template v-if="order.item_type === 'card'">
                <section v-if="data.product && data.product.delivery_type === 'content'" class="ltc-card">
                  <div class="ltc-card__head">
                    <div><h2>内容交付物</h2><p>此商品为内容交付模式，以下内容仅管理员可见</p></div>
                    <span v-if="order.status !== 'paid'" class="ltc-badge">尚未支付</span>
                  </div>
                  <pre class="ltc-pre">{{ data.product.delivery_content || '（未填写交付内容）' }}</pre>
                </section>

                <section class="ltc-card">
                  <div class="ltc-card__head">
                    <div><h2>已发放卡密</h2><p>仅展示已售出并分配给本订单的卡密</p></div>
                    <span class="ltc-badge ltc-badge--info">{{ (data.cards || []).length }} 张</span>
                  </div>
                  <div v-if="data.cards?.length" class="ltc-table-wrap">
                    <table class="ltc-table">
                      <thead><tr><th>卡号</th><th>卡密</th></tr></thead>
                      <tbody>
                        <tr v-for="card in data.cards" :key="card.id || card.card_no">
                          <td><code class="ltc-mono">{{ card.card_no || '—' }}</code></td>
                          <td><code class="ltc-mono">{{ card.card_secret || '—' }}</code></td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                  <div v-else class="ltc-empty">
                    <strong>暂无已发放卡密</strong>
                    <p>{{ cardsEmptyText }}</p>
                  </div>
                </section>
              </template>

              <section v-if="data.subs && data.subs.length" class="ltc-card">
                <div class="ltc-card__head">
                  <div><h2>会员订阅</h2><p>由本订单开通或延长的会员记录</p></div>
                </div>
                <div class="ltc-table-wrap">
                  <table class="ltc-table">
                    <thead><tr><th>方案</th><th>开始时间</th><th>到期时间</th><th>状态</th></tr></thead>
                    <tbody>
                      <tr v-for="sub in data.subs" :key="sub.id">
                        <td>
                          <span class="ltc-strong">{{ sub.plan_title || `方案 #${sub.plan_id || 0}` }}</span>
                          <span class="ltc-muted ltc-small" style="display: block">订阅 #{{ sub.id || 0 }}</span>
                        </td>
                        <td class="ltc-nowrap">{{ formatDateTime(sub.starts_at) }}</td>
                        <td class="ltc-nowrap">{{ formatDateTime(sub.expires_at) }}</td>
                        <td>
                          <span :class="badgeClass(sub.status === 'active' ? 'success' : 'neutral')">{{ sub.status === 'active' ? '生效中' : '已取消' }}</span>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </section>

              <section v-if="data.entitlements && data.entitlements.length" class="ltc-card">
                <div class="ltc-card__head">
                  <div><h2>内容权益</h2><p>由本订单发放的阅读、复制或下载等权益</p></div>
                </div>
                <div class="ltc-table-wrap">
                  <table class="ltc-table">
                    <thead><tr><th>权益类型</th><th>内容标识</th><th>归属</th><th>到期时间</th><th>发放时间</th></tr></thead>
                    <tbody>
                      <tr v-for="ent in data.entitlements" :key="ent.id">
                        <td>{{ labelOf(itemTypeLabels, ent.item_type) }}</td>
                        <td><code class="ltc-mono">{{ ent.item_key }}</code></td>
                        <td>
                          <template v-if="Number(ent.user_id) > 0">用户 #{{ ent.user_id }}</template>
                          <span v-else class="ltc-muted">访客凭据</span>
                        </td>
                        <td class="ltc-nowrap">{{ ent.expires_at ? formatDateTime(ent.expires_at) : '长期有效' }}</td>
                        <td class="ltc-nowrap">{{ formatDateTime(ent.created_at) }}</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </section>

              <section class="ltc-card">
                <div class="ltc-card__head">
                  <div><h2>订单元数据</h2><p>支付回执、履约失败原因等原始 JSON 数据</p></div>
                </div>
                <details v-if="metaText" class="ltc-details">
                  <summary>展开查看元数据</summary>
                  <pre class="ltc-pre ltc-mono">{{ metaText }}</pre>
                </details>
                <p v-else class="ltc-muted" style="margin: 0">无额外元数据。</p>
              </section>
            </div>

            <div>
              <section class="ltc-card">
                <div class="ltc-card__head">
                  <div><h2>订单信息</h2><p>时间均为站点时区</p></div>
                </div>
                <dl class="ltc-kv">
                  <div><dt>订单号</dt><dd><code class="ltc-mono">{{ order.order_no }}</code></dd></div>
                  <div><dt>创建时间</dt><dd>{{ formatDateTime(order.created_at) }}</dd></div>
                  <div><dt>支付时间</dt><dd>{{ formatDateTime(order.paid_at) }}</dd></div>
                  <div><dt>订单过期</dt><dd>{{ formatDateTime(order.expires_at) }}</dd></div>
                  <div><dt>支付方式</dt><dd>{{ order.gateway || '—' }}</dd></div>
                  <div><dt>支付流水</dt><dd><code class="ltc-mono">{{ order.gateway_txn || '—' }}</code></dd></div>
                  <div>
                    <dt>下单用户</dt>
                    <dd>
                      <template v-if="data.user">
                        <a v-if="data.user.edit_url" :href="data.user.edit_url">{{ data.user.name }}</a>
                        <template v-else>{{ data.user.name }}</template>
                        <span class="ltc-muted ltc-small"> #{{ data.user.id }}<template v-if="data.user.email"> · {{ data.user.email }}</template></span>
                      </template>
                      <span v-else class="ltc-muted">访客下单</span>
                    </dd>
                  </div>
                  <div><dt>买家姓名</dt><dd>{{ order.buyer_name || '—' }}</dd></div>
                  <div><dt>买家邮箱</dt><dd><code class="ltc-mono">{{ order.buyer_email || '—' }}</code></dd></div>
                  <div><dt>买家电话</dt><dd>{{ order.buyer_phone || '—' }}</dd></div>
                  <div><dt>下单 IP</dt><dd><code class="ltc-mono">{{ order.ip || '—' }}</code></dd></div>
                  <div><dt>最后更新</dt><dd>{{ formatDateTime(order.updated_at) }}</dd></div>
                </dl>
              </section>

              <section id="lt-order-refund" class="ltc-card">
                <div class="ltc-card__head">
                  <div>
                    <h2>履约与售后</h2>
                    <p>后台标记退款不会自动向支付渠道打款，请先在原支付渠道完成退款</p>
                  </div>
                </div>
                <div class="ltc-note-list">
                  <div v-if="order.status === 'pending'" class="ltc-note">
                    待支付订单可取消；取消会释放预留卡密，不会产生扣款或退款。
                  </div>
                  <div v-if="order.fulfillment === 'failed'" class="ltc-note ltc-note--danger">
                    履约失败：订单仍为已支付，请查看元数据中的失败原因，人工补发卡密或权益。
                  </div>
                  <div v-if="order.status === 'paid'" class="ltc-note">
                    如已在原支付渠道完成全额退款，可在下方标记退款。系统将自动触发落地页分账取消/钱包扣回或权益包扣回。
                  </div>
                  <div v-else-if="order.status === 'refunded'" class="ltc-note">
                    <strong>已标记退款</strong>
                    <template v-if="meta.refunded_at">（{{ formatDateTime(meta.refunded_at) }}）</template>
                    <template v-if="meta.refund_reason"><br>退款原因：{{ meta.refund_reason }}</template>
                    <template v-if="order.item_type === 'landing' && data.settlement_status">
                      <br>分账冲正状态：<strong>{{ settlementLabel }}</strong>
                    </template>
                  </div>
                </div>

                <n-popconfirm
                  v-if="order.status === 'refunded' && order.item_type === 'landing' && data.settlement_status === 'clawback_pending'"
                  @positive-click="retryClawback"
                >
                  <template #trigger>
                    <n-button type="primary" :loading="busy" style="margin-top: 10px">重试分账冲正</n-button>
                  </template>
                  确认创作者钱包余额已充足并重试扣回分账金额？
                </n-popconfirm>

                <template v-if="order.status === 'paid'">
                  <div class="ltc-sep"></div>
                  <div class="ltc-form-grid ltc-form-grid--one">
                    <div class="ltc-field">
                      <label for="ltc-refund-reason">退款原因 <span class="ltc-req">*</span></label>
                      <n-input
                        id="ltc-refund-reason"
                        v-model:value="refundReason"
                        :maxlength="300"
                        show-count
                        placeholder="例如：买家申请售后，已原路全额退回"
                      />
                    </div>
                    <div class="ltc-field">
                      <n-checkbox v-model:checked="refundConfirmed">我确认已通过原支付渠道向买家完成全额退款</n-checkbox>
                    </div>
                    <div class="ltc-actions">
                      <n-popconfirm @positive-click="submitRefund">
                        <template #trigger>
                          <n-button type="error" :loading="busy">确认标记退款</n-button>
                        </template>
                        确认已向买家全额退款并标记此订单为已退款？落地页订单将自动取消待结算分账或从创作者钱包扣回，操作不可撤销。
                      </n-popconfirm>
                    </div>
                  </div>
                </template>
              </section>
            </div>
          </div>
        </template>
      </template>

      <template v-else-if="data">
        <n-alert v-if="data.missing_service" type="warning" :title="`${data.missing_service}尚未加载`" style="margin-bottom: 12px">
          订单服务尚未加载，订单列表暂时无法读取。
        </n-alert>

        <section class="ltc-card" style="padding-bottom: 14px">
          <div class="ltc-toolbar" style="justify-content: space-between; margin-bottom: 0">
            <nav class="ltc-tabs" aria-label="订单状态筛选">
              <a
                v-for="tab in tabs"
                :key="tab.value"
                class="ltc-tab"
                :class="{ 'is-active': queryStatus === tab.value }"
                :href="pageHref('lt-commerce-orders', { status: tab.value || undefined, q: querySearch || undefined })"
              >
                {{ tab.label }}<span class="ltc-tab__count">{{ tab.count }}</span>
              </a>
            </nav>
            <div class="ltc-toolbar" style="margin-bottom: 0">
              <n-input
                v-model:value="searchInput"
                size="small"
                placeholder="订单号 / 邮箱 / 商品名称"
                clearable
                style="width: 220px"
                @keyup.enter="submitSearch"
              />
              <n-button size="small" type="primary" @click="submitSearch">搜索</n-button>
              <n-button
                v-if="querySearch"
                size="small"
                quaternary
                tag="a"
                :href="pageHref('lt-commerce-orders', { status: queryStatus || undefined })"
              >
                清除搜索
              </n-button>
            </div>
          </div>
        </section>

        <n-alert v-if="data.error" type="error" :title="data.error" style="margin-bottom: 12px" />

        <section class="ltc-card">
          <div class="ltc-card__head">
            <div>
              <h2>订单列表</h2>
              <p>共 {{ data.total || 0 }} 笔符合条件的订单</p>
            </div>
          </div>
          <div v-if="!data.orders || !data.orders.length" class="ltc-empty">
            <strong>没有符合条件的订单</strong>
            <span v-if="querySearch || queryStatus">尝试切换状态或清除搜索条件后重试。</span>
            <span v-else>顾客下单后，订单会显示在这里。</span>
          </div>
          <div v-else class="ltc-table-wrap">
            <table class="ltc-table">
              <thead>
                <tr>
                  <th>订单号 / 时间</th>
                  <th>商品</th>
                  <th>买家</th>
                  <th>金额</th>
                  <th>状态 / 履约</th>
                  <th>支付渠道</th>
                  <th>操作</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in data.orders" :key="row.id || row.order_no">
                  <td>
                    <a class="ltc-order-no" :href="detailHref(row.order_no)">{{ row.order_no }}</a>
                    <span class="ltc-muted ltc-small" style="display: block">{{ formatDateTime(row.created_at) }}</span>
                  </td>
                  <td>
                    <span class="ltc-strong">{{ row.title || '—' }}</span>
                    <span class="ltc-muted ltc-small" style="display: block">
                      {{ labelOf(itemTypeLabels, row.item_type) }} × {{ row.quantity || 1 }}
                    </span>
                  </td>
                  <td>
                    <span>{{ row.buyer_name || '—' }}</span>
                    <span class="ltc-muted ltc-small" style="display: block">{{ row.buyer_email || '—' }}</span>
                  </td>
                  <td class="ltc-num">
                    <span class="ltc-strong">{{ formatMoney(row.payable_amount) }}</span>
                    <span class="ltc-muted ltc-small" style="display: block">
                      <template v-if="Number(row.discount_amount || 0) > 0">优惠 {{ formatMoney(row.discount_amount) }} · </template>实付 {{ formatMoney(row.paid_amount) }}
                    </span>
                  </td>
                  <td>
                    <span :class="badgeClass(orderStatusTones[row.status] || 'neutral')">{{ orderStatusLabels[row.status] || row.status }}</span>
                    <span class="ltc-muted ltc-small" style="display: block">{{ fulfillmentLabels[row.fulfillment] || row.fulfillment }}</span>
                  </td>
                  <td>
                    <span>{{ row.gateway || '—' }}</span>
                    <span
                      v-if="row.gateway_txn"
                      class="ltc-muted ltc-small ltc-ellipsis"
                      :title="row.gateway_txn"
                      style="display: block; max-width: 120px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap"
                    >{{ row.gateway_txn }}</span>
                  </td>
                  <td>
                    <div class="ltc-actions">
                      <n-button size="tiny" tag="a" :href="detailHref(row.order_no)">查看详情</n-button>
                      <n-button
                        v-if="row.status === 'paid'"
                        size="tiny"
                        tag="a"
                        type="error"
                        secondary
                        :href="detailHref(row.order_no) + '#lt-order-refund'"
                      >
                        标记退款
                      </n-button>
                      <n-popconfirm v-if="row.status === 'pending'" @positive-click="cancelRow(row)">
                        <template #trigger>
                          <n-button size="tiny" type="error" secondary :loading="busy">取消订单</n-button>
                        </template>
                        确认取消该待支付订单？预留卡密会被释放，此操作不会产生扣款或退款。
                      </n-popconfirm>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="pageCount > 1" class="ltc-pagination">
            <n-pagination :page="Number(data.paged) || 1" :page-count="pageCount" @update:page="goPage" />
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

.ltc-detail-grid {
  display: grid;
  grid-template-columns: minmax(0, 1.3fr) minmax(0, 0.85fr);
  gap: 16px;
  align-items: start;
}
@media (max-width: 1100px) {
  .ltc-detail-grid { grid-template-columns: 1fr; }
}

.ltc-order-item {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px;
  border: 1px solid #e3e9f2;
  border-radius: 10px;
  background: #f8fafc;
  margin-bottom: 12px;
}
.ltc-order-item__icon {
  flex: 0 0 auto;
  width: 34px;
  height: 34px;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 9px;
  background: #eff6ff;
  font-size: 18px;
}
.ltc-order-item__qty {
  flex: 0 0 auto;
  font-size: 13px;
  font-weight: 600;
  color: #475569;
}

.ltc-summary-list { margin: 0; display: grid; gap: 6px; }
.ltc-summary-list > div { display: flex; justify-content: space-between; gap: 16px; font-size: 12.5px; }
.ltc-summary-list dt { color: #64748b; }
.ltc-summary-list dd { margin: 0; font-variant-numeric: tabular-nums; }
.ltc-summary-list__total { border-top: 1px solid #e2e8f0; padding-top: 6px; font-weight: 600; color: #0f172a; }
.ltc-discount { color: #b45309; }

.ltc-kv { margin: 0; display: grid; gap: 8px; }
.ltc-kv > div { display: flex; justify-content: space-between; gap: 16px; font-size: 12.5px; }
.ltc-kv dt { color: #64748b; flex: 0 0 auto; }
.ltc-kv dd { margin: 0; text-align: right; word-break: break-word; min-width: 0; }

.ltc-note-list { display: grid; gap: 8px; }
.ltc-note { background: #f8fafc; border-radius: 8px; padding: 8px 10px; font-size: 12px; color: #475569; }
.ltc-note--danger { background: #fef2f2; color: #b91c1c; }

.ltc-tabs { display: flex; flex-wrap: wrap; gap: 4px; }
.ltc-tab {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 5px 12px;
  border-radius: 7px;
  color: #475569;
  text-decoration: none;
  font-size: 12.5px;
}
.ltc-tab:hover { background: #f1f5f9; }
.ltc-tab.is-active { background: #eff6ff; color: #1d4ed8; font-weight: 600; }
.ltc-tab__count { font-size: 11px; color: #94a3b8; }

.ltc-order-no { font-weight: 600; color: #1d4ed8; text-decoration: none; }
.ltc-order-no:hover { text-decoration: underline; }

.ltc-details summary { cursor: pointer; font-size: 12px; color: #2563eb; }
.ltc-details .ltc-pre { margin: 8px 0 0; padding: 10px 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; }
</style>
