<script setup lang="ts">
/**
 * Edits the site-wide header and footer next to the page. Changes show in the
 * canvas right away but only reach visitors after saving (or publishing).
 */
import { computed, ref, watch } from 'vue'
import { NButton, NCollapse, NCollapseItem, NPopconfirm, NSpace, NSpin, NTab, NTabs, useMessage } from 'naive-ui'
import SchemaForm from '@/schema/SchemaForm.vue'
import LtIcon from '@/components/LtIcon.vue'
import StudioDrawer from './StudioDrawer.vue'
import { useSettingsStore } from '@/stores/settings'
import type { ChromeArea, FieldSchema } from '@/types'

const area = defineModel<ChromeArea | null>('area', { required: true })
const emit = defineEmits<{ preview: [values: Record<string, unknown>] }>()

const settings = useSettingsStore()
const message = useMessage()
const menusUrl = window.LithemeStudio!.menusUrl
const failed = ref(false)

const sections = computed(() => {
  const out: Record<string, Record<string, FieldSchema>> = {}
  const group = settings.schema.find((item) => item.id === area.value)
  for (const [key, field] of Object.entries(group?.fields || {})) {
    ;(out[field.section || '设置'] ||= {})[key] = field
  }
  return out
})
const opened = computed(() => Object.keys(sections.value).slice(0, area.value === 'header' ? 3 : 2))

async function load(): Promise<void> {
  failed.value = false
  try {
    await settings.load()
  } catch {
    failed.value = true
  }
}

watch(area, (open) => {
  if (open && !settings.loaded && !settings.loading) void load()
}, { immediate: true })

let timer: ReturnType<typeof setTimeout> | undefined
let sent = ''
watch(() => settings.values, () => {
  clearTimeout(timer)
  timer = setTimeout(() => {
    const current = JSON.stringify(settings.values)
    // The first load matches what the canvas already shows.
    if (sent !== current && (sent || settings.dirty)) emit('preview', settings.values)
    sent = current
  }, 250)
}, { deep: true })

async function save(): Promise<void> {
  if (settings.saving || !settings.dirty) return
  try {
    await settings.save()
    message.success(settings.dirty ? '页眉页脚已保存，保存期间的新修改尚未保存' : '页眉页脚已保存，全站生效')
  } catch (error) {
    message.error((error as Error).message || '保存失败，请重试。')
  }
}
</script>

<template>
  <StudioDrawer :show="!!area" title="页眉页脚" panel-class="lt-drawer lt-chrome-panel" @close="area = null">
    <div class="lt-inspector-tabs lt-chrome-tabs">
      <n-tabs :value="area || 'header'" type="segment" aria-label="编辑区域" @update:value="(value: ChromeArea) => (area = value)">
        <n-tab name="header">页眉</n-tab>
        <n-tab name="footer">页脚</n-tab>
      </n-tabs>
      <p class="lt-panel-note">这里的设置对全站生效，保存后访客才能看到。</p>
    </div>
    <div class="lt-drawer__body">
      <div v-if="failed" class="lt-tool-modal__empty"><p>设置加载失败</p><n-button size="small" @click="load">重试</n-button></div>
      <n-spin v-else-if="!settings.loaded" class="lt-chrome-loading"/>
      <template v-else>
        <n-button v-if="area === 'header'" block secondary tag="a" :href="menusUrl" target="_blank" rel="noopener" class="lt-chrome-menus">
          <template #icon><LtIcon name="external" :size="15"/></template>管理导航菜单、下拉样式与角标
        </n-button>
        <n-collapse :key="area || ''" :default-expanded-names="opened" arrow-placement="right">
          <n-collapse-item v-for="(fields, name) in sections" :key="name" :name="name" :title="String(name)">
            <SchemaForm :fields="fields" :model="settings.values"/>
          </n-collapse-item>
        </n-collapse>
      </template>
    </div>
    <template #footer>
      <n-space>
        <n-popconfirm positive-text="放弃" negative-text="取消" @positive-click="load">
          <template #trigger><n-button :disabled="!settings.dirty || settings.saving">放弃修改</n-button></template>
          恢复到上次保存的页眉页脚？
        </n-popconfirm>
        <n-button type="primary" :disabled="!settings.dirty || settings.saving" :loading="settings.saving" @click="save">保存到全站</n-button>
      </n-space>
    </template>
  </StudioDrawer>
</template>
