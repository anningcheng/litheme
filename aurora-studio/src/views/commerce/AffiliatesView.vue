<script setup lang="ts">
/** 推广与提现：提现申请审核、人工渠道对账与推广佣金记录。 */
import { computed, onMounted, reactive, ref } from 'vue'
import { NAlert, NButton, NInput, NPagination, NPopconfirm, NSelect, NSpin, useMessage } from 'naive-ui'
import { commerceAction, commerceData, formatDateTime, formatMoney } from '@/services/commerceAdmin'
import { commercePageHref } from './commerceUi'

const message = useMessage()
const loading = ref(true)
const error = ref('')
const data = ref<any>(null)
const wdSearchInput = ref('')
const refSearchInput = ref('')
const pendingAction = ref('')

const withdrawStatusLabels: Record<string, string> = {
  pending: '待人工审核',
  queued: '待自动打款',
  processing: '渠道对账中',
  paid: '已打款',
  rejected: '已退回',
}
const withdrawStatusTones: Record<string, string> = {
  pending: 'warning',
  queued: 'info',
  processing: 'info',
  paid: 'success',
  rejected: 'neutral',
}
const withdrawMethodLabels: Record<string, string> = {
  wechat: '微信',
  alipay: '支付宝',
  bank: '银行卡',
  paypal: 'PayPal',
}
const refStatusLabels: Record<string, string> = {
  available: '可用',
  pending: '待结算',
  paid: '已结算',
  rejected: '已拒绝',
}
const refStatusTones: Record<string, string> = {
  available: 'info',
  pending: 'warning',
  paid: 'success',
  rejected: 'danger',
}
const refTabs: { value: string; label: string }[] = [
  { value: '', label: '全部' },
  { value: 'available', label: '可用' },
  { value: 'pending', label: '待结算' },
  { value: 'paid', label: '已结算' },
  { value: 'rejected', label: '已拒绝' },
]
const payoutResultOptions = [
  { label: '核实渠道已到账', value: 'paid' },
  { label: '核实打款失败并退回余额', value: 'failed' },
]

const summary = computed<Record<string, any>>(() => data.value?.summary || {})
const withdrawals = computed<any[]>(() => data.value?.withdrawals || [])
const commissions = computed<any[]>(() => data.value?.commissions || [])
const wdStatus = computed<string>(() => String(data.value?.wd_status || ''))
const wdSearch = computed<string>(() => String(data.value?.wd_search || ''))
const wdPaged = computed<number>(() => Number(data.value?.wd_paged || 1))
const wdPerPage = computed<number>(() => Number(data.value?.wd_per_page || 20))
const withdrawTotal = computed<number>(() => Number(data.value?.withdraw_total || 0))
const refStatus = computed<string>(() => String(data.value?.ref_status || ''))
const refSearch = computed<string>(() => String(data.value?.ref_search || ''))
const refPaged = computed<number>(() => Number(data.value?.ref_paged || 1))
const refPerPage = computed<number>(() => Number(data.value?.ref_per_page || 20))
const commissionTotal = computed<number>(() => Number(data.value?.commission_total || 0))
const walletReady = computed<boolean>(() => Boolean(data.value?.wallet_ready))

const wdAllCount = computed<number>(() => {
  const s = summary.value
  return (
    Number(s.withdraw_pending_count || 0) +
    Number(s.withdraw_queued_count || 0) +
    Number(s.withdraw_processing_count || 0) +
    Number(s.withdraw_paid_count || 0) +
    Number(s.withdraw_rejected_count || 0)
  )
})
const wdTabs = computed<{ value: string; label: string; count: number }[]>(() => [
  { value: '', label: '全部', count: wdAllCount.value },
  { value: 'pending', label: '待人工审核', count: Number(summary.value.withdraw_pending_count || 0) },
  { value: 'queued', label: '待自动打款', count: Number(summary.value.withdraw_queued_count || 0) },
  { value: 'processing', label: '渠道对账中', count: Number(summary.value.withdraw_processing_count || 0) },
  { value: 'paid', label: '已打款', count: Number(summary.value.withdraw_paid_count || 0) },
  { value: 'rejected', label: '已退回', count: Number(summary.value.withdraw_rejected_count || 0) },
])

const reconcileForms = reactive<Record<number, { payout_result: string; payout_ref: string }>>({})

function withdrawTone(value: string): string {
  return `ltc-badge ltc-badge--${withdrawStatusTones[value] || 'neutral'}`
}
function commissionTone(value: string): string {
  return `ltc-badge ltc-badge--${refStatusTones[value] || 'neutral'}`
}
function methodLabel(method: string): string {
  return withdrawMethodLabels[method] || method || '—'
}
function hasDate(value: unknown): boolean {
  return !!value && !String(value).startsWith('0000')
}
function userEditHref(userId: unknown): string {
  return '/wp-admin/user-edit.php?user_id=' + String(userId)
}

function queryFromLocation(): Record<string, string> {
  const params = new URLSearchParams(window.location.search)
  return {
    wd_status: params.get('wd_status') || '',
    wd_q: params.get('wd_q') || '',
    wd_paged: params.get('wd_paged') || '',
    ref_status: params.get('ref_status') || '',
    ref_q: params.get('ref_q') || '',
    ref_paged: params.get('ref_paged') || '',
  }
}

async function load(): Promise<void> {
  loading.value = true
  error.value = ''
  try {
    data.value = await commerceData('affiliates', queryFromLocation())
    wdSearchInput.value = String(data.value?.wd_search || '')
    refSearchInput.value = String(data.value?.ref_search || '')
    for (const key of Object.keys(reconcileForms)) delete reconcileForms[Number(key)]
    for (const withdrawal of data.value?.withdrawals || []) {
      if (withdrawal.status === 'processing') {
        reconcileForms[withdrawal.id] = {
          payout_result: 'paid',
          payout_ref: String(withdrawal.payout_ref || ''),
        }
      }
    }
  } catch (e: any) {
    error.value = e?.message || '加载失败'
  } finally {
    loading.value = false
  }
}
onMounted(load)

function affiliateHref(overrides: Record<string, string | number | undefined> = {}): string {
  const base: Record<string, string | number | undefined> = {
    wd_status: wdStatus.value || undefined,
    wd_q: wdSearch.value || undefined,
    wd_paged: wdPaged.value > 1 ? wdPaged.value : undefined,
    ref_status: refStatus.value || undefined,
    ref_q: refSearch.value || undefined,
    ref_paged: refPaged.value > 1 ? refPaged.value : undefined,
  }
  return commercePageHref('lt-commerce-affiliates', { ...base, ...overrides })
}
function wdTabHref(value: string): string {
  return affiliateHref({ wd_status: value, wd_q: wdSearchInput.value.trim(), wd_paged: undefined })
}
function refTabHref(value: string): string {
  return affiliateHref({ ref_status: value, ref_q: refSearchInput.value.trim(), ref_paged: undefined })
}
function applyWdSearch(): void {
  window.location.href = affiliateHref({ wd_q: wdSearchInput.value.trim(), wd_paged: undefined })
}
function clearWdSearch(): void {
  window.location.href = affiliateHref({ wd_q: undefined, wd_paged: undefined })
}
function applyRefSearch(): void {
  window.location.href = affiliateHref({ ref_q: refSearchInput.value.trim(), ref_paged: undefined })
}
function clearRefSearch(): void {
  window.location.href = affiliateHref({ ref_q: undefined, ref_paged: undefined })
}
function changeWdPage(page: number): void {
  window.location.href = affiliateHref({ wd_paged: page > 1 ? page : undefined })
}
function changeRefPage(page: number): void {
  window.location.href = affiliateHref({ ref_paged: page > 1 ? page : undefined })
}

function actionContext(): Record<string, string | number> {
  const d = data.value || {}
  const ctx: Record<string, string | number> = {}
  if (d.wd_status) ctx.wd_status = String(d.wd_status)
  if (d.wd_search) ctx.wd_q = String(d.wd_search)
  if (Number(d.wd_paged || 1) > 1) ctx.wd_paged = Number(d.wd_paged)
  if (d.ref_status) ctx.ref_status = String(d.ref_status)
  if (d.ref_search) ctx.ref_q = String(d.ref_search)
  if (Number(d.ref_paged || 1) > 1) ctx.ref_paged = Number(d.ref_paged)
  return ctx
}

async function markWithdrawPaid(withdrawal: any): Promise<void> {
  if (pendingAction.value) return
  pendingAction.value = 'paid-' + withdrawal.id
  try {
    const result = await commerceAction('mark_withdraw_paid', { withdrawal_id: withdrawal.id, ...actionContext() })
    message.success(result.message || '提现申请已标记为已打款')
    await load()
  } catch (e: any) {
    message.error(e?.message || '操作失败')
  } finally {
    pendingAction.value = ''
  }
}

async function rejectWithdraw(withdrawal: any): Promise<void> {
  if (pendingAction.value) return
  pendingAction.value = 'reject-' + withdrawal.id
  try {
    const result = await commerceAction('reject_withdraw', { withdrawal_id: withdrawal.id, ...actionContext() })
    message.success(result.message || '提现申请已拒绝')
    await load()
  } catch (e: any) {
    message.error(e?.message || '操作失败')
  } finally {
    pendingAction.value = ''
  }
}

async function reconcilePayout(withdrawal: any): Promise<void> {
  if (pendingAction.value) return
  const form = reconcileForms[withdrawal.id]
  if (!form) return
  if (form.payout_result === 'paid' && !form.payout_ref.trim()) {
    message.warning('标记渠道已到账必须填写渠道打款凭证号')
    return
  }
  pendingAction.value = 'reconcile-' + withdrawal.id
  try {
    const result = await commerceAction('reconcile_payout', {
      withdrawal_id: withdrawal.id,
      payout_no: String(withdrawal.payout_no || ''),
      payout_result: form.payout_result,
      payout_ref: form.payout_ref.trim(),
      ...actionContext(),
    })
    message.success(result.message || '对账已提交')
    await load()
  } catch (e: any) {
    message.error(e?.message || '操作失败')
  } finally {
    pendingAction.value = ''
  }
}
</script>

<template>
  <div>
    <n-alert v-if="error" type="error" :title="error" style="margin-bottom: 12px" />
    <n-spin :show="loading">
      <template v-if="data">
        <div class="ltc-stat-grid">
          <div class="ltc-stat">
            <div class="ltc-stat__body">
              <span class="ltc-stat__label">邀请关系数</span>
              <strong class="ltc-stat__value">{{ summary.relations || 0 }}</strong>
              <span class="ltc-stat__sub">佣金记录 {{ summary.referral_rows || 0 }} 条</span>
            </div>
          </div>
          <div class="ltc-stat">
            <div class="ltc-stat__body">
              <span class="ltc-stat__label">累计佣金支出</span>
              <strong class="ltc-stat__value">{{ formatMoney(summary.commission_total) }}</strong>
              <span class="ltc-stat__sub">按全部佣金记录合计</span>
            </div>
          </div>
          <div class="ltc-stat">
            <div class="ltc-stat__body">
              <span class="ltc-stat__label">待处理提现</span>
              <strong class="ltc-stat__value">{{ summary.withdraw_pending_count || 0 }}<small>笔</small></strong>
              <span class="ltc-stat__sub">待打款金额 {{ formatMoney(summary.withdraw_pending_amount) }}</span>
            </div>
          </div>
          <div class="ltc-stat">
            <div class="ltc-stat__body">
              <span class="ltc-stat__label">已打款提现</span>
              <strong class="ltc-stat__value">{{ summary.withdraw_paid_count || 0 }}<small>笔</small></strong>
              <span class="ltc-stat__sub">已打款金额 {{ formatMoney(summary.withdraw_paid_amount) }}</span>
            </div>
          </div>
        </div>

        <n-alert v-if="!walletReady" type="warning" style="margin-bottom: 12px">
          钱包服务尚未加载，当前无法执行「拒绝并退款」；标记已打款仍可使用。
        </n-alert>

        <section class="ltc-card">
          <div class="ltc-card__head">
            <div>
              <h2>提现申请</h2>
              <p>仅管理员可见完整收款信息；线下打款完成后再标记为已打款。共 {{ withdrawTotal }} 笔符合条件的申请。</p>
            </div>
          </div>
          <div class="ltc-toolbar" style="justify-content: space-between">
            <div class="ltc-actions">
              <a
                v-for="tab in wdTabs"
                :key="tab.value"
                class="ltc-linkbtn"
                :class="{ 'ltc-linkbtn--primary': wdStatus === tab.value }"
                :href="wdTabHref(tab.value)"
              >{{ tab.label }} <span style="opacity: .65">{{ tab.count }}</span></a>
            </div>
            <div style="display: flex; gap: 6px; align-items: center">
              <n-input v-model:value="wdSearchInput" clearable placeholder="用户 / 邮箱 / 收款信息 / 申请 ID" style="width: 260px" @keyup.enter="applyWdSearch" />
              <n-button @click="applyWdSearch">搜索</n-button>
              <n-button v-if="wdSearch" text type="primary" @click="clearWdSearch">清除</n-button>
            </div>
          </div>

          <div v-if="!withdrawals.length" class="ltc-empty">
            <strong>没有符合条件的提现申请</strong>
            <span>{{ wdSearch || wdStatus ? '尝试调整筛选条件。' : '用户申请提现后，会显示在这里等待处理。' }}</span>
          </div>
          <div v-else class="ltc-table-wrap">
            <table class="ltc-table">
              <thead>
                <tr>
                  <th>申请 / 用户</th>
                  <th>金额</th>
                  <th>方式与收款信息</th>
                  <th>状态</th>
                  <th>申请 / 处理</th>
                  <th>操作</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="withdrawal in withdrawals" :key="withdrawal.id">
                  <td>
                    <a class="ltc-strong" :href="userEditHref(withdrawal.user_id)">{{ withdrawal.user_name || '用户 #' + withdrawal.user_id }}</a>
                    <div class="ltc-muted ltc-small">
                      申请 #{{ withdrawal.id }} · 用户 ID {{ withdrawal.user_id }}<template v-if="withdrawal.user_email"> · {{ withdrawal.user_email }}</template>
                    </div>
                  </td>
                  <td class="ltc-num">{{ formatMoney(withdrawal.amount) }}</td>
                  <td>
                    <span class="ltc-badge">{{ methodLabel(withdrawal.method) }}</span>
                    <div style="white-space: pre-wrap; margin-top: 4px">{{ withdrawal.account_info || '—' }}</div>
                  </td>
                  <td>
                    <span :class="withdrawTone(withdrawal.status)">{{ withdrawStatusLabels[withdrawal.status] || withdrawal.status }}</span>
                    <div v-if="withdrawal.payout_no" class="ltc-muted ltc-small">打款单号 <code class="ltc-mono">{{ withdrawal.payout_no }}</code></div>
                    <div v-if="withdrawal.payout_ref" class="ltc-muted ltc-small">渠道凭证 <code class="ltc-mono">{{ withdrawal.payout_ref }}</code></div>
                    <div v-if="withdrawal.note && String(withdrawal.note).trim()" class="ltc-muted ltc-small">备注：{{ withdrawal.note }}</div>
                  </td>
                  <td class="ltc-nowrap">
                    <span>申请 {{ formatDateTime(withdrawal.created_at) }}</span>
                    <div v-if="hasDate(withdrawal.handled_at)" class="ltc-muted ltc-small">
                      处理 {{ formatDateTime(withdrawal.handled_at) }}<template v-if="withdrawal.handler_name"> · {{ withdrawal.handler_name }}</template>
                    </div>
                  </td>
                  <td>
                    <div v-if="withdrawal.status === 'pending'" class="ltc-actions">
                      <n-popconfirm @positive-click="markWithdrawPaid(withdrawal)">
                        <template #trigger>
                          <n-button size="small" type="primary" :loading="pendingAction === 'paid-' + withdrawal.id">标记已打款</n-button>
                        </template>
                        确认已通过线下渠道向该用户打款？标记为已打款后不可撤销，请在确认到账后再操作。
                      </n-popconfirm>
                      <n-popconfirm @positive-click="rejectWithdraw(withdrawal)">
                        <template #trigger>
                          <n-button size="small" type="error" secondary :disabled="!walletReady" :loading="pendingAction === 'reject-' + withdrawal.id">拒绝并退款</n-button>
                        </template>
                        确认拒绝该提现申请？冻结金额将退回用户钱包余额，操作不可撤销。
                      </n-popconfirm>
                    </div>
                    <span v-else-if="withdrawal.status === 'queued'" class="ltc-muted">待自动打款队列执行</span>
                    <details v-else-if="withdrawal.status === 'processing'" class="ltc-details">
                      <summary>人工渠道对账</summary>
                      <div style="display: flex; flex-direction: column; gap: 6px; margin-top: 8px; min-width: 210px">
                        <n-select v-model:value="reconcileForms[withdrawal.id].payout_result" size="small" :options="payoutResultOptions" />
                        <n-input v-model:value="reconcileForms[withdrawal.id].payout_ref" size="small" :maxlength="80" placeholder="渠道凭证号（标记已到账必填）" />
                        <n-button size="small" type="primary" :loading="pendingAction === 'reconcile-' + withdrawal.id" @click="reconcilePayout(withdrawal)">提交对账</n-button>
                      </div>
                    </details>
                    <span v-else class="ltc-muted">已处理</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="withdrawTotal > wdPerPage" style="display: flex; justify-content: flex-end; margin-top: 12px">
            <n-pagination :page="wdPaged" :page-size="wdPerPage" :item-count="withdrawTotal" @update:page="changeWdPage" />
          </div>
        </section>

        <section class="ltc-card">
          <div class="ltc-card__head">
            <div>
              <h2>推广佣金记录</h2>
              <p>被邀请人支付订单后自动生成佣金并计入邀请人钱包；共 {{ commissionTotal }} 条符合条件的记录。</p>
            </div>
          </div>
          <div class="ltc-toolbar" style="justify-content: space-between">
            <div class="ltc-actions">
              <a
                v-for="tab in refTabs"
                :key="tab.value"
                class="ltc-linkbtn"
                :class="{ 'ltc-linkbtn--primary': refStatus === tab.value }"
                :href="refTabHref(tab.value)"
              >{{ tab.label }}</a>
            </div>
            <div style="display: flex; gap: 6px; align-items: center">
              <n-input v-model:value="refSearchInput" clearable placeholder="订单号 / 邀请人 / 被邀请人" style="width: 240px" @keyup.enter="applyRefSearch" />
              <n-button @click="applyRefSearch">搜索</n-button>
              <n-button v-if="refSearch" text type="primary" @click="clearRefSearch">清除</n-button>
            </div>
          </div>

          <div v-if="!commissions.length" class="ltc-empty">
            <strong>没有符合条件的佣金记录</strong>
            <span>{{ refSearch || refStatus ? '尝试调整筛选条件。' : '推广订单支付成功后，系统会自动生成佣金记录。' }}</span>
          </div>
          <div v-else class="ltc-table-wrap">
            <table class="ltc-table">
              <thead>
                <tr>
                  <th>时间 / 记录</th>
                  <th>邀请人</th>
                  <th>被邀请人</th>
                  <th>订单</th>
                  <th>订单金额</th>
                  <th>比例</th>
                  <th>佣金</th>
                  <th>状态 / 备注</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="commission in commissions" :key="commission.id">
                  <td class="ltc-nowrap">
                    <span>#{{ commission.id }}</span>
                    <div class="ltc-muted ltc-small">{{ formatDateTime(commission.created_at) }}</div>
                  </td>
                  <td>
                    <a :href="userEditHref(commission.inviter_id)">{{ commission.inviter_name || '用户 #' + commission.inviter_id }}</a>
                    <div class="ltc-muted ltc-small">{{ commission.inviter_email || '' }}</div>
                  </td>
                  <td>
                    <a :href="userEditHref(commission.invitee_id)">{{ commission.invitee_name || '用户 #' + commission.invitee_id }}</a>
                    <div class="ltc-muted ltc-small">{{ commission.invitee_email || '' }}</div>
                  </td>
                  <td>
                    <template v-if="commission.order_no">
                      <a :href="commercePageHref('lt-commerce-orders', { order_no: commission.order_no })">{{ commission.order_no }}</a>
                    </template>
                    <span v-else class="ltc-muted">{{ Number(commission.order_id) > 0 ? '订单 #' + commission.order_id : '—' }}</span>
                    <div class="ltc-muted ltc-small">{{ commission.order_title || '—' }}</div>
                  </td>
                  <td class="ltc-num">{{ formatMoney(commission.order_amount) }}</td>
                  <td>{{ Number(commission.rate) || 0 }}%</td>
                  <td class="ltc-num" style="color: #1d4ed8">{{ formatMoney(commission.commission) }}</td>
                  <td>
                    <span :class="commissionTone(commission.status)">{{ refStatusLabels[commission.status] || commission.status || '未知' }}</span>
                    <div v-if="commission.note && String(commission.note).trim()" class="ltc-muted ltc-small">{{ commission.note }}</div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="commissionTotal > refPerPage" style="display: flex; justify-content: flex-end; margin-top: 12px">
            <n-pagination :page="refPaged" :page-size="refPerPage" :item-count="commissionTotal" @update:page="changeRefPage" />
          </div>
        </section>
      </template>
      <div v-else-if="!loading && !error" class="ltc-empty">加载中…</div>
    </n-spin>
  </div>
</template>
