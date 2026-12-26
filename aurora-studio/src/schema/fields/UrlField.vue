<script setup lang="ts">
import type { FieldSchema } from '../../types'

const model = defineModel<string>({ default: '' })
defineProps<{ field: FieldSchema; model?: Record<string, any> }>()
</script>

<template>
  <n-input v-model:value="model" placeholder="https://example.com 或 #anchor" />
</template>
