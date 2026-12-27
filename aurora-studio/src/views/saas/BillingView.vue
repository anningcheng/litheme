<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { NTag, NEmpty, useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { saasApi } from '@/services/api'
import type { SaasBillingOverview, SaasWorkspace } from '@/types'

const props = defineProps<{
  workspace: SaasWorkspace
}>()

const emit = defineEmits<{
  refresh: []
}>()

const config = window.LithemeStudio!
const message = useMessage()
const loading = ref(false)
const currency = ref<'CNY' | 'USD'>('CNY')
const billing = ref<SaasBillingOverview | null>(null)
const switchingTier = ref('')

const savingMerchant = ref(false)
const merchantForm = reactive({
  provider: 'stripe_connect',
  label: '',
  accountId: '',
  secret: '',
  isLive: true,
})

const canAdmin = computed(() => props.workspace.role === 'owner' || props.workspace.role === 'admin')

const PROVIDER_LABELS: Record<string, string> = {
  stripe_connect: 'Stripe (全球信用卡)',
  wechat: '微信支付商户直收',
  alipay: '支付宝开放平台',
  paypal: 'PayPal 商户直收',
  epay: '易支付聚合',
}

async function load(): Promise<void> {
  if (!props.workspace?.id) return
  loading.value = true
  try {
    billing.value = await saasApi.getBilling(props.workspace.id)
  } catch (error) {
    message.error((error as Error).message || '加载套餐与账单失败')
  } finally {
    loading.value = false
  }
}

function formatPrice(cnyCents: number, usdCents: number): string {
  if (currency.value === 'USD') return `$${Math.round(usdCents / 100)} / 月`
  return `¥${Math.round(cnyCents / 100)} / 月`
}

async function chooseTier(tierCode: string): Promise<void> {
  switchingTier.value = tierCode
  try {
    billing.value = await saasApi.activatePlan(props.workspace.id, { tierCode, cycle: 'monthly' })
    emit('refresh')
    message.success(`工作空间已切换至 ${tierCode.toUpperCase()} 套餐`)
  } catch (error) {
    message.warning((error as Error).message || '请通过支付收银台完成套餐升级')
  } finally {
    switchingTier.value = ''
  }
}

async function addMerchant(): Promise<void> {
  if (!merchantForm.label.trim() || !merchantForm.accountId.trim()) {
    message.warning('请填写商户备注名与商户号 / Account ID')
    return
  }
  savingMerchant.value = true
  try {
    const res = await saasApi.saveTenantMerchant(props.workspace.id, {
      provider: merchantForm.provider,
      label: merchantForm.label.trim(),
      accountId: merchantForm.accountId.trim(),
      secret: merchantForm.secret.trim(),
      isLive: merchantForm.isLive,
    })
    if (billing.value) billing.value.tenantPayments = res.items
    merchantForm.label = ''
    merchantForm.accountId = ''
    merchantForm.secret = ''
    message.success('收款商户已加密保存（资金直达你的商户账户，平台零经手）')
  } catch (error) {
    message.error((error as Error).message || '保存失败')
  } finally {
    savingMerchant.value = false
  }
}

async function removeMerchant(id: number): Promise<void> {
  try {
    await saasApi.deleteTenantMerchant(props.workspace.id, id)
    if (billing.value) billing.value.tenantPayments = billing.value.tenantPayments.filter((m) => m.id !== id)
    message.success('已移除商户配置')
  } catch (error) {
    message.error((error as Error).message || '移除失败')
  }
}

watch(() => props.workspace.id, () => { void load() }, { immediate: true })
</script>

<template>
  <div>
    <div class="lt-saas__head">
      <div>
        <h1 class="lt-saas__title">套餐配额、双市场计费与直收商户</h1>
        <p class="lt-saas__subtitle">支持国内微信/支付宝与海外 Stripe/PayPal 订阅计费；页内变现支持绑定自有商户直收，规避二清风险。</p>
      </div>
      <div style="display: flex; gap: 6px">
        <n-button size="small" :type="currency === 'CNY' ? 'primary' : 'default'" :secondary="currency !== 'CNY'" @click="currency = 'CNY'">¥ 人民币 (国内)</n-button>
        <n-button size="small" :type="currency === 'USD' ? 'primary' : 'default'" :secondary="currency !== 'USD'" @click="currency = 'USD'">$ USD (全球)</n-button>
      </div>
    </div>

    <n-spin :show="loading">
      <template v-if="billing">
        <div class="lt-panel-card">
          <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px">
            <div>
              <div style="display: flex; align-items: center; gap: 8px">
                <strong style="font-size: 16px">当前套餐：{{ billing.currentTier.name }}</strong>
                <n-tag size="small" type="info">{{ billing.currentTier.tierCode.toUpperCase() }}</n-tag>
              </div>
              <div style="font-size: 12.5px; color: #64748b; margin-top: 4px">
                落地页 {{ billing.usage.landings }} / {{ billing.currentTier.maxPages < 0 ? '无限' : billing.currentTier.maxPages }} ·
                自定义域名 {{ billing.usage.domains }} / {{ billing.currentTier.maxDomains < 0 ? '无限' : billing.currentTier.maxDomains }} ·
                AI 余额 {{ billing.usage.aiCredits }} Credits
              </div>
            </div>
            <div style="display: flex; gap: 6px; flex-wrap: wrap">
              <n-tag v-for="gw in billing.gateways" :key="gw.id" size="small" :bordered="false">{{ gw.label }}</n-tag>
            </div>
          </div>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 14px; margin-bottom: 20px">
          <div
            v-for="plan in billing.plans"
            :key="plan.tierCode"
            class="lt-panel-card"
            :style="{
              marginBottom: 0,
              borderColor: billing.currentTier.tierCode === plan.tierCode ? '#2563eb' : '#e2e8f0',
              borderWidth: billing.currentTier.tierCode === plan.tierCode ? '2px' : '1px',
            }"
          >
            <div style="display: flex; justify-content: space-between; align-items: center">
              <strong style="font-size: 15px">{{ plan.name }}</strong>
              <n-tag v-if="billing.currentTier.tierCode === plan.tierCode" size="small" type="success">当前</n-tag>
            </div>
            <div style="font-size: 24px; font-weight: 700; margin: 10px 0 12px; color: #0f172a">
              {{ formatPrice(plan.priceCnyMonthly, plan.priceUsdMonthly) }}
            </div>
            <ul style="list-style: none; padding: 0; margin: 0 0 16px; font-size: 12.5px; color: #475569; display: flex; flex-direction: column; gap: 6px">
              <li>✓ 落地页上限：{{ plan.maxPages < 0 ? '无限' : plan.maxPages + ' 页' }}</li>
              <li>✓ 自定义域名：{{ plan.maxDomains < 0 ? '无限' : plan.maxDomains + ' 个' }}</li>
              <li>✓ 媒体存储：{{ plan.maxStorageMb >= 1024 ? (plan.maxStorageMb / 1024).toFixed(0) + ' GB' : plan.maxStorageMb + ' MB' }}</li>
              <li>✓ 每月 AI 点数：{{ plan.monthlyAiCredits }} Credits</li>
              <li>{{ plan.features.ab_testing ? '✓' : '—' }} 边缘零闪烁 A/B 测试</li>
              <li>{{ plan.features.remove_badge ? '✓' : '—' }} 隐藏平台底部角标</li>
            </ul>
            <n-button
              block
              size="small"
              :type="billing.currentTier.tierCode === plan.tierCode ? 'default' : 'primary'"
              :disabled="billing.currentTier.tierCode === plan.tierCode"
              :loading="switchingTier === plan.tierCode"
              @click="chooseTier(plan.tierCode)"
            >
              {{ billing.currentTier.tierCode === plan.tierCode ? '当前生效中' : (config.isPlatformAdmin ? '管理员切换此套餐' : '升级此套餐') }}
            </n-button>
          </div>
        </div>

        <div class="lt-panel-card">
          <h2 class="lt-panel-card__title">页内变现 · 租户自有收款商户（直收模式）</h2>
          <p class="lt-panel-card__desc">绑定你的 Stripe / 微信支付 / 支付宝 / PayPal 商户号，密钥经 libsodium 加密保存，终端货款直达你自己的账户。</p>

          <div v-if="canAdmin" class="lt-saas__toolbar" style="margin-bottom: 14px">
            <n-select
              v-model:value="merchantForm.provider"
              style="width: 190px"
              :options="Object.entries(PROVIDER_LABELS).map(([value, label]) => ({ value, label }))"
            />
            <n-input v-model:value="merchantForm.label" placeholder="备注名（如：海外主 Stripe）" style="max-width: 190px" />
            <n-input v-model:value="merchantForm.accountId" placeholder="商户号 / Account ID" style="max-width: 210px" />
            <n-input v-model:value="merchantForm.secret" type="password" placeholder="API 密钥（加密存储）" style="max-width: 210px" />
            <n-button type="primary" :loading="savingMerchant" @click="addMerchant">
              <template #icon><LtIcon name="shield-check" :size="14" /></template>
              加密绑定
            </n-button>
          </div>

          <div v-if="billing.tenantPayments.length">
            <div v-for="m in billing.tenantPayments" :key="m.id" class="lt-member-row">
              <div>
                <strong>{{ m.label }}</strong>
                <n-tag size="small" type="info" style="margin-left: 8px">{{ PROVIDER_LABELS[m.provider] || m.provider }}</n-tag>
                <span style="font-size: 12px; color: #64748b; margin-left: 8px; font-family: Consolas, monospace">{{ m.accountPreview }}</span>
              </div>
              <n-popconfirm v-if="canAdmin" @positive-click="removeMerchant(m.id)">
                <template #trigger>
                  <n-button size="tiny" quaternary type="error">解绑</n-button>
                </template>
                确定解绑该收款商户吗？
              </n-popconfirm>
            </div>
          </div>
          <n-empty v-else description="暂未绑定自有收款商户" style="padding: 20px 0" />
        </div>
      </template>
    </n-spin>
  </div>
</template>
