<script setup lang="ts">
import { computed, ref } from 'vue'
import {
  NAlert, NButton, NCollapse, NCollapseItem, NInput, NModal, NPopconfirm,
  NRadio, NRadioGroup, NSpace, NTab, NTabs, NTag, NUpload, NUploadDragger,
  useMessage, type UploadFileInfo, type InputInst,
} from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { useBuilderStore } from '@/stores/builder'
import { exportContent, parseContent, type ImportMode } from '@/lib/pageTransfer'
import { collectIds } from '@/lib/tree'
import type { ModuleNode } from '@/types'

const show = defineModel<boolean>('show',{ required:true })
const props = defineProps<{ apply:(modules:ModuleNode[],mode:ImportMode)=>Promise<void> }>()
const store=useBuilderStore()
const message=useMessage()
const tab=ref<'export'|'import'>('export')
const scope=ref<'page'|'selected'>('page')
const source=ref<'file'|'paste'>('file')
const mode=ref<ImportMode>('append')
const raw=ref('')
const fileName=ref('')
const readError=ref('')
const submitError=ref('')
const reading=ref(false)
const pending=ref(false)
const jsonInput=ref<InputInst>()
const previewOpen=ref<string[]>([])
let readToken=0

const selection=computed(()=>scope.value==='selected' ? store.selectedNode : null)
const nodes=computed(()=>selection.value ? [selection.value] : store.modules)
const title=computed(()=>selection.value ? store.selectedDef!.label : store.pageSettings.title || '未命名页面')
const exported=computed(()=>exportContent(nodes.value,title.value))
const downloadName=computed(()=>{
  const safe=title.value.replace(/[\\/:*?"<>|]/g,'-').trim().slice(0,64)
  return (safe || 'Litheme')+'-'+new Date().toISOString().slice(0,10)+'.json'
})
const kb=computed(()=>(new Blob([exported.value]).size/1024).toFixed(1)+' KB')

const inspected=computed(()=>{
  if (!raw.value.trim()) return {data:null,error:''}
  try {
    return {data:parseContent(raw.value,store.schema,store.modules,mode.value),error:''}
  } catch(error) {
    return {data:null,error:(error as Error).message}
  }
})
const incoming=computed(()=>inspected.value.data)
const errorText=computed(()=>readError.value || inspected.value.error || submitError.value)

async function copyExport() {
  try {
    await navigator.clipboard.writeText(exported.value)
    message.success('已复制 JSON')
  } catch {
    previewOpen.value=['json']
    requestAnimationFrame(()=>jsonInput.value?.select())
    message.warning('无法访问剪贴板，已展开 JSON，请手动复制。')
  }
}
function download() {
  const url=URL.createObjectURL(new Blob([exported.value],{type:'application/json;charset=utf-8'}))
  const link=document.createElement('a')
  link.href=url
  link.download=downloadName.value
  link.click()
  window.setTimeout(()=>URL.revokeObjectURL(url),1000)
}
function clear() {
  readToken++
  reading.value=false
  raw.value=''
  fileName.value=''
  readError.value=''
  submitError.value=''
}
async function readFile({file}:{file:UploadFileInfo}) {
  clear()
  const token=readToken
  if(!file.file || !file.name.toLowerCase().endsWith('.json')){
    readError.value='请选择 .json 文件。'
    return false
  }
  fileName.value=file.name
  reading.value=true
  try {
    const text=await file.file.text()
    if(token===readToken){
      raw.value=text
      if (!text.trim()) readError.value='文件为空，请重新选择。'
    }
  } catch {
    if(token===readToken) readError.value='浏览器无法读取该文件，请重新选择。'
  } finally {
    if(token===readToken) reading.value=false
  }
  return false
}
async function submit() {
  const data=incoming.value
  if(!data || pending.value || reading.value) return
  pending.value=true
  submitError.value=''
  try {
    await props.apply(data.modules,mode.value)
    show.value=false
    message.success('已导入 '+data.count+' 个模块，可用 Ctrl + Z 撤销。')
  } catch (error) {
    submitError.value=(error as Error).message || '导入失败，画布保持原样。'
  } finally {
    pending.value=false
  }
}
</script>

<template>
  <n-modal v-model:show="show" preset="card" title="导入导出" class="lt-transfer" :bordered="false"
    :style="{width:'min(590px,94vw)'}" :closable="!pending" :close-on-esc="!pending" :mask-closable="false">
    <n-tabs v-model:value="tab" type="segment">
      <n-tab name="export" :disabled="pending">导出</n-tab><n-tab name="import" :disabled="pending">导入</n-tab>
    </n-tabs>
    <div v-if="tab==='export'" class="lt-transfer-body">
      <div>
        <h3>导出范围</h3>
        <n-radio-group v-model:value="scope" name="scope">
          <n-radio value="page">整个页面</n-radio>
          <n-radio value="selected" :disabled="!store.selectedNode">当前模块及子模块</n-radio>
        </n-radio-group>
      </div>
      <div class="lt-file">
        <LtIcon name="file-text" :size="28"/>
        <div><strong>{{downloadName}}</strong><span>{{nodes.length}} 个顶层模块 · 共 {{collectIds(nodes).size}} 个模块 · {{kb}}</span></div>
        <n-tag type="info" size="small" :bordered="false">JSON</n-tag>
      </div>
      <p class="lt-transfer-note">包含当前画布上的未发布修改。媒体保留原地址，文件不包含图片、视频或全站设置。</p>
      <n-collapse v-model:expanded-names="previewOpen">
        <n-collapse-item title="预览 JSON" name="json">
          <n-input ref="jsonInput" class="lt-code-input" :value="exported" type="textarea" readonly :rows="7"/>
        </n-collapse-item>
      </n-collapse>
    </div>
    <div v-else class="lt-transfer-body">
      <n-radio-group v-model:value="source" name="source" :disabled="pending" @update:value="clear">
        <n-radio value="file">本地文件</n-radio><n-radio value="paste">粘贴 JSON</n-radio>
      </n-radio-group>
      <template v-if="source==='file'">
        <div v-if="fileName" class="lt-file">
          <LtIcon name="file-text" :size="26"/>
          <div><strong>{{fileName}}</strong><span>{{reading?'读取中…':'已读取本地文件'}}</span></div>
          <n-button size="small" :disabled="pending" @click="clear">重新选择</n-button>
        </div>
        <n-upload v-else accept=".json,application/json" :show-file-list="false" :default-upload="false"
          :disabled="pending" @before-upload="readFile">
          <n-upload-dragger class="lt-drop-json">
            <LtIcon name="cloud-upload" :size="30"/>
            <strong>将 JSON 文件拖到这里，或点击选择</strong>
            <span>支持 Litheme 页面或单个模块</span>
          </n-upload-dragger>
        </n-upload>
      </template>
      <n-input v-else v-model:value="raw" type="textarea" class="lt-code-input" placeholder="粘贴页面、模块数组或单个模块的 JSON"
        :rows="6" :disabled="pending" @update:value="submitError=''"/>
      <div>
        <h3>导入方式</h3>
        <n-radio-group v-model:value="mode" name="mode" :disabled="pending" @update:value="submitError=''">
          <n-radio value="append">追加到页面末尾</n-radio>
          <n-radio value="replace">替换全部模块</n-radio>
        </n-radio-group>
      </div>
      <div v-if="incoming" class="lt-analysis">
        <strong>{{incoming.title || '导入内容'}} · {{incoming.count}} 个模块</strong>
        <n-space :size="6">
          <n-tag v-for="label in incoming.labels.slice(0,6)" :key="label" :bordered="false" size="small">{{label}}</n-tag>
          <n-tag v-if="incoming.labels.length>6" size="small">+{{incoming.labels.length-6}}</n-tag>
        </n-space>
        <span>页面模块数从 {{store.totalNodeCount}} 变为 {{incoming.count+(mode==='append'?store.totalNodeCount:0)}}，保留本页标题和首页设置。</span>
        <n-alert v-for="warning in incoming.warnings" :key="warning" type="warning">{{warning}}</n-alert>
      </div>
      <n-alert v-if="errorText" type="error">{{errorText}}</n-alert>
      <p class="lt-transfer-note">只修改当前画布，可撤销。发布后访客才能看到更新。</p>
    </div>
    <template #footer>
      <n-space justify="end">
        <template v-if="tab==='export'">
          <n-button :disabled="!nodes.length" @click="copyExport"><template #icon><LtIcon name="copy" :size="15"/></template>复制 JSON</n-button>
          <n-button :disabled="!nodes.length" type="primary" @click="download"><template #icon><LtIcon name="download" :size="15"/></template>下载文件</n-button>
        </template>
        <template v-else>
          <n-button :disabled="pending" @click="show=false">取消</n-button>
          <n-popconfirm v-if="mode==='replace' && store.totalNodeCount" positive-text="确认替换" negative-text="返回"
            :positive-button-props="{type:'warning'}" @positive-click="submit">
            <template #trigger><n-button type="warning" :loading="pending" :disabled="!incoming || reading">替换全部模块</n-button></template>
            将移除画布上的 {{store.totalNodeCount}} 个模块，改用导入的 {{incoming?.count}} 个模块。确认替换？
          </n-popconfirm>
          <n-button v-else type="primary" :loading="pending" :disabled="!incoming || reading" @click="submit">导入到画布</n-button>
        </template>
      </n-space>
    </template>
  </n-modal>
</template>

<style>
.lt-transfer.n-card{border-radius:14px;max-height:92vh}
.lt-transfer .n-card__content{overflow:auto}
.lt-transfer .n-card__footer{padding-top:16px;border-top:1px solid #e7edf4}
.lt-transfer-body{display:grid;gap:18px;padding-block:22px 4px;grid-template-columns:minmax(0,1fr)}
.lt-transfer-body h3{font-size:14px;margin:0 0 10px;color:#1e293b}
.lt-transfer-body .n-radio{margin-right:22px}
.lt-transfer-note,.lt-file>div:first-of-type>span,.lt-drop-json span,.lt-analysis>span{margin:0;font-size:13px;color:#64748b;line-height:1.7}
.lt-file,.lt-analysis{border-radius:10px;background:#f5f8fd;padding:16px;overflow-wrap:anywhere}
.lt-file{display:flex;align-items:center;gap:14px}
.lt-file>div:first-of-type{display:grid;gap:4px;flex:1;min-width:0}
.lt-file strong{overflow:hidden;white-space:nowrap;text-overflow:ellipsis}
.lt-file svg,.lt-drop-json svg{color:#2563eb}
.lt-drop-json.n-upload-dragger,.lt-analysis{display:grid;gap:8px}
.lt-drop-json.n-upload-dragger{justify-items:center;padding:22px;background:#f8fbff}
.lt-transfer .lt-code-input textarea{font:12px/1.6 Consolas,monospace}
</style>
