<script setup lang="ts">
import { computed } from 'vue'
import type { FieldSchema } from '../../types'

const model = defineModel<string>({ default: '0' })
defineProps<{ field: FieldSchema; model?: Record<string, any> }>()

const isOn = computed({
  get: () => model.value === '1',
  set: (value: boolean) => { model.value = value ? '1' : '0' },
})
</script>

<template>
  <div class="lt-toggle-row">
    <n-switch v-model:value="isOn" size="small" />
    <span class="lt-toggle-row__text">{{ isOn ? '已开启' : '已关闭' }}</span>
  </div>
</template>
