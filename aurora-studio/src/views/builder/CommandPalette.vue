<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { NButton, NEmpty, NInput, NModal, NTag, type InputInst } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { childSlotArrays } from '@/lib/tree'
import { useBuilderStore } from '@/stores/builder'
import type { ModuleNode } from '@/types'

const show = defineModel<boolean>('show', { required: true })
const props = defineProps<{ preview: boolean; busy: boolean }>()
const emit = defineEmits<{
  insert: [type: string]
  locate: [id: string]
  action: [key: 'preview' | 'publish' | 'history' | 'transfer' | 'settings' | 'outline' | 'header' | 'footer']
}>()

interface Command {
  group: string
  title: string
  icon: string
  hint?: string
  keywords?: string
  run: () => void
}

const store = useBuilderStore()
const query = ref('')
const input = ref<InputInst>()
const selected = ref(0)
const results = ref<HTMLElement>()

const commands = computed(() => {
  if (!show.value) return []
  const common = [
    ['preview', props.preview ? '返回编辑' : '预览页面', 'eye', 'P'],
    ['transfer', '导入与导出', 'download', 'JSON'],
    ['outline', '打开页面大纲', 'list-tree', ''],
    ['settings', '页面设置', 'settings', ''],
    ['header', '编辑页眉与导航', 'panel-top', '全站'],
    ['footer', '编辑页脚', 'layers', '全站'],
    ['history', '查看发布历史', 'history', ''],
    ['publish', '发布页面', 'check', 'Ctrl + S'],
  ] as const
  const list: Command[] = common.map(([key,title,icon,hint]) => ({
    group: '常用操作', title, icon, hint, keywords: key, run: () => emit('action',key),
  }))
  const defs = new Map(store.schema.map(def=>[def.id,def]))
  function walk(nodes: ModuleNode[]) {
    for (const node of nodes) {
      const def = defs.get(node.type)
      const label = def?.label || node.type
      const text = node.settings.title || node.settings.content || node.settings.anchor || ''
      list.push({
        group: '页面大纲', icon: def?.icon || 'box', title: String(text).replace(/<[^>]+>/g,'').trim() || label,
        hint: text ? label : '#' + node.id, keywords: ['定位',label,node.id,node.type,node.settings.anchor].join(' '),
        run: () => emit('locate',node.id),
      })
      childSlotArrays(node).forEach(walk)
    }
  }
  walk(store.modules)
  for (const def of store.schema) {
    list.push({ group:'插入模块', icon:def.icon, title:def.label, hint:def.groupLabel,
      keywords:'添加 ' + def.id, run:()=>emit('insert',def.id) })
  }
  return list
})

const matches = computed(() => {
  const words = query.value.trim().toLowerCase().split(/[\s·]+/).filter(Boolean)
  return commands.value.filter(item=>{
    const text = [item.group,item.title,item.keywords,item.hint].join(' ').toLowerCase()
    return words.every(word=>text.includes(word))
  })
})
watch(show, open=>{
  if (!open) return
  query.value = ''
  selected.value = 0
  nextTick(()=>input.value?.focus())
})
watch(query, ()=>{ selected.value = 0; if (results.value) results.value.scrollTop=0 })

function choose(index:number) {
  const item = matches.value[index]
  if (!item || props.busy) return
  show.value = false
  item.run()
}

function navigate(event: KeyboardEvent) {
  if (event.isComposing || !matches.value.length) return
  if (event.key==='Enter') {
    event.preventDefault()
    choose(selected.value)
  } else if (event.key==='ArrowUp' || event.key==='ArrowDown') {
    event.preventDefault()
    const n = matches.value.length
    selected.value = (selected.value + (event.key==='ArrowDown' ? 1 : -1) + n) % n
    nextTick(()=>results.value?.querySelector('[aria-selected="true"]')?.scrollIntoView({block:'nearest'}))
  }
}
</script>

<template>
  <n-modal v-model:show="show" preset="card" class="lt-command-card" aria-label="全局搜索"
    :style="{width:'min(590px, 94vw)'}" :content-style="{padding:'0'}" :bordered="false"
    :closable="false" :auto-focus="false" @after-enter="input?.focus()">
    <div class="lt-command-search">
      <n-input ref="input" v-model:value="query" class="lt-command-input" size="large" clearable
        placeholder="搜索模块、页面内容或操作" :bordered="false" @keydown="navigate"
        :input-props="{'aria-label':'搜索指令', 'aria-controls':'lt-results', 'aria-activedescendant':'lt-result-'+selected}">
        <template #prefix><LtIcon name="search" :size="20"/></template>
      </n-input>
      <n-button size="tiny" tertiary aria-label="关闭搜索" @click="show=false">Esc</n-button>
    </div>
    <div id="lt-results" ref="results" role="listbox" class="lt-command-list">
      <n-empty v-if="!matches.length" description="没有匹配的内容，试试模块名或页面标题" style="padding:36px 0"/>
      <template v-for="(item,i) in matches" :key="i">
        <div v-if="matches[i-1]?.group!==item.group" class="lt-group-caption">{{item.group}}</div>
        <n-button :id="'lt-result-'+i" block :secondary="selected===i" :quaternary="selected!==i"
          :type="selected===i?'primary':'default'" class="lt-command-item" :aria-selected="selected===i"
          role="option" :tabindex="-1" :disabled="busy" @pointermove="selected=i" @click="choose(i)">
          <template #icon><LtIcon :name="item.icon" :size="17"/></template>
          <span class="lt-command-title">{{item.title}}</span>
          <span class="lt-command-hint">{{item.hint}}</span>
        </n-button>
      </template>
    </div>
    <div class="lt-command-footer"><n-tag size="small" :bordered="false">↑ ↓</n-tag> 选择
      <n-tag size="small" :bordered="false">Enter</n-tag> 执行
      <span>{{ matches.length }} 项结果</span>
    </div>
  </n-modal>
</template>

<style>
.lt-command-card.n-card{border-radius:14px;overflow:hidden}
.lt-command-search,.lt-command-footer{display:flex;align-items:center;gap:8px;padding:12px 18px}
.lt-command-search{border-bottom:1px solid #e6ebf2}
.lt-command-search .n-input{--n-padding-left:0!important}
.lt-command-search .n-input__prefix{margin-right:12px;color:#64748b}
.lt-command-list{max-height:min(430px,56vh);overflow-y:auto;overscroll-behavior:contain;padding:0 10px 10px}
.lt-group-caption{font-size:12px;font-weight:500;color:#64748b;padding:15px 14px 6px}
.lt-command-list .lt-command-item{height:40px;justify-content:flex-start}
.lt-command-item .n-button__content{min-width:0;flex:1;gap:14px}
.lt-command-title{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.lt-command-hint{margin-left:auto;flex:none;font-size:12px;color:#64748b}
.lt-command-footer{font-size:12px;color:#64748b;border-top:1px solid #e6ebf2}
.lt-command-footer>span:last-child{margin-left:auto}
</style>
