<script setup lang="ts">
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import ProjectsView from './ProjectsView.vue'
import TemplatesView from './TemplatesView.vue'
import LeadsView from './LeadsView.vue'
import EarningsView from './EarningsView.vue'
import AnalyticsView from './AnalyticsView.vue'
import MediaLibraryView from './MediaLibraryView.vue'
import ReviewsView from './ReviewsView.vue'
import TenantMediaModal from './TenantMediaModal.vue'
import { saasApi, setActiveWorkspaceId } from '@/services/api'
import { registerMediaPickerHandler } from '@/composables/useMediaPicker'
import type { SaasLanding, SaasWorkspace } from '@/types'
import '@/styles/saas/index.css'

const BuilderApp = defineAsyncComponent(() => import('@/views/builder/BuilderApp.vue'))

const config = window.LithemeStudio!
const message = useMessage()

type NavTab = 'projects' | 'templates' | 'leads' | 'earnings' | 'analytics' | 'media' | 'reviews'
const activeTab = ref<NavTab>('projects')
const leadLandingId = ref(0)
const workspaces = ref<SaasWorkspace[]>(config.workspaces || [])
const activeWorkspaceId = ref<number>(config.activeWorkspaceId || workspaces.value[0]?.id || 0)
const editingLanding = ref<SaasLanding | null>(null)
const editingPostId = ref<number>(0)
const editingPreviewUrl = ref<string>('')
const mediaModal = ref<InstanceType<typeof TenantMediaModal> | null>(null)
const pendingReviews = ref<number>(config.pendingReviews || 0)

const activeWorkspace = computed<SaasWorkspace | null>(
  () => workspaces.value.find((w) => w.id === activeWorkspaceId.value) || workspaces.value[0] || null,
)

const storagePercent = computed(() => {
  const ws = activeWorkspace.value
  if (!ws || !ws.storageLimitBytes) return 0
  return Math.min(100, Math.round((ws.storageUsedBytes / ws.storageLimitBytes) * 100))
})

function formatStorage(bytes: number): string {
  const mb = bytes / (1024 * 1024)
  if (mb >= 1024) {
    const gb = mb / 1024
    return (Number.isInteger(gb) ? gb.toFixed(0) : gb.toFixed(1)) + ' GB'
  }
  return mb.toFixed(mb > 0 && mb < 10 ? 1 : 0) + ' MB'
}

const logoBroken = ref(false)

async function copyInviteLink(): Promise<void> {
  if (!config.inviteUrl) return
  try {
    await navigator.clipboard.writeText(config.inviteUrl)
    message.success('专属推广链接已复制，邀请好友开通会员可获返佣')
  } catch {
    if (config.referralsUrl) window.location.href = config.referralsUrl
  }
}

async function refreshWorkspaces(): Promise<void> {
  try {
    const res = await saasApi.listWorkspaces()
    workspaces.value = res.items
    if (!workspaces.value.some((w) => w.id === activeWorkspaceId.value)) {
      activeWorkspaceId.value = workspaces.value[0]?.id || 0
    }
  } catch (error) {
    message.error((error as Error).message || '同步工作空间失败')
  }
}

function onQuotaChange(payload: { used: number; limit: number }): void {
  const ws = activeWorkspace.value
  if (!ws) return
  ws.storageUsedBytes = payload.used
  ws.storageLimitBytes = payload.limit
}

function openEditor(landing: SaasLanding): void {
  if (landing.workspaceId !== activeWorkspaceId.value) return
  activeTab.value = 'projects'
  editingLanding.value = landing
  editingPostId.value = landing.primaryPostId
  editingPreviewUrl.value = landing.previewUrl
}

function openLeads(id = 0): void {
  leadLandingId.value = id
  activeTab.value = 'leads'
}

watch([activeTab, activeWorkspaceId], () => window.scrollTo(0, 0))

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
    leadLandingId.value = 0
    editingLanding.value = null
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

  <!-- Streamlined Host-Integrated Landing Creator Console -->
  <div v-else class="lt-saas">
    <aside class="lt-saas__sidebar">
      <a class="lt-saas__brand" :href="config.siteUrl" title="返回主站首页">
        <template v-if="config.logoUrl && !logoBroken">
          <img :src="config.logoUrl" :alt="config.themeName || 'Litheme'" class="lt-saas__brand-logo" @error="logoBroken = true">
          <span class="lt-saas__brand-pill">工作台</span>
        </template>
        <template v-else>
          <div class="lt-saas__brand-mark">
            <LtIcon name="layers" :size="16" />
          </div>
          <div class="lt-saas__brand-copy">
            <div class="lt-saas__brand-title">{{ config.themeName || 'Litheme' }}</div>
            <div class="lt-saas__brand-sub">落地页工作台</div>
          </div>
        </template>
      </a>

      <nav class="lt-saas__nav" aria-label="工作台导航">
        <div class="lt-saas__nav-group">创作与经营</div>
        <button
          type="button"
          class="lt-saas__nav-item"
          :class="{ 'is-active': activeTab === 'projects' }"
          @click="activeTab = 'projects'"
        >
          <span class="lt-saas__nav-icon"><LtIcon name="layout-dashboard" :size="15" /></span>
          <span>落地页项目</span>
          <span v-if="activeWorkspace" class="lt-saas__nav-badge">{{ activeWorkspace.landingCount }}</span>
        </button>

        <button
          type="button"
          class="lt-saas__nav-item"
          :class="{ 'is-active': activeTab === 'templates' }"
          @click="activeTab = 'templates'"
        >
          <span class="lt-saas__nav-icon"><LtIcon name="sparkles" :size="15" /></span>
          <span>模板库</span>
        </button>

        <button
          type="button"
          class="lt-saas__nav-item"
          :class="{ 'is-active': activeTab === 'leads' }"
          @click="openLeads()"
        >
          <span class="lt-saas__nav-icon"><LtIcon name="inbox" :size="15" /></span>
          <span>线索与通知</span>
        </button>

        <button
          type="button"
          class="lt-saas__nav-item"
          :class="{ 'is-active': activeTab === 'earnings' }"
          @click="activeTab = 'earnings'"
        >
          <span class="lt-saas__nav-icon"><LtIcon name="wallet" :size="15" /></span>
          <span>订单与收益</span>
        </button>

        <button
          type="button"
          class="lt-saas__nav-item"
          :class="{ 'is-active': activeTab === 'analytics' }"
          @click="activeTab = 'analytics'"
        >
          <span class="lt-saas__nav-icon"><LtIcon name="chart-line" :size="15" /></span>
          <span>增长数据</span>
        </button>

        <button
          type="button"
          class="lt-saas__nav-item"
          :class="{ 'is-active': activeTab === 'media' }"
          @click="activeTab = 'media'"
        >
          <span class="lt-saas__nav-icon"><LtIcon name="images" :size="15" /></span>
          <span>媒体素材库</span>
        </button>

        <template v-if="config.isPlatformAdmin">
          <div class="lt-saas__nav-group">平台管理</div>
          <button
            type="button"
            class="lt-saas__nav-item"
            :class="{ 'is-active': activeTab === 'reviews' }"
            @click="activeTab = 'reviews'"
          >
            <span class="lt-saas__nav-icon"><LtIcon name="shield-check" :size="15" /></span>
            <span>内容审核</span>
            <span v-if="pendingReviews > 0" class="lt-saas__nav-badge is-warn">{{ pendingReviews }}</span>
          </button>
        </template>
      </nav>

      <div v-if="activeWorkspace" class="lt-saas__quota">
        <div class="lt-saas__quota-head">
          <span class="lt-saas__tier-pill">
            <LtIcon name="crown" :size="12" />
            <span>{{ activeWorkspace.tierName || '注册用户' }}</span>
          </span>
          <span class="lt-saas__quota-num">{{ activeWorkspace.maxLandings < 0 ? `${activeWorkspace.landingCount} 页 · 不限` : `${activeWorkspace.landingCount} / ${activeWorkspace.maxLandings} 页` }}</span>
        </div>
        <div class="lt-saas__quota-row">
          <span>素材空间</span>
          <span class="lt-saas__quota-num">{{ formatStorage(activeWorkspace.storageUsedBytes) }} / {{ formatStorage(activeWorkspace.storageLimitBytes) }}</span>
        </div>
        <div class="lt-saas__quota-bar">
          <div class="lt-saas__quota-fill" :style="{ width: `${Math.max(storagePercent, activeWorkspace.storageUsedBytes > 0 ? 4 : 0)}%` }"></div>
        </div>
        <div v-if="config.membershipUrl || config.walletUrl || config.referralsUrl" class="lt-saas__quota-actions">
          <a v-if="config.membershipUrl" :href="config.membershipUrl" class="lt-saas__quota-btn">
            <LtIcon name="crown" :size="13" />
            <span>会员中心</span>
          </a>
          <a v-if="config.walletUrl" :href="config.walletUrl" class="lt-saas__quota-btn">
            <LtIcon name="wallet" :size="13" />
            <span>钱包提现</span>
          </a>
          <button v-if="config.inviteUrl" type="button" class="lt-saas__quota-btn" @click="copyInviteLink">
            <LtIcon name="share-2" :size="13" />
            <span>复制推广链接</span>
          </button>
          <a v-else-if="config.referralsUrl" :href="config.referralsUrl" class="lt-saas__quota-btn">
            <LtIcon name="share-2" :size="13" />
            <span>推广返佣</span>
          </a>
        </div>
      </div>

      <div v-if="config.user" class="lt-saas__user">
        <div class="lt-saas__user-top">
          <img v-if="config.user.avatar" :src="config.user.avatar" :alt="config.user.name" class="lt-saas__avatar">
          <div class="lt-saas__user-meta">
            <div class="lt-saas__user-name">{{ config.user.name }}</div>
            <div v-if="config.user.email" class="lt-saas__user-email">{{ config.user.email }}</div>
          </div>
          <a v-if="config.logoutUrl" :href="config.logoutUrl" class="lt-saas__logout-btn" title="退出登录" aria-label="退出登录">
            <LtIcon name="power" :size="14" />
          </a>
        </div>
        <div class="lt-saas__user-links">
          <a :href="config.siteUrl" class="lt-saas__foot-chip">
            <LtIcon name="house" :size="12" />
            <span>主站</span>
          </a>
          <a v-if="config.accountUrl" :href="config.accountUrl" class="lt-saas__foot-chip">
            <LtIcon name="user-round" :size="12" />
            <span>个人中心</span>
          </a>
          <a v-if="config.isPlatformAdmin && config.settingsUrl" :href="config.settingsUrl" class="lt-saas__foot-chip">
            <LtIcon name="settings" :size="12" />
            <span>主题设置</span>
          </a>
        </div>
      </div>
    </aside>

    <main :key="activeWorkspaceId" class="lt-saas__main">
      <n-alert v-if="activeWorkspace?.membershipExpired && activeWorkspace.role === 'owner'" type="warning" style="margin-bottom: 16px">
        <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap">
          <span>
            会员已到期，已上线页面仍可访问。新订单平台服务费为 {{ activeWorkspace.commissionRate }}%。
            {{ config.canCreateLandings === false ? '续费后可继续新建页面。' : '当前页数上限为 ' + activeWorkspace.maxLandings + ' 页。' }}
          </span>
          <n-button v-if="config.membershipUrl" size="small" type="primary" tag="a" :href="config.membershipUrl">续费会员</n-button>
        </div>
      </n-alert>
      <n-alert v-else-if="config.canCreateLandings === false" type="warning" style="margin-bottom: 16px">
        <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap">
          <span>{{ config.accessMessage || '当前站点仅限有效会员或指定用户组创建落地页。' }}</span>
          <n-button v-if="config.membershipUrl" size="small" type="primary" tag="a" :href="config.membershipUrl">前往会员中心开通</n-button>
        </div>
      </n-alert>

      <template v-if="activeWorkspace">
        <ProjectsView
          v-if="activeTab === 'projects'"
          :workspace="activeWorkspace"
          @open-editor="openEditor"
          @create="activeTab = 'templates'"
          @leads="openLeads"
          @refresh="refreshWorkspaces"
        />
        <TemplatesView
          v-else-if="activeTab === 'templates'"
          :workspace="activeWorkspace"
          @created="openEditor"
          @back="activeTab = 'projects'"
        />
        <LeadsView
          v-else-if="activeTab === 'leads'"
          :key="leadLandingId"
          :initial-landing="leadLandingId"
          :workspace="activeWorkspace"
          @projects="activeTab = 'projects'"
        />
        <EarningsView
          v-else-if="activeTab === 'earnings'"
          :workspace="activeWorkspace"
        />
        <AnalyticsView
          v-else-if="activeTab === 'analytics'"
          :workspace="activeWorkspace"
        />
        <MediaLibraryView
          v-else-if="activeTab === 'media'"
          :workspace="activeWorkspace"
          @quota-change="onQuotaChange"
        />
        <ReviewsView
          v-else-if="activeTab === 'reviews' && config.isPlatformAdmin"
          @updated="(cnt) => (pendingReviews = cnt)"
        />
      </template>
      <div v-else class="lt-empty-box">
        <n-spin />
        <p style="margin-top: 12px">正在初始化您的落地页工作台…</p>
      </div>
    </main>
  </div>

  <!-- Global Tenant Media Picker Modal -->
  <TenantMediaModal
    v-if="activeWorkspace"
    :key="activeWorkspace.id"
    ref="mediaModal"
    :workspace-id="activeWorkspace.id"
    @quota-change="onQuotaChange"
  />
</template>
