<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { saasApi } from '@/services/api'
import type { SaasLanding, SaasTemplate, SaasWorkspace } from '@/types'

const config = window.LithemeStudio!
const props = defineProps<{ workspace: SaasWorkspace }>()
const emit = defineEmits<{ created: [landing: SaasLanding]; back: [] }>()
const message = useMessage()
const canEdit = computed(() => !!props.workspace.role && props.workspace.role !== 'viewer' && config.canCreateLandings !== false)
const atLimit = computed(() => props.workspace.maxLandings >= 0 && props.workspace.landingCount >= props.workspace.maxLandings)
const proAllowed = computed(() => props.workspace.features?.pro_templates !== false)
const templates = ref<SaasTemplate[]>([])
const loading = ref(true)
const error = ref('')
const search = ref('')
const filtered = computed(() => {
  const term = search.value.trim().toLowerCase()
  return templates.value.filter(t => [t.title, t.industry, t.summary, t.locale, ...t.tags].join(' ').toLowerCase().includes(term))
})
const choice = ref<number | 'blank' | 'saas-hero'>('blank')
const template = computed(() => templates.value.find(t => t.id === choice.value))
const proLocked = computed(() => template.value?.tier === 'pro' && !proAllowed.value)
const name = ref('')
const slug = ref('')
const brand = ref('')
const creating = ref(false)
const mobile = ref(window.matchMedia('(max-width: 760px)').matches)
const preview = ref('')
const previewError = ref('')
const retry = ref(0)
const viewport = ref<HTMLElement | null>(null)
const width = ref(0)
const frameWidth = computed(() => mobile.value ? 390 : 1280)
const scale = computed(() => Math.min(1, width.value / frameWidth.value) || 1)
const observer = new ResizeObserver(([entry]) => { width.value = entry.contentRect.width })
watch(viewport, el => {
  observer.disconnect()
  if (el) observer.observe(el)
})
onBeforeUnmount(() => observer.disconnect())

async function load() {
  loading.value = true
  error.value = ''
  try {
    templates.value = (await saasApi.listTemplates()).items
    if (templates.value.length) choice.value = templates.value[0].id
  } catch (e) {
    error.value = (e as Error).message
  } finally {
    loading.value = false
  }
}
void load()

watch(filtered, results => {
  if (search.value.trim() && results.length && !results.some(t => t.id === choice.value)) {
    choice.value = results[0].id
  }
})

watch([template, retry], async ([tpl], _, onCleanup) => {
  preview.value = ''
  previewError.value = ''
  if (!tpl) return
  let current = true
  onCleanup(() => { current = false })
  try {
    const res = await saasApi.previewTemplate(props.workspace.id, tpl.id)
    if (current) preview.value = res.html
  } catch (e) {
    if (current) previewError.value = (e as Error).message
  }
})

async function create() {
  if (creating.value || atLimit.value || !canEdit.value || proLocked.value) return
  const projectName = name.value.trim() || template.value?.title
  if (!projectName) {
    message.warning('请填写项目名称')
    return
  }
  creating.value = true
  try {
    const data = { name: projectName, slug: slug.value.trim() || undefined }
    const res = typeof choice.value === 'number'
      ? await saasApi.cloneTemplate(props.workspace.id, { ...data, templateId: choice.value, brandName: brand.value.trim() || undefined })
      : await saasApi.createLanding(props.workspace.id, { ...data, preset: choice.value })
    emit('created', res.item)
  } catch (e) {
    message.error((e as Error).message)
  } finally {
    creating.value = false
  }
}
</script>

<template>
  <div>
    <div class="lt-saas__head">
      <div>
        <h1 class="lt-saas__title">{{ canEdit ? '新建落地页' : '模板库' }}</h1>
        <p class="lt-saas__subtitle">先选用途，再查看页面和表单。预览不会占用项目名额。</p>
      </div>
      <n-button secondary :disabled="creating" @click="emit('back')">返回项目</n-button>
    </div>
    <div class="lt-template-picker">
      <div class="lt-template-options">
        <n-input v-model:value="search" clearable placeholder="搜索用途或字段，如邮箱" />
        <n-spin :show="loading">
          <div v-if="error" class="lt-preview-message">{{ error }}<n-button @click="load">重试</n-button></div>
          <p v-else-if="!loading && !filtered.length">没有匹配的模板</p>
          <button v-for="tpl in filtered" :key="tpl.id" type="button" class="lt-template-option"
            :aria-pressed="choice === tpl.id" :disabled="creating" @click="choice = tpl.id">
            <span :style="{ background: tpl.tokens.primary }"></span>
            <div>
              <strong>{{ tpl.title }} <em v-if="tpl.tier === 'pro'" style="font-style:normal;font-size:11px;padding:1px 6px;border-radius:999px;background:#fef3c7;color:#92400e;margin-left:4px">VIP</em></strong>
              <small>{{ tpl.summary }}</small>
            </div>
            <LtIcon v-if="choice === tpl.id" name="check" :size="16" />
          </button>
        </n-spin>
        <div class="lt-template-other">
          <button type="button" :aria-pressed="choice === 'saas-hero'" :disabled="creating" @click="choice = 'saas-hero'">产品与定价</button>
          <button type="button" :aria-pressed="choice === 'blank'" :disabled="creating" @click="choice = 'blank'">空白画布</button>
        </div>
      </div>

      <div class="lt-template-detail">
        <div class="lt-preview-head">
          <strong>{{ template?.title || (choice === 'blank' ? '空白画布' : '产品与定价') }}</strong>
          <div v-if="template" class="lt-row-actions">
            <n-button size="small" secondary :type="mobile ? 'default' : 'primary'" @click="mobile = false">桌面</n-button>
            <n-button size="small" secondary :type="mobile ? 'primary' : 'default'" @click="mobile = true">手机</n-button>
          </div>
        </div>
        <div ref="viewport" class="lt-preview-surface">
          <div v-if="!template" class="lt-preview-message">
            <LtIcon :name="choice === 'blank' ? 'plus' : 'layout-grid'" :size="30" />
            {{ choice === 'blank' ? '进入编辑器后，自行添加模块或导入页面。' : '预置产品首屏、三栏优势和价格对比，适合展示订阅套餐。' }}
          </div>
          <div v-else-if="previewError" class="lt-preview-message">
            {{ previewError }}
            <n-button @click="retry++">重新预览</n-button>
          </div>
          <iframe v-else-if="preview" sandbox="" referrerpolicy="no-referrer" :title="template.title + '静态预览'" :srcdoc="preview"
            :style="{ width: frameWidth + 'px', height: 100 / scale + '%', transform: 'translateX(-50%) scale(' + scale + ')' }" />
          <n-spin v-else />
        </div>
        <template v-if="canEdit">
          <n-alert v-if="atLimit" type="warning">已达到本空间的项目上限，仍可查看模板。</n-alert>
          <n-alert v-else-if="proLocked" type="warning">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
              <span>该模板为 VIP 专属行业模板，升级含「高级模板」权益的会员方案后即可一键套用。</span>
              <n-button v-if="config.membershipUrl" size="small" type="primary" tag="a" :href="config.membershipUrl">升级会员</n-button>
            </div>
          </n-alert>
          <n-form v-else-if="!loading" class="lt-template-form" label-placement="top" @submit.prevent="create">
            <div class="lt-settings-grid">
              <n-form-item label="项目名称">
                <n-input v-model:value="name" :placeholder="template?.title || '填写项目名称'" :maxlength="80" />
              </n-form-item>
              <n-form-item v-if="template?.chrome.headerMode === 'minimal'" label="页头品牌">
                <n-input v-model:value="brand" :placeholder="template.chrome.brandName || '默认使用项目名'" :maxlength="80" />
              </n-form-item>
              <n-form-item label="访问路径（选填）">
                <n-input v-model:value="slug" placeholder="如 spring，留空自动生成" :maxlength="80" />
              </n-form-item>
            </div>
            <div class="lt-preview-foot">
              <span>创建后为草稿，发布后访客才能访问。</span>
              <n-button type="primary" attr-type="submit" :loading="creating">创建并编辑</n-button>
            </div>
          </n-form>
        </template>
      </div>
    </div>
  </div>
</template>
