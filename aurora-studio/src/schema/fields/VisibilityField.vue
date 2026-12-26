<script setup lang="ts">
import type { FieldSchema } from '@/types'

const model = defineModel<Record<string,boolean>>({ required: true })
defineProps<{ field: FieldSchema; model?: Record<string, any> }>()

</script>

<template>
  <div class="lt-flex">
    <n-checkbox v-for="(label,key) in {pc:'桌面',tablet:'平板',mobile:'手机'}" :key="key" v-model:checked="model[key]">{{label}}</n-checkbox>
  </div>
</template>
