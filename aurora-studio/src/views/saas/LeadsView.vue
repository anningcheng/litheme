<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { NTabs, NTabPane, NTag, NEmpty, useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { saasApi } from '@/services/api'
import type { SaasLanding, SaasLead, SaasWebhook, SaasWorkspace } from '@/types'

const props = defineProps<{
  workspace: SaasWorkspace
}>()

const message = useMessage()
const tab = ref<'leads' | 'webhooks'>('leads')
const loading = ref(false)
const leads = ref<SaasLead[]>([])
const total = ref(0)
const landings = ref<SaasLanding[]>([])
const webhooks = ref<SaasWebhook[]>([])

const filterLanding = ref<number>(0)
const filterStatus = ref('all')
const search = ref('')

const whSaving = ref(false)
const whForm = reactive({
  name: '',
  channel: 'wecom' as 'wecom' | 'feishu' | 'dingtalk' | 'slack' | 'email' | 'webhook',
  target: '',
  landingId: 0,
})

const canEdit = computed(() => props.workspace.role !== 'viewer')
const canAdmin = computed(() => props.workspace.role === 'owner' || props.workspace.role === 'admin')

const STATUS_OPTS = [
  { label: '全部状态', value: 'all' },
  { label: '新线索', value: 'new' },
  { label: '跟进中', value: 'contacted' },
  { label: '高意向', value: 'qualified' },
  { label: '已成交', value: 'won' },
  { label: '已流失', value: 'lost' },
  { label: '垃圾/无效', value: 'spam' },
]

const CHANNEL_LABELS: Record<string, string> = {
  wecom: '企业微信机器人',
  feishu: '飞书群机器人',
  dingtalk: '钉钉机器人',
  slack: 'Slack Webhook',
  email: '邮件通知',
  webhook: '通用 JSON Webhook (HMAC)',
}

const landingOptions = computed(() => [
  { label: '全部落地页', value: 0 },
  ...landings.value.map((lp) => ({ label: lp.name, value: lp.id })),
])

async function load(): Promise<void> {
  if (!props.workspace?.id) return
  loading.value = true
  try {
    const [lRes, lpRes, whRes] = await Promise.all([
      saasApi.listLeads(props.workspace.id, {
        landingId: filterLanding.value || undefined,
        status: filterStatus.value,
        search: search.value,
      }),
      saasApi.listLandings(props.workspace.id),
      saasApi.listWebhooks(props.workspace.id),
    ])
    leads.value = lRes.items
    total.value = lRes.total
    landings.value = lpRes.items
    webhooks.value = whRes.items
  } catch (error) {
    message.error((error as Error).message || '加载线索失败')
  } finally {
    loading.value = false
  }
}

async function changeStatus(lead: SaasLead, nextStatus: string): Promise<void> {
  try {
    const res = await saasApi.updateLead(props.workspace.id, lead.id, { status: nextStatus })
    const idx = leads.value.findIndex((x) => x.id === lead.id)
    if (idx >= 0) leads.value[idx] = res.item
    message.success('线索状态已更新')
  } catch (error) {
    message.error((error as Error).message || '更新失败')
  }
}

async function removeLead(lead: SaasLead): Promise<void> {
  try {
    await saasApi.deleteLead(props.workspace.id, lead.id)
    leads.value = leads.value.filter((x) => x.id !== lead.id)
    total.value = Math.max(0, total.value - 1)
    message.success('已删除线索')
  } catch (error) {
    message.error((error as Error).message || '删除失败')
  }
}

function exportCsv(): void {
  window.open(saasApi.leadsCsvUrl(props.workspace.id, filterLanding.value), '_blank', 'noopener')
}

async function addWebhook(): Promise<void> {
  if (!whForm.name.trim() || !whForm.target.trim()) {
    message.warning('请填写规则名称与接收地址')
    return
  }
  whSaving.value = true
  try {
    const res = await saasApi.createWebhook(props.workspace.id, {
      name: whForm.name.trim(),
      channel: whForm.channel,
      target: whForm.target.trim(),
      landingId: whForm.landingId,
    })
    webhooks.value.unshift(res.item)
    whForm.name = ''
    whForm.target = ''
    message.success('通知规则已加密保存并启用')
  } catch (error) {
    message.error((error as Error).message || '保存失败')
  } finally {
    whSaving.value = false
  }
}

async function removeWebhook(wh: SaasWebhook): Promise<void> {
  try {
    await saasApi.deleteWebhook(props.workspace.id, wh.id)
    webhooks.value = webhooks.value.filter((x) => x.id !== wh.id)
    message.success('已删除通知规则')
  } catch (error) {
    message.error((error as Error).message || '删除失败')
  }
}

watch(() => props.workspace.id, () => { void load() }, { immediate: true })
watch([filterLanding, filterStatus], () => { void load() })
</script>

<template>
  <div>
    <div class="lt-saas__head">
      <div>
        <h1 class="lt-saas__title">线索 CRM 与实时通知</h1>
        <p class="lt-saas__subtitle">
          共收集 {{ total }} 条高意向线索，自动携带 UTM 广告归因与 A/B 变体标签，支持企微/飞书/钉钉/Webhook 实时推送。
        </p>
      </div>
      <n-button secondary @click="exportCsv">
        <template #icon><LtIcon name="download" :size="15" /></template>
        导出 CSV
      </n-button>
    </div>

    <n-tabs v-model:value="tab" type="line" style="margin-bottom: 16px">
      <n-tab-pane name="leads" tab="线索列表">
        <div class="lt-saas__toolbar" style="margin-top: 8px">
          <n-input v-model:value="search" clearable placeholder="搜索姓名、邮箱、电话..." style="max-width: 240px" @keyup.enter="load" />
          <n-select v-model:value="filterLanding" :options="landingOptions" style="width: 200px" />
          <n-select v-model:value="filterStatus" :options="STATUS_OPTS" style="width: 140px" />
          <n-button secondary @click="load">刷新</n-button>
        </div>

        <n-spin :show="loading">
          <div v-if="leads.length" style="display: flex; flex-direction: column; gap: 10px">
            <div v-for="lead in leads" :key="lead.id" class="lt-panel-card" style="margin-bottom: 0; padding: 14px 18px">
              <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap">
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap">
                  <strong style="font-size: 14.5px">{{ lead.contactName || lead.contactEmail || lead.contactPhone || '匿名访客' }}</strong>
                  <span v-if="lead.contactEmail" style="font-size: 12.5px; color: #475569">{{ lead.contactEmail }}</span>
                  <span v-if="lead.contactPhone" style="font-size: 12.5px; color: #475569">{{ lead.contactPhone }}</span>
                  <n-tag size="small" type="info">变体 {{ lead.variantKey }}</n-tag>
                  <n-tag v-if="lead.utm?.utm_source" size="small" type="success">UTM: {{ lead.utm.utm_source }}</n-tag>
                </div>

                <div style="display: flex; align-items: center; gap: 8px">
                  <n-select
                    v-if="canEdit"
                    :value="lead.status"
                    size="small"
                    style="width: 112px"
                    :options="STATUS_OPTS.filter((o) => o.value !== 'all')"
                    @update:value="(v: string) => changeStatus(lead, v)"
                  />
                  <span style="font-size: 12px; color: #94a3b8">{{ lead.createdAt.slice(0, 16) }}</span>
                  <n-popconfirm v-if="canEdit" @positive-click="removeLead(lead)">
                    <template #trigger>
                      <n-button size="tiny" quaternary type="error">删除</n-button>
                    </template>
                    确定删除这条线索吗？
                  </n-popconfirm>
                </div>
              </div>

              <div style="margin-top: 10px; display: flex; flex-wrap: wrap; gap: 8px">
                <span
                  v-for="(val, key) in lead.fields"
                  :key="key"
                  style="font-size: 12px; background: #f8fafc; border: 1px solid #e2e8f0; padding: 3px 9px; border-radius: 6px; color: #334155"
                >
                  <strong>{{ key }}</strong>: {{ val }}
                </span>
              </div>
            </div>
          </div>
          <n-empty v-else description="暂未收到留资线索，在落地页中拖入「多步留资表单」即可开始获客" style="padding: 48px 0" />
        </n-spin>
      </n-tab-pane>

      <n-tab-pane name="webhooks" tab="企微 / 飞书 / Webhook 通知">
        <div v-if="canAdmin" class="lt-panel-card" style="margin-top: 8px">
          <h3 class="lt-panel-card__title">新建实时推送规则</h3>
          <p class="lt-panel-card__desc">所有目标 URL 与签名密钥均经 libsodium 加密存储，线索提交后自动触发推送。</p>
          <div class="lt-saas__toolbar" style="margin-bottom: 0">
            <n-input v-model:value="whForm.name" placeholder="规则名称（如：销售企微群）" style="max-width: 200px" />
            <n-select
              v-model:value="whForm.channel"
              style="width: 190px"
              :options="Object.entries(CHANNEL_LABELS).map(([value, label]) => ({ value, label }))"
            />
            <n-input
              v-model:value="whForm.target"
              :placeholder="whForm.channel === 'email' ? '接收邮箱地址' : 'https://... 机器人或 Webhook URL'"
              style="min-width: 260px; flex: 1"
            />
            <n-button type="primary" :loading="whSaving" @click="addWebhook">添加规则</n-button>
          </div>
        </div>

        <div v-if="webhooks.length" style="display: flex; flex-direction: column; gap: 10px">
          <div v-for="wh in webhooks" :key="wh.id" class="lt-panel-card" style="margin-bottom: 0; display: flex; align-items: center; justify-content: space-between; gap: 12px">
            <div>
              <div style="display: flex; align-items: center; gap: 8px">
                <strong>{{ wh.name }}</strong>
                <n-tag size="small" type="info">{{ CHANNEL_LABELS[wh.channel] || wh.channel }}</n-tag>
              </div>
              <div style="font-size: 12px; color: #64748b; margin-top: 4px; font-family: Consolas, monospace">
                {{ wh.targetPreview }}
              </div>
            </div>
            <n-popconfirm v-if="canAdmin" @positive-click="removeWebhook(wh)">
              <template #trigger>
                <n-button size="small" quaternary type="error">删除</n-button>
              </template>
              确定删除该通知规则吗？
            </n-popconfirm>
          </div>
        </div>
        <n-empty v-else description="暂未配置实时通知规则" style="padding: 36px 0" />
      </n-tab-pane>
    </n-tabs>
  </div>
</template>
