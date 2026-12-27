<script setup lang="ts">
import { ref, watch } from 'vue'
import { NTag, NEmpty, useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { saasApi } from '@/services/api'
import type { SaasEarningsOverview, SaasWorkspace } from '@/types'
import { localTime } from './useWorkspaceList'

const props = defineProps<{ workspace: SaasWorkspace }>()
const message = useMessage()
const loading = ref(false)
const data = ref<SaasEarningsOverview | null>(null)
const month = ref('')
const exporting = ref(false)

async function downloadStatement(): Promise<void> {
  const wid = props.workspace.id
  const period = month.value
  exporting.value = true
  try {
    const { csv } = await saasApi.earningsStatement(wid, period)
    const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }))
    const link = document.createElement('a')
    link.href = url
    link.download = 'landing-' + wid + '-' + period + '.csv'
    link.click()
    window.setTimeout(() => URL.revokeObjectURL(url), 1000)
  } catch (e) {
    message.error((e as Error).message || '导出对账单失败')
  } finally {
    exporting.value = false
  }
}

function yuan(cents: number): string {
  return '¥' + (cents / 100).toFixed(2)
}

const statusLabels: Record<string, { label: string; type: 'success' | 'warning' | 'error' | 'default' }> = {
  settled: { label: '已入账钱包', type: 'success' },
  pending: { label: '冷静期待结算', type: 'warning' },
  reversed: { label: '已退款扣回', type: 'error' },
  clawback_pending: { label: '待补缴冲正', type: 'error' },
  cancelled: { label: '已取消/退款', type: 'default' },
}

async function load(): Promise<void> {
  if (!props.workspace?.id) return
  loading.value = true
  try {
    data.value = await saasApi.getEarnings(props.workspace.id)
    if (!month.value) month.value = data.value.statementMonth
  } catch (e) {
    message.error((e as Error).message || '加载订单与收益失败')
  } finally {
    loading.value = false
  }
}

watch(() => props.workspace.id, () => { void load() }, { immediate: true })
</script>

<template>
  <div>
    <div class="lt-saas__head">
      <div>
        <h1 class="lt-saas__title">订单与收益</h1>
        <p class="lt-saas__subtitle">落地页收款订单自动调用本站已开通的支付方式，扣除平台服务费后结算至您的站内钱包并支持申请提现。</p>
      </div>
      <div style="display: flex; gap: 8px; flex-wrap: wrap">
        <n-button secondary :disabled="loading" @click="load">刷新</n-button>
        <n-button v-if="data?.walletUrl" type="primary" tag="a" :href="data.walletUrl + '#lt-wallet-withdraw'">
          <template #icon><LtIcon name="wallet" :size="15" /></template>
          前往钱包提现
        </n-button>
      </div>
    </div>

    <n-spin :show="loading">
      <template v-if="data">
        <n-alert v-if="!data.paymentsEnabled" type="warning" style="margin-bottom: 16px">
          管理员暂未开启落地页收款功能。您可以在落地页中继续使用表单留资、联系按钮与外链跳转。
        </n-alert>
        <n-alert v-else-if="!data.availableGateways.length" type="warning" style="margin-bottom: 16px">
          当前站点尚未在后台「主题设置 → 支付方式」中开通任何收款方式，访客暂无法在落地页内完成在线付款。
        </n-alert>

        <div class="lt-kpi-grid">
          <div class="lt-kpi-card">
            <div class="lt-kpi-card__label">
              <span>当前钱包可提现余额</span>
              <LtIcon name="wallet" :size="15" />
            </div>
            <div class="lt-kpi-card__value is-brand">{{ yuan(data.walletBalance) }}</div>
            <div class="lt-kpi-card__sub">
              {{ data.withdrawMode === 'auto' ? '自动/人工打款' : '后台人工审核打款' }}
            </div>
          </div>
          <div class="lt-kpi-card">
            <div class="lt-kpi-card__label">
              <span>落地页累计成交</span>
              <LtIcon name="badge-dollar-sign" :size="15" />
            </div>
            <div class="lt-kpi-card__value">{{ yuan(data.summary.gross) }}</div>
            <div class="lt-kpi-card__sub">共 {{ data.summary.orders }} 笔已付订单</div>
          </div>
          <div class="lt-kpi-card">
            <div class="lt-kpi-card__label">
              <span>已入账净收益</span>
              <LtIcon name="circle-check" :size="15" />
            </div>
            <div class="lt-kpi-card__value is-success">{{ yuan(data.summary.settled) }}</div>
            <div class="lt-kpi-card__sub">当前服务费率 {{ data.commissionRate }}%</div>
          </div>
          <div class="lt-kpi-card">
            <div class="lt-kpi-card__label">
              <span>冷静期待结算</span>
              <LtIcon name="timer-reset" :size="15" />
            </div>
            <div class="lt-kpi-card__value is-warn">{{ yuan(data.summary.pending) }}</div>
            <div class="lt-kpi-card__sub">
              {{ data.settleDays > 0 ? `付款后 ${data.settleDays} 天自动入账` : '付款成功即时入账' }}
            </div>
          </div>
        </div>

        <div class="lt-panel-card">
          <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap">
            <div>
              <h3 class="lt-panel-card__title" style="margin-bottom: 4px">本站当前已开通支付方式</h3>
              <p class="lt-panel-card__desc" style="margin-bottom: 0">在落地页中插入「页内收款卡片」并选择站内收银台模式，访客将自动看到以下支付方式：</p>
            </div>
            <div style="display: flex; gap: 6px; flex-wrap: wrap">
              <n-tag v-for="gw in data.availableGateways" :key="gw.id" size="small" type="info">{{ gw.label }}</n-tag>
              <n-tag v-if="!data.availableGateways.length" size="small" type="warning">暂未开通</n-tag>
            </div>
          </div>
        </div>

        <div class="lt-panel-card">
          <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 16px">
            <h3 class="lt-panel-card__title" style="margin: 0">落地页订单结算明细</h3>
            <div v-if="workspace.role === 'owner'" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap">
              <input type="month" v-model="month" aria-label="对账月份（站点时区）" min="2000-01" :max="data.statementMonth" />
              <n-button secondary :loading="exporting" :disabled="!month || month > data.statementMonth" @click="downloadStatement">
                导出月度对账单 CSV
              </n-button>
            </div>
          </div>
          <div v-if="data.items.length">
            <div v-for="item in data.items" :key="item.id" class="lt-member-row" style="align-items: flex-start">
              <div>
                <strong>{{ item.landingName }}</strong>
                <span style="font-size: 12px; color: #64748b; margin-left: 8px; font-family: Consolas, monospace">{{ item.orderNo }}</span>
                <div style="font-size: 12px; color: #64748b; margin-top: 4px">
                  成交 {{ yuan(item.grossAmount) }} · 平台服务费 {{ yuan(item.platformFee) }} ({{ item.commissionRate }}%) ·
                  净收益 <strong style="color: #16a34a">{{ yuan(item.netAmount) }}</strong> · {{ localTime(item.createdAt) }}
                </div>
              </div>
              <n-tag size="small" :type="statusLabels[item.status]?.type || 'default'">
                {{ statusLabels[item.status]?.label || item.status }}
              </n-tag>
            </div>
          </div>
          <n-empty v-else description="暂无落地页收款订单。在编辑器中添加「页内收款卡片」模块并上线后，成交订单会自动展示在这里。" style="padding: 28px 0" />
        </div>
      </template>
    </n-spin>
  </div>
</template>
