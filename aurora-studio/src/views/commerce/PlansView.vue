<script setup lang="ts">
/** 会员方案：列表（筛选、搜索、分页）与新建/编辑/删除表单。 */
import { computed, onMounted, reactive, ref } from 'vue'
import {
  NAlert,
  NButton,
  NInput,
  NInputNumber,
  NPagination,
  NPopconfirm,
  NSelect,
  NSpin,
  useMessage,
} from 'naive-ui'
import type { CommerceActionResponse } from '@/services/commerceAdmin'
import { commerceAction, commerceData, formatMoney, plainMoney } from '@/services/commerceAdmin'
import { commercePageHref } from './commerceUi'

const message = useMessage()
const loading = ref(true)
const error = ref('')
const data = ref<any>(null)
const saving = ref(false)
const deletingId = ref<number | null>(null)
const qInput = ref('')
const statusInput = ref('')

const statusOptions = [
  { label: '全部状态', value: '' },
  { label: '上架中', value: 'active' },
  { label: '已下架', value: 'inactive' },
]

const statusFormOptions = [
  { label: '上架中（可购买）', value: 'active' },
  { label: '已下架（不展示）', value: 'inactive' },
]

const switchOptions = [
  { label: '沿用默认', value: '' },
  { label: '开启', value: '1' },
  { label: '关闭', value: '0' },
]

type LimitKey = 'saas_max_pages' | 'saas_commission_rate' | 'saas_monthly_ai_credits'
type SwitchKey = 'saas_skip_review' | 'saas_remove_badge' | 'saas_pro_templates'

const limitFields: { key: LimitKey; label: string; min: number; max: number }[] = [
  { key: 'saas_max_pages', label: '落地页上限（-1 不限）', min: -1, max: 2147483647 },
  { key: 'saas_commission_rate', label: '平台服务费率（%）', min: 0, max: 80 },
  { key: 'saas_monthly_ai_credits', label: '每月 AI 点数', min: 0, max: 2147483647 },
]

const switchFields: { key: SwitchKey; label: string }[] = [
  { key: 'saas_skip_review', label: '免人工审核' },
  { key: 'saas_remove_badge', label: '隐藏品牌角标' },
  { key: 'saas_pro_templates', label: '解锁高级模板' },
]

interface PlanFormState {
  id: number
  title: string
  subtitle: string
  description: string
  price: string
  original_price: string
  duration_days: number | null
  discount_rate: number | null
  group_id: number | null
  badge: string
  features: string
  status: string
  sort_order: number | null
  saas_max_pages: number | null
  saas_commission_rate: number | null
  saas_monthly_ai_credits: number | null
  saas_skip_review: string
  saas_remove_badge: string
  saas_pro_templates: string
}

function emptyForm(): PlanFormState {
  return {
    id: 0,
    title: '',
    subtitle: '',
    description: '',
    price: '0.00',
    original_price: '0.00',
    duration_days: 30,
    discount_rate: 100,
    group_id: 0,
    badge: '',
    features: '',
    status: 'active',
    sort_order: 0,
    saas_max_pages: null,
    saas_commission_rate: null,
    saas_monthly_ai_credits: null,
    saas_skip_review: '',
    saas_remove_badge: '',
    saas_pro_templates: '',
  }
}

const form = reactive<PlanFormState>(emptyForm())

const plans = computed<any[]>(() => data.value?.plans || [])
const groups = computed<any[]>(() => data.value?.groups || [])
const total = computed<number>(() => Number(data.value?.total || 0))
const paged = computed<number>(() => Number(data.value?.paged || 1))
const perPage = computed<number>(() => Number(data.value?.per_page || 20))
const status = computed<string>(() => String(data.value?.status || ''))
const search = computed<string>(() => String(data.value?.search || ''))

const groupOptions = computed(() => [
  { label: '不绑定会员组', value: 0 },
  ...groups.value.map((group: any) => ({
    label: `${group.name}${Number(group.is_default) ? '（默认组）' : ''}`,
    value: Number(group.id),
  })),
])

function queryFromLocation(): Record<string, string> {
  const params = new URLSearchParams(window.location.search)
  return {
    view: params.get('view') || '',
    plan_id: params.get('plan_id') || '',
    status: params.get('status') || '',
    q: params.get('q') || '',
    paged: params.get('paged') || '',
  }
}

function optionalNumber(value: unknown): number | null {
  if (value === undefined || value === null || value === '') return null
  const num = Number(value)
  return Number.isNaN(num) ? null : num
}

function switchText(meta: Record<string, any>, key: string): string {
  if (!(key in meta)) return ''
  const value = meta[key]
  if (value === true || value === 1 || value === '1') return '1'
  if (value === false || value === 0 || value === '0') return '0'
  return ''
}

function fillForm(plan: any): void {
  const meta: Record<string, any> =
    plan?.saas_meta && typeof plan.saas_meta === 'object' && !Array.isArray(plan.saas_meta) ? plan.saas_meta : {}
  Object.assign(form, emptyForm(), {
    id: Number(plan?.id || 0),
    title: String(plan?.title || ''),
    subtitle: String(plan?.subtitle || ''),
    description: String(plan?.description || ''),
    price: plainMoney(plan?.price ?? 0),
    original_price: plainMoney(plan?.original_price ?? 0),
    duration_days: Number(plan?.duration_days ?? 30),
    discount_rate: Number(plan?.discount_rate ?? 100),
    group_id: Number(plan?.group_id || 0),
    badge: String(plan?.badge || ''),
    features: String(plan?.features_text ?? plan?.features ?? ''),
    status: String(plan?.status || 'active'),
    sort_order: Number(plan?.sort_order ?? 0),
    saas_max_pages: optionalNumber(meta.max_pages),
    saas_commission_rate: optionalNumber(meta.commission_rate),
    saas_monthly_ai_credits: optionalNumber(meta.monthly_ai_credits),
    saas_skip_review: switchText(meta, 'skip_review'),
    saas_remove_badge: switchText(meta, 'remove_badge'),
    saas_pro_templates: switchText(meta, 'pro_templates'),
  })
}

async function load(): Promise<void> {
  loading.value = true
  error.value = ''
  try {
    data.value = await commerceData('plans', queryFromLocation())
    qInput.value = String(data.value?.search || '')
    statusInput.value = String(data.value?.status || '')
    if (data.value?.mode === 'form' && !data.value?.missing && !data.value?.missing_service) {
      fillForm(data.value.plan || {})
    } else if (data.value?.mode === 'form') {
      Object.assign(form, emptyForm())
    }
  } catch (e: any) {
    error.value = e?.message || '加载失败'
  } finally {
    loading.value = false
  }
}

onMounted(load)

function discountText(rate: unknown): string {
  const value = Number(rate)
  if (!Number.isFinite(value) || value >= 100) return '无折扣'
  const zhe = value / 10
  return `${Number.isInteger(zhe) ? zhe : zhe.toFixed(1)} 折`
}

function groupName(id: unknown): string {
  const hit = groups.value.find((group: any) => Number(group.id) === Number(id))
  return hit ? String(hit.name) : ''
}

function featureList(item: any): string[] {
  return Array.isArray(item?.feature_list) ? item.feature_list.map((value: unknown) => String(value)) : []
}

function subCount(id: unknown): { total: number; active: number } {
  const counts = data.value?.sub_counts || {}
  const hit = counts[Number(id)] ?? counts[String(id)]
  return { total: Number(hit?.total || 0), active: Number(hit?.active || 0) }
}

function editHref(id: unknown): string {
  return commercePageHref('lt-commerce-plans', { view: 'edit', plan_id: String(id) })
}

function applyFilters(): void {
  window.location.href = commercePageHref('lt-commerce-plans', {
    status: statusInput.value || undefined,
    q: qInput.value.trim() || undefined,
  })
}

function resetFilters(): void {
  window.location.href = commercePageHref('lt-commerce-plans')
}

function changePage(page: number): void {
  window.location.href = commercePageHref('lt-commerce-plans', {
    status: status.value || undefined,
    q: search.value || undefined,
    paged: page > 1 ? page : undefined,
  })
}

function argsToParams(args: Record<string, unknown> | undefined): Record<string, string | number | undefined> {
  const params: Record<string, string | number | undefined> = {}
  for (const [key, value] of Object.entries(args || {})) {
    if (typeof value === 'string' || typeof value === 'number') params[key] = value
  }
  return params
}

function goByResult(result: CommerceActionResponse): void {
  if (result.page) {
    window.location.href = commercePageHref(result.page, argsToParams(result.args))
    return
  }
  void load()
}

function saasMetaPayload(): Record<string, number | string> {
  const meta: Record<string, number | string> = {}
  if (form.saas_max_pages !== null) meta.max_pages = Number(form.saas_max_pages)
  if (form.saas_commission_rate !== null) meta.commission_rate = Number(form.saas_commission_rate)
  if (form.saas_monthly_ai_credits !== null) meta.monthly_ai_credits = Number(form.saas_monthly_ai_credits)
  if (form.saas_skip_review !== '') meta.skip_review = Number(form.saas_skip_review)
  if (form.saas_remove_badge !== '') meta.remove_badge = Number(form.saas_remove_badge)
  if (form.saas_pro_templates !== '') meta.pro_templates = Number(form.saas_pro_templates)
  return meta
}

function validateForm(): string {
  if (!form.title.trim()) return '请填写方案名称'
  if (!form.price.trim() || Number.isNaN(Number(form.price)) || Number(form.price) < 0) return '方案售价格式不正确，请输入非负金额'
  if (form.original_price.trim() !== '' && (Number.isNaN(Number(form.original_price)) || Number(form.original_price) < 0)) {
    return '方案原价格式不正确，请输入非负金额'
  }
  if (form.duration_days === null || !Number.isInteger(Number(form.duration_days)) || Number(form.duration_days) < 1 || Number(form.duration_days) > 36500) {
    return '会员时长需为 1–36500 天的整数'
  }
  if (form.discount_rate === null || !Number.isInteger(Number(form.discount_rate)) || Number(form.discount_rate) < 1 || Number(form.discount_rate) > 100) {
    return '会员折扣需为 1–100 的整数'
  }
  return ''
}

async function savePlan(): Promise<void> {
  if (saving.value) return
  const problem = validateForm()
  if (problem) {
    message.warning(problem)
    return
  }
  saving.value = true
  try {
    const payload: Record<string, any> = {
      title: form.title.trim(),
      subtitle: form.subtitle.trim(),
      description: form.description,
      price: form.price.trim(),
      original_price: form.original_price.trim(),
      duration_days: Number(form.duration_days),
      discount_rate: Number(form.discount_rate),
      group_id: Number(form.group_id) || 0,
      badge: form.badge.trim(),
      features: form.features,
      status: form.status,
      sort_order: form.sort_order === null ? 0 : Number(form.sort_order),
      saas_meta: saasMetaPayload(),
    }
    if (!data.value?.is_new && form.id > 0) payload.plan_id = form.id
    const result = await commerceAction('save_plan', payload)
    message.success(result.message || '保存成功')
    goByResult(result)
  } catch (e: any) {
    message.error(e?.message || '保存失败')
  } finally {
    saving.value = false
  }
}

async function removePlan(item: any): Promise<void> {
  if (deletingId.value !== null) return
  deletingId.value = Number(item.id)
  try {
    const result = await commerceAction('delete_plan', {
      plan_id: item.id,
      status: status.value || undefined,
      q: search.value || undefined,
      paged: paged.value > 1 ? paged.value : undefined,
    })
    message.success(result.message || '删除成功')
    goByResult(result)
  } catch (e: any) {
    message.error(e?.message || '操作失败')
  } finally {
    deletingId.value = null
  }
}
</script>

<template>
  <div>
    <n-alert v-if="error" type="error" :title="error" style="margin-bottom: 12px" />
    <n-spin :show="loading">
      <template v-if="data">
        <!-- 新建 / 编辑表单 -->
        <template v-if="data.mode === 'form'">
          <n-alert v-if="data.missing_service" type="warning" :title="`${data.missing_service}不可用`" style="margin-bottom: 12px" />
          <section v-else-if="data.missing" class="ltc-card">
            <div class="ltc-empty">
              <strong>未找到该会员方案</strong>
              <span>方案可能已被删除，请返回列表查看现有方案。</span>
              <div style="margin-top: 12px">
                <n-button type="primary" tag="a" :href="commercePageHref('lt-commerce-plans')">返回会员方案</n-button>
              </div>
            </div>
          </section>
          <template v-else>
            <div class="ltc-card" style="display: flex; justify-content: space-between; align-items: center">
              <div>
                <p class="ltc-eyebrow" style="margin: 0 0 4px">{{ data.is_new ? 'NEW MEMBERSHIP PLAN' : `MEMBERSHIP PLAN #${form.id}` }}</p>
                <h2 style="margin: 0; font-size: 20px">{{ data.is_new ? '新增会员方案' : '编辑会员方案' }}</h2>
                <p class="ltc-muted" style="margin: 4px 0 0">设置价格、有效期、会员组与折扣；权益说明每行一条，将在前台方案卡片中逐条展示。</p>
              </div>
              <n-button tag="a" :href="commercePageHref('lt-commerce-plans')">返回列表</n-button>
            </div>

            <section class="ltc-card">
              <div class="ltc-card__head">
                <div>
                  <h2>方案信息</h2>
                  <p>前台会员中心与购买页展示的标题、简介与角标</p>
                </div>
              </div>
              <div class="ltc-form-grid">
                <div class="ltc-field">
                  <label>方案名称 <span class="ltc-req">*</span></label>
                  <n-input v-model:value="form.title" :maxlength="120" placeholder="如：月度会员" />
                </div>
                <div class="ltc-field">
                  <label>角标</label>
                  <n-input v-model:value="form.badge" :maxlength="32" placeholder="如：推荐、超值" />
                </div>
                <div class="ltc-field ltc-field--full">
                  <label>副标题</label>
                  <n-input v-model:value="form.subtitle" :maxlength="190" placeholder="一句话描述方案定位" />
                </div>
                <div class="ltc-field ltc-field--full">
                  <label>方案说明</label>
                  <n-input v-model:value="form.description" type="textarea" :rows="4" />
                  <p class="ltc-help">支持基础 HTML 标签，换行会保留；不安全标签保存时会被过滤。</p>
                </div>
              </div>
            </section>

            <section class="ltc-card">
              <div class="ltc-card__head">
                <div>
                  <h2>价格与时长</h2>
                  <p>金额按元录入，保存时转换为整数分；折扣 100 表示无折扣</p>
                </div>
              </div>
              <div class="ltc-form-grid">
                <div class="ltc-field">
                  <label>售价（元） <span class="ltc-req">*</span></label>
                  <n-input v-model:value="form.price" placeholder="0.00" inputmode="decimal" />
                </div>
                <div class="ltc-field">
                  <label>原价（元）</label>
                  <n-input v-model:value="form.original_price" placeholder="0.00" inputmode="decimal" />
                  <p class="ltc-help">用于划线价展示；填 0 或留空表示不设置原价。</p>
                </div>
                <div class="ltc-field">
                  <label>会员时长（天） <span class="ltc-req">*</span></label>
                  <n-input-number v-model:value="form.duration_days" :min="1" :max="36500" :step="1" style="width: 100%" />
                  <p class="ltc-help">1–36500 天；续费时从当前最晚有效期顺延。</p>
                </div>
                <div class="ltc-field">
                  <label>会员折扣（1–100） <span class="ltc-req">*</span></label>
                  <n-input-number v-model:value="form.discount_rate" :min="1" :max="100" :step="1" style="width: 100%" />
                  <p class="ltc-help">100 表示无折扣；例如 90 表示按 90% 计价（9 折）。</p>
                </div>
              </div>
            </section>

            <section class="ltc-card">
              <div class="ltc-card__head">
                <div>
                  <h2>会员组与权益</h2>
                  <p>关联用户组后，有效订阅期内用户自动享有该组权益；权益每行一条</p>
                </div>
              </div>
              <div class="ltc-form-grid">
                <div class="ltc-field">
                  <label>关联会员组</label>
                  <n-select v-model:value="form.group_id" :options="groupOptions" />
                  <p class="ltc-help">
                    用户组可在
                    <a :href="commercePageHref('lt-commerce-groups')">用户分组</a>
                    中管理。
                  </p>
                </div>
                <div class="ltc-field">
                  <label>方案状态</label>
                  <n-select v-model:value="form.status" :options="statusFormOptions" />
                </div>
                <div class="ltc-field ltc-field--full">
                  <label>权益说明（每行一条）</label>
                  <n-input
                    v-model:value="form.features"
                    type="textarea"
                    :rows="6"
                    placeholder="享受 VIP 会员组专属折扣&#10;会员专属身份标识&#10;优先客服支持"
                  />
                  <p class="ltc-help">最多 50 条，每条不超过 190 个字符；空行会自动忽略。</p>
                </div>
              </div>
            </section>

            <section class="ltc-card">
              <div class="ltc-card__head">
                <div>
                  <h2>落地页创作者权益</h2>
                  <p>留空时沿用主题设置中的有效会员默认值。数值 0 或选择关闭会覆盖默认值。</p>
                </div>
              </div>
              <div class="ltc-form-grid">
                <div v-for="field in limitFields" :key="field.key" class="ltc-field">
                  <label>{{ field.label }}</label>
                  <n-input-number
                    v-model:value="form[field.key]"
                    :min="field.min"
                    :max="field.max"
                    :step="1"
                    :show-button="false"
                    placeholder="留空沿用默认"
                    style="width: 100%"
                  />
                </div>
                <div v-for="field in switchFields" :key="field.key" class="ltc-field">
                  <label>{{ field.label }}</label>
                  <n-select v-model:value="form[field.key]" :options="switchOptions" />
                </div>
              </div>
            </section>

            <section class="ltc-card">
              <div class="ltc-card__head">
                <div>
                  <h2>排序与保存</h2>
                  <p>数值越小越靠前</p>
                </div>
              </div>
              <div class="ltc-form-grid">
                <div class="ltc-field">
                  <label>排序值</label>
                  <n-input-number v-model:value="form.sort_order" :step="1" style="width: 100%" />
                </div>
              </div>
              <div class="ltc-actions" style="margin-top: 16px">
                <n-button type="primary" :loading="saving" @click="savePlan">保存会员方案</n-button>
                <n-button tag="a" :href="commercePageHref('lt-commerce-plans')">取消并返回</n-button>
              </div>
            </section>
          </template>
        </template>

        <!-- 列表 -->
        <template v-else>
          <n-alert v-if="data.missing_service" type="warning" :title="`${data.missing_service}不可用`" style="margin-bottom: 12px" />
          <n-alert v-if="data.error" type="error" :title="String(data.error)" style="margin-bottom: 12px" />
          <section class="ltc-card">
            <div class="ltc-card__head">
              <div>
                <h2>方案列表</h2>
                <p>共 {{ total }} 个符合条件的方案</p>
              </div>
              <n-button type="primary" tag="a" :href="commercePageHref('lt-commerce-plans', { view: 'new' })">新增会员方案</n-button>
            </div>
            <div class="ltc-toolbar">
              <n-input
                v-model:value="qInput"
                clearable
                placeholder="方案名称 / 副标题"
                style="width: 240px"
                @keyup.enter="applyFilters"
              />
              <n-select v-model:value="statusInput" :options="statusOptions" style="width: 150px" @update:value="applyFilters" />
              <n-button @click="applyFilters">筛选</n-button>
              <n-button v-if="search || status" text type="primary" @click="resetFilters">重置</n-button>
            </div>

            <div v-if="!plans.length" class="ltc-empty">
              <strong>还没有符合条件的会员方案</strong>
              <span>{{ search || status ? '尝试调整筛选条件，或新增一个方案。' : '点击右上角「新增会员方案」创建月卡、年卡等会员方案，也可以在概览页补齐示例数据。' }}</span>
            </div>
            <div v-else class="ltc-table-wrap">
              <table class="ltc-table">
                <thead>
                  <tr>
                    <th>方案</th>
                    <th>售价</th>
                    <th>时长与折扣</th>
                    <th>会员组</th>
                    <th>权益</th>
                    <th>订阅</th>
                    <th>状态 / 排序</th>
                    <th>操作</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="item in plans" :key="item.id">
                    <td>
                      <a :href="editHref(item.id)" class="ltc-strong">{{ item.title }}</a>
                      <span v-if="item.badge" class="ltc-badge ltc-badge--info" style="margin-left: 6px">{{ item.badge }}</span>
                      <div class="ltc-muted ltc-small">{{ item.subtitle || `ID #${item.id}` }}</div>
                    </td>
                    <td class="ltc-num">
                      <span class="ltc-strong">{{ formatMoney(item.price) }}</span>
                      <div
                        v-if="Number(item.original_price) > 0 && Number(item.original_price) > Number(item.price)"
                        class="ltc-muted ltc-small"
                        style="text-decoration: line-through"
                      >{{ formatMoney(item.original_price) }}</div>
                    </td>
                    <td>
                      <span>{{ item.duration_days }} 天</span>
                      <div class="ltc-muted ltc-small">{{ discountText(item.discount_rate) }}</div>
                    </td>
                    <td>
                      <template v-if="Number(item.group_id) > 0">
                        <span v-if="groupName(item.group_id)">{{ groupName(item.group_id) }}</span>
                        <span v-else class="ltc-muted">已删除分组 #{{ item.group_id }}</span>
                      </template>
                      <span v-else class="ltc-muted">不绑定</span>
                    </td>
                    <td>
                      <template v-if="featureList(item).length">
                        <span>{{ featureList(item)[0] }}</span>
                        <div class="ltc-muted ltc-small">
                          共 {{ featureList(item).length }} 条<template v-if="featureList(item).length > 1">：{{ featureList(item)[1] }}</template>
                        </div>
                      </template>
                      <span v-else class="ltc-muted">未填写</span>
                    </td>
                    <td>
                      <span>{{ subCount(item.id).total }} 条</span>
                      <div class="ltc-muted ltc-small">有效 {{ subCount(item.id).active }} 条</div>
                    </td>
                    <td>
                      <span class="ltc-badge" :class="item.status === 'active' ? 'ltc-badge--success' : 'ltc-badge--neutral'">
                        {{ item.status === 'active' ? '上架中' : '已下架' }}
                      </span>
                      <div class="ltc-muted ltc-small">排序 {{ item.sort_order }}</div>
                    </td>
                    <td>
                      <div class="ltc-actions">
                        <n-button size="small" tag="a" :href="editHref(item.id)">编辑</n-button>
                        <n-popconfirm @positive-click="removePlan(item)">
                          <template #trigger>
                            <n-button size="small" type="error" secondary :loading="deletingId === Number(item.id)">删除</n-button>
                          </template>
                          确认删除该会员方案？若已有订阅记录，将仅下架并保留历史订阅；无订阅记录时会被永久删除。
                        </n-popconfirm>
                      </div>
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
      </template>
      <div v-else-if="!loading && !error" class="ltc-empty">加载中…</div>
    </n-spin>
  </div>
</template>
