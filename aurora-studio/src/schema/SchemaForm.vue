<script setup lang="ts">
/**
 * 将字段映射渲染到响应式模型对象上，供模块设置与主题设置使用；
 * 子控件直接原地修改传入的对象，因此同一个实例既是表单状态，
 * 也是 REST 请求载荷。
 */
import FieldControl from './FieldControl.vue'
import type { FieldSchema } from '../types'

withDefaults(
  defineProps<{
    fields: Record<string, FieldSchema>
    model: Record<string, any>
    layout?: 'vertical' | 'horizontal'
  }>(),
  { layout: 'vertical' },
)
</script>

<template>
  <div class="lt-schema-form">
    <FieldControl
      v-for="(field, key) in fields"
      :key="key"
      :field="field"
      :model="model"
      :model-value="model[key]"
      :layout="layout"
      @update:model-value="(value) => (model[key] = value)"
    />
  </div>
</template>
