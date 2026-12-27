<script setup lang="ts">
/**
 * Litheme Studio — Light Module Library & Curated Section Presets Panel
 */
import { computed, ref } from 'vue'
import { NButton, NInput, NTabs, NTab, NEmpty } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { SECTION_PRESETS, type RichSectionPreset } from '@/lib/presets'
import type { ModuleDefinition, SectionPreset } from '@/types'

const props = defineProps<{
  schema: ModuleDefinition[]
  insertAfterLabel?: string
}>()
const emit = defineEmits<{
  add: [type: string]
  'insert-preset': [preset: SectionPreset]
  'drag-start': [event: PointerEvent, def: ModuleDefinition]
  'delete-saved': [savedId: string]
  'clear-insert-target': []
  close: []
}>()

const mode = ref<'modules' | 'presets'>('modules')
const query = ref('')
const activeCategory = ref<'all' | 'layout' | 'basic' | 'dynamic' | 'marketing' | 'conversion'>('all')
const presetCategory = ref<'all' | 'hero' | 'feature' | 'marketing'>('all')

const PRESET_CATEGORIES = [
  { id: 'all', label: '全部' },
  { id: 'hero', label: '首屏' },
  { id: 'feature', label: '展示' },
  { id: 'marketing', label: '转化' },
] as const

const ALL_CATEGORIES = [
  { id: 'all', label: '全部' },
  { id: 'layout', label: '布局' },
  { id: 'basic', label: '内容' },
  { id: 'dynamic', label: '互动' },
  { id: 'marketing', label: '营销' },
  { id: 'conversion', label: '转化' },
] as const

const CATEGORIES = computed(() =>
  ALL_CATEGORIES.filter((cat) => cat.id === 'all' || props.schema.some((def) => def.source !== 'saved' && def.group === cat.id)),
)

function matchesCategory(def: ModuleDefinition): boolean {
  return activeCategory.value==='all' || def.group===activeCategory.value
}

function matchesQuery(def: ModuleDefinition): boolean {
  const q = query.value.trim().toLowerCase()
  if (!q) return true
  return def.label.toLowerCase().includes(q) || def.id.toLowerCase().includes(q)
}

const saved = computed(() => props.schema.filter((def) => def.source === 'saved' && matchesQuery(def)))
const regular = computed(() =>
  props.schema.filter((def) => def.source !== 'saved' && matchesCategory(def) && matchesQuery(def)),
)

const filteredPresets = computed<RichSectionPreset[]>(() => {
  const q = query.value.trim().toLowerCase()
  return SECTION_PRESETS.filter((p) => {
    if (presetCategory.value !== 'all' && p.category !== presetCategory.value) return false
    if (!q) return true
    return p.name.toLowerCase().includes(q) || p.description.toLowerCase().includes(q)
  })
})

function onPointerDown(event: PointerEvent, def: ModuleDefinition): void {
  const target = event.target as HTMLElement | null
  if (target?.closest('.lt-add-item__remove-wrap')) return
  emit('drag-start', event, def)
}

function confirmDeleteSaved(def: ModuleDefinition): void {
  const rawId = def.id.startsWith('saved:') ? def.id.slice(6) : def.id
  emit('delete-saved', rawId)
}
</script>

<template>
  <aside class="lt-add-panel" aria-label="模块组件库">
    <div class="lt-add-panel__head">
      <n-tabs v-model:value="mode" type="segment" @update:value="query=''">
        <n-tab name="modules">模块库</n-tab>
        <n-tab name="presets">区块模板</n-tab>
      </n-tabs>
      <div v-if="insertAfterLabel" class="lt-add-panel__insert-banner">
        插入到「{{insertAfterLabel}}」下方
        <n-button text type="primary" size="small" @click="emit('clear-insert-target')">改为末尾</n-button>
      </div>
      <n-input v-model:value="query" clearable :placeholder="mode==='modules'?'搜索模块':'搜索区块模板'">
        <template #prefix><LtIcon name="search" :size="15"/></template>
      </n-input>
      <n-tabs v-if="mode==='modules'" v-model:value="activeCategory" type="line" justify-content="space-between" size="small">
        <n-tab v-for="cat in CATEGORIES" :key="cat.id" :name="cat.id">{{cat.label}}</n-tab>
      </n-tabs>
      <n-tabs v-else v-model:value="presetCategory" type="line" justify-content="space-between" size="small">
        <n-tab v-for="cat in PRESET_CATEGORIES" :key="cat.id" :name="cat.id">{{cat.label}}</n-tab>
      </n-tabs>
    </div>

    <!-- Modules tab -->
    <div v-if="mode === 'modules'" class="lt-add-panel__wrap">
      <template v-if="saved.length">
        <div class="lt-add-panel__section-row">
          <span class="lt-add-panel__section">我的模块</span>
          <span class="lt-add-panel__section-tag">可跨页复用</span>
        </div>
        <div class="lt-add-panel__grid lt-add-panel__grid--saved">
          <div
            v-for="def in saved"
            :key="def.id"
            role="button"
            tabindex="0"
            :data-library-id="def.id" class="lt-add-item lt-add-item--saved"
            draggable="false"
            :title="`${def.label}（拖拽或点击插入）`"
            :data-module-type="def.id"
            @pointerdown="onPointerDown($event, def)"
            @click="emit('add', def.id)"
            @keydown.enter.prevent="emit('add', def.id)"
          >
            <span v-if="def.canDelete !== false" class="lt-add-item__remove-wrap" @click.stop @pointerdown.stop>
              <n-popconfirm
                placement="right"
                positive-text="确认删除"
                negative-text="取消"
                :positive-button-props="{ type: 'error', size: 'tiny' }"
                :negative-button-props="{ size: 'tiny' }"
                @positive-click="confirmDeleteSaved(def)"
              >
                <template #trigger>
                  <n-button
                    
                    class="lt-add-item__remove" type="error" quaternary size="tiny"
                    title="移除模块"
                    aria-label="移除我的模块"
                  >
                    <LtIcon name="trash" :size="12" />
                  </n-button>
                </template>
                确定移除「{{ def.label }}」？已插入页面的内容不受影响。
              </n-popconfirm>
            </span>
            <span class="lt-add-item__icon"><LtIcon :name="def.icon || 'bookmark'" :size="20" /></span>
            <span class="lt-add-item__label">{{ def.label }}</span>
          </div>
        </div>
      </template>

      <div class="lt-add-panel__section-row">
        <span class="lt-add-panel__section">
          {{ activeCategory === 'all' ? '全部可用模块' : CATEGORIES.find((c) => c.id === activeCategory)?.label + '模块' }}
        </span>
        <span class="lt-add-panel__count">{{ regular.length }}</span>
      </div>

      <div v-if="regular.length" class="lt-add-panel__grid">
        <n-button
          v-for="def in regular"
          :key="def.id"
          
          class="lt-add-item" secondary
          draggable="false"
          :title="def.label"
          :data-module-type="def.id"
          @pointerdown="onPointerDown($event, def)"
          @click="emit('add', def.id)"
        >
          <span class="lt-add-item__icon"><LtIcon :name="def.icon || 'box'" :size="20" /></span>
          <span class="lt-add-item__label">{{ def.label }}</span>
        </n-button>
      </div>
      <n-empty v-else description="没有找到匹配的模块"/>
    </div>

    <!-- Curated Section Presets tab with mini wireframe previews -->
    <div v-else class="lt-add-panel__wrap">
      <div class="lt-add-panel__section-row">
        <span class="lt-add-panel__section">精选成品区块</span>
        <span class="lt-add-panel__count">{{ filteredPresets.length }} 套</span>
      </div>
      <div v-if="filteredPresets.length" class="lt-preset-list">
        <n-button
          v-for="preset in filteredPresets"
          :key="preset.id"
          
          class="lt-preset-tile"
          @click="emit('insert-preset', preset)"
        >
          <div class="lt-preset-thumb" :class="`lt-preset-thumb--${preset.preview}`" aria-hidden="true">
            <template v-if="preset.preview === 'hero-light' || preset.preview === 'hero-blue' || preset.preview === 'hero-dark' || preset.preview === 'cta-blue'">
              <span class="lt-pt-pill"></span>
              <span class="lt-pt-h1"></span>
              <span class="lt-pt-sub"></span>
              <span class="lt-pt-btns"><i></i><i></i></span>
            </template>
            <template v-else-if="preset.preview === 'split'"><span class="lt-pt-image"/><span class="lt-pt-lines"><b/><i/><i/><i/></span></template>
            <template v-else-if="preset.preview === 'articles' || preset.preview === 'products'">
              <span class="lt-pt-filters"><b/><i/><i/><i/></span>
              <span class="lt-pt-cols4"><i v-for="i in preset.preview === 'articles' ? 3 : 4" :key="i"/></span>
            </template>
            <template v-else-if="preset.preview === 'features-4'">
              <span class="lt-pt-title"></span>
              <span class="lt-pt-cols4"><i></i><i></i><i></i><i></i></span>
            </template>
            <template v-else-if="preset.preview === 'process-4'">
              <span class="lt-pt-title"></span>
              <span class="lt-pt-steps"><i></i><i></i><i></i><i></i></span>
            </template>
            <template v-else-if="preset.preview === 'stats-4'">
              <span class="lt-pt-title"></span>
              <span class="lt-pt-stats"><i>54+</i><i>99%</i><i>60</i><i>24h</i></span>
            </template>
            <template v-else-if="preset.preview === 'pricing-3'">
              <span class="lt-pt-pricing"><i></i><i class="is-rec"></i><i></i></span>
            </template>
            <template v-else-if="preset.preview === 'reviews-3'">
              <span class="lt-pt-title"></span>
              <span class="lt-pt-cols3"><i>★★★★★</i><i>★★★★★</i><i>★★★★★</i></span>
            </template>
            <template v-else-if="preset.preview === 'faq'">
              <span class="lt-pt-faq"><i></i><i></i><i></i></span>
            </template>
          </div>
          <div class="lt-preset-tile__foot">
            <div class="lt-preset-tile__copy">
              <span class="lt-preset-tile__name">{{ preset.name }}</span>
              <span class="lt-preset-tile__desc">{{ preset.description }}</span>
            </div>
            <span class="lt-preset-tile__add">插入</span>
          </div>
        </n-button>
      </div>
      <n-empty v-else description="没有匹配的区块模板"/>
    </div>

    <div class="lt-add-panel__foot">
      {{ mode === 'modules' ? '按住卡片直接拖入画布，或点击插入页面' : '点击即可一键插入整组预设区块' }}
    </div>
  </aside>
</template>
