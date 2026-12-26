<script setup lang="ts">
import { computed } from 'vue'
import type { FieldSchema } from '../../types'

const model = defineModel<unknown>({ default: () => [] })
const props = defineProps<{ field: FieldSchema; model?: Record<string, any> }>()

const options = computed(() =>
  Object.entries(props.field.options || {}).map(([value, label]) => ({
    label: String(label),
    value,
  })),
)

const selected = computed<string[]>({
  get: () => {
    if (Array.isArray(model.value)) return model.value.map(String)
    return model.value === '' || model.value === null || model.value === undefined ? [] : [String(model.value)]
  },
  set: (value) => {
    model.value = value
  },
})
</script>

<template>
  <n-select v-model:value="selected" multiple :options="options" placeholder="请选择" />
</template>
