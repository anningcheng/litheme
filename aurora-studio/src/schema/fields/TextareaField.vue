<script setup lang="ts">
import type { FieldSchema } from '../../types'

const model = defineModel<string>({ default: '' })
defineProps<{ field: FieldSchema; model?: Record<string, any> }>()
</script>

<template>
  <n-input
    v-model:value="model"
    type="textarea"
    :class="{ 'lt-code-input': !!field.code || field.type==='code' }"
    :autosize="{ minRows: field.code ? 7 : 3, maxRows: 16 }"
    placeholder="请输入"
  />
</template>
