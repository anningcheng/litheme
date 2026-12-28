<script setup lang="ts">
/**
 * 无障碍友好的标签式单选选择器，支持整洁地多行换行，
 * 不会被截断高度，也不会遮挡后续字段。
 */
import { computed } from 'vue'
import type { FieldSchema } from '../../types'

const model = defineModel<string>({ default: '' })
const props = defineProps<{ field: FieldSchema; model?: Record<string, any> }>()

const options = computed(() => Object.entries(props.field.options || {}))
const normalized = computed(() => String(model.value ?? ''))
</script>

<template>
  <div class="lt-radio-chips" role="radiogroup" :aria-label="field.label">
    <n-button
      v-for="[value, label] in options"
      :key="value"
      size="small"
      role="radio"
      class="lt-radio-chip"
      :class="{ 'is-active': normalized === String(value) }"
      :type="normalized===String(value)?'primary':'default'" :secondary="normalized===String(value)" :aria-checked="normalized === String(value)" 
      @click="model = String(value)"
    >
      {{ label }}
    </n-button>
  </div>
</template>
