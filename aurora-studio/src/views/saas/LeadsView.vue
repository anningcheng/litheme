<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { NTabs, NTabPane, NSpace, useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { saasApi } from '@/services/api'
import type { SaasLead, SaasWebhook, SaasWorkspace } from '@/types'
import { localTime, useWorkspaceList } from './useWorkspaceList'

const props = defineProps<{ workspace: SaasWorkspace; initialLanding: number }>()
const emit = defineEmits<{ projects: [] }>()
const message = useMessage()
const config = window.LithemeStudio!
const tab = ref<'leads' | 'webhooks'>('leads')
const canEdit = computed(() => !!props.workspace.role && props.workspace.role !== 'viewer')
const canAdmin = computed(() => props.workspace.role === 'owner' || props.workspace.role === 'admin')
const selected = ref<SaasLead | null>(null)
const saving = ref(false)
const details = reactive<{ status: SaasLead['status']; notes: string }>({ status: 'new', notes: '' })
const labels = { new: '新线索', contacted: '跟进中', qualified: '高意向', won: '已成交', lost: '已流失', spam: '无效' }
const statusOptions = Object.entries(labels).map(([value, label]) => ({ label, value }))
const filters = [{ label: '全部状态', value: '' }, ...statusOptions]
const fields: Record<string, string> = {
  name: '称呼', email: '邮箱', phone: '电话', company: '公司', time: '方便时段', message: '留言',
  utm_source: '推广来源', utm_campaign: '推广活动', utm_medium: '媒介', utm_term: '关键词', utm_content: '推广内容',
}
const {
  items: leads, search, status, landingId, page, pageCount, total, loading, error, filtered, refresh, reset,
} = useWorkspaceList<SaasLead>(query => saasApi.listLeads(props.workspace.id, query), props.initialLanding)

const projects = ref<{ id: number; name: string }[]>([])
const landingOptions = computed(() => [
  { label: '全部落地页', value: 0 },
  ...projects.value.map(lp => ({ label: lp.name, value: lp.id })),
])
function projectName(id: number) {
  return landingOptions.value.find(o => o.value === id)?.label || `项目 #${id}`
}
async function loadOptions() {
  try {
    projects.value = (await saasApi.landingOptions(props.workspace.id)).items
  } catch (e) {
    message.error((e as Error).message)
  }
}
void loadOptions()

function open(lead: SaasLead) {
  selected.value = lead
  details.status = lead.status
  details.notes = lead.notes
}
function close() {
  if (saving.value) return
  const old = selected.value
  if (old && (old.notes !== details.notes || old.status !== details.status) && !window.confirm('放弃未保存的跟进修改？')) return
  selected.value = null
}
async function save(remove = false) {
  const lead = selected.value
  if (!lead || saving.value || !canEdit.value) return
  saving.value = true
  try {
    if (remove) await saasApi.deleteLead(props.workspace.id, lead.id)
    else await saasApi.updateLead(props.workspace.id, lead.id, { ...details })
    message.success(remove ? '线索已删除' : '跟进记录已保存')
    selected.value = null
    refresh()
  } catch (e) {
    message.error((e as Error).message)
  } finally {
    saving.value = false
  }
}

const webhooks = ref<SaasWebhook[]>([])
const whLoading = ref(false)
const whError = ref('')
const whSaving = ref(false)
const whForm = reactive({ name: '', channel: 'wecom' as SaasWebhook['channel'], target: '', landingId: props.initialLanding })
const channels = {
  wecom: '企业微信机器人', feishu: '飞书群机器人', dingtalk: '钉钉机器人', slack: 'Slack Webhook',
  email: '邮件通知', webhook: '通用 JSON Webhook',
}
async function loadWebhooks() {
  if (whLoading.value) return
  whLoading.value = true
  whError.value = ''
  try {
    webhooks.value = (await saasApi.listWebhooks(props.workspace.id)).items
  } catch (e) {
    whError.value = (e as Error).message
  } finally {
    whLoading.value = false
  }
}
watch(tab, value => { if (value === 'webhooks') void loadWebhooks() })

async function addWebhook() {
  if (!whForm.name.trim() || !whForm.target.trim()) {
    message.warning('请填写规则名称与接收地址')
    return
  }
  if (whSaving.value) return
  whSaving.value = true
  try {
    const res = await saasApi.createWebhook(props.workspace.id, { ...whForm, name: whForm.name.trim(), target: whForm.target.trim() })
    webhooks.value.unshift(res.item)
    whForm.name = ''
    whForm.target = ''
    message.success('通知规则已启用')
  } catch (e) {
    message.error((e as Error).message)
  } finally {
    whSaving.value = false
  }
}
async function removeWebhook(wh: SaasWebhook) {
  try {
    await saasApi.deleteWebhook(props.workspace.id, wh.id)
    webhooks.value = webhooks.value.filter(x => x.id !== wh.id)
    message.success('已删除通知规则')
  } catch (e) {
    message.error((e as Error).message)
  }
}
</script>

<template>
  <div>
    <div class="lt-saas__head">
      <div>
        <h1 class="lt-saas__title">线索跟进</h1>
        <p class="lt-saas__subtitle">{{ workspace.name }} · {{ canEdit ? '查看访客提交的内容，记录跟进进度。' : '当前为只读权限。' }}</p>
      </div>
      <form v-if="tab === 'leads'" method="post" :action="config.siteUrl + '?lt_leads_csv=1'">
        <input type="hidden" name="_wpnonce" :value="config.nonce">
        <input type="hidden" name="wid" :value="workspace.id">
        <input type="hidden" name="lid" :value="landingId">
        <input type="hidden" name="status" :value="status">
        <input type="hidden" name="search" :value="search.trim()">
        <n-button secondary attr-type="submit" :disabled="loading || !!error || !total">
          <template #icon><LtIcon name="download" :size="15" /></template>
          导出{{ filtered ? '筛选结果' : '全部' }} CSV{{ loading || error ? '' : '（' + total + '）' }}
        </n-button>
      </form>
    </div>

    <n-tabs v-model:value="tab" type="line">
      <n-tab-pane key="leads" name="leads" tab="线索列表">
        <div class="lt-saas__toolbar" style="margin-top: 8px">
          <n-input v-model:value="search" clearable class="lt-list-search" placeholder="搜索联系方式、表单内容或备注" @keyup.enter="refresh" />
          <n-select v-model:value="landingId" filterable :options="landingOptions" style="width:190px;max-width:100%" />
          <n-select v-model:value="status" :options="filters" style="width:128px" />
          <n-button secondary :disabled="loading" @click="refresh(); loadOptions()">刷新</n-button>
          <n-button v-if="filtered" text type="primary" @click="reset">清空筛选</n-button>
        </div>
        <n-spin :show="loading">
          <div v-if="error" class="lt-empty-box">
            <p>{{ error }}</p><n-button @click="refresh">重新加载</n-button>
          </div>
          <div v-else-if="leads.length" class="lt-records">
            <div class="lt-lead-row lt-records__head">
              <span>联系人</span><span>落地页与来源</span><span>状态</span><span>提交时间</span><span>操作</span>
            </div>
            <article v-for="lead in leads" :key="lead.id" class="lt-lead-row">
              <div class="lt-record-name">
                <strong>{{ lead.contactName || lead.contactEmail || lead.contactPhone || '匿名访客' }}</strong>
                <small v-if="lead.contactName">{{ lead.contactEmail || lead.contactPhone }}</small>
              </div>
              <div class="lt-record-name">
                <span>{{ projectName(lead.landingId) }}</span>
                <small>{{ lead.utm.utm_source || '未标记来源' }} · {{ lead.variantKey }}</small>
              </div>
              <span class="lt-state" :class="'is-' + lead.status">{{ labels[lead.status] }}</span>
              <time class="lt-record-time">{{ localTime(lead.createdAt) }}</time>
              <n-button size="small" secondary type="primary" @click="open(lead)">{{ canEdit ? '跟进' : '详情' }}</n-button>
              <p v-if="lead.notes || lead.fields.message" class="lt-lead-excerpt">{{ lead.notes ? '备注 · ' + lead.notes : '留言 · ' + lead.fields.message }}</p>
            </article>
          </div>
          <div v-else-if="!loading" class="lt-empty-box">
            <h3>{{ filtered ? '没有符合条件的线索' : '还没有收到线索' }}</h3>
            <n-button v-if="filtered" @click="reset">清空筛选</n-button>
            <template v-else>
              <p>发布带有留资表单的页面后，访客提交的内容会出现在这里。</p>
              <n-button @click="emit('projects')">查看落地页</n-button>
            </template>
          </div>
          <div v-else class="lt-list-loading"></div>
        </n-spin>
        <div v-if="!error && pageCount > 1" key="lead-pages" class="lt-pager">
          <span>共 {{ total }} 条</span>
          <n-button size="small" :disabled="page === 1 || loading" @click="page--">上一页</n-button>
          <span>{{ page }} / {{ pageCount }}</span>
          <n-button size="small" :disabled="page >= pageCount || loading" @click="page++">下一页</n-button>
        </div>
      </n-tab-pane>

      <n-tab-pane key="webhooks" name="webhooks" tab="提交通知">
        <div v-if="canAdmin" key="notification-form" class="lt-panel-card">
          <h3 class="lt-panel-card__title">新建通知规则</h3>
          <p class="lt-panel-card__desc">收到新线索时，向指定的邮箱或机器人发送提交内容。请确认接收方有权查看这些信息。</p>
          <div class="lt-settings-grid">
            <n-form-item label="规则名称"><n-input v-model:value="whForm.name" placeholder="如销售团队" /></n-form-item>
            <n-form-item label="应用范围"><n-select v-model:value="whForm.landingId" filterable :options="landingOptions" /></n-form-item>
            <n-form-item label="通知渠道"><n-select v-model:value="whForm.channel" :options="Object.entries(channels).map(([value, label]) => ({ value, label }))" /></n-form-item>
            <n-form-item label="接收地址"><n-input v-model:value="whForm.target" :placeholder="whForm.channel === 'email' ? '接收邮箱' : 'https://...'" /></n-form-item>
          </div>
          <n-button type="primary" :disabled="whLoading" :loading="whSaving" @click="addWebhook">添加规则</n-button>
        </div>
        <n-spin :show="whLoading">
          <div v-if="whError" class="lt-empty-box"><p>{{ whError }}</p><n-button @click="loadWebhooks">重试</n-button></div>
          <div v-else-if="webhooks.length" class="lt-panel-card">
            <div v-for="wh in webhooks" :key="wh.id" class="lt-member-row">
              <div class="lt-record-name">
                <strong>{{ wh.name }} · {{ projectName(wh.landingId) }}</strong>
                <small>{{ channels[wh.channel] }} · {{ wh.targetPreview }}</small>
              </div>
              <n-popconfirm v-if="canAdmin" @positive-click="removeWebhook(wh)">
                <template #trigger><n-button size="small" quaternary type="error">删除</n-button></template>
                确定删除此通知规则？
              </n-popconfirm>
            </div>
          </div>
          <div v-else class="lt-empty-box">暂未配置通知规则</div>
        </n-spin>
      </n-tab-pane>
    </n-tabs>
    <n-modal :show="!!selected" preset="card" title="线索详情" style="width:min(94vw,560px)" :closable="!saving" :mask-closable="false" @update:show="close">
      <template v-if="selected">
        <strong>{{ projectName(selected.landingId) }}</strong>
        <p class="lt-panel-card__desc">{{ localTime(selected.createdAt) }} · {{ selected.locale }} · 版本 {{ selected.variantKey }}</p>
        <dl class="lt-lead-values">
          <template v-for="(value, key) in selected.fields" :key="key">
            <dt>{{ fields[key] || key }}</dt><dd>{{ value || '未填写' }}</dd>
          </template>
        </dl>
        <details v-if="selected.referrer || Object.keys(selected.utm).length" class="lt-settings-extra">
          <summary>访问来源</summary>
          <dl class="lt-lead-values">
            <template v-if="selected.referrer"><dt>来源网址</dt><dd>{{ selected.referrer }}</dd></template>
            <template v-for="(value, key) in selected.utm" :key="key"><dt>{{ fields[key] || key }}</dt><dd>{{ value }}</dd></template>
          </dl>
        </details>
        <n-form-item label="跟进状态"><n-select v-model:value="details.status" :disabled="!canEdit || saving" :options="statusOptions" /></n-form-item>
        <n-form-item label="跟进备注">
          <n-input v-model:value="details.notes" :readonly="!canEdit || saving" type="textarea" :maxlength="2000" :rows="4" :placeholder="canEdit ? '记录沟通结果和下次联系安排' : '暂无备注'" />
        </n-form-item>
      </template>
      <template #footer>
        <div class="lt-preview-foot">
          <n-popconfirm v-if="canEdit" @positive-click="save(true)">
            <template #trigger><n-button type="error" text :disabled="saving">删除线索</n-button></template>
            删除后无法恢复，确定继续？
          </n-popconfirm>
          <n-space>
            <n-button :disabled="saving" @click="close">关闭</n-button>
            <n-button v-if="canEdit" type="primary" :loading="saving" @click="save()">保存跟进</n-button>
          </n-space>
        </div>
      </template>
    </n-modal>
  </div>
</template>
