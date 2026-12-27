<script setup lang="ts">
import { ref, watch } from 'vue'
import { NTag, NEmpty, useMessage } from 'naive-ui'
import StudioDrawer from './StudioDrawer.vue'
import LtIcon from '@/components/LtIcon.vue'
import { saasApi } from '@/services/api'
import type { SaasAbReport, SaasAbVariantRow, SaasLanding } from '@/types'

const show = defineModel<boolean>('show', { required: true })

const props = defineProps<{
  workspaceId: number
  landing: SaasLanding
  activePostId: number
}>()

const emit = defineEmits<{
  'switch-variant': [variant: SaasAbVariantRow]
  'landing-updated': [landing: SaasLanding]
}>()

const message = useMessage()
const loading = ref(false)
const creating = ref(false)
const promotingId = ref<number | null>(null)
const newLabel = ref('')
const report = ref<SaasAbReport | null>(null)

async function load(): Promise<void> {
  if (!props.workspaceId || !props.landing?.id) return
  loading.value = true
  try {
    report.value = await saasApi.getAbReport(props.workspaceId, props.landing.id)
  } catch (error) {
    message.error((error as Error).message || '加载 A/B 变体数据失败')
  } finally {
    loading.value = false
  }
}

async function createVariant(): Promise<void> {
  creating.value = true
  try {
    const res = await saasApi.createAbVariant(props.workspaceId, props.landing.id, {
      locale: props.landing.defaultLocale,
      label: newLabel.value.trim() || undefined,
    })
    newLabel.value = ''
    emit('landing-updated', res.landing)
    message.success(`已克隆生成变体 ${res.variantKey} 并开启分流`)
    await load()
  } catch (error) {
    message.error((error as Error).message || '创建变体失败')
  } finally {
    creating.value = false
  }
}

async function promote(v: SaasAbVariantRow): Promise<void> {
  promotingId.value = v.id
  try {
    const res = await saasApi.promoteAbWinner(props.workspaceId, props.landing.id, v.id)
    emit('landing-updated', res.landing)
    message.success(`已将变体 ${v.variantKey} 设为 100% 胜出版本并更新发布`)
    await load()
  } catch (error) {
    message.error((error as Error).message || '切流失败')
  } finally {
    promotingId.value = null
  }
}

watch(show, (open) => {
  if (open) void load()
})
</script>

<template>
  <StudioDrawer :show="show" title="A/B 测试与多语言变体" :width="390" @close="show = false">
    <div class="lt-saas-drawer-body" style="display: flex; flex-direction: column; gap: 14px">
      <div style="display: flex; gap: 8px">
        <n-input v-model:value="newLabel" size="small" placeholder="新变体名称（如：B版-痛点标题）" />
        <n-button size="small" type="primary" :loading="creating" @click="createVariant">
          <template #icon><LtIcon name="plus" :size="14" /></template>
          克隆 B 版
        </n-button>
      </div>

      <n-alert v-if="report?.recommendedWinner" type="success">
        统计显著性已达 95%+：建议将<strong>变体 {{ report.recommendedWinner }}</strong> 设为全量胜出版本！
      </n-alert>

      <n-spin :show="loading">
        <div v-if="report?.variants?.length" style="display: flex; flex-direction: column; gap: 10px">
          <div
            v-for="v in report.variants"
            :key="v.id"
            style="padding: 12px; border-radius: 10px; border: 1px solid #e2e8f0; background: #fff"
            :style="{ borderColor: v.wpPostId === activePostId ? '#2563eb' : '#e2e8f0' }"
          >
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px">
              <div style="display: flex; align-items: center; gap: 6px">
                <strong>{{ v.locale }} · 变体 {{ v.variantKey }}</strong>
                <n-tag v-if="v.isControl" size="small" type="info">对照组</n-tag>
                <n-tag v-if="v.wpPostId === activePostId" size="small" type="success">编辑中</n-tag>
              </div>
              <span style="font-size: 12px; color: #64748b">流量 {{ v.trafficWeight }}%</span>
            </div>

            <div style="font-size: 12.5px; color: #475569; margin: 6px 0 10px">
              {{ v.label }} · {{ v.uv }} UV · {{ v.conversions }} 转化 · <strong>CVR {{ v.rate }}%</strong>
              <span v-if="!v.isControl && v.confidence > 0" style="margin-left: 6px; color: #2563eb">
                (置信度 {{ v.confidence }}%)
              </span>
            </div>

            <div style="display: flex; gap: 8px">
              <n-button
                size="tiny"
                secondary
                :disabled="v.wpPostId === activePostId"
                @click="emit('switch-variant', v)"
              >
                切换到画布编辑
              </n-button>
              <n-popconfirm v-if="!v.isControl && v.status === 'active'" @positive-click="promote(v)">
                <template #trigger>
                  <n-button size="tiny" type="primary" :loading="promotingId === v.id">设为胜出版本</n-button>
                </template>
                确定将变体 {{ v.variantKey }} 推为 100% 线上胜出版本吗？
              </n-popconfirm>
            </div>
          </div>
        </div>
        <n-empty v-else description="暂无变体记录" style="padding: 24px 0" />
      </n-spin>
    </div>
  </StudioDrawer>
</template>
