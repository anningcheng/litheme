<script setup lang="ts">
import type { FieldSchema } from '@/types'

const model = defineModel<{id:number;url:string}>({ required: true })
defineProps<{ field: FieldSchema; model?: Record<string, any> }>()
import { pickMedia } from '@/composables/useMediaPicker'
async function select() {
  const [item] = await pickMedia({title:'选择图片',buttonText:'使用图片'})
  if(item) model.value={id:Number(item.id),url:item.url || ''}
}
</script>

<template>
  <div class="lt-combo">
    <n-button size="small" class="lt-media-preview" @click="select">
      <img v-if="model.url" :src="model.url" alt="更换图片"><span v-else>＋ 选择图片</span>
    </n-button>
    <n-input :value="model.url" placeholder="或输入图片地址" clearable @update:value="(url:string)=>model={id:0,url}" />
  </div>
</template>
