<script setup lang="ts">
import { ref } from 'vue'
import { NSpace, useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { saasApi } from '@/services/api'

const props = withDefaults(
  defineProps<{
    landingId?: number
    name?: string
    trigger?: boolean
  }>(),
  {
    landingId: 0,
    name: '',
    trigger: true,
  },
)

const emit = defineEmits<{ saved: [] }>()
const message = useMessage()
const show = ref(false)
const saving = ref(false)
const targetId = ref(0)
const title = ref('')
const vip = ref(false)

function open(id = props.landingId, defaultTitle = props.name): void {
  targetId.value = id
  title.value = (defaultTitle || '').trim()
  vip.value = false
  show.value = true
}

async function submit(): Promise<void> {
  if (saving.value) return
  const cleanTitle = title.value.trim()
  if (!targetId.value || !cleanTitle) {
    message.warning('请填写全站模板名称')
    return
  }
  saving.value = true
  try {
    await saasApi.saveTemplate({
      landingId: targetId.value,
      title: cleanTitle,
      vip: vip.value,
    })
    show.value = false
    message.success('已保存为全站模板，敏感交付与自动回复配置已自动剔除')
    emit('saved')
  } catch (e) {
    message.error((e as Error).message || '保存全站模板失败')
  } finally {
    saving.value = false
  }
}

defineExpose({ open })
</script>

<template>
  <n-button v-if="trigger" size="small" secondary @click="open()">
    <template #icon><LtIcon name="sparkles" :size="14" /></template>
    存为全站模板
  </n-button>
  <n-modal
    :show="show"
    preset="card"
    title="存为全站模板"
    :closable="!saving"
    :mask-closable="false"
    :close-on-esc="!saving"
    style="width: min(92vw, 440px)"
    @update:show="show = $event"
  >
    <n-form label-placement="top" @submit.prevent="submit">
      <n-form-item label="模板名称">
        <n-input v-model:value="title" :maxlength="160" placeholder="填写展示在模板库中的名称" />
      </n-form-item>
      <n-form-item label="访问权限">
        <div style="display: flex; align-items: center; gap: 10px">
          <n-switch v-model:value="vip" />
          <span style="font-size: 13px; color: #475569">
            {{ vip ? 'VIP 专属模板（仅已开通高级模板权益的会员可用）' : '全站免费模板（所有创作者可用）' }}
          </span>
        </div>
      </n-form-item>
      <p style="margin: 0; font-size: 12.5px; color: #64748b">
        保存时将自动剥离收款交付内容、卡密商品绑定、优惠码与表单自动回复等私有配置，避免泄露隐私信息。
      </p>
    </n-form>
    <template #footer>
      <n-space justify="end">
        <n-button :disabled="saving" @click="show = false">取消</n-button>
        <n-button type="primary" :loading="saving" :disabled="!title.trim()" @click="submit">确认保存</n-button>
      </n-space>
    </template>
  </n-modal>
</template>
