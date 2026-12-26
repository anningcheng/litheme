<script setup lang="ts">
/**
 * Render a field map against a reactive model object. Used by module settings
 * and theme settings; child controls mutate the provided object in place so the
 * same instance is both the form state and the REST payload.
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
