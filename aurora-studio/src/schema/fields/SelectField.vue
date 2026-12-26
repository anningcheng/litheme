<script setup lang="ts">
import { computed } from 'vue'
import type { FieldSchema } from '../../types'

const model = defineModel<string>({ default: '' })
const props = defineProps<{ field: FieldSchema; model?: Record<string, any> }>()

const options = computed(() =>
  Object.entries(props.field.options || {}).map(([value, label]) => ({
    label: String(label),
    value,
  })),
)
</script>

<template>
  <n-select filterable v-model:value="model" :options="options" placeholder="请选择" />
</template>
