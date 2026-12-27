<script setup lang="ts">
import { reactive, ref, watch } from 'vue'
import { NSpace, NDivider, useMessage } from 'naive-ui'
import StudioDrawer from './StudioDrawer.vue'
import { saasApi } from '@/services/api'
import type { SaasLanding } from '@/types'

const show = defineModel<boolean>('show', { required: true })

const props = defineProps<{
  workspaceId: number
  landing: SaasLanding
}>()

const emit = defineEmits<{
  saved: [landing: SaasLanding]
}>()

const message = useMessage()
const saving = ref(false)

const form = reactive({
  headerMode: 'none' as 'none' | 'minimal',
  brandName: '',
  ctaLabel: '',
  ctaUrl: '#contact',
  footerMode: 'minimal' as 'none' | 'minimal',
  footerText: '',
  showBadge: true,
  stickyCtaEnabled: false,
  stickyCtaText: '',
  stickyCtaLabel: '立即咨询',
  stickyCtaUrl: '#contact',
})

watch(show, (open) => {
  if (!open) return
  const c = props.landing?.chrome || {}
  form.headerMode = c.headerMode === 'minimal' ? 'minimal' : 'none'
  form.brandName = c.brandName || props.landing.name || ''
  form.ctaLabel = c.ctaLabel || ''
  form.ctaUrl = c.ctaUrl || '#contact'
  form.footerMode = c.footerMode === 'none' ? 'none' : 'minimal'
  form.footerText = c.footerText || ''
  form.showBadge = c.showBadge ?? true
  form.stickyCtaEnabled = !!c.stickyCtaEnabled
  form.stickyCtaText = c.stickyCtaText || ''
  form.stickyCtaLabel = c.stickyCtaLabel || '立即咨询'
  form.stickyCtaUrl = c.stickyCtaUrl || '#contact'
})

async function save(): Promise<void> {
  saving.value = true
  try {
    const res = await saasApi.updateLanding(props.workspaceId, props.landing.id, {
      chrome: { ...form },
    })
    emit('saved', res.item)
    show.value = false
    message.success('单页独立导航与转化条已保存')
  } catch (error) {
    message.error((error as Error).message || '保存失败')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <StudioDrawer :show="show" title="单页导航与悬浮转化条" :width="390" @close="show = false">
    <div class="lt-saas-drawer-body">
    <n-form label-placement="top" size="small">
      <n-form-item label="独立页头">
        <n-select
          v-model:value="form.headerMode"
          :options="[
            { label: '隐藏页头（纯广告投放页，专注转化）', value: 'none' },
            { label: '极简吸顶页头（品牌名 + 主 CTA）', value: 'minimal' },
          ]"
        />
      </n-form-item>
      <template v-if="form.headerMode === 'minimal'">
        <n-form-item label="品牌名称">
          <n-input v-model:value="form.brandName" />
        </n-form-item>
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px">
          <n-form-item label="主按钮文字">
            <n-input v-model:value="form.ctaLabel" placeholder="例如：免费试用" />
          </n-form-item>
          <n-form-item label="主按钮链接">
            <n-input v-model:value="form.ctaUrl" placeholder="#pricing" />
          </n-form-item>
        </div>
      </template>

      <n-divider style="margin: 14px 0" />

      <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px">
        <div>
          <div style="font-weight: 600; font-size: 13px">底部悬浮转化条 (Sticky CTA)</div>
          <div style="font-size: 12px; color: #64748b">访客滚过首屏后自动浮出，显著提升转化点击率</div>
        </div>
        <n-switch v-model:value="form.stickyCtaEnabled" />
      </div>
      <template v-if="form.stickyCtaEnabled">
        <n-form-item label="提示文案">
          <n-input v-model:value="form.stickyCtaText" placeholder="例如：限时开放 14 天免费试用" />
        </n-form-item>
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px">
          <n-form-item label="行动按钮文字">
            <n-input v-model:value="form.stickyCtaLabel" />
          </n-form-item>
          <n-form-item label="跳转锚点/链接">
            <n-input v-model:value="form.stickyCtaUrl" />
          </n-form-item>
        </div>
      </template>

      <n-divider style="margin: 14px 0" />

      <n-form-item label="独立页脚">
        <n-select
          v-model:value="form.footerMode"
          :options="[
            { label: '极简版权页脚', value: 'minimal' },
            { label: '隐藏页脚', value: 'none' },
          ]"
        />
      </n-form-item>
      <n-form-item v-if="form.footerMode === 'minimal'" label="页脚版权文案">
        <n-input v-model:value="form.footerText" placeholder="© 2026 Your Brand. All rights reserved." />
      </n-form-item>
    </n-form>
    </div>

    <template #footer>
      <n-space justify="end">
        <n-button @click="show = false">取消</n-button>
        <n-button type="primary" :loading="saving" @click="save">保存并刷新画布</n-button>
      </n-space>
    </template>
  </StudioDrawer>
</template>
