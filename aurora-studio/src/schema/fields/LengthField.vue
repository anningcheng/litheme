<script setup lang="ts">
import type { FieldSchema } from '../../types'

const model = defineModel<string>({ default: '0px' })
defineProps<{ field: FieldSchema; model?: Record<string, any> }>()
</script>

<template>
  <n-input v-model:value="model" placeholder="例如 64px / 2rem / 100% / auto" />
</template>
