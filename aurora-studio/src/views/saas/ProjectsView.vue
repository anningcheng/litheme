<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { NSpace, useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { saasApi } from '@/services/api'
import type { SaasLanding, SaasWorkspace } from '@/types'
import SaveTemplate from './SaveTemplate.vue'
import { localTime, useWorkspaceList } from './useWorkspaceList'

const props = defineProps<{ workspace: SaasWorkspace }>()
const emit = defineEmits<{
  'open-editor': [landing: SaasLanding]
  create: []
  leads: [landingId: number]
  refresh: []
}>()
const config = window.LithemeStudio!
const message = useMessage()
const canCreate = computed(() => config.canCreateLandings !== false)
const reviewRequired = computed(() => !!config.reviewRequired)
const canExportZip = computed(() => !!config.allowZipExport || !!config.isPlatformAdmin)
const canEdit = computed(() => !!props.workspace.role && props.workspace.role !== 'viewer')
const atLimit = computed(() => props.workspace.maxLandings >= 0 && props.workspace.landingCount >= props.workspace.maxLandings)
const statuses: Record<string, string> = {
  published: '已上线',
  scheduled: '定时待上线',
  expired: '活动已结束',
  pending_review: '待审核',
  draft: '草稿',
  rejected: '已驳回',
  paused: '已暂停',
  banned: '已下架',
}
const filterStatuses: Record<string, string> = {
  published: '已上线',
  pending_review: '待审核',
  draft: '草稿',
  rejected: '已驳回',
  paused: '已暂停',
  banned: '已下架',
}
const statusOptions = [{ label: '全部状态', value: '' }, ...Object.entries(filterStatuses).map(([value, label]) => ({ label, value }))]
const {
  items: landings, search, status, page, pageCount, total, loading, error, filtered, refresh, reset,
} = useWorkspaceList((query) => saasApi.listLandings(props.workspace.id, query))

const selected = ref<SaasLanding | null>(null)
const saveTemplateRef = ref<InstanceType<typeof SaveTemplate> | null>(null)
const menuId = ref(0)
const busy = ref(false)
const copyUrl = ref('')
const action = ref<'settings' | 'publish' | 'pause' | 'draft' | 'delete' | 'duplicate' | null>(null)
const form = reactive({
  name: '', slug: '', seoTitle: '', description: '', noindex: false, primary: '', colorMode: '',
  headerMode: '', brandName: '', ctaLabel: '', ctaUrl: '', footerMode: '', footerText: '',
  publishAt: '', expireAt: '',
})

function utcToLocalInput(utc?: string): string {
  if (!utc) return ''
  const date = new Date(utc.replace(' ', 'T') + 'Z')
  if (Number.isNaN(date.getTime())) return ''
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`
}

function localInputToUtc(local: string): string {
  const raw = local.trim()
  if (!raw) return ''
  const date = new Date(raw)
  if (Number.isNaN(date.getTime())) return ''
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${date.getUTCFullYear()}-${pad(date.getUTCMonth() + 1)}-${pad(date.getUTCDate())} ${pad(date.getUTCHours())}:${pad(date.getUTCMinutes())}:00`
}

function openSaveTemplate(item: SaasLanding) {
  menuId.value = 0
  saveTemplateRef.value?.open(item.id, item.name)
}
const actions = computed(() => ({
  settings: { title: '项目设置', button: '保存设置', hint: '' },
  publish: {
    title: reviewRequired.value ? '提交上线审核' : '发布落地页',
    button: reviewRequired.value ? '确认提交审核' : '确认发布',
    hint: reviewRequired.value
      ? '将保存的页面内容提交 AI / 人工合规审核，审核通过后自动编译上线。已上线页面审核期间仍保持旧版正常访问。'
      : '将服务器上保存的内容和设置发布到下方地址。浏览器暂存的编辑器草稿不会包含在内。',
  },
  pause: { title: '暂停访问', button: '确认暂停', hint: '访客将无法通过本站链接访问此页面或提交表单，已有线索会保留。' },
  draft: { title: '转为草稿', button: '转为草稿', hint: '本站链接将仅对空间成员可见，已有线索会保留。' },
  duplicate: { title: '复制项目', button: '创建副本', hint: '复制默认页面和外观设置，新项目会保存为草稿。' },
  delete: { title: '永久删除项目', button: '永久删除', hint: '将删除该项目和所有页面变体，无法撤销。已有线索仍可在线索列表中查看。' },
}))

function open(item: SaasLanding, next: NonNullable<typeof action.value>) {
  menuId.value = 0
  selected.value = item
  action.value = next
  if (next === 'settings') {
    Object.assign(form, {
      name: item.name, slug: item.slug, seoTitle: item.seo.title, description: item.seo.description, noindex: item.seo.noindex,
      primary: item.tokens.primary, colorMode: item.tokens.colorMode,
      headerMode: item.chrome.headerMode, brandName: item.chrome.brandName, ctaLabel: item.chrome.ctaLabel,
      ctaUrl: item.chrome.ctaUrl, footerMode: item.chrome.footerMode, footerText: item.chrome.footerText,
      publishAt: utcToLocalInput(item.publishAt), expireAt: utcToLocalInput(item.expireAt),
    })
  }
}

async function apply() {
  const item = selected.value
  const wid = props.workspace.id
  if (!item || !action.value || busy.value) return
  busy.value = true
  try {
    switch (action.value) {
      case 'settings': {
        const { headerMode, brandName, ctaLabel, ctaUrl, footerMode, footerText, primary, colorMode } = form
        if (!form.name.trim() || !form.slug.trim()) {
          message.warning('请填写项目名称和访问路径')
          return
        }
        const publishAtUtc = localInputToUtc(form.publishAt)
        const expireAtUtc = localInputToUtc(form.expireAt)
        if (publishAtUtc && expireAtUtc && expireAtUtc <= publishAtUtc) {
          message.warning('定时下线时间必须晚于定时上线时间')
          return
        }
        await saasApi.updateLanding(wid, item.id, {
          name: form.name.trim(), slug: form.slug.trim(),
          publishAt: publishAtUtc, expireAt: expireAtUtc,
          seo: { ...item.seo, title: form.seoTitle.trim() || form.name.trim(), description: form.description.trim(), noindex: form.noindex },
          chrome: { headerMode, brandName, ctaLabel, ctaUrl, footerMode, footerText }, tokens: { primary, colorMode },
        })
        message.success(item.status === 'published' ? '设置已保存。请重新发布以更新线上页面内容。' : '设置已保存')
        break
      }
      case 'publish': {
        const res = await saasApi.publishRelease(wid, item.id)
        if (res.item?.submittedForReview) {
          message.info(res.item.reviewMessage || '已提交内容审核，审核通过后将自动上线。')
        } else {
          message.success(res.item?.reviewMessage || `已发布版本 v${res.item.versionNo}`)
        }
        break
      }
      case 'draft':
      case 'pause':
        await saasApi.updateLanding(wid, item.id, { status: action.value === 'draft' ? 'draft' : 'paused' })
        message.success(action.value === 'draft' ? '已转为草稿' : '已暂停访问')
        break
      case 'duplicate':
        await saasApi.duplicateLanding(wid, item.id)
        reset()
        page.value = 1
        emit('refresh')
        message.success('已创建副本')
        break
      case 'delete':
        await saasApi.deleteLanding(wid, item.id)
        emit('refresh')
        message.success('项目已删除')
    }
    action.value = null
    refresh()
  } catch (e) {
    message.error((e as Error).message)
  } finally {
    busy.value = false
  }
}

async function copyLink(url: string) {
  try {
    await navigator.clipboard.writeText(url)
    message.success('已复制公开链接')
  } catch {
    copyUrl.value = url
  }
}
</script>

<template>
  <div>
    <div class="lt-saas__head">
      <div>
        <h1 class="lt-saas__title">落地页项目</h1>
        <p class="lt-saas__subtitle">
          {{ workspace.name }} · 已创建 {{ workspace.landingCount }} 个项目{{ workspace.maxLandings < 0 ? '，数量不限' : '，上限 ' + workspace.maxLandings + ' 个' }}
        </p>
      </div>
      <n-button v-if="canEdit && canCreate" type="primary" :disabled="atLimit" @click="emit('create')">
        <template #icon><LtIcon name="plus" :size="16" /></template>
        {{ atLimit ? '项目数量已达上限' : '新建落地页' }}
      </n-button>
      <n-button v-else-if="canEdit && config.membershipUrl" type="primary" tag="a" :href="config.membershipUrl">
        开通会员后创建
      </n-button>
    </div>

    <div class="lt-saas__toolbar">
      <n-input v-model:value="search" clearable placeholder="搜索名称或路径" class="lt-list-search" @keyup.enter="refresh">
        <template #prefix><LtIcon name="search" :size="15" /></template>
      </n-input>
      <n-select v-model:value="status" :options="statusOptions" style="width: 128px" />
      <n-button secondary :disabled="loading" @click="refresh(); emit('refresh')">刷新</n-button>
      <n-button v-if="filtered" text type="primary" @click="reset">清空筛选</n-button>
    </div>
    <n-spin :show="loading">
      <div v-if="error" class="lt-empty-box">
        <p>{{ error }}</p><n-button @click="refresh">重新加载</n-button>
      </div>
      <div v-else-if="landings.length" class="lt-records">
        <div class="lt-project-row lt-records__head">
          <span>名称与访问链接</span><span>状态</span><span>线索</span><span>更新时间</span><span>操作</span>
        </div>
        <article v-for="item in landings" :key="item.id" class="lt-project-row">
          <div class="lt-project-title">
            <span class="lt-project-mark" :style="{ background: item.tokens.primary }"><LtIcon name="panels-top-left" :size="19" /></span>
            <div class="lt-record-name">
              <strong :title="item.name">{{ item.name }}</strong>
              <a v-if="item.status === 'published'" :href="item.publicUrl" :title="item.publicUrl" target="_blank" rel="noopener">{{ item.publicUrl }}</a>
              <small v-else-if="item.reviewNote && (item.status === 'rejected' || item.reviewStatus === 'rejected')" style="color: #be123c">驳回原因：{{ item.reviewNote }}</small>
              <small v-else-if="item.reviewStatus === 'pending'" style="color: #b45309">审核中 · {{ item.slug }}</small>
              <small v-else>{{ item.defaultLocale }} · {{ item.slug }}</small>
            </div>
          </div>
          <span class="lt-state" :class="'is-' + (item.availability || item.status)">{{ statuses[item.availability || item.status] || item.status }}</span>
          <button type="button" class="lt-project-leads" @click="emit('leads', item.id)">
            <span>{{ item.leadCount }} 条</span>
            <small v-if="item.newLeadCount">{{ item.newLeadCount }} 条待跟进</small>
          </button>
          <time class="lt-record-time">{{ localTime(item.updatedAt) }}</time>
          <div class="lt-row-actions">
            <n-button v-if="canEdit && item.status !== 'banned'" size="small" type="primary" secondary @click="emit('open-editor', item)">编辑</n-button>
            <n-button v-if="item.status === 'published'" size="small" @click="copyLink(item.publicUrl)">复制链接</n-button>
            <n-button v-else-if="item.status !== 'banned'" size="small" tag="a" :href="item.publicUrl" target="_blank" rel="noopener">预览</n-button>
            <n-popover v-if="canEdit && item.status !== 'banned'" trigger="click" placement="bottom-end" :show="menuId === item.id"
              @update:show="(show: boolean) => menuId = show ? item.id : 0">
              <template #trigger>
                <n-button size="small" aria-label="更多操作" title="更多操作">
                  <span aria-hidden="true">•••</span>
                </n-button>
              </template>
              <div class="lt-project-menu">
                <n-button text @click="open(item, 'settings')">项目设置</n-button>
                <n-button text @click="open(item, 'publish')">{{ reviewRequired ? '提交审核' : (item.status === 'published' ? '重新发布' : '发布页面') }}</n-button>
                <n-button v-if="item.status === 'published'" text @click="open(item, 'pause')">暂停访问</n-button>
                <n-button v-if="item.status !== 'draft'" text @click="open(item, 'draft')">转为草稿</n-button>
                <n-button v-if="canCreate" text :disabled="atLimit" @click="open(item, 'duplicate')">复制项目</n-button>
                <n-button v-if="config.isPlatformAdmin" text @click="openSaveTemplate(item)">存为全站模板</n-button>
                <n-button v-if="canExportZip" text tag="a" :href="saasApi.exportZipUrl(workspace.id, item.id)" @click="menuId = 0">导出 ZIP</n-button>
                <n-button text type="error" @click="open(item, 'delete')">删除项目</n-button>
              </div>
            </n-popover>
          </div>
        </article>
      </div>
      <div v-else-if="!loading" class="lt-empty-box">
        <h3>{{ filtered ? '没有符合条件的项目' : '还没有落地页' }}</h3>
        <n-button v-if="filtered" @click="reset">清空筛选</n-button>
        <template v-else-if="canEdit && !atLimit">
          <p>选择预约、报名或询盘模板，预览表单和页面，确认后再创建。</p>
          <n-button type="primary" @click="emit('create')">选择模板或空白画布</n-button>
        </template>
        <p v-else-if="!canEdit">你有查看权限，空间编辑者可以创建项目。</p>
      </div>
      <div v-else class="lt-list-loading"></div>
    </n-spin>
    <div v-if="!error && (filtered || pageCount > 1)" class="lt-pager">
      <span>共 {{ total }} 个项目</span>
      <template v-if="pageCount > 1">
        <n-button size="small" :disabled="page === 1 || loading" @click="page--">上一页</n-button>
        <span>{{ page }} / {{ pageCount }}</span>
        <n-button size="small" :disabled="page >= pageCount || loading" @click="page++">下一页</n-button>
      </template>
    </div>

    <n-modal :show="!!copyUrl" preset="card" title="请选择并复制公开链接" style="width:min(92vw,480px)" @update:show="copyUrl = ''">
      <n-input readonly :value="copyUrl" />
    </n-modal>
    <n-modal :show="!!action" preset="card" :title="action ? actions[action].title : ''" :closable="!busy" :mask-closable="false"
      :close-on-esc="!busy" style="width:min(94vw,560px)" @update:show="action = null">
      <template v-if="action && selected">
        <n-form v-if="action === 'settings'" label-placement="top" @submit.prevent="apply">
          <n-form-item label="项目名称"><n-input v-model:value="form.name" :maxlength="160" /></n-form-item>
          <n-form-item label="访问路径"><n-input v-model:value="form.slug" :maxlength="80" /></n-form-item>
          <n-alert v-if="form.slug !== selected.slug" type="warning" style="margin-bottom:16px">保存后原链接将失效，请同步更新已分享的链接。</n-alert>
          <n-form-item label="搜索结果标题"><n-input v-model:value="form.seoTitle" :maxlength="120" /></n-form-item>
          <n-form-item label="页面描述"><n-input v-model:value="form.description" type="textarea" :rows="2" :maxlength="300" /></n-form-item>
          <n-checkbox v-model:checked="form.noindex">建议搜索引擎不收录此页面</n-checkbox>
          <div class="lt-settings-grid" style="margin-top: 14px">
            <n-form-item label="定时上线时间（留空立即生效）">
              <input v-model="form.publishAt" type="datetime-local" class="n-input__input-el" style="width:100%;height:34px;padding:0 10px;border:1px solid #d1d5db;border-radius:6px">
            </n-form-item>
            <n-form-item label="定时下线时间（到期显示活动已结束）">
              <input v-model="form.expireAt" type="datetime-local" class="n-input__input-el" style="width:100%;height:34px;padding:0 10px;border:1px solid #d1d5db;border-radius:6px">
            </n-form-item>
          </div>
          <details class="lt-settings-extra">
            <summary>页面外观与页头页脚</summary>
            <div class="lt-settings-grid">
              <n-form-item label="品牌主色"><n-color-picker v-model:value="form.primary" :show-alpha="false" /></n-form-item>
              <n-form-item label="显示模式"><n-select v-model:value="form.colorMode" :options="[{label:'浅色',value:'light'},{label:'深色',value:'dark'},{label:'跟随系统',value:'auto'}]" /></n-form-item>
              <n-form-item label="页头"><n-select v-model:value="form.headerMode" :options="[{label:'不显示',value:'none'},{label:'品牌与按钮',value:'minimal'}]" /></n-form-item>
              <n-form-item label="页脚"><n-select v-model:value="form.footerMode" :options="[{label:'不显示',value:'none'},{label:'简洁页脚',value:'minimal'}]" /></n-form-item>
            </div>
            <template v-if="form.headerMode === 'minimal'">
              <n-form-item label="品牌名称"><n-input v-model:value="form.brandName" :maxlength="80" /></n-form-item>
              <n-form-item label="页头按钮文字"><n-input v-model:value="form.ctaLabel" :maxlength="40" /></n-form-item>
              <n-form-item label="页头按钮链接"><n-input v-model:value="form.ctaUrl" placeholder="#contact 或 https://..." /></n-form-item>
            </template>
            <n-form-item v-if="form.footerMode === 'minimal'" label="页脚文字"><n-input v-model:value="form.footerText" :maxlength="160" /></n-form-item>
          </details>
          <p v-if="selected.status === 'published'">路径修改立即生效。页面内容和外观需要重新发布。</p>
        </n-form>
        <div v-else style="overflow-wrap:anywhere">
          <strong>{{ selected.name }}</strong>
          <p>{{ actions[action].hint }}</p>
          <span v-if="action === 'publish'">{{ selected.publicUrl }}</span>
        </div>
      </template>
      <template #footer>
        <n-space v-if="action" justify="end">
          <n-button :disabled="busy" @click="action = null">取消</n-button>
          <n-button :type="action === 'delete' ? 'error' : 'primary'" :loading="busy" @click="apply">{{ actions[action].button }}</n-button>
        </n-space>
      </template>
    </n-modal>
    <SaveTemplate v-if="config.isPlatformAdmin" ref="saveTemplateRef" :trigger="false" />
  </div>
</template>
