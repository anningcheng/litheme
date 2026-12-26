<script setup lang="ts">
/**
 * Litheme Studio — Right Module Inspector Drawer
 *
 * Upgraded with:
 *  - Element short ID badge
 *  - Style quick-action bar (copy style / paste style / batch sync same-type / export JSON)
 *  - Live cross-tab field search for fast editing on complex modules
 *  - Debounced single-subtree preview refresh (120ms)
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { NButton, NTabs, NTab, NInput, NEmpty, NCollapse, NCollapseItem, NPopconfirm, useMessage } from 'naive-ui'
import StudioDrawer from './StudioDrawer.vue'
import ToolButton from './ToolButton.vue'
import SchemaForm from '@/schema/SchemaForm.vue'
import LtIcon from '@/components/LtIcon.vue'
import { useBuilderStore } from '@/stores/builder'
import { cleanForApi, cloneJson } from '@/lib/tree'
import type { FieldSchema } from '@/types'

const emit = defineEmits<{
  preview: [nodeId: string]
  'preview-full': [focusNodeId?: string | null]
}>()

const store = useBuilderStore()
const message = useMessage()

const activeTab = ref(0)
const fieldQuery = ref('')
const bodyEl = ref<HTMLElement | null>(null)
let lastSelectedId: string | null = null
let lastSnapshot = ''
let diffTimer: ReturnType<typeof setTimeout> | undefined

function clearDiffTimer(): void {
  if (diffTimer) {
    clearTimeout(diffTimer)
    diffTimer = undefined
  }
}

onBeforeUnmount(clearDiffTimer)

const tabs = computed(() => {
  const def = store.selectedDef
  if (!def) return []
  if (Array.isArray(def.tabs) && def.tabs.length) return def.tabs
  return [{ name: '常规设置', fields: def.fields }]
})

const currentTab = computed(() => {
  if (!tabs.value.length) return null
  return tabs.value[Math.min(activeTab.value, tabs.value.length - 1)]
})

const trimmedFieldQuery = computed(() => fieldQuery.value.trim().toLowerCase())

const filteredAllFields = computed<Record<string, FieldSchema>>(() => {
  const q = trimmedFieldQuery.value
  if (!q) return {}
  const out: Record<string, FieldSchema> = {}
  for (const tab of tabs.value) {
    for (const [key, field] of Object.entries(tab.fields || {})) {
      const hay = `${field.label || ''} ${field.description || ''} ${key}`.toLowerCase()
      if (hay.includes(q)) out[key] = field
    }
  }
  return out
})

const filteredMatchCount = computed(() => Object.keys(filteredAllFields.value).length)

const canPasteStyle = computed(() => !!store.styleClipboard)

watch(
  () => store.selectedId,
  (id) => {
    clearDiffTimer()
    activeTab.value = 0
    fieldQuery.value = ''
    lastSelectedId = id
    const node = store.selectedNode
    lastSnapshot = node ? JSON.stringify(cleanForApi(node.settings)) : ''
    if (bodyEl.value) bodyEl.value.scrollTop = 0
  },
  { immediate: true },
)

watch(activeTab, () => {
  if (bodyEl.value) bodyEl.value.scrollTop = 0
})

// Coalesce rapid keystroke diffs before running deep JSON comparison so typing
// in large multi-item modules stays smooth at 60fps.
watch(
  () => store.selectedNode?.settings,
  () => {
    const node = store.selectedNode
    if (!node) return
    if (node.id !== lastSelectedId) {
      clearDiffTimer()
      lastSelectedId = node.id
      lastSnapshot = JSON.stringify(cleanForApi(node.settings))
      return
    }
    const targetId = node.id
    clearDiffTimer()
    diffTimer = setTimeout(() => {
      diffTimer = undefined
      const active = store.selectedNode
      if (!active || active.id !== targetId) return
      store.normalizeSelectedStructure()
      const current = JSON.stringify(cleanForApi(active.settings))
      if (current === lastSnapshot) return
      lastSnapshot = current
      emit('preview', active.id)
    }, 65)
  },
  { deep: true, flush: 'post' },
)

function onCopyStyle(): void {
  const node = store.selectedNode
  if (!node) return
  const count = store.copyNodeStyles(node.id)
  if (count > 0) {
    message.success(`已复制「${store.selectedDef?.label}」的 ${count} 项风格样式`, { duration: 1800 })
  } else {
    message.info('该模块暂无可复制的风格样式项')
  }
}

function onPasteStyle(): void {
  const node = store.selectedNode
  if (!node) return
  const count = store.pasteNodeStyles(node.id)
  if (count > 0) {
    lastSnapshot = JSON.stringify(cleanForApi(node.settings))
    emit('preview', node.id)
    message.success(`已粘贴 ${count} 项样式配置`, { duration: 1800 })
  } else {
    message.warning('剪贴板中的样式与当前模块不兼容')
  }
}

function onBatchSameType(): void {
  const node = store.selectedNode
  if (!node) return
  const updated = store.batchApplyStylesToSameType(node.id)
  if (updated > 0) {
    emit('preview-full', node.id)
    message.success(`已将当前样式批量同步到本页其余 ${updated} 个「${store.selectedDef?.label}」模块`, { duration: 2400 })
  } else {
    message.info(`当前页面没有其他「${store.selectedDef?.label}」模块可同步`)
  }
}

async function onCopyNodeJson(): Promise<void> {
  const node = store.selectedNode
  if (!node) return
  const json = store.exportNodeJson(node.id)
  if (!json) return
  try {
    await navigator.clipboard.writeText(json)
    message.success('已复制该模块 JSON 到剪贴板', { duration: 1800 })
  } catch {
    message.warning('剪贴板不可用，请使用顶部「导入/导出」工具')
  }
}

const groups = computed(()=>{
  const out:Record<string,Record<string,FieldSchema>>={}
  for(const [key,field] of Object.entries(currentTab.value?.fields || {})) {
    const group = field.section || '设置'
    out[group] ||= {}
    out[group][key] = field
  }
  return out
})
function resetStyles() {
  if(!store.selectedNode || !store.selectedDef) return
  store.beginEdit()
  for(const key of Object.keys(tabs.value[1]?.fields || {})) {
    store.selectedNode.settings[key] = cloneJson(store.selectedDef.defaults[key])
  }
  store.normalizeSelectedStructure()
}
function close(): void {
  store.selectNode(null)
}
</script>

<template>
  <StudioDrawer :show="!!(store.selectedNode && store.selectedDef)" panel-class="lt-drawer" title="模块属性检查器" @close="close">
    <template #header>
      <LtIcon :name="store.selectedDef?.icon || 'box'" :size="19"/>
      {{ store.selectedDef?.label }}
    </template>
    <template v-if="store.selectedNode && store.selectedDef">
      <div class="lt-inspector-bar" role="toolbar" aria-label="样式操作">
        <n-button size="small" secondary @click="onCopyStyle"><template #icon><LtIcon name="copy" :size="14"/></template>复制样式</n-button>
        <n-button size="small" secondary :disabled="!canPasteStyle" @click="onPasteStyle">
          <template #icon><LtIcon name="clipboard" :size="14"/></template>粘贴样式
        </n-button>
        <n-popconfirm @positive-click="onBatchSameType" positive-text="同步" negative-text="取消">
          <template #trigger><n-button size="small" secondary>同步同类</n-button></template>
          将样式应用到本页其他「{{store.selectedDef.label}}」模块？
        </n-popconfirm>
        <ToolButton icon="code" label="复制模块 JSON" size="small" @click="onCopyNodeJson"/>
      </div>
      <div class="lt-inspector-tabs">
        <n-input v-model:value="fieldQuery" clearable placeholder="搜索属性，如颜色、边距">
          <template #prefix><LtIcon name="search" :size="15"/></template>
        </n-input>
        <n-tabs v-if="!trimmedFieldQuery" v-model:value="activeTab" type="segment" aria-label="属性分类">
          <n-tab v-for="(tab,index) in tabs" :key="index" :name="index" class="lt-drawer__tab">{{tab.name}}</n-tab>
        </n-tabs>
      </div>
      <div ref="bodyEl" class="lt-drawer__body" @pointerdown.capture="store.beginEdit()" @focusin.capture="store.beginEdit()">
        <template v-if="trimmedFieldQuery">
          <SchemaForm v-if="filteredMatchCount" :key="store.selectedNode.id" :fields="filteredAllFields" :model="store.selectedNode.settings" />
          <n-empty v-else description="未找到匹配的属性" />
        </template>
        <n-collapse v-else-if="currentTab" :key="store.selectedNode.id+activeTab"
          :default-expanded-names="Object.keys(groups).slice(0,2)" arrow-placement="right">
          <n-collapse-item v-for="(fields,name,i) in groups" :key="name" :name="name" :title="name">
            <template v-if="activeTab===1 && i===0" #header-extra>
              <n-button text type="primary" size="tiny" class="lt-reset-styles" @click.stop="resetStyles">恢复默认样式</n-button>
            </template>
            <SchemaForm :fields="fields" :model="store.selectedNode.settings"/>
          </n-collapse-item>
        </n-collapse>
      </div>
    </template>
  </StudioDrawer>
</template>
