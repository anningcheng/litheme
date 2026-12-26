<script setup lang="ts">
import { computed } from 'vue'
import type { FieldSchema } from '../../types'
import { pickMedia } from '../../composables/useMediaPicker'
import LtIcon from '../../components/LtIcon.vue'

const model = defineModel<string>({ default: '' })
defineProps<{ field: FieldSchema; model?: Record<string, any> }>()

const previewUrl = computed(()=>model.value)

async function choose(): Promise<void> {
  const items = await pickMedia({ title: '选择图片', buttonText: '使用此图片' })
  if (items.length) {
    const item = items[0]
    model.value = item.sizes?.large?.url || item.url || ''
  }
}
</script>

<template>
  <div class="lt-media-field">
    <div class="lt-media-field__thumb" :class="{ 'is-empty': !previewUrl }" @click="choose">
      <img v-if="previewUrl" :src="previewUrl" alt="已选图片预览">
      <span v-else class="lt-media-field__placeholder">
        <LtIcon name="image" :size="20" />
        <span>未选择图片</span>
      </span>
    </div>
    <div class="lt-media-field__body">
      <div class="lt-media-field__actions">
        <n-button size="small" type="primary" secondary @click="choose">
          {{ model ? '更换图片' : '选择图片' }}
        </n-button>
        <n-button v-if="model" size="small" quaternary @click="model = ''">移除</n-button>
      </div>
      <n-input v-model:value="model" size="small" clearable placeholder="或直接粘贴图片地址" />
    </div>
  </div>
</template>
