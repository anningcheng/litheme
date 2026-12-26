<script setup lang="ts">
/**
 * Recursive schema field renderer.
 *
 * Responsibilities:
 *  - evaluate field visibility conditions
 *  - render labels, descriptions and a clean native PC/mobile pill switch
 *  - flatten responsive objects into the current device value for leaf controls
 *  - render wrapper and collapsible, sortable repeat structures recursively
 *
 * Uses a non-reactive WeakMap for repeat-row keys instead of mutating `row.__uid`,
 * so opening the inspector never triggers spurious dirty/preview updates.
 */
import { computed, reactive, toRaw, type Component } from 'vue'
import { useBuilderStore } from '@/stores/builder'
import { cloneJson, cleanForApi } from '@/lib/tree'
import { VueDraggable } from 'vue-draggable-plus'
import LtIcon from '../components/LtIcon.vue'
import { leafRegistry } from './registry'
import { isFieldVisible } from './condition'
import { makeRowUid, newRepeatRow } from '../lib/tree'
import type { FieldSchema } from '../types'

defineOptions({ name: 'FieldControl' })

const rowKeys = new WeakMap<object, string>()

function getRowKey(row: unknown, fallbackIndex: number): string {
  if (!row || typeof row !== 'object') return String(fallbackIndex)
  const raw = toRaw(row) as Record<string, unknown>
  if (typeof raw.__uid === 'string' && raw.__uid) return raw.__uid
  let key = rowKeys.get(raw)
  if (!key) {
    key = makeRowUid()
    rowKeys.set(raw, key)
  }
  return key
}

const props = withDefaults(
  defineProps<{
    field: FieldSchema
    model: Record<string, any>
    modelValue: unknown
    layout?: 'vertical' | 'horizontal'
  }>(),
  { layout: 'vertical' },
)

const emit = defineEmits<{ 'update:modelValue': [value: unknown] }>()

const store = useBuilderStore()
const devices = {pc:'桌面',tablet:'平板',mobile:'手机'}
const changed = computed(()=>{
  const value = props.field.responsive ? currentValue.value : props.modelValue
  const original = props.field.responsive ? (props.field.default as Record<string,unknown>)[store.device] : props.field.default
  return JSON.stringify(cleanForApi(value))!==JSON.stringify(original)
})
function reset() {
  if (props.field.responsive) {
    handleUpdate(cloneJson((props.field.default as Record<string,unknown>)[store.device]))
  } else {
    emit('update:modelValue',cloneJson(props.field.default))
  }
}
function copyRow(row:Record<string,any>, index:number) {
  if(!canAddRow.value)return
  const next = rows.value.slice()
  next.splice(index+1,0,{...cloneJson(row),__uid:makeRowUid()})
  rows.value=next
}
const collapsedRows = reactive<Record<string, boolean>>({})

const isRepeat = computed(() => props.field.type === 'repeat')
const isWrapper = computed(() => props.field.type === 'wrapper')
const leaf = computed<Component | null>(() => leafRegistry[props.field.type] || null)
const visible = computed(() => isFieldVisible(props.field, props.model || {}))

const base = computed(()=> (props.modelValue ?? props.field.default) as Record<string,any>)
const currentValue = computed(()=> props.field.responsive ? base.value[store.device] : base.value)
function handleUpdate(value:unknown) {
  emit('update:modelValue',props.field.responsive ? {...base.value,[store.device]:value} : value)
}

const rows = computed<Record<string, any>[]>({
  get: () => (Array.isArray(props.modelValue) ? (props.modelValue as Record<string, any>[]) : []),
  set: (value) => {
    if (Array.isArray(props.model.tabs) && props.field.name==='items') {
      const panels=props.model.tabs
      const next = value.map(row=>panels[rows.value.indexOf(row)] ?? [])
      rows.value.forEach((row,i)=>{if(!value.includes(row)) next[next.length-1]?.push(...(panels[i]||[]))})
      props.model.tabs=next
    }
    emit('update:modelValue', value)
  },
})

const canAddRow = computed(() => {
  const max = typeof props.field.max === 'number' && props.field.max > 0 ? props.field.max : 50
  return rows.value.length < max
})

function rowPreviewTitle(row: Record<string, any>, index: number): string {
  const keys = ['title', 'text', 'label', 'name', 'subtitle', 'date']
  for (const k of keys) {
    const val = row?.[k]
    if (typeof val === 'string' && val.trim()) {
      const clean = val.trim().replace(/<[^>]+>/g, '')
      if (clean) return clean.length > 22 ? clean.slice(0, 22) + '…' : clean
    }
  }
  return `第 ${index + 1} 项`
}

function isRowCollapsed(row: Record<string, any>, index: number): boolean {
  const key = getRowKey(row, index)
  if (key in collapsedRows) return !!collapsedRows[key]
  return rows.value.length >= 2 && index > 0
}

function toggleRow(row: Record<string, any>, index: number): void {
  const key = getRowKey(row, index)
  collapsedRows[key] = !isRowCollapsed(row, index)
}

function addRow(): void {
  if (!canAddRow.value) return
  const fresh = newRepeatRow(props.field.itemFields || {})
  const key = getRowKey(fresh, rows.value.length)
  collapsedRows[key] = false
  rows.value=[...rows.value,fresh]
}

function removeRow(index: number): void {
  const next = rows.value.slice()
  next.splice(index, 1)
  rows.value=next
}
</script>

<template>
  <div
    v-if="visible"
    class="lt-field"
    :class="{
      'lt-field--repeat': isRepeat,
      'lt-half': field.half,
      'lt-field--wrapper': isWrapper,
      'lt-field--horizontal': layout === 'horizontal',
    }"
  >
    <!-- Wrapper: grouped fields share the same parent model object. -->
    <template v-if="isWrapper">
      <div v-if="field.label" class="lt-field__head">
        <span class="lt-field__label">{{ field.label }}</span>
        <n-button v-if="changed && field.default!==undefined" class="lt-reset" type="primary" quaternary size="tiny" title="恢复默认" aria-label="恢复默认" @click="reset">↺</n-button>
      </div>
      <p v-if="field.description" class="lt-field__desc">{{ field.description }}</p>
      <div v-if="field.fields && Object.keys(field.fields).length" class="lt-field-group">
        <FieldControl
          v-for="(child, key) in (field.fields || {})"
          :key="key"
          :field="child"
          :model="model"
          :model-value="model?.[key]"
          :layout="layout"
          @update:model-value="(value) => (model[key] = value)"
        />
      </div>
    </template>

    <!-- Repeat: each row is collapsible & draggable by its grip handle. -->
    <template v-else-if="isRepeat">
      <div class="lt-field__head">
        <span class="lt-field__label">{{ field.label }}</span>
        <n-button v-if="changed && field.default!==undefined" class="lt-reset" type="primary" quaternary size="tiny" title="恢复默认" aria-label="恢复默认" @click="reset">↺</n-button>
        <span class="lt-field__count">
          {{ rows.length }}{{ field.max ? ` / ${field.max}` : '' }} 项
        </span>
      </div>
      <p v-if="field.description" class="lt-field__desc">{{ field.description }}</p>
      <!-- force-fallback: native dragging blocks wheel scrolling of the panel. -->
      <VueDraggable v-model="rows" :animation="150" handle=".lt-repeat-handle" class="lt-repeat-list"
        :force-fallback="true" :fallback-tolerance="4" :scroll-sensitivity="70" :scroll-speed="14"
        ghost-class="lt-repeat-row--placeholder" fallback-class="lt-repeat-row--floating">
        <div
          v-for="(row, index) in rows"
          :key="getRowKey(row, index)"
          class="lt-repeat-row"
          :class="{ 'is-collapsed': isRowCollapsed(row, index) }"
        >
          <div class="lt-repeat-row__bar">
            <n-button quaternary size="tiny" class="lt-repeat-handle" title="拖拽排序" aria-label="拖拽排序">
              <LtIcon name="grip" :size="14" />
            </n-button>
            <n-button
              quaternary size="tiny"
              class="lt-repeat-row__toggle"
              :aria-expanded="!isRowCollapsed(row, index)"
              @click="toggleRow(row, index)"
            >
              <img v-if="row.image?.url || row.avatar?.url" :src="row.image?.url || row.avatar?.url" class="lt-row-thumb" alt="">
              <span v-else class="lt-repeat-row__index">#{{ index + 1 }}</span>
              <span class="lt-repeat-row__title">{{ rowPreviewTitle(row, index) }}</span>
              <LtIcon
                :name="isRowCollapsed(row, index) ? 'chevron' : 'chevron-down'"
                :size="14"
                class="lt-repeat-row__caret"
              />
            </n-button>
            <n-button quaternary size="tiny" type="primary" class="lt-repeat-remove" :disabled="!canAddRow" title="复制此项" @click="copyRow(row,index)">复制</n-button>
            <n-popconfirm @positive-click="removeRow(index)" positive-text="删除" negative-text="取消">
              <template #trigger><n-button quaternary size="tiny" :disabled="rows.length <= (field.min || 0)" type="error" class="lt-repeat-remove" title="删除此项">删除</n-button></template>
              确认删除这一项？
            </n-popconfirm>
          </div>
          <div v-show="!isRowCollapsed(row, index)" class="lt-repeat-row__body">
            <FieldControl
              v-for="(child, key) in (field.itemFields || {})"
              :key="key"
              :field="child"
              :model="row"
              :model-value="row[key]"
              :layout="layout"
              @update:model-value="(value) => (row[key] = value)"
            />
          </div>
        </div>
      </VueDraggable>
      <n-button dashed block size="small" :disabled="!canAddRow" @click="addRow">
        {{ canAddRow ? '+ 添加一项' : `已达上限（${field.max} 项）` }}
      </n-button>
    </template>

    <!-- Leaf field with label, description, compact PC/mobile switch and control. -->
    <template v-else>
      <div class="lt-field__head">
        <span class="lt-field__label">{{ field.label }}</span>
        <n-button v-if="changed && field.default!==undefined" class="lt-reset" type="primary" quaternary size="tiny" title="恢复默认" aria-label="恢复默认" @click="reset">↺</n-button>
        <n-button v-if="field.responsive" quaternary size="tiny" class="lt-breakpoint" type="primary"
          title="切换预览设备" @click="store.device=store.device==='pc'?'tablet':store.device==='tablet'?'mobile':'pc'">{{devices[store.device]}}</n-button>
      </div>
      <p v-if="field.description" class="lt-field__desc">{{ field.description }}</p>
      <component
        :is="leaf"
        v-if="leaf"
        :field="field"
        :model="model"
        :model-value="currentValue"
        @update:model-value="handleUpdate"
      />
      <n-alert v-else type="warning" :show-icon="false">未注册的字段类型：{{ field.type }}</n-alert>
    </template>
  </div>
</template>
