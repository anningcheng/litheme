<script setup lang="ts">
/**
 * Litheme Studio — 可视化页面搭建视图
 *
 * 极简蓝白工作台：
 *  - 宽裕的 56px 无边框分组顶栏（避免层层嵌套的盒中盒视觉杂乱）
 *  - Litheme 标志 + 简洁页面标题 + 语义明确的主要操作
 *  - 可滑出的左侧抽屉（模块库 / 区块预设 / 页面大纲）
 *  - 可滑出的右侧抽屉（模块属性面板 / 页面设置）
 *  - 零刷新的干净预览、0ms 移动/删除、增量插入子树
 */
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { NButton, NTabs, NTab, NTooltip, NDivider, useMessage } from 'naive-ui'
import ToolButton from './ToolButton.vue'
import CanvasToolbarTooltip from './CanvasToolbarTooltip.vue'
import CommandPalette from './CommandPalette.vue'
import StudioDrawer from './StudioDrawer.vue'
import AddPanel from './AddPanel.vue'
import OutlinePanel from './OutlinePanel.vue'
import InspectorPanel from './InspectorPanel.vue'
import PageSettingsDrawer from './PageSettingsDrawer.vue'
import ChromePanel from './ChromePanel.vue'
import TokensDrawer from './TokensDrawer.vue'
import LandingChromeDrawer from './LandingChromeDrawer.vue'
import AiAssistantDrawer from './AiAssistantDrawer.vue'
import AbTestDrawer from './AbTestDrawer.vue'
import LtIcon from '@/components/LtIcon.vue'
import { childrenOf, cleanForApi } from '@/lib/tree'
import { saasApi, setActiveWorkspaceId } from '@/services/api'
import { useBuilderStore } from '@/stores/builder'
import { useSettingsStore } from '@/stores/settings'
import { usePreviewBridge } from '@/composables/usePreviewBridge'
import { useCanvasDrag } from '@/composables/useCanvasDrag'
import type { ChromeArea, ModuleDefinition, ModuleNode, PageSettings, SaasAbVariantRow, SaasLanding, SectionPreset } from '@/types'
import '@/styles/builder/index.css'

const props = defineProps<{
  pageId?: number
  previewUrl?: string
  mode?: 'site' | 'landing'
  workspaceId?: number
  landing?: SaasLanding
}>()
const emit = defineEmits<{
  exit: []
  published: []
  'landing-updated': [landing: SaasLanding]
  'switch-variant': [payload: { wpPostId: number; previewUrl: string }]
}>()

const HistoryModal = defineAsyncComponent(() => import('./HistoryModal.vue'))
const ImportExportModal = defineAsyncComponent(() => import('./ImportExportModal.vue'))

const config = window.LithemeStudio!
const resolvedPageId = computed(() => props.pageId || config.pageId)
const resolvedPreviewUrl = computed(() => props.previewUrl || config.previewUrl)
const editorMode = computed<'site' | 'landing'>(() => props.mode || config.mode || 'site')
const isLandingMode = computed(() => editorMode.value === 'landing')
const logoUrl = config.logoUrl || ''
const brandUrl = config.brandUrl || 'https://litheme.cn'

const store = useBuilderStore()
const message = useMessage()

const iframe = ref<HTMLIFrameElement | null>(null)
const ghostEl = ref<HTMLElement | null>(null)

const loading = ref(true)
const loadError = ref('')
const device = computed({get:()=>store.device,set:value=>{store.device=value}})
const leftDock = ref<'none' | 'add' | 'outline'>('none')
const cleanPreview = ref(false)
const showPageSettings = ref(false)
const showTokensDrawer = ref(false)
const showLandingChrome = ref(false)
const showAiDrawer = ref(false)
const showAbDrawer = ref(false)
const activeLanding = ref<SaasLanding | null>(props.landing || null)
const chromeArea = ref<ChromeArea | null>(null)
const settingsStore = useSettingsStore()
const showHistory = ref(false)
const showImportExport = ref(false)
const insertAfterNodeId = ref<string | null>(null)

const bridge = usePreviewBridge(iframe, store, {
  onInsertAfter(nodeId: string) {
    if (cleanPreview.value) setCleanPreviewMode(false)
    if (store.selectedId) store.selectNode(null)
    insertAfterNodeId.value = nodeId
    leftDock.value = 'add'
  },
  onEditChrome: (area) => openChrome(area),
})
const { ready, previewing, publishing } = bridge

const insertAfterLabel = computed(() => {
  if (!insertAfterNodeId.value) return ''
  const loc = store.findNodeLocation(insertAfterNodeId.value)
  if (!loc) return ''
  const node = store.modules.length ? (store.selectedId === insertAfterNodeId.value ? store.selectedNode : null) : null
  if (node) {
    const def = store.schema.find((d) => d.id === node.type)
    return def?.label || node.type
  }
  // 遍历树以查找节点类型的标签
  const findType = (list: ModuleNode[]): string => {
    for (const item of list) {
      if (item.id === insertAfterNodeId.value) {
        return store.schema.find((d) => d.id === item.type)?.label || item.type
      }
      const s = item.settings || {}
      if (Array.isArray(s.modules)) {
        const hit = findType(s.modules)
        if (hit) return hit
      }
      if (Array.isArray(s.grids)) {
        for (const col of s.grids) {
          if (Array.isArray(col)) {
            const hit = findType(col)
            if (hit) return hit
          }
        }
      }
      if (Array.isArray(s.tabs)) {
        for (const panel of s.tabs) {
          if (Array.isArray(panel)) {
            const hit = findType(panel)
            if (hit) return hit
          }
        }
      }
    }
    return ''
  }
  return findType(store.modules)
})

const displayPageTitle = computed(() => {
  const raw = (store.pageSettings.title || '').trim()
  if (!raw) return ''
  const cleaned = raw.replace(/^Litheme\s*[·•\-—]\s*/i, '').trim()
  return cleaned || raw
})

const currentVariantBadge = computed(() => {
  const variants = activeLanding.value?.variants || []
  if (variants.length <= 1) return ''
  const cur = variants.find((v) => v.wpPostId === resolvedPageId.value)
  return cur ? `${cur.locale} · 变体 ${cur.variantKey}` : ''
})

const savedDefinitions = computed<ModuleDefinition[]>(() =>
  store.savedModules.map((saved) => ({
    id: 'saved:' + saved.id,
    label: saved.label,
    group: 'saved',
    groupLabel: '我的模块',
    icon: saved.icon || 'bookmark',
    description: '',
    isContainer: false,
    fields: {},
    defaults: saved.settings,
    source: 'saved',
    canDelete: saved.canDelete,
  })),
)

const allDefinitions = computed<ModuleDefinition[]>(() => [...savedDefinitions.value, ...store.schema])

function resolveInsertTarget(): { target?: { parentId: string; slot: string }; index?: number } {
  if (!insertAfterNodeId.value) return {}
  const loc = store.findNodeLocation(insertAfterNodeId.value)
  if (!loc) return {}
  return {
    target: { parentId: loc.parentId, slot: loc.slot },
    index: loc.index + 1,
  }
}

async function addByType(type: string, target?: { parentId: string; slot: string }, index?: number): Promise<void> {
  if (type.startsWith('saved:')) {
    const id = store.addSavedModule(type.slice(6), target, index)
    if (!id) {
      message.error('未能添加已保存模块，请重试。')
      return
    }
    await bridge.insertAndPreviewNode(id)
    return
  }
  await bridge.addModule(type, target, index)
}

const canvasDrag = useCanvasDrag({
  iframe,
  ghostEl,
  ready,
  loading,
  async onDrop(def, target) {
    insertAfterNodeId.value = null
    leftDock.value = 'none'
    await addByType(def.id, { parentId: target.parentId, slot: target.slot }, target.index)
  },
  iconOf: (type) => store.schema.find((def) => def.id === type)?.icon || 'box',
  onMove: (nodeId, target) => bridge.relocateNode(nodeId, target),
})

async function load(): Promise<void> {
  loading.value = true
  loadError.value = ''
  if (isLandingMode.value && props.workspaceId) {
    setActiveWorkspaceId(props.workspaceId)
  }
  try {
    const payload = await bridge.loadBuilder(resolvedPageId.value)
    if (payload.landing) activeLanding.value = payload.landing
    store.hydrate(payload)
    readDraft()
  } catch (error) {
    loadError.value = (error as Error).message || '页面加载失败，请稍后重试。'
  } finally {
    loading.value = false
  }
}

function toggleLeftDock(target: 'add' | 'outline'): void {
  if (cleanPreview.value) setCleanPreviewMode(false)
  if (leftDock.value === target) {
    leftDock.value = 'none'
    insertAfterNodeId.value = null
  } else {
    leftDock.value = target
    if (target !== 'add') insertAfterNodeId.value = null
  }
  if (leftDock.value === 'add' && store.selectedId) {
    store.selectNode(null)
  }
}

function closeLeftDock(): void {
  leftDock.value = 'none'
  insertAfterNodeId.value = null
}

function closeAllRightDrawers(): void {
  showPageSettings.value = false
  showTokensDrawer.value = false
  showLandingChrome.value = false
  showAiDrawer.value = false
  showAbDrawer.value = false
  chromeArea.value = null
}

function openAbDrawer(): void {
  if (cleanPreview.value) setCleanPreviewMode(false)
  const next = !showAbDrawer.value
  closeAllRightDrawers()
  if (next) store.selectNode(null)
  showAbDrawer.value = next
}

function onSwitchVariant(v: SaasAbVariantRow): void {
  if (!canLeaveLanding()) return
  showAbDrawer.value = false
  emit('switch-variant', { wpPostId: v.wpPostId, previewUrl: v.previewUrl })
}

function openAiDrawer(): void {
  if (cleanPreview.value) setCleanPreviewMode(false)
  const next = !showAiDrawer.value
  closeAllRightDrawers()
  showAiDrawer.value = next
}

async function onAiGenerated(payload: { modules: ModuleNode[]; tokens: Record<string, any>; chrome: Record<string, any>; title: string }): Promise<void> {
  await bridge.importContent(payload.modules, 'replace')
  store.updatePageSettings({ title: payload.title })
  if (activeLanding.value && props.workspaceId) {
    try {
      const res = await saasApi.updateLanding(props.workspaceId, activeLanding.value.id, {
        name: payload.title,
        tokens: payload.tokens,
        chrome: payload.chrome,
      })
      onLandingMetaSaved(res.item, true)
    } catch {}
  }
}

async function onAiRewritten(node: ModuleNode): Promise<void> {
  store.beginEdit()
  const cur = store.selectedNode
  if (cur && cur.id === node.id) {
    cur.settings = node.settings
    store.finishEdit(true)
    await bridge.runPreview(node.id).catch(() => {})
  }
}

async function onAiTokens(payload: { tokens: Record<string, any>; css: string }): Promise<void> {
  previewLandingTokens({ css: payload.css, colorMode: String(payload.tokens.colorMode || 'light') })
  if (activeLanding.value && props.workspaceId) {
    try {
      const res = await saasApi.updateLanding(props.workspaceId, activeLanding.value.id, { tokens: payload.tokens })
      onLandingMetaSaved(res.item, false)
    } catch {}
  }
}

function openTokensDrawer(): void {
  if (cleanPreview.value) setCleanPreviewMode(false)
  const next = !showTokensDrawer.value
  closeAllRightDrawers()
  if (next) store.selectNode(null)
  showTokensDrawer.value = next
}

function openLandingChromeDrawer(): void {
  if (cleanPreview.value) setCleanPreviewMode(false)
  const next = !showLandingChrome.value
  closeAllRightDrawers()
  if (next) store.selectNode(null)
  showLandingChrome.value = next
}

function previewLandingTokens(payload: { css: string; colorMode: string }): void {
  iframe.value?.contentWindow?.postMessage(
    { type: 'lt:landing-tokens', css: payload.css, colorMode: payload.colorMode },
    window.location.origin,
  )
}

function onLandingMetaSaved(updated: SaasLanding, reloadIframe = false): void {
  activeLanding.value = updated
  emit('landing-updated', updated)
  if (reloadIframe && iframe.value) {
    const base = resolvedPreviewUrl.value
    iframe.value.src = base + (base.includes('?') ? '&' : '?') + '_t=' + Date.now()
  }
}

function openChrome(area: ChromeArea, scroll = false): void {
  if (isLandingMode.value) {
    openLandingChromeDrawer()
    return
  }
  if (!config.canEditTheme) {
    message.info('页眉页脚属于全站设置，当前账号没有修改权限。')
    return
  }
  if (cleanPreview.value) setCleanPreviewMode(false)
  if (store.selectedId) store.selectNode(null)
  closeAllRightDrawers()
  chromeArea.value = area
  if (scroll) bridge.highlightChrome(area, true)
}
watch(chromeArea, (area) => bridge.highlightChrome(area))

function togglePageSettings(): void {
  if (cleanPreview.value) setCleanPreviewMode(false)
  const next = !showPageSettings.value
  closeAllRightDrawers()
  if (next && store.selectedId) {
    store.selectNode(null)
  }
  showPageSettings.value = next
}

function setCleanPreviewMode(next: boolean): void {
  cleanPreview.value = next
  if (next) {
    closeLeftDock()
    closeAllRightDrawers()
    if (store.selectedId) store.selectNode(null)
  }
  bridge.setCleanPreview(next)
}

watch(
  () => store.selectedId,
  (id) => {
    if (id) {
      if (leftDock.value === 'add') closeLeftDock()
      if (showPageSettings.value || showTokensDrawer.value || showLandingChrome.value || showAbDrawer.value || chromeArea.value) {
        showPageSettings.value = false
        showTokensDrawer.value = false
        showLandingChrome.value = false
        showAbDrawer.value = false
        chromeArea.value = null
      }
    }
    bridge.focusNodeInCanvas(id, false)
  },
)

watch(ready, (isReady) => {
  if (isReady && cleanPreview.value) {
    bridge.setCleanPreview(true)
  }
})

async function onAddFromClick(type: string): Promise<void> {
  if (canvasDrag.suppressClick.value) return
  const { target, index } = resolveInsertTarget()
  insertAfterNodeId.value = null
  await addByType(type, target, index)
  leftDock.value = 'none'
}

async function onInsertPreset(preset: SectionPreset): Promise<void> {
  const { target, index } = resolveInsertTarget()
  insertAfterNodeId.value = null
  const id = store.insertPreset(preset.nodes, preset.name, target, index)
  if (!id) return
  leftDock.value = 'none'
  if (preset.nodes.length === 1) {
    await bridge.insertAndPreviewNode(id)
  } else {
    await bridge.runPreview(null, id).catch(() => {})
  }
  message.success(`已插入区块模板：${preset.name}`, { duration: 1800 })
}

function onOutlineSelect(nodeId: string): void {
  store.selectNode(nodeId)
  bridge.focusNodeInCanvas(nodeId, true)
}

async function onDeleteSaved(savedId: string): Promise<void> {
  try {
    const ok = await store.deleteSavedModule(savedId)
    if (ok) message.success('已移除该模块', { duration: 1800 })
  } catch (error) {
    message.error((error as Error).message || '移除失败，请重试。')
  }
}

async function onRestoreHistory(modules: ModuleNode[], rev: number): Promise<void> {
  store.restoreHistoryModules(modules, rev)
  try { await bridge.runPreview(null) } catch { return }
  message.success(`已回滚画布至历史版本 v${rev}（未发布前可用 Ctrl+Z 撤销）`, { duration: 2600 })
}

async function applyImport(nodes:ModuleNode[],mode:'append'|'replace') {
  await bridge.importContent(nodes,mode)
  closeLeftDock()
  showPageSettings.value=false
  if(cleanPreview.value) setCleanPreviewMode(false)
}

function onPageSettingsSave(next: Partial<PageSettings>): void {
  store.updatePageSettings(next)
  showPageSettings.value = false
  message.success('页面设置已应用，发布页面后生效。', { duration: 1800 })
}

const confirmLanding = ref(false)
const publishedUrl = ref('')
const reviewSubmittedMsg = ref('')
const reviewRequired = computed(() => isLandingMode.value && !!config.reviewRequired)
const toolsOpen = ref(false)
const publicationNotes = computed(() => {
  const chrome = activeLanding.value?.chrome
  const anchors = new Set<string>()
  const links = new Set<string>()
  const warnings: string[] = []
  let forms = 0
  function visit(node: ModuleNode) {
    const settings = node.settings
    if (settings.anchor) anchors.add(settings.anchor)
    if (node.type === 'lead-form' || node.type === 'waitlist-referral') forms++
    if (node.type === 'button-group' || node.type === 'pricing') {
      for (const item of settings.items || []) {
        if (!item.link?.url) warnings.push(`按钮「${item.button || item.title}」未设置链接。`)
        else links.add(item.link.url)
      }
    }
    childrenOf(node).forEach(visit)
  }
  store.modules.forEach(visit)
  if (chrome?.headerMode === 'minimal' && chrome.ctaLabel) links.add(chrome.ctaUrl || '#')
  if (chrome?.stickyCtaEnabled) links.add(chrome.stickyCtaUrl || '#contact')
  for (const url of links) {
    if (url.startsWith('#') && !anchors.has(url.slice(1))) warnings.push(`未找到「${url}」对应的页面锚点。`)
  }
  return { forms, warnings }
})

function onPublish(): void {
  if (!isLandingMode.value) {
    void publishPage()
    return
  }
  if (draft.value) {
    message.warning('请先恢复或放弃上方的暂存草稿，再发布页面。')
    return
  }
  if (!store.modules.length) {
    message.warning('请先添加页面内容。')
    if (leftDock.value !== 'add') toggleLeftDock('add')
    return
  }
  confirmLanding.value = true
}

async function publishPage(): Promise<void> {
  // 画布已显示尚未保存的页眉/页脚修改，因此发布时一并保存它们。
  if (!isLandingMode.value && settingsStore.dirty) {
    try {
      await settingsStore.save()
    } catch (error) {
      message.error('页眉页脚保存失败，页面未发布：' + (error as Error).message)
      return
    }
  }
  const result = await bridge.publish()
  if (!result) return
  if (store.dirty) saveDraft()
  else discardDraft()
  if (result.releaseError) return
  confirmLanding.value = false
  if (isLandingMode.value && result.submittedForReview) {
    reviewSubmittedMsg.value = result.reviewMessage || '页面已提交内容审核，审核通过后将自动发布上线。'
  } else if (isLandingMode.value && result.publicUrl) {
    publishedUrl.value = result.publicUrl
  }
  emit('published')
}

async function copyPublishedLink() {
  try {
    await navigator.clipboard.writeText(publishedUrl.value)
    message.success('已复制公开链接')
  } catch {
    message.info('请选中上方网址手动复制。')
  }
}

const commandOpen = ref(false)
const devices = [
  {id:'pc',label:'桌面',icon:'monitor'},
  {id:'tablet',label:'平板',icon:'tablet'},
  {id:'mobile',label:'手机',icon:'smartphone'},
]

function openCommands() {
  if (!showHistory.value && !showImportExport.value) commandOpen.value = !commandOpen.value
}
function commandAction(key: 'preview' | 'publish' | 'transfer' | 'history' | 'settings' | 'outline' | 'header' | 'footer') {
  switch (key) {
    case 'preview': setCleanPreviewMode(!cleanPreview.value); break
    case 'publish': void onPublish(); break
    case 'history': showHistory.value = true; break
    case 'transfer': showImportExport.value = true; break
    case 'settings': if (!showPageSettings.value) togglePageSettings(); break
    case 'header': case 'footer': openChrome(key, true); break
    case 'outline': if (leftDock.value !== 'outline') toggleLeftDock('outline'); break
  }
}
function commandLocate(id:string) {
  if (cleanPreview.value) setCleanPreviewMode(false)
  closeLeftDock()
  onOutlineSelect(id)
}
function commandInsert(type:string) {
  if (cleanPreview.value) setCleanPreviewMode(false)
  void onAddFromClick(type)
}

function commandFromCanvas(event:MessageEvent){
  if(event.source===iframe.value?.contentWindow && event.origin===location.origin && event.data?.type==='lt:commands')openCommands()
}

const draftKey = computed(() => 'litheme:draft:' + config.userId + ':' + resolvedPageId.value)
const draft=ref<{modules:ModuleNode[];pageSettings:PageSettings;revision:number}|null>(null)
let timer:number
let storageFailed=false
function readDraft(){
  try {
    const data=JSON.parse(sessionStorage.getItem(draftKey.value)||'null')
    if(data && Array.isArray(data.modules) && data.pageSettings)draft.value=data
  } catch {message.warning('此浏览器无法读取暂存草稿')}
}
function discardDraft(){
  draft.value=null
  try {sessionStorage.removeItem(draftKey.value)} catch {storageFailed=true}
}
function saveDraft(){
  if(loading.value || loadError.value || store.pageId !== resolvedPageId.value || !store.hydrated || storageFailed || draft.value)return
  if(!store.dirty){discardDraft();return}
  try {
    sessionStorage.setItem(draftKey.value,JSON.stringify(cleanForApi({modules:store.modules,pageSettings:store.pageSettings,revision:store.baseRevision})))
  } catch {
    storageFailed=true
    message.warning('浏览器暂存空间不足，请导出页面备份。')
  }
}
function canLeaveLanding(): boolean {
  if (publishing.value) return false
  if (loading.value || loadError.value || store.pageId !== resolvedPageId.value) return true
  store.finishEdit(true)
  saveDraft()
  if (!store.dirty) return true
  if (storageFailed || draft.value) {
    return window.confirm('当前修改未能暂存。离开会丢失这些修改，确定继续？')
  }
  message.info('修改已暂存在当前标签页，再次打开此页面可恢复草稿。')
  return true
}

async function restoreDraft(){
  const data=draft.value
  if(!data || !ready.value)return
  const draftRevision = typeof data.revision === 'number' && Number.isInteger(data.revision) && data.revision > 0 ? data.revision : 0
  const isStale = draftRevision !== store.revision
  store.restoreDraft(data.modules, data.pageSettings, draftRevision)
  draft.value=null
  try {
    await bridge.runPreview(null)
  } catch {
    return
  }
  if (isStale) {
    message.warning('已恢复旧版草稿。为防止覆盖线上新版，直接发布将被版本锁拦截，请核对/导出所需内容或 Ctrl+Z 撤销恢复。', { duration: 5000 })
  }
}
function onBeforeUnload(event: BeforeUnloadEvent): void {
  saveDraft()
  if (store.dirty || settingsStore.dirty) {
    event.preventDefault()
    event.returnValue = ''
  }
}

function isTypingTarget(target: EventTarget | null): boolean {
  const el = target as HTMLElement | null
  if (!el) return false
  const tag = el.tagName ? el.tagName.toLowerCase() : ''
  return tag === 'input' || tag === 'textarea' || tag === 'select' || el.isContentEditable
}

function onKeydown(event: KeyboardEvent): void {
  const key = event.key.toLowerCase()
  if (confirmLanding.value || publishedUrl.value) {
    if ((event.ctrlKey || event.metaKey) && key === 's') event.preventDefault()
    return
  }
  if(key==='k' && (event.ctrlKey||event.metaKey)) {event.preventDefault();openCommands();return}
  if(commandOpen.value || showImportExport.value || showHistory.value || event.isComposing || event.defaultPrevented)return
  const typing = isTypingTarget(event.target)

  if (key === 'escape') {
    if (cleanPreview.value) {
      setCleanPreviewMode(false)
      return
    }
    if (showPageSettings.value || showTokensDrawer.value || showLandingChrome.value || showAiDrawer.value || showAbDrawer.value) {
      closeAllRightDrawers()
      return
    }
    if (chromeArea.value && !typing) {
      chromeArea.value = null
      return
    }
    if (leftDock.value !== 'none') {
      closeLeftDock()
      return
    }
    if (store.selectedId && !typing) store.selectNode(null)
    return
  }

  if (typing) return

  if (!event.ctrlKey && !event.metaKey && !event.altKey) {
    if (key === 'p' && !showHistory.value && !showImportExport.value) {
      event.preventDefault()
      setCleanPreviewMode(!cleanPreview.value)
      return
    }
    return
  }

  if (!(event.ctrlKey || event.metaKey)) return
  if (key === 'z') {
    event.preventDefault()
    if (event.shiftKey) void bridge.redo()
    else void bridge.undo()
  } else if (key === 'y') {
    event.preventDefault()
    void bridge.redo()
  } else if (key === 's') {
    event.preventDefault()
    if (!loading.value && ready.value && !publishing.value) void onPublish()
  } else if (key === 'd' && store.selectedId && !cleanPreview.value) {
    event.preventDefault()
    void bridge.duplicateNode(store.selectedId)
  }
}

function locateSource(e:Event) {
  const id=String((e as CustomEvent).detail)
  store.selectNode(null)
  leftDock.value='add'
  requestAnimationFrame(()=>{
    const card=document.querySelector<HTMLElement>('[data-library-id="saved:db_'+CSS.escape(id)+'"]')
    card?.scrollIntoView({block:'center'})
    card?.focus()
  })
}
onMounted(() => {
  timer=window.setInterval(saveDraft,5000)
  window.addEventListener('message',commandFromCanvas)
  window.addEventListener('lt:library',locateSource)
  document.body.classList.add('lt-builder-active')
  void load()
  window.addEventListener('keydown', onKeydown)
  window.addEventListener('beforeunload', onBeforeUnload)
})

onBeforeUnmount(() => {
  clearInterval(timer)
  window.removeEventListener('message',commandFromCanvas)
  window.removeEventListener('lt:library',locateSource)
  document.body.classList.remove('lt-builder-active')
  window.removeEventListener('keydown', onKeydown)
  window.removeEventListener('beforeunload', onBeforeUnload)
  canvasDrag.cleanup()
})
</script>

<template>
  <div class="lt-ve" :class="{ 'is-syncing': previewing, 'is-publishing': publishing, 'is-clean-preview': cleanPreview }">
    <CommandPalette v-model:show="commandOpen" :preview="cleanPreview" :busy="loading || !ready || publishing"
      @action="commandAction" @locate="commandLocate" @insert="commandInsert"/>
    <n-modal v-if="isLandingMode" :show="confirmLanding || !!publishedUrl || !!reviewSubmittedMsg" preset="card"
      :title="reviewSubmittedMsg ? '已提交内容审核' : publishedUrl ? '页面已发布' : (reviewRequired ? '确认提交上线审核' : '确认发布落地页')" style="width:min(94vw,520px)"
      :closable="!publishing" :mask-closable="false" :close-on-esc="!publishing" @update:show="confirmLanding = false; publishedUrl = ''; reviewSubmittedMsg = ''">
      <template v-if="reviewSubmittedMsg">
        <n-alert type="info" style="margin-bottom: 12px">{{ reviewSubmittedMsg }}</n-alert>
        <p>审核结果将通过站内「系统通知」发送给您。您可以在落地页项目列表随时查看审核状态。</p>
      </template>
      <template v-else-if="publishedUrl">
        <n-input readonly :value="publishedUrl" />
        <p>分享此链接后，可在工作台的「线索与通知」或「订单与收益」中查看访客提交与收款记录。</p>
      </template>
      <template v-else-if="confirmLanding">
        <strong>{{ store.pageSettings.title }}</strong>
        <p v-if="reviewRequired" style="overflow-wrap:anywhere">提交后将由 AI / 管理员进行合规审核，通过后发布到 {{ activeLanding?.publicUrl }}。</p>
        <p v-else style="overflow-wrap:anywhere">发布后访客可以访问 {{ activeLanding?.publicUrl }}</p>
        <p v-if="activeLanding && activeLanding.variants.length > 1">将一并处理此项目下所有启用的语言与 A/B 版本。</p>
        <p v-if="publicationNotes.forms">当前画布包含 {{ publicationNotes.forms }} 个留资表单。</p>
        <p v-else>
          当前画布未找到留资表单。
          <n-button text type="primary" :disabled="publishing" @click="confirmLanding = false; commandInsert('lead-form')">添加留资表单</n-button>
        </p>
        <n-alert v-if="publicationNotes.warnings.length" type="warning">
          <div v-for="(warning, i) in publicationNotes.warnings" :key="i">{{ warning }}</div>
        </n-alert>
      </template>
      <template #footer>
        <div class="lt-row-actions">
          <template v-if="reviewSubmittedMsg">
            <n-button type="primary" @click="reviewSubmittedMsg = ''">知道了</n-button>
          </template>
          <template v-else-if="publishedUrl">
            <n-button @click="publishedUrl = ''">继续编辑</n-button>
            <n-button tag="a" target="_blank" rel="noopener" :href="publishedUrl">打开页面</n-button>
            <n-button type="primary" @click="copyPublishedLink">复制链接</n-button>
          </template>
          <template v-else>
            <n-button :disabled="publishing" @click="confirmLanding = false">返回编辑</n-button>
            <n-button type="primary" :loading="publishing" @click="publishPage">{{ reviewRequired ? '确认提交审核' : '确认发布' }}</n-button>
          </template>
        </div>
      </template>
    </n-modal>
    <div v-if="draft" class="lt-draft">
      {{draft.revision===store.revision?'发现未发布的草稿':'页面版本已更新，发现旧版草稿'}}
      <n-button size="small" type="primary" :disabled="!ready" @click="restoreDraft">恢复草稿</n-button>
      <n-button size="small" @click="discardDraft">放弃</n-button>
    </div>
    <header class="lt-ve__header" :class="{ 'lt-landing-tools': isLandingMode }">
      <div class="lt-ve__left">
        <a v-if="logoUrl && !isLandingMode" :href="brandUrl" class="lt-ve__logo-link" target="_blank" rel="noopener noreferrer">
          <img :src="logoUrl" alt="Litheme" class="lt-ve__logo">
        </a>
        <ToolButton v-if="isLandingMode" icon="arrow-left" label="返回落地页工作台" :disabled="publishing" @click="canLeaveLanding() && emit('exit')"/>
        <ToolButton v-else icon="arrow-left" label="退出到页面列表" tag="a" :href="config.pagesUrl"/>
        <n-divider vertical/>
        <n-button type="primary" class="lt-ve__add-btn" aria-label="添加模块" :aria-expanded="leftDock==='add'" @click="toggleLeftDock('add')">
          <template #icon><LtIcon name="plus" :size="16"/></template><span class="lt-wide-label">添加模块</span>
        </n-button>
        <n-button :secondary="leftDock==='outline'" :quaternary="leftDock!=='outline'" class="lt-ve__outline-btn"
          :type="leftDock==='outline'?'primary':'default'" aria-label="页面大纲" @click="toggleLeftDock('outline')">
          <template #icon><LtIcon name="list-tree" :size="16"/></template><span class="lt-wide-label">大纲</span>
        </n-button>
        <ToolButton label="撤销" icon="undo" :hint="store.canUndo ? '撤销 '+store.undoLabel+' (Ctrl+Z)' : '暂无可撤销操作'"
          :disabled="!store.canUndo || previewing" @click="bridge.undo()"/>
        <ToolButton label="重做" icon="redo" :hint="store.canRedo ? '重做 '+store.redoLabel+' (Ctrl+Y)' : '暂无可重做操作'"
          :disabled="!store.canRedo || previewing" @click="bridge.redo()"/>
        <n-button v-if="displayPageTitle" quaternary class="lt-page-name" :title="store.pageSettings.title" @click="togglePageSettings">
          <span>{{displayPageTitle}}</span>
        </n-button>
        <n-button v-if="isLandingMode && currentVariantBadge" size="tiny" secondary type="info" title="切换或管理 A/B 变体与语言" @click="openAbDrawer">
          {{ currentVariantBadge }}
        </n-button>
      </div>
      <n-tabs v-model:value="device" type="segment" class="lt-ve__devices" aria-label="预览设备" size="small">
        <n-tab v-for="d in devices" :key="d.id" :name="d.id" class="lt-ve__device-btn" :aria-label="d.label">
          <LtIcon :name="d.icon" :size="15"/><span class="lt-device-name">{{d.label}}</span>
        </n-tab>
      </n-tabs>
      <div class="lt-ve__right">
        <n-tooltip placement="bottom" :delay="300">
          <template #trigger>
            <n-button tertiary class="lt-search-command" aria-label="全局搜索" @click="openCommands">
              <template #icon><LtIcon name="search" :size="16"/></template>
              <span class="lt-wide-label">搜索</span><kbd>Ctrl K</kbd>
            </n-button>
          </template>
          查找模块、定位页面内容或执行操作
        </n-tooltip>
        <template v-if="isLandingMode">
          <n-button secondary type="primary" aria-label="AI 助手" @click="openAiDrawer">
            <template #icon><LtIcon name="wand" :size="15"/></template>
            <span class="lt-wide-label">AI 助手</span>
          </n-button>
          <n-button quaternary aria-label="页面配色与字体" @click="openTokensDrawer">
            <template #icon><LtIcon name="palette" :size="16"/></template>
            <span class="lt-wide-label">外观</span>
          </n-button>
          <n-popover v-model:show="toolsOpen" trigger="click" placement="bottom-end">
            <template #trigger>
              <n-button quaternary aria-label="页面工具">更多 <LtIcon name="chevron-down" :size="14"/></n-button>
            </template>
            <div class="lt-project-menu" @click="toolsOpen = false">
              <n-button text @click="togglePageSettings">页面设置</n-button>
              <n-button text @click="openLandingChromeDrawer">页头、页脚与悬浮按钮</n-button>
              <n-button text @click="openAbDrawer">A/B 测试与多语言</n-button>
              <n-button text @click="showHistory = true">历史版本</n-button>
              <n-button text @click="showImportExport = true">导入导出</n-button>
              <n-button text tag="a" :href="activeLanding?.publicUrl" target="_blank" rel="noopener">打开已保存的页面</n-button>
            </div>
          </n-popover>
        </template>
        <template v-else>
          <n-button secondary type="primary" aria-label="AI 助手" @click="openAiDrawer">
            <template #icon><LtIcon name="wand" :size="15"/></template>
            <span class="lt-wide-label">AI 助手</span>
          </n-button>
          <ToolButton label="历史版本" icon="history" @click="showHistory=true"/>
          <n-button quaternary aria-label="导入导出" class="lt-transfer-trigger" @click="showImportExport=true">
            <template #icon><LtIcon name="download" :size="16"/></template><span class="lt-wide-label">导入导出</span>
          </n-button>
          <ToolButton label="打开前台" icon="external" tag="a" :href="store.pageSettings.permalink || config.siteUrl" target="_blank" rel="noopener"/>
          <ToolButton label="页面设置" icon="settings" :active="showPageSettings" @click="togglePageSettings"/>
        </template>
        <n-divider vertical/>
        <n-button secondary type="primary" aria-label="切换预览" @click="setCleanPreviewMode(!cleanPreview)">
          <template #icon><LtIcon name="eye" :size="16"/></template>{{cleanPreview?'返回编辑':'预览'}}
        </n-button>
        <n-button type="primary" class="lt-ve__publish" :loading="publishing" :disabled="loading || !ready || publishing" @click="onPublish">
          <template #icon><LtIcon :name="store.dirty?'upload':'check'" :size="16"/></template>
          {{ publishing ? '处理中' : (reviewRequired ? '提交审核' : '发布页面') }}
        </n-button>
      </div>
    </header>

    <div class="lt-ve__body" :class="{'has-inspector': store.selectedId || showPageSettings || showTokensDrawer || showLandingChrome || showAiDrawer || showAbDrawer || chromeArea}">
      <div
        class="lt-ve__stage"
        :class="{
          'is-tablet': device === 'tablet',
          'is-mobile': device === 'mobile',
          'is-loading': loading || !ready,
        }"
      >
        <div v-if="loading" class="lt-ve__state">
          <span class="lt-ve__spinner"></span>
          <p>正在初始化画布…</p>
        </div>
        <div v-else-if="loadError" class="lt-ve__state lt-ve__state--error">
          <p>{{ loadError }}</p>
          <n-button type="primary" @click="load">重新加载</n-button>
        </div>
        <iframe
          v-else
          ref="iframe"
          class="lt-ve__iframe"
          :src="resolvedPreviewUrl"
          title="页面可视化预览"
        ></iframe>
        <CanvasToolbarTooltip v-if="iframe && ready && !cleanPreview" :iframe="iframe" />
        <div v-if="!loading && !loadError && !ready" class="lt-ve__state lt-ve__state--soft">
          <span class="lt-ve__spinner"></span>
          <p>正在同步页面模块…</p>
        </div>
      </div>

      <StudioDrawer :show="leftDock!=='none'" placement="left" :width="344" panel-class="lt-library"
        :title="leftDock==='outline'?'页面大纲':'添加内容'" @close="closeLeftDock">
        <AddPanel
          v-if="leftDock === 'add'"
          key="add"
          :schema="allDefinitions"
          :insert-after-label="insertAfterLabel"
          @add="onAddFromClick"
          @insert-preset="onInsertPreset"
          @drag-start="canvasDrag.startDrag"
          @delete-saved="onDeleteSaved"
          @clear-insert-target="insertAfterNodeId = null"
          @close="closeLeftDock"
        />

        <OutlinePanel
          v-else-if="leftDock === 'outline'"
          key="outline"
          :modules="store.modules"
          :schema="store.schema"
          :selected-id="store.selectedId"
          :total-count="store.totalNodeCount"
          @select="onOutlineSelect"
          @move="(id, dir) => bridge.moveNode(id, dir)"
          @duplicate="(id) => bridge.duplicateNode(id)"
          @remove="(id) => bridge.deleteNode(id)"
          @chrome="(area) => openChrome(area, true)"
          @open-add="leftDock = 'add'"
          @close="closeLeftDock"
        />
      </StudioDrawer>

      <InspectorPanel
        @preview="(id) => bridge.schedulePreview(id)"
        @preview-full="(id) => bridge.runPreview(null, id)"
      />

      <ChromePanel v-if="!isLandingMode" v-model:area="chromeArea" @preview="bridge.previewChrome"/>

      <TokensDrawer
        v-if="isLandingMode && activeLanding && workspaceId"
        v-model:show="showTokensDrawer"
        :workspace-id="workspaceId"
        :landing="activeLanding"
        @preview="previewLandingTokens"
        @saved="(lp) => onLandingMetaSaved(lp, false)"
      />

      <LandingChromeDrawer
        v-if="isLandingMode && activeLanding && workspaceId"
        v-model:show="showLandingChrome"
        :workspace-id="workspaceId"
        :landing="activeLanding"
        @saved="(lp) => onLandingMetaSaved(lp, true)"
      />

      <AiAssistantDrawer
        v-if="isLandingMode ? !!(activeLanding && workspaceId) : !!resolvedPageId"
        v-model:show="showAiDrawer"
        :workspace-id="workspaceId"
        :landing="activeLanding"
        :page-id="resolvedPageId"
        :selected-node="store.selectedNode"
        @apply-generated="onAiGenerated"
        @apply-rewritten="onAiRewritten"
        @apply-tokens="onAiTokens"
        @translated="(res) => onLandingMetaSaved(res.landing, false)"
      />

      <AbTestDrawer
        v-if="isLandingMode && activeLanding && workspaceId"
        v-model:show="showAbDrawer"
        :workspace-id="workspaceId"
        :landing="activeLanding"
        :active-post-id="resolvedPageId"
        @switch-variant="onSwitchVariant"
        @landing-updated="(lp) => onLandingMetaSaved(lp, false)"
      />

      <PageSettingsDrawer
        v-model:show="showPageSettings"
        :settings="store.pageSettings"
        :page-id="store.pageId"
        :revision="store.revision"
        :node-count="store.totalNodeCount"
        :mode="editorMode"
        @save="onPageSettingsSave"
        @open-history="showHistory = true"
        @open-io="showImportExport = true"
      />
    </div>

    <HistoryModal
      v-if="showHistory"
      v-model:show="showHistory"
      :page-id="store.pageId"
      :current-revision="store.revision"
      @restore="onRestoreHistory"
    />

    <ImportExportModal
      v-if="showImportExport"
      v-model:show="showImportExport"
      :apply="applyImport"
    />

    <div ref="ghostEl" class="lt-ve__drag-ghost" aria-hidden="true">
      <img v-if="canvasDrag.ghostImage.value" :src="canvasDrag.ghostImage.value" alt="">
      <LtIcon v-else :name="canvasDrag.ghostIcon.value" :size="16" />
      <span>{{ canvasDrag.ghostLabel.value }}</span>
    </div>
  </div>
</template>
