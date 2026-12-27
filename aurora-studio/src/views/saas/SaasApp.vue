<script setup lang="ts">
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { NSpace, useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import ProjectsView from './ProjectsView.vue'
import TemplatesView from './TemplatesView.vue'
import LeadsView from './LeadsView.vue'
import AnalyticsView from './AnalyticsView.vue'
import DomainsView from './DomainsView.vue'
import BillingView from './BillingView.vue'
import MediaLibraryView from './MediaLibraryView.vue'
import TeamSettingsView from './TeamSettingsView.vue'
import TenantMediaModal from './TenantMediaModal.vue'
import { saasApi, setActiveWorkspaceId } from '@/services/api'
import { registerMediaPickerHandler } from '@/composables/useMediaPicker'
import type { SaasLanding, SaasWorkspace } from '@/types'
import '@/styles/saas/index.css'

const BuilderApp = defineAsyncComponent(() => import('@/views/builder/BuilderApp.vue'))

const config = window.LithemeStudio!
const message = useMessage()

type NavTab = 'projects' | 'templates' | 'leads' | 'analytics' | 'domains' | 'billing' | 'media' | 'team'
const activeTab = ref<NavTab>('projects')
const workspaces = ref<SaasWorkspace[]>(config.workspaces || [])
const activeWorkspaceId = ref<number>(config.activeWorkspaceId || workspaces.value[0]?.id || 0)
const editingLanding = ref<SaasLanding | null>(null)
const editingPostId = ref<number>(0)
const editingPreviewUrl = ref<string>('')
const mediaModal = ref<InstanceType<typeof TenantMediaModal> | null>(null)

const showNewWs = ref(false)
const creatingWs = ref(false)
const newWsForm = reactive({ name: '', region: 'global' as 'global' | 'cn' })

const activeWorkspace = computed<SaasWorkspace | null>(
  () => workspaces.value.find((w) => w.id === activeWorkspaceId.value) || workspaces.value[0] || null,
)

const workspaceOptions = computed(() =>
  workspaces.value.map((w) => ({ label: w.name, value: w.id })),
)

const storagePercent = computed(() => {
  const ws = activeWorkspace.value
  if (!ws || !ws.storageLimitBytes) return 0
  return Math.min(100, Math.round((ws.storageUsedBytes / ws.storageLimitBytes) * 100))
})

function formatMb(bytes: number): string {
  return (bytes / (1024 * 1024)).toFixed(1) + ' MB'
}

async function refreshWorkspaces(): Promise<void> {
  try {
    const res = await saasApi.listWorkspaces()
    workspaces.value = res.items
    if (!workspaces.value.some((w) => w.id === activeWorkspaceId.value) && workspaces.value.length) {
      activeWorkspaceId.value = workspaces.value[0].id
    }
  } catch (error) {
    message.error((error as Error).message || '同步工作空间失败')
  }
}

async function createWorkspace(): Promise<void> {
  if (!newWsForm.name.trim()) {
    message.warning('请输入工作空间名称')
    return
  }
  creatingWs.value = true
  try {
    const res = await saasApi.createWorkspace({
      name: newWsForm.name.trim(),
      region: newWsForm.region,
    })
    workspaces.value.push(res.item)
    activeWorkspaceId.value = res.item.id
    newWsForm.name = ''
    showNewWs.value = false
    message.success('工作空间已创建')
  } catch (error) {
    message.error((error as Error).message || '创建失败')
  } finally {
    creatingWs.value = false
  }
}

function onQuotaChange(payload: { used: number; limit: number }): void {
  const ws = activeWorkspace.value
  if (!ws) return
  ws.storageUsedBytes = payload.used
  ws.storageLimitBytes = payload.limit
}

function onWorkspaceUpdated(updated: SaasWorkspace): void {
  const idx = workspaces.value.findIndex((w) => w.id === updated.id)
  if (idx >= 0) workspaces.value[idx] = updated
}

function openEditor(landing: SaasLanding): void {
  activeTab.value = 'projects'
  editingLanding.value = landing
  editingPostId.value = landing.primaryPostId
  editingPreviewUrl.value = landing.previewUrl
}

function onSwitchVariant(payload: { wpPostId: number; previewUrl: string }): void {
  editingPostId.value = payload.wpPostId
  editingPreviewUrl.value = payload.previewUrl
}

function exitEditor(): void {
  editingLanding.value = null
  editingPostId.value = 0
  editingPreviewUrl.value = ''
  void refreshWorkspaces()
}

watch(
  activeWorkspaceId,
  (wid) => {
    setActiveWorkspaceId(wid)
  },
  { immediate: true },
)

onMounted(() => {
  registerMediaPickerHandler((opts) => {
    if (!mediaModal.value) return Promise.resolve([])
    return mediaModal.value.open(opts)
  })
  if (!workspaces.value.length) {
    void refreshWorkspaces()
  }
})

onBeforeUnmount(() => {
  registerMediaPickerHandler(null)
  setActiveWorkspaceId(0)
})
</script>

<template>
  <!-- Full-screen embedded visual editor when editing a landing page -->
  <template v-if="editingLanding && activeWorkspace">
    <BuilderApp
      :key="editingPostId || editingLanding.primaryPostId"
      :page-id="editingPostId || editingLanding.primaryPostId"
      :preview-url="editingPreviewUrl || editingLanding.previewUrl"
      mode="landing"
      :workspace-id="activeWorkspace.id"
      :landing="editingLanding"
      @exit="exitEditor"
      @published="refreshWorkspaces"
      @landing-updated="(lp) => (editingLanding = lp)"
      @switch-variant="onSwitchVariant"
    />
  </template>

  <!-- White-label SaaS Workspace Console -->
  <div v-else class="lt-saas">
    <aside class="lt-saas__sidebar">
      <div class="lt-saas__brand">
        <div class="lt-saas__brand-mark">
          <LtIcon name="sparkles" :size="17" />
        </div>
        <div>
          <div class="lt-saas__brand-title">{{ config.themeName || 'Litheme Studio' }}</div>
          <div class="lt-saas__brand-sub">AI 落地页工作台</div>
        </div>
      </div>

      <div class="lt-saas__ws-box">
        <div class="lt-saas__ws-row">
          <n-select
            v-model:value="activeWorkspaceId"
            :options="workspaceOptions"
            size="small"
            placeholder="选择工作空间"
            style="flex: 1; min-width: 0"
          />
          <n-button size="small" secondary title="新建工作空间" @click="showNewWs = true">
            <template #icon><LtIcon name="plus" :size="14" /></template>
          </n-button>
        </div>
      </div>

      <nav class="lt-saas__nav" aria-label="工作台导航">
        <button
          type="button"
          class="lt-saas__nav-item"
          :class="{ 'is-active': activeTab === 'projects' }"
          @click="activeTab = 'projects'"
        >
          <LtIcon name="layout-dashboard" :size="16" />
          <span>落地页项目</span>
          <span v-if="activeWorkspace" class="lt-saas__nav-badge">{{ activeWorkspace.landingCount }}</span>
        </button>

        <button
          type="button"
          class="lt-saas__nav-item"
          :class="{ 'is-active': activeTab === 'templates' }"
          @click="activeTab = 'templates'"
        >
          <LtIcon name="sparkles" :size="16" />
          <span>旗舰模板库</span>
        </button>

        <button
          type="button"
          class="lt-saas__nav-item"
          :class="{ 'is-active': activeTab === 'leads' }"
          @click="activeTab = 'leads'"
        >
          <LtIcon name="inbox" :size="16" />
          <span>线索 CRM</span>
        </button>

        <button
          type="button"
          class="lt-saas__nav-item"
          :class="{ 'is-active': activeTab === 'analytics' }"
          @click="activeTab = 'analytics'"
        >
          <LtIcon name="chart-line" :size="16" />
          <span>增长数据</span>
        </button>

        <button
          type="button"
          class="lt-saas__nav-item"
          :class="{ 'is-active': activeTab === 'domains' }"
          @click="activeTab = 'domains'"
        >
          <LtIcon name="globe" :size="16" />
          <span>自定义域名</span>
        </button>

        <button
          type="button"
          class="lt-saas__nav-item"
          :class="{ 'is-active': activeTab === 'media' }"
          @click="activeTab = 'media'"
        >
          <LtIcon name="images" :size="16" />
          <span>媒体素材库</span>
        </button>

        <button
          type="button"
          class="lt-saas__nav-item"
          :class="{ 'is-active': activeTab === 'billing' }"
          @click="activeTab = 'billing'"
        >
          <LtIcon name="credit-card" :size="16" />
          <span>套餐与账单</span>
        </button>

        <button
          type="button"
          class="lt-saas__nav-item"
          :class="{ 'is-active': activeTab === 'team' }"
          @click="activeTab = 'team'"
        >
          <LtIcon name="users" :size="16" />
          <span>空间与团队</span>
        </button>
      </nav>

      <div v-if="activeWorkspace" class="lt-saas__quota">
        <div class="lt-saas__quota-row">
          <span>媒体存储</span>
          <span>{{ formatMb(activeWorkspace.storageUsedBytes) }} / {{ formatMb(activeWorkspace.storageLimitBytes) }}</span>
        </div>
        <div class="lt-saas__quota-bar">
          <div class="lt-saas__quota-fill" :style="{ width: `${storagePercent}%` }"></div>
        </div>
        <div class="lt-saas__quota-row">
          <span>AI 点数</span>
          <span style="font-weight: 600; color: #2563eb">{{ activeWorkspace.aiCredits }} Credits</span>
        </div>
      </div>

      <div v-if="config.user" class="lt-saas__user">
        <img v-if="config.user.avatar" :src="config.user.avatar" :alt="config.user.name" class="lt-saas__avatar">
        <div class="lt-saas__user-meta">
          <div class="lt-saas__user-name">{{ config.user.name }}</div>
          <div class="lt-saas__user-links">
            <a v-if="config.accountUrl" :href="config.accountUrl">个人中心</a>
            <a v-if="config.isPlatformAdmin && config.settingsUrl" :href="config.settingsUrl">平台管理</a>
            <a v-if="config.logoutUrl" :href="config.logoutUrl">退出</a>
          </div>
        </div>
      </div>
    </aside>

    <main class="lt-saas__main">
      <template v-if="activeWorkspace">
        <ProjectsView
          v-if="activeTab === 'projects'"
          :workspace="activeWorkspace"
          @open-editor="openEditor"
          @refresh="refreshWorkspaces"
        />
        <TemplatesView
          v-else-if="activeTab === 'templates'"
          :workspace="activeWorkspace"
          @cloned="openEditor"
        />
        <LeadsView
          v-else-if="activeTab === 'leads'"
          :workspace="activeWorkspace"
        />
        <AnalyticsView
          v-else-if="activeTab === 'analytics'"
          :workspace="activeWorkspace"
        />
        <DomainsView
          v-else-if="activeTab === 'domains'"
          :workspace="activeWorkspace"
        />
        <BillingView
          v-else-if="activeTab === 'billing'"
          :workspace="activeWorkspace"
          @refresh="refreshWorkspaces"
        />
        <MediaLibraryView
          v-else-if="activeTab === 'media'"
          :workspace="activeWorkspace"
          @quota-change="onQuotaChange"
        />
        <TeamSettingsView
          v-else-if="activeTab === 'team'"
          :workspace="activeWorkspace"
          @updated="onWorkspaceUpdated"
        />
      </template>
      <div v-else class="lt-empty-box">
        <n-spin />
        <p style="margin-top: 12px">正在初始化你的工作空间…</p>
      </div>
    </main>
  </div>

  <!-- Global Tenant Media Picker Modal (serves both Editor pickMedia() and Media Vault) -->
  <TenantMediaModal
    v-if="activeWorkspace"
    ref="mediaModal"
    :workspace-id="activeWorkspace.id"
    @quota-change="onQuotaChange"
  />

  <!-- Create Workspace Modal -->
  <n-modal v-model:show="showNewWs" preset="card" title="新建工作空间" style="width: 440px; max-width: 92vw">
    <n-form label-placement="top" @submit.prevent="createWorkspace">
      <n-form-item label="空间名称">
        <n-input v-model:value="newWsForm.name" placeholder="例如：出海营销团队" :maxlength="80" />
      </n-form-item>
      <n-form-item label="目标发布区域">
        <n-select
          v-model:value="newWsForm.region"
          :options="[
            { label: '全球边缘节点 (Global)', value: 'global' },
            { label: '中国大陆优化 (CN)', value: 'cn' },
          ]"
        />
      </n-form-item>
    </n-form>
    <template #footer>
      <n-space justify="end">
        <n-button @click="showNewWs = false">取消</n-button>
        <n-button type="primary" :loading="creatingWs" @click="createWorkspace">创建空间</n-button>
      </n-space>
    </template>
  </n-modal>
</template>
