<script setup lang="ts">
import type { FieldSchema } from '@/types'

const model = defineModel<{url:string; newTab:boolean; nofollow:boolean}>({ required: true })
defineProps<{ field: FieldSchema; model?: Record<string, any> }>()

</script>

<template>
  <div class="lt-combo">
    <n-input v-model:value="model.url" placeholder="https:// 或 #锚点" clearable />
    <div class="lt-flex"><n-checkbox v-model:checked="model.newTab">新窗口</n-checkbox>
      <n-checkbox v-model:checked="model.nofollow">nofollow</n-checkbox></div>
  </div>
</template>
