<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { NSpace, NTag, useMessage } from 'naive-ui'
import StudioDrawer from './StudioDrawer.vue'
import { saasApi } from '@/services/api'
import type { SaasLanding } from '@/types'

const show = defineModel<boolean>('show', { required: true })

const props = defineProps<{
  workspaceId: number
  landing: SaasLanding
}>()

const emit = defineEmits<{
  preview: [payload: { css: string; colorMode: string }]
  saved: [landing: SaasLanding]
}>()

const message = useMessage()
const saving = ref(false)

const PRESET_PALETTES = [
  { name: '极光钴蓝', primary: '#2563eb', primaryHover: '#1d4ed8', accent: '#0ea5e9', colorMode: 'light' as const },
  { name: '翡翠商务', primary: '#0f766e', primaryHover: '#115e59', accent: '#0284c7', colorMode: 'light' as const },
  { name: '星云紫韵', primary: '#7c3aed', primaryHover: '#6d28d9', accent: '#ec4899', colorMode: 'light' as const },
  { name: '暗夜极客', primary: '#3b82f6', primaryHover: '#2563eb', accent: '#38bdf8', colorMode: 'dark' as const },
  { name: '赤霞热浪', primary: '#e11d48', primaryHover: '#be123c', accent: '#f97316', colorMode: 'light' as const },
  { name: '高定墨黑', primary: '#0f172a', primaryHover: '#334155', accent: '#2563eb', colorMode: 'light' as const },
]

const form = reactive({
  colorMode: 'light' as 'light' | 'dark' | 'auto',
  primary: '#2563eb',
  primaryHover: '#1d4ed8',
  accent: '#0ea5e9',
  ink: '#0f172a',
  canvas: '#ffffff',
  containerWidth: '1200px',
  radiusM: '8px',
  radiusL: '14px',
  fontStyle: 'sans' as 'sans' | 'editorial',
})

function contrastRatio(hexA: string, hexB: string): number {
  const lum = (hex: string) => {
    const clean = hex.replace('#', '')
    const full = clean.length === 3 ? clean.split('').map((c) => c + c).join('') : clean.padEnd(6, '0')
    const rgb = [0, 2, 4].map((i) => parseInt(full.slice(i, i + 2), 16) / 255)
    const lin = rgb.map((c) => (c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4)))
    return 0.2126 * lin[0] + 0.7152 * lin[1] + 0.0722 * lin[2]
  }
  const l1 = lum(hexA)
  const l2 = lum(hexB)
  return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05)
}

const onPrimary = computed(() =>
  contrastRatio(form.primary, '#ffffff') >= contrastRatio(form.primary, '#0f172a') ? '#ffffff' : '#0f172a',
)
const wcagRatio = computed(() => contrastRatio(form.primary, onPrimary.value))
const wcagPass = computed(() => wcagRatio.value >= 4.5)

function compilePreviewCss(): string {
  const fontHead = form.fontStyle === 'editorial'
    ? 'Georgia, "Noto Serif SC", "Songti SC", serif'
    : 'var(--lt-font-family)'
  return `:root{--lt-primary:${form.primary};--lt-on-primary:${onPrimary.value};--lt-brand:${form.primary};--lt-color:${form.primary};--lt-primary-hover:${form.primaryHover};--lt-brand-hover:${form.primaryHover};--lt-hover:${form.primaryHover};--lt-accent:${form.accent};--lt-ink:${form.ink};--lt-canvas:${form.canvas};--lt-container:${form.containerWidth};--lt-container-width:${form.containerWidth};--lt-title-font:${fontHead};--lt-border-radius-m:${form.radiusM};--lt-btn-radius:${form.radiusM};--lt-border-radius-l:${form.radiusL};--lt-radius:${form.radiusL};}html[data-lt-theme="dark"]{--lt-canvas:#090d16;--lt-ink:#f8fafc;}body.lt-landing-page{background-color:var(--lt-canvas);color:var(--lt-ink);}.lt-btn--primary,.lt-btn.is-primary{color:var(--lt-on-primary,#ffffff);}`
}

function hydrate(): void {
  const t = props.landing?.tokens || {}
  form.colorMode = t.colorMode || 'light'
  form.primary = t.primary || '#2563eb'
  form.primaryHover = t.primaryHover || '#1d4ed8'
  form.accent = t.accent || '#0ea5e9'
  form.ink = t.ink || '#0f172a'
  form.canvas = t.canvas || '#ffffff'
  form.containerWidth = t.containerWidth || '1200px'
  form.radiusM = t.radiusM || '8px'
  form.radiusL = t.radiusL || '14px'
  form.fontStyle = t.fontStyle || 'sans'
}

function applyPreset(p: (typeof PRESET_PALETTES)[number]): void {
  form.primary = p.primary
  form.primaryHover = p.primaryHover
  form.accent = p.accent
  form.colorMode = p.colorMode
  if (p.colorMode === 'dark') {
    form.canvas = '#090d16'
    form.ink = '#f8fafc'
  } else {
    form.canvas = '#ffffff'
    form.ink = '#0f172a'
  }
}

watch(show, (open) => {
  if (open) hydrate()
})

watch(
  () => ({ ...form }),
  () => {
    if (show.value) {
      emit('preview', { css: compilePreviewCss(), colorMode: form.colorMode })
    }
  },
  { deep: true },
)

async function save(): Promise<void> {
  saving.value = true
  try {
    const res = await saasApi.updateLanding(props.workspaceId, props.landing.id, {
      tokens: { ...form },
    })
    emit('saved', res.item)
    show.value = false
    message.success('页面 Design Tokens 已保存')
  } catch (error) {
    message.error((error as Error).message || '保存主题变量失败')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <StudioDrawer :show="show" title="设计令牌 (Design Tokens)" :width="390" @close="show = false">
    <div class="lt-saas-drawer-body" style="display: flex; flex-direction: column; gap: 16px">
      <div>
        <div style="font-size: 12px; font-weight: 600; color: #475569; margin-bottom: 8px">一键品牌色板</div>
        <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px">
          <button
            v-for="p in PRESET_PALETTES"
            :key="p.name"
            type="button"
            style="display: flex; align-items: center; gap: 8px; padding: 8px 10px; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff; cursor: pointer; font-size: 12.5px"
            @click="applyPreset(p)"
          >
            <span :style="{ width: '16px', height: '16px', borderRadius: '50%', background: p.primary, flex: 'none' }"></span>
            <span>{{ p.name }}</span>
          </button>
        </div>
      </div>

      <n-form label-placement="top" size="small">
        <n-form-item label="显示模式">
          <n-select
            v-model:value="form.colorMode"
            :options="[
              { label: '浅色模式 (Light)', value: 'light' },
              { label: '深色模式 (Dark)', value: 'dark' },
              { label: '跟随系统 (Auto)', value: 'auto' },
            ]"
          />
        </n-form-item>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px">
          <n-form-item label="品牌主色">
            <n-color-picker v-model:value="form.primary" :show-alpha="false" />
          </n-form-item>
          <n-form-item label="主色悬停">
            <n-color-picker v-model:value="form.primaryHover" :show-alpha="false" />
          </n-form-item>
          <n-form-item label="点缀辅色">
            <n-color-picker v-model:value="form.accent" :show-alpha="false" />
          </n-form-item>
          <n-form-item label="页面背景色">
            <n-color-picker v-model:value="form.canvas" :show-alpha="false" />
          </n-form-item>
        </div>

        <div style="padding: 10px 12px; border-radius: 8px; background: #f8fafc; border: 1px solid #e2e8f0; margin-bottom: 14px; display: flex; align-items: center; justify-content: space-between; font-size: 12px">
          <span style="display: inline-flex; align-items: center; gap: 8px">
            <span :style="{ padding: '3px 10px', borderRadius: '6px', background: form.primary, color: onPrimary, fontWeight: 600 }">主按钮预览</span>
            <span>对比度 {{ wcagRatio.toFixed(2) }}:1</span>
          </span>
          <n-tag size="small" :type="wcagPass ? 'success' : 'warning'">
            {{ wcagPass ? 'WCAG AA 达标' : '偏低' }}
          </n-tag>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px">
          <n-form-item label="字体风格">
            <n-select
              v-model:value="form.fontStyle"
              :options="[
                { label: '现代无衬线', value: 'sans' },
                { label: '高定杂志衬线', value: 'editorial' },
              ]"
            />
          </n-form-item>
          <n-form-item label="内容最大宽">
            <n-select
              v-model:value="form.containerWidth"
              :options="[
                { label: '紧凑 1040px', value: '1040px' },
                { label: '标准 1200px', value: '1200px' },
                { label: '宽屏 1320px', value: '1320px' },
              ]"
            />
          </n-form-item>
          <n-form-item label="按钮圆角">
            <n-select
              v-model:value="form.radiusM"
              :options="[
                { label: '锐利 4px', value: '4px' },
                { label: '现代 8px', value: '8px' },
                { label: '圆润 14px', value: '14px' },
                { label: '胶囊 999px', value: '999px' },
              ]"
            />
          </n-form-item>
          <n-form-item label="卡片圆角">
            <n-select
              v-model:value="form.radiusL"
              :options="[
                { label: '8px', value: '8px' },
                { label: '14px', value: '14px' },
                { label: '22px', value: '22px' },
              ]"
            />
          </n-form-item>
        </div>
      </n-form>
    </div>

    <template #footer>
      <n-space justify="end">
        <n-button @click="show = false">取消</n-button>
        <n-button type="primary" :loading="saving" @click="save">保存设计令牌</n-button>
      </n-space>
    </template>
  </StudioDrawer>
</template>
