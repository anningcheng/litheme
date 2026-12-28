<script setup lang="ts">
/** 用户分组：列表（筛选、搜索、分页）与新建/编辑/删除表单。 */
import { computed, onMounted, reactive, ref } from 'vue'
import {
  NAlert,
  NButton,
  NCheckbox,
  NColorPicker,
  NInput,
  NInputNumber,
  NPagination,
  NPopconfirm,
  NSelect,
  NSpin,
  useMessage,
} from 'naive-ui'
import type { CommerceActionResponse } from '@/services/commerceAdmin'
import { commerceAction, commerceData } from '@/services/commerceAdmin'
import { commercePageHref } from './commerceUi'

const message = useMessage()
const loading = ref(true)
const error = ref('')
const data = ref<any>(null)
const saving = ref(false)
const deletingId = ref<number | null>(null)
const qInput = ref('')
const defaultInput = ref('')

const defaultFilterOptions = [
  { label: '全部类型', value: '' },
  { label: '仅默认组', value: '1' },
  { label: '非默认组', value: '0' },
]

interface GroupFormState {
  id: number
  name: string
  slug: string
  description: string
  discount_rate: number | null
  badge_color: string | null
  is_default: boolean
  sort_order: number | null
  members: number
}

function emptyForm(): GroupFormState {
  return {
    id: 0,
    name: '',
    slug: '',
    description: '',
    discount_rate: 100,
    badge_color: '#2563eb',
    is_default: false,
    sort_order: 0,
    members: 0,
  }
}

const form = reactive<GroupFormState>(emptyForm())

const groups = computed<any[]>(() => data.value?.groups || [])
const total = computed<number>(() => Number(data.value?.total || 0))
const paged = computed<number>(() => Number(data.value?.paged || 1))
const perPage = computed<number>(() => Number(data.value?.per_page || 20))
const search = computed<string>(() => String(data.value?.search || ''))
const defaultFilter = computed<string>(() => String(data.value?.default_filter || ''))

function queryFromLocation(): Record<string, string> {
  const params = new URLSearchParams(window.location.search)
  return {
    view: params.get('view') || '',
    group_id: params.get('group_id') || '',
    default_group: params.get('default_group') || '',
    q: params.get('q') || '',
    paged: params.get('paged') || '',
  }
}

function fillForm(group: any): void {
  Object.assign(form, emptyForm(), {
    id: Number(group?.id || 0),
    name: String(group?.name || ''),
    slug: String(group?.slug || ''),
    description: String(group?.description || ''),
    discount_rate: Number(group?.discount_rate ?? 100),
    badge_color: String(group?.badge_color || '#2563eb'),
    is_default: Number(group?.is_default) === 1,
    sort_order: Number(group?.sort_order ?? 0),
    members: Number(group?.members || 0),
  })
}

async function load(): Promise<void> {
  loading.value = true
  error.value = ''
  try {
    data.value = await commerceData('groups', queryFromLocation())
    qInput.value = String(data.value?.search || '')
    defaultInput.value = String(data.value?.default_filter || '')
    if (data.value?.mode === 'form' && !data.value?.missing) {
      fillForm(data.value.group || {})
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

function colorOf(value: unknown): string {
  const text = String(value || '').trim()
  return /^#[0-9a-fA-F]{3,8}$/.test(text) ? text : '#64748b'
}

function dotStyle(value: unknown): Record<string, string> {
  return {
    display: 'inline-block',
    width: '10px',
    height: '10px',
    borderRadius: '50%',
    backgroundColor: colorOf(value),
    marginRight: '6px',
    verticalAlign: 'middle',
  }
}

function editHref(id: unknown): string {
  return commercePageHref('lt-commerce-groups', { view: 'edit', group_id: String(id) })
}

function applyFilters(): void {
  window.location.href = commercePageHref('lt-commerce-groups', {
    q: qInput.value.trim() || undefined,
    default_group: defaultInput.value || undefined,
  })
}

function resetFilters(): void {
  window.location.href = commercePageHref('lt-commerce-groups')
}

function changePage(page: number): void {
  window.location.href = commercePageHref('lt-commerce-groups', {
    q: search.value || undefined,
    default_group: defaultFilter.value || undefined,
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

function validateForm(): string {
  if (!form.name.trim()) return '请填写分组名称'
  if (form.discount_rate === null || !Number.isInteger(Number(form.discount_rate)) || Number(form.discount_rate) < 1 || Number(form.discount_rate) > 100) {
    return '分组折扣需为 1–100 的整数'
  }
  if (form.badge_color && !/^#[0-9a-fA-F]{3,8}$/.test(form.badge_color.trim())) {
    return '徽标颜色需为有效的十六进制颜色（如 #2563eb）'
  }
  return ''
}

async function saveGroup(): Promise<void> {
  if (saving.value) return
  const problem = validateForm()
  if (problem) {
    message.warning(problem)
    return
  }
  saving.value = true
  try {
    const payload: Record<string, any> = {
      name: form.name.trim(),
      slug: form.slug.trim(),
      description: form.description,
      discount_rate: Number(form.discount_rate),
      badge_color: (form.badge_color || '#2563eb').trim(),
      is_default: form.is_default ? '1' : '0',
      sort_order: form.sort_order === null ? 0 : Number(form.sort_order),
    }
    if (!data.value?.is_new && form.id > 0) payload.group_id = form.id
    const result = await commerceAction('save_group', payload)
    message.success(result.message || '保存成功')
    goByResult(result)
  } catch (e: any) {
    message.error(e?.message || '保存失败')
  } finally {
    saving.value = false
  }
}

async function removeGroup(item: any): Promise<void> {
  if (deletingId.value !== null) return
  deletingId.value = Number(item.id)
  try {
    const result = await commerceAction('delete_group', {
      group_id: item.id,
      q: search.value || undefined,
      default_group: defaultFilter.value || undefined,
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
          <section v-if="data.missing" class="ltc-card">
            <div class="ltc-empty">
              <strong>未找到该用户分组</strong>
              <span>分组可能已被删除，请返回列表查看现有分组。</span>
              <div style="margin-top: 12px">
                <n-button type="primary" tag="a" :href="commercePageHref('lt-commerce-groups')">返回用户分组</n-button>
              </div>
            </div>
          </section>
          <template v-else>
            <div class="ltc-card" style="display: flex; justify-content: space-between; align-items: center">
              <div>
                <p class="ltc-eyebrow" style="margin: 0 0 4px">{{ data.is_new ? 'NEW USER GROUP' : `USER GROUP #${form.id}` }}</p>
                <h2 style="margin: 0; font-size: 20px">{{ data.is_new ? '新增用户分组' : '编辑用户分组' }}</h2>
                <p class="ltc-muted" style="margin: 4px 0 0">用户分组可用于专属折扣、内容权限与会员方案关联。同一时间仅有一个默认组。</p>
              </div>
              <n-button tag="a" :href="commercePageHref('lt-commerce-groups')">返回列表</n-button>
            </div>

            <section class="ltc-card">
              <div class="ltc-card__head">
                <div>
                  <h2>分组信息</h2>
                  <p>名称、别名与内部说明</p>
                </div>
              </div>
              <div class="ltc-form-grid">
                <div class="ltc-field">
                  <label>分组名称 <span class="ltc-req">*</span></label>
                  <n-input v-model:value="form.name" :maxlength="80" placeholder="如：VIP 会员" />
                </div>
                <div class="ltc-field">
                  <label>别名（slug）</label>
                  <n-input v-model:value="form.slug" :maxlength="80" placeholder="留空自动生成，如 vip" />
                  <p class="ltc-help">
                    {{ data.is_new ? '留空会由名称自动生成；重复时会自动追加序号。' : '留空将保留当前别名；修改时会自动去重。' }}
                  </p>
                </div>
                <div class="ltc-field ltc-field--full">
                  <label>分组说明</label>
                  <n-input
                    v-model:value="form.description"
                    type="textarea"
                    :rows="4"
                    placeholder="仅后台说明与部分前台成员展示使用"
                  />
                  <p class="ltc-help">最多 2000 个字符。</p>
                </div>
              </div>
            </section>

            <section class="ltc-card">
              <div class="ltc-card__head">
                <div>
                  <h2>折扣与默认设置</h2>
                  <p>显式加入该组的用户按此折扣计价；会员方案也可带来分组权益</p>
                </div>
              </div>
              <div class="ltc-form-grid">
                <div class="ltc-field">
                  <label>折扣比例（1–100） <span class="ltc-req">*</span></label>
                  <n-input-number v-model:value="form.discount_rate" :min="1" :max="100" :step="1" style="width: 100%" />
                  <p class="ltc-help">100 表示无折扣；90 表示 9 折；数值越小优惠越大。</p>
                </div>
                <div class="ltc-field">
                  <label>徽标颜色</label>
                  <div style="display: flex; align-items: center; gap: 10px">
                    <n-color-picker v-model:value="form.badge_color" :show-alpha="false" style="width: 220px" />
                    <code class="ltc-mono">{{ form.badge_color || '#2563eb' }}</code>
                  </div>
                  <p class="ltc-help">显示在用户列表分组标识与会员中心分组徽章上。</p>
                </div>
                <div class="ltc-field ltc-field--full">
                  <n-checkbox v-model:checked="form.is_default">设为默认用户组</n-checkbox>
                  <p class="ltc-help">新注册用户会自动加入默认组；启用后会自动取消其他分组的默认标记。默认组不可删除。</p>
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
                <div v-if="!data.is_new" class="ltc-field">
                  <label>显式成员数</label>
                  <div class="ltc-strong">{{ form.members }} 人</div>
                  <p class="ltc-help">统计用户 meta _lt_group_id；通过会员方案临时获得的组成员不在此计数内。</p>
                </div>
              </div>
              <div class="ltc-actions" style="margin-top: 16px">
                <n-button type="primary" :loading="saving" @click="saveGroup">保存用户分组</n-button>
                <n-button tag="a" :href="commercePageHref('lt-commerce-groups')">取消并返回</n-button>
              </div>
            </section>
          </template>
        </template>

        <!-- 列表 -->
        <template v-else>
          <section class="ltc-card">
            <div class="ltc-card__head">
              <div>
                <h2>分组列表</h2>
                <p>共 {{ total }} 个符合条件的分组</p>
              </div>
              <n-button type="primary" tag="a" :href="commercePageHref('lt-commerce-groups', { view: 'new' })">新增用户分组</n-button>
            </div>
            <div class="ltc-toolbar">
              <n-input
                v-model:value="qInput"
                clearable
                placeholder="分组名称 / 别名 / 说明"
                style="width: 240px"
                @keyup.enter="applyFilters"
              />
              <n-select v-model:value="defaultInput" :options="defaultFilterOptions" style="width: 150px" @update:value="applyFilters" />
              <n-button @click="applyFilters">筛选</n-button>
              <n-button v-if="search || defaultFilter" text type="primary" @click="resetFilters">重置</n-button>
            </div>

            <div v-if="!groups.length" class="ltc-empty">
              <strong>还没有符合条件的用户分组</strong>
              <span>{{ search || defaultFilter ? '尝试调整筛选条件，或新增一个分组。' : '点击右上角「新增用户分组」创建普通会员、VIP 会员等分组，也可以在概览页补齐示例数据。' }}</span>
            </div>
            <div v-else class="ltc-table-wrap">
              <table class="ltc-table">
                <thead>
                  <tr>
                    <th>分组</th>
                    <th>别名</th>
                    <th>说明</th>
                    <th>折扣</th>
                    <th>显式成员</th>
                    <th>排序</th>
                    <th>操作</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="item in groups" :key="item.id">
                    <td>
                      <span :style="dotStyle(item.badge_color)" aria-hidden="true"></span>
                      <a :href="editHref(item.id)" class="ltc-strong">{{ item.name }}</a>
                      <span v-if="Number(item.is_default)" class="ltc-badge ltc-badge--violet" style="margin-left: 6px">默认组</span>
                      <div class="ltc-muted ltc-small">ID #{{ item.id }}</div>
                    </td>
                    <td><code class="ltc-mono">{{ item.slug }}</code></td>
                    <td><span>{{ item.description || '—' }}</span></td>
                    <td>{{ discountText(item.discount_rate) }}</td>
                    <td>{{ item.members ?? 0 }} 人</td>
                    <td>{{ item.sort_order }}</td>
                    <td>
                      <div class="ltc-actions">
                        <n-button size="small" tag="a" :href="editHref(item.id)">编辑</n-button>
                        <span v-if="Number(item.is_default)" class="ltc-muted ltc-small ltc-nowrap">默认组保留</span>
                        <n-popconfirm v-else @positive-click="removeGroup(item)">
                          <template #trigger>
                            <n-button size="small" type="error" secondary :loading="deletingId === Number(item.id)">删除</n-button>
                          </template>
                          确认删除该用户分组？相关用户的显式分组会被清空，绑定该组的会员方案将改为不绑定。此操作不可撤销。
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
