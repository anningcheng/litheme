<script setup lang="ts">
import { computed, ref } from 'vue'
import LtIcon from '@/components/LtIcon.vue'
import type { ModuleDefinition, ModuleNode } from '@/types'

defineOptions({ name: 'OutlineTreeNode' })

const props = defineProps<{
  node: ModuleNode
  index: number
  siblingCount: number
  depth: number
  selectedId: string | null
  schemaMap: Record<string, ModuleDefinition>
}>()

const emit = defineEmits<{
  select: [id: string]
  move: [id: string, direction: 'up' | 'down']
  duplicate: [id: string]
  remove: [id: string]
}>()

const expanded = ref(true)

const def = computed(() => props.schemaMap[props.node.type])
const label = computed(() => def.value?.label || props.node.type)
const icon = computed(() => def.value?.icon || 'box')

const previewText = computed(() => {
  const s = props.node.settings || {}
  const candidates = [s.title, s.content, s.text, s.body, s.subtitle]
  for (const val of candidates) {
    if (typeof val === 'string' && val.trim()) {
      const clean = val.replace(/<[^>]+>/g, '').trim()
      if (clean) return clean.length > 18 ? clean.slice(0, 18) + '…' : clean
    }
  }
  return ''
})

interface ChildGroup {
  key: string
  slotLabel: string
  items: ModuleNode[]
}

const childGroups = computed<ChildGroup[]>(() => {
  const s = props.node.settings || {}
  const groups: ChildGroup[] = []
  if (Array.isArray(s.modules)) {
    groups.push({ key: 'modules', slotLabel: '', items: s.modules })
  }
  if (Array.isArray(s.grids)) {
    s.grids.forEach((col: ModuleNode[], idx: number) => {
      if (Array.isArray(col)) {
        groups.push({ key: `grid:${idx}`, slotLabel: `第 ${idx + 1} 列`, items: col })
      }
    })
  }
  if (Array.isArray(s.tabs)) {
    s.tabs.forEach((panel: ModuleNode[], idx: number) => {
      if (Array.isArray(panel)) {
        const title =
          Array.isArray(s.items) && s.items[idx] && (s.items[idx].title)
            ? String(s.items[idx].title)
            : `标签 ${idx + 1}`
        groups.push({ key: `tabs:${idx}`, slotLabel: title, items: panel })
      }
    })
  }
  return groups
})

const hasChildren = computed(() => childGroups.value.some((g) => g.items.length > 0))
const isSelected = computed(() => props.selectedId === props.node.id)
</script>

<template>
  <div class="lt-outline-branch">
    <div
      class="lt-outline-row"
      :class="{ 'is-selected': isSelected }"
      :style="{ paddingLeft: `${8 + depth * 14}px` }"
      role="treeitem"
      tabindex="0"
      @keydown.enter.self="emit('select', node.id)" 
      :aria-selected="isSelected"
      @click="emit('select', node.id)"
    >
      <n-button quaternary size="tiny"
        v-if="hasChildren"
        
        class="lt-outline-row__caret"
        :aria-label="expanded ? '收起子节点' : '展开子节点'"
        @click.stop="expanded = !expanded"
      >
        <LtIcon :name="expanded ? 'chevron-down' : 'chevron'" :size="13" />
      </n-button>
      <span v-else class="lt-outline-row__spacer" aria-hidden="true"></span>

      <span class="lt-outline-row__icon">
        <LtIcon :name="icon" :size="14" />
      </span>

      <span class="lt-outline-row__copy">
        <span class="lt-outline-row__label">{{ label }}</span>
        <span v-if="previewText" class="lt-outline-row__snippet">{{ previewText }}</span>
      </span>

      <span class="lt-outline-row__actions" @click.stop>
        <n-button quaternary size="tiny"
          
          class="lt-outline-act"
          title="上移"
          aria-label="上移"
          :disabled="index <= 0"
          @click="emit('move', node.id, 'up')"
        >
          <LtIcon name="arrow-up" :size="12" />
        </n-button>
        <n-button quaternary size="tiny"
          
          class="lt-outline-act"
          title="下移"
          aria-label="下移"
          :disabled="index >= siblingCount - 1"
          @click="emit('move', node.id, 'down')"
        >
          <LtIcon name="arrow-down" :size="12" />
        </n-button>
        <n-button quaternary size="tiny"
          
          class="lt-outline-act"
          title="复制"
          aria-label="复制"
          @click="emit('duplicate', node.id)"
        >
          <LtIcon name="copy" :size="12" />
        </n-button>
        <n-popconfirm
          placement="right"
          positive-text="删除"
          negative-text="取消"
          :positive-button-props="{ type: 'error', size: 'tiny' }"
          :negative-button-props="{ size: 'tiny' }"
          @positive-click="emit('remove', node.id)"
        >
          <template #trigger>
            <n-button quaternary size="tiny"
              
              class="lt-outline-act lt-outline-act--danger"
              title="删除"
              aria-label="删除"
            >
              <LtIcon name="trash" :size="12" />
            </n-button>
          </template>
          确定删除「{{ label }}」？
        </n-popconfirm>
      </span>
    </div>

    <div v-if="hasChildren && expanded" class="lt-outline-children">
      <template v-for="group in childGroups" :key="group.key">
        <div
          v-if="group.slotLabel && group.items.length"
          class="lt-outline-slot-tag"
          :style="{ paddingLeft: `${26 + depth * 14}px` }"
        >
          {{ group.slotLabel }}
        </div>
        <OutlineTreeNode
          v-for="(child, childIdx) in group.items"
          :key="child.id"
          :node="child"
          :index="childIdx"
          :sibling-count="group.items.length"
          :depth="depth + 1"
          :selected-id="selectedId"
          :schema-map="schemaMap"
          @select="(id) => emit('select', id)"
          @move="(id, dir) => emit('move', id, dir)"
          @duplicate="(id) => emit('duplicate', id)"
          @remove="(id) => emit('remove', id)"
        />
      </template>
    </div>
  </div>
</template>
