<script setup lang="ts">
import type { FieldSchema } from '@/types'

const model = defineModel<Record<string,any>>({ required: true })
defineProps<{ field: FieldSchema; model?: Record<string, any> }>()

</script>

<template>
  <div class="lt-combo">
    <div class="lt-choices"><n-button v-for="(label,key) in {none:'无',solid:'实线',dashed:'虚线',dotted:'点线'}" :key="key" size="small"
      :type="(model.style===key) ? 'primary' : 'default'" :secondary="!!(model.style===key)" :aria-pressed="model.style===key" @click="model={...model,style:key}">{{label}}</n-button></div>
    <div v-if="model.style!=='none'" class="lt-flex">
      <n-slider v-model:value="model.width" :min="1" :max="8" /> {{model.width}}px
      <n-color-picker v-model:value="model.color" :modes="['hex']" style="max-width:90px"/>
    </div>
  </div>
</template>
