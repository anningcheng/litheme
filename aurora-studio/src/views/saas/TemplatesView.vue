<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { NTag, NEmpty, useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { saasApi } from '@/services/api'
import type { SaasLanding, SaasTemplate, SaasWorkspace } from '@/types'

const props = defineProps<{
  workspace: SaasWorkspace
}>()

const emit = defineEmits<{
  cloned: [landing: SaasLanding]
}>()

const message = useMessage()
const loading = ref(false)
const cloningId = ref<number | null>(null)
const category = ref('all')
const search = ref('')
const templates = ref<SaasTemplate[]>([])

const canEdit = computed(() => props.workspace.role !== 'viewer')

const CATEGORIES = [
  { id: 'all', label: '全部场景' },
  { id: 'saas', label: 'AI / SaaS' },
  { id: 'b2b', label: '外贸 B2B' },
  { id: 'commerce', label: '课程 / 变现' },
  { id: 'event', label: '活动报名' },
  { id: 'agency', label: '品牌 / 咨询' },
]

async function load(): Promise<void> {
  loading.value = true
  try {
    const res = await saasApi.listTemplates({ category: category.value, search: search.value })
    templates.value = res.items
  } catch (error) {
    message.error((error as Error).message || '加载模板库失败')
  } finally {
    loading.value = false
  }
}

async function useTemplate(tpl: SaasTemplate): Promise<void> {
  cloningId.value = tpl.id
  try {
    const res = await saasApi.cloneTemplate(props.workspace.id, { templateId: tpl.id })
    message.success(`已克隆模板「${tpl.title}」，正在进入画布`)
    emit('cloned', res.item)
  } catch (error) {
    message.error((error as Error).message || '套用模板失败')
  } finally {
    cloningId.value = null
  }
}

watch(category, () => { void load() }, { immediate: true })
</script>

<template>
  <div>
    <div class="lt-saas__head">
      <div>
        <h1 class="lt-saas__title">旗舰行业模板库</h1>
        <p class="lt-saas__subtitle">
          每套模板均自带品牌 Design Tokens、高转化模块结构与响应式布局，一键克隆即可直接可视化修改。
        </p>
      </div>
    </div>

    <div class="lt-saas__toolbar">
      <div style="display: flex; gap: 6px; flex-wrap: wrap">
        <n-button
          v-for="cat in CATEGORIES"
          :key="cat.id"
          size="small"
          :type="category === cat.id ? 'primary' : 'default'"
          :secondary="category !== cat.id"
          @click="category = cat.id"
        >
          {{ cat.label }}
        </n-button>
      </div>
      <n-input
        v-model:value="search"
        clearable
        placeholder="搜索行业或场景..."
        style="max-width: 240px; margin-left: auto"
        @keyup.enter="load"
      />
    </div>

    <n-spin :show="loading">
      <div v-if="templates.length" class="lt-lp-grid">
        <article v-for="tpl in templates" :key="tpl.id" class="lt-lp-card">
          <div
            class="lt-lp-card__cover"
            :style="{
              background: `linear-gradient(135deg, ${tpl.tokens?.colorMode === 'dark' ? '#050811' : '#0f172a'} 0%, ${tpl.tokens?.primary || '#2563eb'} 100%)`,
            }"
          >
            <div class="lt-lp-card__cover-top">
              <span class="lt-lp-card__status">{{ tpl.industry }}</span>
              <span style="font-size: 11px; opacity: 0.85">{{ tpl.locale }}</span>
            </div>
            <div style="font-size: 16px; font-weight: 700; line-height: 1.3">{{ tpl.title }}</div>
          </div>

          <div class="lt-lp-card__body">
            <p style="margin: 0; font-size: 13px; color: #475569; line-height: 1.6">{{ tpl.summary }}</p>
            <div style="display: flex; flex-wrap: wrap; gap: 6px">
              <n-tag v-for="tag in tpl.tags" :key="tag" size="small" :bordered="false">{{ tag }}</n-tag>
            </div>
            <div class="lt-lp-card__actions">
              <n-button
                v-if="canEdit"
                type="primary"
                size="small"
                block
                :loading="cloningId === tpl.id"
                @click="useTemplate(tpl)"
              >
                <template #icon><LtIcon name="sparkles" :size="14" /></template>
                一键套用此模板
              </n-button>
            </div>
          </div>
        </article>
      </div>
      <n-empty v-else description="没有匹配的模板" style="padding: 48px 0" />
    </n-spin>
  </div>
</template>
