<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { NSpace, NTooltip, useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { saasApi } from '@/services/api'
import type { SaasLanding, SaasWorkspace } from '@/types'

const props = defineProps<{
  workspace: SaasWorkspace
}>()

const emit = defineEmits<{
  'open-editor': [landing: SaasLanding]
  refresh: []
}>()

const message = useMessage()
const loading = ref(false)
const landings = ref<SaasLanding[]>([])
const search = ref('')
const statusFilter = ref<'all' | 'draft' | 'published' | 'paused'>('all')

const showCreate = ref(false)
const creating = ref(false)
const createForm = reactive({
  name: '',
  slug: '',
  preset: 'saas-hero',
})

const showSettings = ref(false)
const savingSettings = ref(false)
const editingLanding = ref<SaasLanding | null>(null)
const settingsForm = reactive({
  name: '',
  slug: '',
  status: 'draft' as 'draft' | 'published' | 'paused',
  seoTitle: '',
  seoDescription: '',
  headerMode: 'none' as 'none' | 'minimal',
  brandName: '',
  ctaLabel: '',
  ctaUrl: '#pricing',
  footerMode: 'minimal' as 'none' | 'minimal',
  footerText: '',
  primary: '#2563eb',
  colorMode: 'light' as 'light' | 'dark' | 'auto',
})

const canEdit = computed(() => props.workspace.role !== 'viewer')

const STATUS_OPTIONS = [
  { label: '全部状态', value: 'all' },
  { label: '已发布', value: 'published' },
  { label: '草稿', value: 'draft' },
  { label: '已暂停', value: 'paused' },
]

async function load(): Promise<void> {
  if (!props.workspace?.id) return
  loading.value = true
  try {
    const res = await saasApi.listLandings(props.workspace.id, {
      search: search.value,
      status: statusFilter.value === 'all' ? '' : statusFilter.value,
    })
    landings.value = res.items
  } catch (error) {
    message.error((error as Error).message || '加载落地页列表失败')
  } finally {
    loading.value = false
  }
}

function openCreateModal(): void {
  createForm.name = ''
  createForm.slug = ''
  createForm.preset = 'saas-hero'
  showCreate.value = true
}

async function submitCreate(): Promise<void> {
  if (!createForm.name.trim()) {
    message.warning('请填写落地页名称')
    return
  }
  creating.value = true
  try {
    const res = await saasApi.createLanding(props.workspace.id, {
      name: createForm.name.trim(),
      slug: createForm.slug.trim() || undefined,
      preset: createForm.preset,
    })
    showCreate.value = false
    landings.value.unshift(res.item)
    emit('refresh')
    message.success('落地页已创建，正在进入可视化编辑器')
    emit('open-editor', res.item)
  } catch (error) {
    message.error((error as Error).message || '创建失败')
  } finally {
    creating.value = false
  }
}

function openLandingSettings(item: SaasLanding): void {
  editingLanding.value = item
  settingsForm.name = item.name
  settingsForm.slug = item.slug
  settingsForm.status = item.status === 'banned' ? 'paused' : item.status
  settingsForm.seoTitle = item.seo?.title || item.name
  settingsForm.seoDescription = item.seo?.description || ''
  settingsForm.headerMode = (item.chrome?.headerMode === 'minimal' ? 'minimal' : 'none')
  settingsForm.brandName = item.chrome?.brandName || props.workspace.name
  settingsForm.ctaLabel = item.chrome?.ctaLabel || ''
  settingsForm.ctaUrl = item.chrome?.ctaUrl || '#pricing'
  settingsForm.footerMode = (item.chrome?.footerMode === 'none' ? 'none' : 'minimal')
  settingsForm.footerText = item.chrome?.footerText || ''
  settingsForm.primary = item.tokens?.primary || '#2563eb'
  settingsForm.colorMode = (item.tokens?.colorMode || 'light')
  showSettings.value = true
}

async function saveLandingSettings(): Promise<void> {
  if (!editingLanding.value) return
  savingSettings.value = true
  try {
    const res = await saasApi.updateLanding(props.workspace.id, editingLanding.value.id, {
      name: settingsForm.name.trim(),
      slug: settingsForm.slug.trim(),
      status: settingsForm.status,
      seo: {
        title: settingsForm.seoTitle.trim() || settingsForm.name.trim(),
        description: settingsForm.seoDescription.trim(),
        ogImage: editingLanding.value.seo?.ogImage || '',
        noindex: !!editingLanding.value.seo?.noindex,
      },
      chrome: {
        headerMode: settingsForm.headerMode,
        brandName: settingsForm.brandName.trim(),
        ctaLabel: settingsForm.ctaLabel.trim(),
        ctaUrl: settingsForm.ctaUrl.trim(),
        footerMode: settingsForm.footerMode,
        footerText: settingsForm.footerText.trim(),
        showBadge: editingLanding.value.chrome?.showBadge ?? true,
      },
      tokens: {
        primary: settingsForm.primary,
        colorMode: settingsForm.colorMode,
      },
    })
    const idx = landings.value.findIndex((x) => x.id === res.item.id)
    if (idx >= 0) landings.value[idx] = res.item
    showSettings.value = false
    message.success('落地页配置已更新')
  } catch (error) {
    message.error((error as Error).message || '保存配置失败')
  } finally {
    savingSettings.value = false
  }
}

async function publishStatic(item: SaasLanding): Promise<void> {
  try {
    const res = await saasApi.publishRelease(props.workspace.id, item.id)
    message.success(`已编译并发布静态版本 v${res.item.versionNo}`)
    await load()
  } catch (error) {
    message.error((error as Error).message || '静态发布失败')
  }
}

function downloadZip(item: SaasLanding): void {
  window.open(saasApi.exportZipUrl(props.workspace.id, item.id), '_blank', 'noopener')
}

async function duplicateItem(item: SaasLanding): Promise<void> {
  try {
    const res = await saasApi.duplicateLanding(props.workspace.id, item.id)
    landings.value.unshift(res.item)
    emit('refresh')
    message.success('已复制落地页')
  } catch (error) {
    message.error((error as Error).message || '复制失败')
  }
}

async function deleteItem(item: SaasLanding): Promise<void> {
  try {
    await saasApi.deleteLanding(props.workspace.id, item.id)
    landings.value = landings.value.filter((x) => x.id !== item.id)
    emit('refresh')
    message.success('已删除落地页')
  } catch (error) {
    message.error((error as Error).message || '删除失败')
  }
}

function statusLabel(status: string): string {
  if (status === 'published') return '已发布'
  if (status === 'paused') return '已暂停'
  if (status === 'banned') return '已封禁'
  return '草稿'
}

watch(() => props.workspace.id, () => { void load() }, { immediate: true })
watch(statusFilter, () => { void load() })
</script>

<template>
  <div>
    <div class="lt-saas__head">
      <div>
        <h1 class="lt-saas__title">落地页项目</h1>
        <p class="lt-saas__subtitle">
          当前空间「{{ workspace.name }}」共 {{ landings.length }} / {{ workspace.maxLandings }} 个落地页，支持独立外观与多租户隔离。
        </p>
      </div>
      <n-button v-if="canEdit" type="primary" size="medium" @click="openCreateModal">
        <template #icon><LtIcon name="plus" :size="16" /></template>
        新建落地页
      </n-button>
    </div>

    <div class="lt-saas__toolbar">
      <n-input
        v-model:value="search"
        clearable
        placeholder="搜索落地页名称或访问标识..."
        style="max-width: 280px"
        @keyup.enter="load"
      />
      <n-select
        v-model:value="statusFilter"
        :options="STATUS_OPTIONS"
        style="width: 136px"
      />
      <n-button secondary @click="load">
        <template #icon><LtIcon name="refresh-cw" :size="14" /></template>
        刷新
      </n-button>
    </div>

    <n-spin :show="loading">
      <div v-if="landings.length" class="lt-lp-grid">
        <article v-for="item in landings" :key="item.id" class="lt-lp-card">
          <div
            class="lt-lp-card__cover"
            :style="{ background: `linear-gradient(135deg, #0f172a 0%, ${item.tokens?.primary || '#2563eb'} 100%)` }"
            @click="canEdit && emit('open-editor', item)"
          >
            <div class="lt-lp-card__cover-top">
              <span class="lt-lp-card__status" :class="{ 'is-published': item.status === 'published' }">
                {{ statusLabel(item.status) }}
              </span>
              <span style="font-size: 11px; opacity: 0.8">v{{ item.revision }}</span>
            </div>
            <div class="lt-lp-card__slug">/p/{{ item.slug }}</div>
          </div>

          <div class="lt-lp-card__body">
            <h3 class="lt-lp-card__name" :title="item.name">{{ item.name }}</h3>
            <div class="lt-lp-card__meta">
              <span>语言：{{ item.defaultLocale }}</span>
              <span>更新：{{ item.updatedAt.slice(0, 16) }}</span>
            </div>

            <div class="lt-lp-card__actions">
              <n-button
                v-if="canEdit"
                type="primary"
                size="small"
                style="flex: 1"
                @click="emit('open-editor', item)"
              >
                <template #icon><LtIcon name="pencil" :size="14" /></template>
                可视化编辑
              </n-button>

              <n-tooltip>
                <template #trigger>
                  <n-button tag="a" :href="item.publicUrl" target="_blank" rel="noopener" size="small" secondary>
                    <template #icon><LtIcon name="external-link" :size="14" /></template>
                  </n-button>
                </template>
                打开公开页面
              </n-tooltip>

              <n-tooltip v-if="canEdit">
                <template #trigger>
                  <n-button size="small" secondary @click="publishStatic(item)">
                    <template #icon><LtIcon name="cloud-upload" :size="14" /></template>
                  </n-button>
                </template>
                一键静态编译发布
              </n-tooltip>

              <n-tooltip v-if="canEdit">
                <template #trigger>
                  <n-button size="small" secondary @click="downloadZip(item)">
                    <template #icon><LtIcon name="download" :size="14" /></template>
                  </n-button>
                </template>
                导出纯静态 HTML ZIP 包
              </n-tooltip>

              <n-tooltip v-if="canEdit">
                <template #trigger>
                  <n-button size="small" secondary @click="openLandingSettings(item)">
                    <template #icon><LtIcon name="settings" :size="14" /></template>
                  </n-button>
                </template>
                路径、SEO 与独立页头设置
              </n-tooltip>

              <n-tooltip v-if="canEdit">
                <template #trigger>
                  <n-button size="small" secondary @click="duplicateItem(item)">
                    <template #icon><LtIcon name="copy" :size="14" /></template>
                  </n-button>
                </template>
                复制副本
              </n-tooltip>

              <n-popconfirm v-if="canEdit" @positive-click="deleteItem(item)">
                <template #trigger>
                  <n-button size="small" quaternary type="error">
                    <template #icon><LtIcon name="trash-2" :size="14" /></template>
                  </n-button>
                </template>
                确定永久删除落地页「{{ item.name }}」吗？
              </n-popconfirm>
            </div>
          </div>
        </article>
      </div>

      <div v-else class="lt-empty-box">
        <LtIcon name="rocket" :size="36" style="color: #2563eb" />
        <h3>创建你的第一个高转化落地页</h3>
        <p>内置 32 个高颜值落地页模块与独立 Design Tokens，支持拖拽微调与一键发布。</p>
        <n-button v-if="canEdit" type="primary" @click="openCreateModal">
          <template #icon><LtIcon name="plus" :size="16" /></template>
          立即创建落地页
        </n-button>
      </div>
    </n-spin>

    <!-- Create Landing Modal -->
    <n-modal v-model:show="showCreate" preset="card" title="新建落地页" style="width: 500px; max-width: 92vw">
      <n-form label-placement="top" @submit.prevent="submitCreate">
        <n-form-item label="落地页名称">
          <n-input v-model:value="createForm.name" placeholder="例如：AI 助手 2026 春季发布页" :maxlength="80" />
        </n-form-item>
        <n-form-item label="访问标识 Slug（选填，留空自动生成）">
          <n-input v-model:value="createForm.slug" placeholder="例如：spring-launch" :maxlength="64" />
        </n-form-item>
        <n-form-item label="初始结构">
          <div class="lt-preset-cards" style="width: 100%">
            <button
              type="button"
              class="lt-preset-card"
              :class="{ 'is-active': createForm.preset === 'saas-hero' }"
              @click="createForm.preset = 'saas-hero'"
            >
              <div class="lt-preset-card__title">SaaS 转化起点（推荐）</div>
              <div class="lt-preset-card__desc">预置深色首屏 + 三栏核心优势 + 定价方案</div>
            </button>
            <button
              type="button"
              class="lt-preset-card"
              :class="{ 'is-active': createForm.preset === 'blank' }"
              @click="createForm.preset = 'blank'"
            >
              <div class="lt-preset-card__title">空白画布</div>
              <div class="lt-preset-card__desc">从零自由拖入模块或区块预设</div>
            </button>
          </div>
        </n-form-item>
      </n-form>
      <template #footer>
        <n-space justify="end">
          <n-button @click="showCreate = false">取消</n-button>
          <n-button type="primary" :loading="creating" @click="submitCreate">创建并进入编辑器</n-button>
        </n-space>
      </template>
    </n-modal>

    <!-- Landing Settings Modal -->
    <n-modal v-model:show="showSettings" preset="card" title="落地页设置（路径 · SEO · 独立外观）" style="width: 560px; max-width: 94vw">
      <n-form label-placement="top">
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px">
          <n-form-item label="项目名称">
            <n-input v-model:value="settingsForm.name" />
          </n-form-item>
          <n-form-item label="发布状态">
            <n-select
              v-model:value="settingsForm.status"
              :options="[
                { label: '已发布（公开可访问）', value: 'published' },
                { label: '草稿（仅空间成员可见）', value: 'draft' },
                { label: '已暂停', value: 'paused' },
              ]"
            />
          </n-form-item>
        </div>
        <n-form-item label="访问标识 Slug">
          <n-input v-model:value="settingsForm.slug" />
        </n-form-item>
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px">
          <n-form-item label="页面品牌主色 (Token)">
            <n-color-picker v-model:value="settingsForm.primary" :show-alpha="false" />
          </n-form-item>
          <n-form-item label="显示模式">
            <n-select
              v-model:value="settingsForm.colorMode"
              :options="[
                { label: '浅色模式', value: 'light' },
                { label: '深色模式', value: 'dark' },
                { label: '跟随系统', value: 'auto' },
              ]"
            />
          </n-form-item>
        </div>
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px">
          <n-form-item label="独立页头">
            <n-select
              v-model:value="settingsForm.headerMode"
              :options="[
                { label: '无页头（纯广告投放）', value: 'none' },
                { label: '极简页头（品牌名 + CTA）', value: 'minimal' },
              ]"
            />
          </n-form-item>
          <n-form-item label="独立页脚">
            <n-select
              v-model:value="settingsForm.footerMode"
              :options="[
                { label: '极简页脚', value: 'minimal' },
                { label: '无页脚', value: 'none' },
              ]"
            />
          </n-form-item>
        </div>
        <div v-if="settingsForm.headerMode === 'minimal'" style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px">
          <n-form-item label="页头品牌名">
            <n-input v-model:value="settingsForm.brandName" />
          </n-form-item>
          <n-form-item label="页头主按钮文字">
            <n-input v-model:value="settingsForm.ctaLabel" placeholder="例如：立即预约" />
          </n-form-item>
        </div>
        <n-form-item label="SEO 标题">
          <n-input v-model:value="settingsForm.seoTitle" />
        </n-form-item>
        <n-form-item label="SEO 描述">
          <n-input v-model:value="settingsForm.seoDescription" type="textarea" :rows="2" />
        </n-form-item>
      </n-form>
      <template #footer>
        <n-space justify="end">
          <n-button @click="showSettings = false">取消</n-button>
          <n-button type="primary" :loading="savingSettings" @click="saveLandingSettings">保存设置</n-button>
        </n-space>
      </template>
    </n-modal>
  </div>
</template>
