<script setup lang="ts">
import type { FieldSchema } from '@/types'

const model = defineModel<Record<string,any>>({ required: true })
defineProps<{ field: FieldSchema; model?: Record<string, any> }>()
const presets = {none:'无阴影',soft:'轻柔卡片',lift:'悬浮立体',glow:'品牌微光',custom:'自定义'}
</script>

<template>
  <div class="lt-combo">
    <div class="lt-choices lt-shadows"><n-button v-for="(label,key) in presets" :key="key" :data-shadow="key"
      size="small" :type="(model.preset===key) ? 'primary' : 'default'" :secondary="!!(model.preset===key)" :aria-pressed="model.preset===key" @click="model={...model,preset:key}">{{label}}</n-button></div>
    <template v-if="model.preset==='custom'">
      <div class="lt-flex"><label v-for="(label,k) in {x:'水平',y:'垂直',blur:'模糊'}" :key="k">{{label}}
        <n-input-number size="small" :show-button="false" v-model:value="model[k]" :min="k==='blur'?0:-80" :max="k==='blur'?120:80"/>
      </label></div>
      <n-color-picker v-model:value="model.color" :modes="['hex']"/>
    </template>
  </div>
</template>
