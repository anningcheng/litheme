<script setup lang="ts">
import type { FieldSchema } from '@/types'

const model = defineModel<string>({ required: true })
defineProps<{ field: FieldSchema; model?: Record<string, any> }>()

</script>

<template>
  <input v-model="model" class="lt-date-field__native" :type="field.type==='date'?'date':'datetime-local'">
</template>
