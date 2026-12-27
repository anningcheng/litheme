<script setup lang="ts">
/**
 * Litheme Studio — Theme Settings Workspace
 *
 * Original architectural studio layout:
 *  - Sticky top header with brand emblem, live cross-group search, site preview
 *    and save/reset controls
 *  - Left icon-annotated navigation rail across all configuration groups
 *  - Right workspace organizing each group's fields into clean section cards
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import SchemaForm from '@/schema/SchemaForm.vue'
import { settingsApi } from '@/services/api'
import { useSettingsStore } from '@/stores/settings'
import type { FieldSchema, SaasReadiness, SettingsGroup } from '@/types'
import '@/styles/settings/index.css'

interface FieldSection {
  title: string
  fields: Record<string, FieldSchema>
}

interface SearchGroupResult {
  group: SettingsGroup
  fields: Record<string, FieldSchema>
  count: number
}

const config = window.LithemeStudio!
const store = useSettingsStore()
const message = useMessage()

const logoUrl = config.logoUrl || ''
const brandUrl = config.brandUrl || 'https://litheme.cn'
const shortVersion = computed(() => {
  const raw = (config.version || '1.0').trim().replace(/^v/i, '')
  const parts = raw.split('.')
  return 'V' + (parts.length >= 2 ? `${parts[0]}.${parts[1]}` : raw || '1.0')
})

const loading = ref(true)
const loadError = ref('')
const activeGroup = ref('')
const resetting = ref(false)
const searchQuery = ref('')

const activeDefinition = computed<SettingsGroup | null>(
  () => store.schema.find((group) => group.id === activeGroup.value) || store.schema[0] || null,
)

const readiness = ref<SaasReadiness | null>(null)
const readinessFailed = ref(false)
const checkKey = ref(0)
const reviewLabels = { manual: '人工审核', ai_then_manual: 'AI 初审 + 人工复核', ai_auto: 'AI 自动审核', off: '免审发布' }
const checkWarnings = computed(() => {
  const state = readiness.value
  const warnings = []
  if (state?.paymentsEnabled && !state.guestGatewayCount) {
    warnings.push(state.gatewayCount ? '仅支持登录后使用钱包，游客无法付款。' : '尚无可用支付方式，请核对支付开关与商户配置。')
  }
  if (state?.reviewMode.startsWith('ai_') && !state.aiConfigured) {
    warnings.push('AI 密钥未配置，审核会转入人工队列。')
  }
  return warnings
})

watch([activeGroup, () => store.saving, checkKey], async ([group, saving], _, onCleanup) => {
  if (group !== 'saas' || saving) return
  let current = true
  onCleanup(() => { current = false })
  readinessFailed.value = false
  readiness.value = null
  try {
    const result = await settingsApi.saasReadiness()
    if (current) readiness.value = result
  } catch {
    if (current) readinessFailed.value = true
  }
})

const railCategories = computed(() => {
  const order = ['站点外观', '用户与商业', '系统与扩展']
  const buckets: Array<{ name: string; groups: SettingsGroup[] }> = []
  const byName = new Map<string, { name: string; groups: SettingsGroup[] }>()
  for (const group of store.schema) {
    const name = (group.category || '常规配置').trim()
    let bucket = byName.get(name)
    if (!bucket) {
      bucket = { name, groups: [] }
      byName.set(name, bucket)
      buckets.push(bucket)
    }
    bucket.groups.push(group)
  }
  return buckets.sort((a, b) => {
    const ia = order.indexOf(a.name)
    const ib = order.indexOf(b.name)
    return (ia === -1 ? 99 : ia) - (ib === -1 ? 99 : ib)
  })
})

const activeSections = computed<FieldSection[]>(() => {
  const def = activeDefinition.value
  if (!def) return []
  const sections: FieldSection[] = []
  const byTitle = new Map<string, FieldSection>()

  for (const [key, field] of Object.entries(def.fields || {})) {
    const title = (field.section || def.title || '常规配置').trim()
    let bucket = byTitle.get(title)
    if (!bucket) {
      bucket = { title, fields: {} }
      byTitle.set(title, bucket)
      sections.push(bucket)
    }
    bucket.fields[key] = field
  }
  return sections
})

const trimmedQuery = computed(() => searchQuery.value.trim().toLowerCase())

const searchResults = computed<SearchGroupResult[]>(() => {
  const q = trimmedQuery.value
  if (!q) return []
  const results: SearchGroupResult[] = []
  for (const group of store.schema) {
    const matched: Record<string, FieldSchema> = {}
    let count = 0
    for (const [key, field] of Object.entries(group.fields || {})) {
      const hay = [
        field.label,
        field.description || '',
        field.section || '',
        key,
        group.title,
      ]
        .join(' ')
        .toLowerCase()
      if (hay.includes(q)) {
        matched[key] = field
        count++
      }
    }
    if (count > 0) {
      results.push({ group, fields: matched, count })
    }
  }
  return results
})

const totalSearchMatches = computed(() =>
  searchResults.value.reduce((sum, item) => sum + item.count, 0),
)

const totalFieldCount = computed(() =>
  store.schema.reduce((sum, group) => sum + Object.keys(group.fields || {}).length, 0),
)

const statusText = computed(() => {
  if (resetting.value) return '正在恢复默认配置…'
  if (store.saving) return '正在保存配置…'
  return store.dirty ? '检测到未保存的更改' : '所有主题配置已同步'
})

function selectGroup(id: string): void {
  activeGroup.value = id
  searchQuery.value = ''
}

async function load(): Promise<void> {
  loading.value = true
  loadError.value = ''
  try {
    await store.load()
  } catch (error) {
    console.error('[Litheme] Failed to load theme settings', error)
    loadError.value = '主题配置暂时无法加载，请稍后重试。'
  } finally {
    loading.value = false
  }
}

async function save(): Promise<void> {
  if (store.saving || !store.dirty) return
  try {
    await store.save()
    message.success(store.dirty ? '主题配置已保存，保存期间的新修改尚未保存' : '主题配置已保存', { duration: 2200 })
  } catch (error) {
    console.error('[Litheme] Failed to save theme settings', error)
    message.error('保存失败，请检查权限或网络后重试')
  }
}

async function reset(): Promise<void> {
  if (store.saving || resetting.value) return
  resetting.value = true
  try {
    await store.reset()
    message.success('已恢复默认主题配置', { duration: 2200 })
  } catch (error) {
    console.error('[Litheme] Failed to reset theme settings', error)
    message.error('恢复默认配置失败，请重试')
  } finally {
    resetting.value = false
  }
}

function onBeforeUnload(event: BeforeUnloadEvent): void {
  if (store.dirty) {
    event.preventDefault()
    event.returnValue = ''
  }
}

function onKeydown(event: KeyboardEvent): void {
  if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
    event.preventDefault()
    void save()
  }
}

watch(
  () => store.schema,
  (schema) => {
    if (schema.length && !schema.some((group) => group.id === activeGroup.value)) {
      activeGroup.value = schema[0].id
    }
  },
  { immediate: true },
)

onMounted(() => {
  void load()
  window.addEventListener('beforeunload', onBeforeUnload)
  window.addEventListener('keydown', onKeydown)
})

onBeforeUnmount(() => {
  window.removeEventListener('beforeunload', onBeforeUnload)
  window.removeEventListener('keydown', onKeydown)
})
</script>

<template>
  <div class="lt-settings lt-studio-settings">
    <header class="lt-st-topbar">
      <div class="lt-st-brand">
        <a
          v-if="logoUrl"
          class="lt-st-brand__logo-link"
          :href="brandUrl"
          target="_blank"
          rel="noopener noreferrer"
          title="访问 Litheme 官网"
        >
          <img :src="logoUrl" alt="Litheme" class="lt-st-brand__logo">
        </a>
        <span v-if="logoUrl" class="lt-st-brand__divider" aria-hidden="true"></span>
        <div class="lt-st-brand__heading">
          <h1 class="lt-st-brand__title">主题设置</h1>
          <span class="lt-st-brand__ver">{{ shortVersion }}</span>
        </div>
      </div>

      <div class="lt-st-search">
        <LtIcon name="search" :size="15" class="lt-st-search__icon" />
        <input
          v-model="searchQuery"
          type="search"
          class="lt-st-search__input"
          :placeholder="`筛选 ${totalFieldCount || 80} 项主题配置…`"
          aria-label="搜索主题配置项"
        >
        <button
          v-if="searchQuery"
          type="button"
          class="lt-st-search__clear"
          title="清空搜索"
          aria-label="清空搜索"
          @click="searchQuery = ''"
        >
          <LtIcon name="close" :size="13" />
        </button>
      </div>

      <div class="lt-st-topbar__actions">
        <a
          class="lt-st-link-btn"
          :href="config.siteUrl"
          target="_blank"
          rel="noopener noreferrer"
        >
          <LtIcon name="external" :size="14" />
          <span>查看前台</span>
        </a>
        <n-popconfirm
          placement="bottom-end"
          positive-text="确认恢复"
          negative-text="取消"
          :positive-button-props="{ type: 'warning', size: 'small' }"
          :negative-button-props="{ size: 'small' }"
          @positive-click="reset"
        >
          <template #trigger>
            <n-button
              size="small"
              :disabled="loading || store.saving || !store.schema.length"
              :loading="resetting"
            >
              恢复默认
            </n-button>
          </template>
 确定将全部设置分组恢复为出厂默认配置？
        </n-popconfirm>
        <n-button
          size="small"
          type="primary"
          :loading="store.saving && !resetting"
          :disabled="loading || !store.dirty || store.saving"
          @click="save"
        >
          <span v-if="store.dirty && !store.saving" class="lt-st-dirty-dot" aria-hidden="true"></span>
          保存更改
        </n-button>
      </div>
    </header>

    <div v-if="loading" class="lt-st-state">
      <n-spin size="large" />
      <p>正在加载主题配置…</p>
    </div>

    <div v-else-if="loadError" class="lt-st-state lt-st-state--error">
      <n-alert type="error" title="加载失败">{{ loadError }}</n-alert>
      <n-button size="small" @click="load">重新加载</n-button>
    </div>

    <div v-else class="lt-st-workspace">
      <aside class="lt-st-rail" aria-label="主题配置分组">
        <div class="lt-st-rail__list">
          <template v-for="cat in railCategories" :key="cat.name">
            <div v-if="railCategories.length > 1" class="lt-st-rail__cat">{{ cat.name }}</div>
            <button
              v-for="group in cat.groups"
              :key="group.id"
              type="button"
              class="lt-st-rail__item"
              :class="{ 'is-active': !trimmedQuery && activeDefinition?.id === group.id }"
              :aria-current="!trimmedQuery && activeDefinition?.id === group.id ? 'page' : undefined"
              @click="selectGroup(group.id)"
            >
              <span class="lt-st-rail__icon">
                <LtIcon :name="group.icon || 'settings'" :size="16" />
              </span>
              <span class="lt-st-rail__name">{{ group.title }}</span>
            </button>
          </template>
        </div>

        <div class="lt-st-rail__foot">
          <span class="lt-st-status-pill" :class="{ 'is-dirty': store.dirty && !store.saving && !resetting }" role="status" aria-live="polite">
            <span class="lt-st-status-pill__dot" aria-hidden="true"></span>
            <span>{{ statusText }}</span>
          </span>
        </div>
      </aside>

      <main class="lt-st-canvas">
        <div class="lt-st-canvas__inner">
          <!-- Cross-group search mode -->
          <template v-if="trimmedQuery">
            <div class="lt-st-group-head">
              <div>
                <h2 class="lt-st-group-head__title">筛选结果：“{{ searchQuery.trim() }}”</h2>
                <p class="lt-st-group-head__desc">
                  在全部 {{ store.schema.length }} 个分组中找到 {{ totalSearchMatches }} 项匹配配置，可直接修改并保存。
                </p>
              </div>
              <n-button size="small" secondary @click="searchQuery = ''">返回分组浏览</n-button>
            </div>

            <div v-if="!searchResults.length" class="lt-st-empty-card">
              <LtIcon name="search" :size="26" />
              <p>没有找到与“{{ searchQuery.trim() }}”相关的配置项</p>
              <n-button size="small" secondary @click="searchQuery = ''">清空搜索条件</n-button>
            </div>

            <section
              v-for="entry in searchResults"
              :key="entry.group.id"
              class="lt-st-card"
            >
              <header class="lt-st-card__head">
                <div class="lt-st-card__title-wrap">
                  <LtIcon :name="entry.group.icon || 'settings'" :size="15" class="lt-st-card__icon" />
                  <h3 class="lt-st-card__title">{{ entry.group.title }}</h3>
                  <span class="lt-st-card__badge">{{ entry.count }} 项</span>
                </div>
                <button
                  type="button"
                  class="lt-st-card__jump"
                  @click="selectGroup(entry.group.id)"
                >
                  查看整组
                </button>
              </header>
              <div class="lt-st-card__body">
                <SchemaForm
                  :fields="entry.fields"
                  :model="store.values"
                  layout="horizontal"
                />
              </div>
            </section>
          </template>

          <!-- Standard grouped section-cards mode -->
          <template v-else-if="activeDefinition">
            <div class="lt-st-group-head">
              <div class="lt-st-group-head__lead">
                <span class="lt-st-group-head__icon">
                  <LtIcon :name="activeDefinition.icon || 'settings'" :size="18" />
                </span>
                <h2 class="lt-st-group-head__title">{{ activeDefinition.title }}</h2>
              </div>
              <span class="lt-st-group-head__count">
                {{ Object.keys(activeDefinition.fields || {}).length }} 项配置
              </span>
            </div>

            <div v-if="activeDefinition.id === 'saas'" role="status" aria-live="polite">
              <n-alert v-if="readiness" :type="checkWarnings.length ? 'warning' : 'info'">
                <div class="lt-st-readiness">
                  <strong>平台{{ readiness.enabled ? '已开启' : '未开启' }}</strong>
                  <span>支付方式 {{ readiness.gatewayCount }} 种{{ readiness.paymentsEnabled ? '' : '（页内收款关闭）' }}</span>
                  <span>{{ reviewLabels[readiness.reviewMode] }}</span>
                  <span>{{ readiness.prettyPermalinks ? '固定链接 /p/页面名' : '普通链接 /?lt_lp=页面名' }}</span>
                </div>
                <div v-for="warning in checkWarnings" :key="warning">{{ warning }}</div>
                <button v-if="readiness.paymentsEnabled && !readiness.guestGatewayCount" type="button" class="lt-st-card__jump" @click="selectGroup('payments')">配置支付方式</button>
                <div v-if="store.dirty">以上为已生效的配置，保存更改后自动重新检查。</div>
              </n-alert>
              <n-alert v-else-if="readinessFailed" type="warning">
                暂时无法读取平台状态。
                <button type="button" class="lt-st-card__jump" @click="checkKey++">重新检查</button>
              </n-alert>
              <span v-else>正在检查平台配置…</span>
            </div>

            <section
              v-for="section in activeSections"
              :key="`${activeDefinition.id}-${section.title}`"
              class="lt-st-card"
            >
              <header class="lt-st-card__head">
                <div class="lt-st-card__title-wrap">
                  <span class="lt-st-card__bar" aria-hidden="true"></span>
                  <h3 class="lt-st-card__title">{{ section.title }}</h3>
                </div>
              </header>
              <div class="lt-st-card__body">
                <SchemaForm
                  :fields="section.fields"
                  :model="store.values"
                  layout="horizontal"
                />
              </div>
            </section>
          </template>
        </div>

        <Transition name="lt-st-float">
          <div v-if="store.dirty" class="lt-st-floatbar" role="region" aria-label="未保存更改操作栏">
            <span class="lt-st-floatbar__text">有未保存的配置修改（支持 Ctrl + S 快捷保存）</span>
            <div class="lt-st-floatbar__actions">
              <button type="button" class="lt-st-floatbar__discard" @click="load">放弃修改</button>
              <n-button size="small" type="primary" :loading="store.saving" @click="save">立即保存</n-button>
            </div>
          </div>
        </Transition>
      </main>
    </div>
  </div>
</template>
