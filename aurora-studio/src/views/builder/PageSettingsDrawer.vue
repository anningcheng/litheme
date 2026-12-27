<script setup lang="ts">
import { reactive, watch } from 'vue'
import { NButton, NForm, NFormItem, NInput, NSwitch, NDivider, NSpace, NAlert } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import StudioDrawer from './StudioDrawer.vue'
import type { PageSettings } from '@/types'

const show = defineModel<boolean>('show',{required:true})
const props = defineProps<{ settings:PageSettings; pageId:number; revision:number; nodeCount:number; mode?:'site'|'landing' }>()
const emit = defineEmits<{
  save: [value: Partial<PageSettings>]
  'open-history': []
  'open-io': []
}>()
const form = reactive({ title: '', setAsFront: false })
watch(show, open=>{
  if(open) {
    form.title=props.settings.title
    form.setAsFront=props.settings.setAsFront
  }
},{immediate:true})
function submit(){
  const title = form.title.trim()
  if (title) emit('save', props.mode === 'landing' ? { title } : { title, setAsFront: form.setAsFront })
}
</script>

<template>
  <StudioDrawer :show="show" title="页面设置" panel-class="lt-ps-drawer" @close="show=false">
    <div class="lt-ps-body">
      <n-form label-placement="top" @submit.prevent="submit">
        <n-form-item label="页面标题" :validation-status="form.title.trim()?undefined:'error'"
          :feedback="form.title.trim()?'':'请填写页面标题'">
          <n-input v-model:value="form.title" placeholder="输入页面标题" :maxlength="80" show-count />
        </n-form-item>
        <template v-if="mode !== 'landing'">
          <div class="lt-panel-row"><span>设为站点首页</span><n-switch v-model:value="form.setAsFront" aria-label="设为站点首页"/></div>
          <p class="lt-panel-note">点击应用后，页面设置会随下一次发布生效。</p>
          <n-alert v-if="form.setAsFront!==settings.setAsFront" type="warning">
            {{form.setAsFront?'发布时会切换站点首页。':'发布时首页将改为最新文章。'}}
          </n-alert>
        </template>
        <template v-else>
          <div v-if="settings.permalink" class="lt-panel-note" style="overflow-wrap:anywhere">{{ settings.permalink }}</div>
          <p class="lt-panel-note">发布时更新项目名称。搜索结果标题和访问路径可在工作台的项目设置中调整。</p>
        </template>
      </n-form>
      <n-divider/>
      <div class="lt-panel-row">页面编号<span>#{{pageId}}</span></div>
      <div class="lt-panel-row">{{ mode === 'landing' ? '内容版本' : '发布版本' }}<span>v{{revision}}</span></div>
      <div class="lt-panel-row">模块数量<span>{{nodeCount}}</span></div>
      <n-button v-if="settings.permalink" tag="a" text type="primary" :href="settings.permalink" target="_blank" rel="noopener">
        <template #icon><LtIcon name="external" :size="15"/></template>{{ mode === 'landing' ? '打开已保存的页面' : '打开线上页面' }}
      </n-button>
      <n-divider/>
      <n-space vertical>
        <n-button block secondary @click="emit('open-history')"><template #icon><LtIcon name="history"/></template>查看发布历史</n-button>
        <n-button block secondary @click="emit('open-io')"><template #icon><LtIcon name="download"/></template>导入导出页面</n-button>
      </n-space>
    </div>
    <template #footer>
      <n-space>
        <n-button @click="show=false">取消</n-button>
        <n-button type="primary" :disabled="!form.title.trim()" @click="submit">应用设置</n-button>
      </n-space>
    </template>
  </StudioDrawer>
</template>
