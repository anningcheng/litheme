<script setup lang="ts">
/** 代金券管理：状态统计、批量生成、筛选检索与禁用。 */
import { computed, onMounted, reactive, ref } from 'vue'
import { NAlert, NButton, NInput, NInputNumber, NPagination, NPopconfirm, NSpin, useMessage } from 'naive-ui'
import { commerceAction, commerceData, commerceExportUrl, formatDateTime, formatMoney } from '@/services/commerceAdmin'
import { commercePageHref } from './commerceUi'

const message = useMessage()
const loading = ref(true)
const error = ref('')
const data = ref<any>(null)
const generating = ref(false)
const busyId = ref<number | null>(null)
const qInput = ref('')

const statusLabels: Record<string, string> = { available: '可使用', used: '已使用', disabled: '已禁用' }
const statusTones: Record<string, string> = { available: 'success', used: 'info', disabled: 'neutral' }
const statusTabs: { value: string; label: string }[] = [
  { value: '', label: '全部' },
  { value: 'available', label: '可使用' },
  { value: 'used', label: '已使用' },
  { value: 'disabled', label: '已禁用' },
]

const genForm = reactive({
  amount: '',
  quantity: 10 as number | null,
  prefix: '',
  expires_at: '',
  title: '商城代金券',
})

const statusCounts = computed<Record<string, any>>(() => data.value?.status_counts || {})
const vouchers = computed<any[]>(() => data.value?.vouchers || [])
const status = computed<string>(() => String(data.value?.status || ''))
const search = computed<string>(() => String(data.value?.search || ''))
const paged = computed<number>(() => Number(data.value?.paged || 1))
const perPage = computed<number>(() => Number(data.value?.per_page || 30))
const total = computed<number>(() => Number(data.value?.total || 0))
const exportHref = computed<string>(() =>
  commerceExportUrl('/commerce-admin/voucher-export', {
    status: status.value || undefined,
    q: search.value || undefined,
  }),
)

function countOf(key: string): number {
  return Number(statusCounts.value?.[key]?.count || 0)
}
function amountOf(key: string): number {
  return Number(statusCounts.value?.[key]?.amount || 0)
}
const allCount = computed<number>(() => countOf('available') + countOf('used') + countOf('disabled'))
function tabCount(key: string): number {
  return key === '' ? allCount.value : countOf(key)
}
function badgeClass(value: string): string {
  return `ltc-badge ltc-badge--${statusTones[value] || 'neutral'}`
}
function isExpired(voucher: any): boolean {
  if (voucher?.status !== 'available' || !voucher?.expires_at) return false
  const raw = String(voucher.expires_at).includes('T')
    ? String(voucher.expires_at)
    : String(voucher.expires_at).replace(' ', 'T') + 'Z'
  const time = new Date(raw).getTime()
  return !Number.isNaN(time) && time < Date.now()
}

function queryFromLocation(): Record<string, string> {
  const params = new URLSearchParams(window.location.search)
  return {
    status: params.get('status') || '',
    q: params.get('q') || '',
    paged: params.get('paged') || '',
  }
}

async function load(): Promise<void> {
  loading.value = true
  error.value = ''
  try {
    data.value = await commerceData('vouchers', queryFromLocation())
    qInput.value = String(data.value?.search || '')
  } catch (e: any) {
    error.value = e?.message || '加载失败'
  } finally {
    loading.value = false
  }
}
onMounted(load)

function statusHref(value: string): string {
  return commercePageHref('lt-commerce-vouchers', { status: value, q: search.value || undefined })
}
function pageHref(page: number): string {
  return commercePageHref('lt-commerce-vouchers', {
    status: status.value || undefined,
    q: search.value || undefined,
    paged: page > 1 ? page : undefined,
  })
}
function applySearch(): void {
  window.location.href = commercePageHref('lt-commerce-vouchers', {
    status: status.value || undefined,
    q: qInput.value.trim() || undefined,
  })
}
function clearSearch(): void {
  window.location.href = commercePageHref('lt-commerce-vouchers', { status: status.value || undefined })
}
function changePage(page: number): void {
  window.location.href = pageHref(page)
}

function filterContext(): Record<string, string | number> {
  const ctx: Record<string, string | number> = {}
  if (data.value?.status) ctx.status = String(data.value.status)
  if (data.value?.search) ctx.q = String(data.value.search)
  if (Number(data.value?.paged || 1) > 1) ctx.paged = Number(data.value.paged)
  return ctx
}

async function generateVouchers(): Promise<void> {
  if (generating.value) return
  const amount = genForm.amount.trim()
  if (!amount) {
    message.warning('请填写代金券面额')
    return
  }
  const quantity = Number(genForm.quantity)
  if (!Number.isInteger(quantity) || quantity < 1 || quantity > 200) {
    message.warning('生成数量需为 1–200 的整数')
    return
  }
  const title = genForm.title.trim()
  if (!title) {
    message.warning('请填写代金券标题')
    return
  }
  generating.value = true
  try {
    const result = await commerceAction('generate_vouchers', {
      amount,
      quantity,
      prefix: genForm.prefix.trim(),
      expires_at: genForm.expires_at.trim(),
      title,
    })
    message.success(result.message || '代金券已生成')
    genForm.amount = ''
    genForm.quantity = 10
    genForm.prefix = ''
    genForm.expires_at = ''
    genForm.title = '商城代金券'
    await load()
  } catch (e: any) {
    message.error(e?.message || '操作失败')
  } finally {
    generating.value = false
  }
}

async function disableVoucher(voucher: any): Promise<void> {
  if (busyId.value !== null) return
  busyId.value = Number(voucher.id)
  try {
    const result = await commerceAction('disable_voucher', { voucher_id: voucher.id, ...filterContext() })
    message.success(result.message || '代金券已禁用')
    await load()
  } catch (e: any) {
    message.error(e?.message || '操作失败')
  } finally {
    busyId.value = null
  }
}

async function copyCode(code: string): Promise<void> {
  try {
    await navigator.clipboard.writeText(code)
    message.success('券码已复制')
  } catch {
    message.warning('复制失败，请手动复制')
  }
}
</script>

<template>
  <div>
    <n-alert v-if="error" type="error" :title="error" style="margin-bottom: 12px" />
    <n-spin :show="loading">
      <template v-if="data">
        <div class="ltc-stat-grid">
          <a class="ltc-stat" :href="statusHref('available')">
            <div class="ltc-stat__body">
              <span class="ltc-stat__label">可使用</span>
              <strong class="ltc-stat__value">{{ countOf('available') }}<small>张</small></strong>
              <span class="ltc-stat__sub">面额合计 {{ formatMoney(amountOf('available')) }}</span>
            </div>
          </a>
          <a class="ltc-stat" :href="statusHref('used')">
            <div class="ltc-stat__body">
              <span class="ltc-stat__label">已使用</span>
              <strong class="ltc-stat__value">{{ countOf('used') }}<small>张</small></strong>
              <span class="ltc-stat__sub">已兑换入账 {{ formatMoney(amountOf('used')) }}</span>
            </div>
          </a>
          <a class="ltc-stat" :href="statusHref('disabled')">
            <div class="ltc-stat__body">
              <span class="ltc-stat__label">已禁用</span>
              <strong class="ltc-stat__value">{{ countOf('disabled') }}<small>张</small></strong>
              <span class="ltc-stat__sub">面额合计 {{ formatMoney(amountOf('disabled')) }} · 禁用后不可兑换，记录保留</span>
            </div>
          </a>
        </div>

        <section class="ltc-card">
          <div class="ltc-card__head">
            <div>
              <h2>生成代金券批次</h2>
              <p>一次生成 1–200 张不重复券码；面额按元填写，过期日期可选（按站点时区当日 23:59:59 到期）</p>
            </div>
          </div>
          <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 14px 18px; align-items: end">
            <div class="ltc-field">
              <label>面额（元） <span class="ltc-req">*</span></label>
              <n-input v-model:value="genForm.amount" placeholder="20.00" inputmode="decimal" />
            </div>
            <div class="ltc-field">
              <label>生成数量（1–200） <span class="ltc-req">*</span></label>
              <n-input-number v-model:value="genForm.quantity" :min="1" :max="200" :step="1" style="width: 100%" />
            </div>
            <div class="ltc-field">
              <label>券码前缀（可选）</label>
              <n-input v-model:value="genForm.prefix" :maxlength="12" placeholder="如 VIP" />
              <p class="ltc-help">1–12 位字母或数字，将自动转为大写。</p>
            </div>
            <div class="ltc-field">
              <label>过期日期（可选）</label>
              <n-input v-model:value="genForm.expires_at" placeholder="YYYY-MM-DD" />
              <p class="ltc-help">留空表示长期有效；不可早于当前时间。</p>
            </div>
            <div class="ltc-field">
              <label>代金券标题 <span class="ltc-req">*</span></label>
              <n-input v-model:value="genForm.title" :maxlength="160" />
              <p class="ltc-help">展示在用户钱包与兑换记录中。</p>
            </div>
            <div class="ltc-field">
              <n-button type="primary" :loading="generating" @click="generateVouchers">生成代金券</n-button>
            </div>
          </div>
        </section>

        <section class="ltc-card">
          <div class="ltc-card__head">
            <div>
              <h2>代金券列表</h2>
              <p>共 {{ total }} 张符合条件的代金券</p>
            </div>
          </div>
          <div class="ltc-toolbar" style="justify-content: space-between">
            <div class="ltc-actions">
              <a
                v-for="tab in statusTabs"
                :key="tab.value"
                class="ltc-linkbtn"
                :class="{ 'ltc-linkbtn--primary': status === tab.value }"
                :href="statusHref(tab.value)"
              >{{ tab.label }} <span style="opacity: .65">{{ tabCount(tab.value) }}</span></a>
            </div>
            <div style="display: flex; gap: 6px; align-items: center">
              <n-input v-model:value="qInput" clearable placeholder="券码 / 标题 / 批次号" style="width: 240px" @keyup.enter="applySearch" />
              <n-button @click="applySearch">搜索</n-button>
              <n-button v-if="search" text type="primary" @click="clearSearch">清除</n-button>
              <n-button tag="a" :href="exportHref">导出当前筛选 CSV</n-button>
            </div>
          </div>

          <div v-if="!vouchers.length" class="ltc-empty">
            <strong>还没有符合条件的代金券</strong>
            <span>{{ search || status ? '尝试切换状态或清除搜索条件。' : '在上方填写面额与数量，生成第一批代金券。' }}</span>
          </div>
          <div v-else class="ltc-table-wrap">
            <table class="ltc-table">
              <thead>
                <tr>
                  <th>券码</th>
                  <th>标题 / 批次</th>
                  <th>面额</th>
                  <th>状态</th>
                  <th>使用情况</th>
                  <th>有效期 / 创建时间</th>
                  <th>操作</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="voucher in vouchers" :key="voucher.id">
                  <td>
                    <code class="ltc-mono">{{ voucher.code }}</code>
                    <n-button text size="tiny" type="primary" style="margin-left: 6px" @click="copyCode(String(voucher.code))">复制</n-button>
                  </td>
                  <td>
                    <span class="ltc-strong">{{ voucher.title || '—' }}</span>
                    <div class="ltc-muted ltc-small">批次 {{ voucher.batch_no || '—' }}</div>
                  </td>
                  <td class="ltc-num">{{ formatMoney(voucher.amount) }}</td>
                  <td>
                    <span :class="badgeClass(voucher.status)">{{ statusLabels[voucher.status] || voucher.status }}</span>
                    <span v-if="isExpired(voucher)" class="ltc-badge ltc-badge--warning" style="margin-left: 4px">已过期</span>
                  </td>
                  <td>
                    <template v-if="Number(voucher.used_by) > 0">
                      <span>{{ voucher.user_name || '用户 #' + voucher.used_by }}</span>
                      <div class="ltc-muted ltc-small">
                        ID #{{ voucher.used_by }}<template v-if="voucher.used_at"> · {{ formatDateTime(voucher.used_at) }}</template>
                      </div>
                    </template>
                    <span v-else class="ltc-muted">—</span>
                  </td>
                  <td class="ltc-nowrap">
                    <span>{{ voucher.expires_at ? formatDateTime(voucher.expires_at) : '长期有效' }}</span>
                    <div class="ltc-muted ltc-small">创建 {{ formatDateTime(voucher.created_at) }}</div>
                  </td>
                  <td>
                    <template v-if="voucher.status === 'available'">
                      <n-popconfirm @positive-click="disableVoucher(voucher)">
                        <template #trigger>
                          <n-button size="small" type="error" secondary :loading="busyId === voucher.id">禁用</n-button>
                        </template>
                        确认禁用该代金券？禁用后用户将无法兑换，且不可恢复。
                      </n-popconfirm>
                    </template>
                    <span v-else class="ltc-muted">—</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="total > perPage" style="display: flex; justify-content: flex-end; margin-top: 12px">
            <n-pagination :page="paged" :page-size="perPage" :item-count="total" @update:page="changePage" />
          </div>
        </section>
      </template>
      <div v-else-if="!loading && !error" class="ltc-empty">加载中…</div>
    </n-spin>
  </div>
</template>
