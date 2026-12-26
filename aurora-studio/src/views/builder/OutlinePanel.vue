<script setup lang="ts">
/**
 * Page Structure Outline Navigator — shows the full hierarchical page tree
 * (root → containers/grids/tabs → child modules) with instant select/scroll,
 * reorder up/down, duplicate, and delete actions.
 */
import { computed } from 'vue'
import LtIcon from '@/components/LtIcon.vue'
import OutlineTreeNode from './OutlineTreeNode.vue'
import type { ChromeArea, ModuleDefinition, ModuleNode } from '@/types'

const props = defineProps<{
  modules: ModuleNode[]
  schema: ModuleDefinition[]
  selectedId: string | null
  totalCount: number
}>()

const emit = defineEmits<{
  select: [id: string]
  move: [id: string, direction: 'up' | 'down']
  duplicate: [id: string]
  remove: [id: string]
  'open-add': []
  chrome: [area: ChromeArea]
  close: []
}>()

const schemaMap = computed<Record<string, ModuleDefinition>>(() => {
  const map: Record<string, ModuleDefinition> = {}
  for (const def of props.schema) map[def.id] = def
  return map
})
</script>

<template>
  <aside class="lt-add-panel lt-outline-panel" aria-label="页面结构大纲">
    <div class="lt-outline-panel__body" role="tree" aria-label="页面节点树">
      <button type="button" class="lt-outline-chrome" @click="emit('chrome', 'header')"><LtIcon name="panel-top" :size="15"/>页眉与导航<span>全站</span></button>
      <template v-if="modules.length">
        <OutlineTreeNode
          v-for="(node, idx) in modules"
          :key="node.id"
          :node="node"
          :index="idx"
          :sibling-count="modules.length"
          :depth="0"
          :selected-id="selectedId"
          :schema-map="schemaMap"
          @select="(id) => emit('select', id)"
          @move="(id, dir) => emit('move', id, dir)"
          @duplicate="(id) => emit('duplicate', id)"
          @remove="(id) => emit('remove', id)"
        />
      </template>

      <div v-else class="lt-outline-empty">
        <p>当前页面还没有任何模块</p>
        <n-button size="small" type="primary" secondary @click="emit('open-add')">
          + 前往添加模块
        </n-button>
      </div>
      <button type="button" class="lt-outline-chrome" @click="emit('chrome', 'footer')"><LtIcon name="layers" :size="15"/>页脚<span>全站</span></button>
    </div>

    <div class="lt-add-panel__foot">
      共 {{totalCount}} 个模块，选择节点定位到画布
    </div>
  </aside>
</template>
