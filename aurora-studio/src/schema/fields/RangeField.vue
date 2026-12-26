<script setup lang="ts">
import { computed } from 'vue'
import type { FieldSchema } from '../../types'

const model = defineModel<number>({ default: 0 })
const props = defineProps<{ field: FieldSchema; model?: Record<string, any> }>()

const numeric = computed(() => Number(model.value) || 0)
const min = computed(() => (typeof props.field.min === 'number' ? props.field.min : 0))
const max = computed(() => (typeof props.field.max === 'number' ? props.field.max : 100))
const step = computed(() => (typeof props.field.step === 'number' ? props.field.step : 1))

function onSlide(value: number): void {
  model.value = Number(value)
}

function onNumber(value: number | null): void {
  if (value !== null && value !== undefined) model.value = Number(value)
}
</script>

<template>
  <div class="lt-range-field">
    <n-slider v-if="field.type==='range'" :value="numeric" :min="min" :max="max" :step="step" @update:value="onSlide" />
    <n-input-number :value="numeric" :min="min" :max="max" :step="step" size="small" @update:value="onNumber" />
    <span v-if="field.unit">{{field.unit}}</span>
  </div>
</template>
