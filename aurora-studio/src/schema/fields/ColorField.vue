<script setup lang="ts">
import type { FieldSchema } from '@/types'

const model = defineModel<string | Record<string, any>>({ required: true })
const props = defineProps<{ field: FieldSchema; model?: Record<string, any> }>()
import { computed } from 'vue'
const palette = window.LithemeStudio!.palette
const value = computed(() => typeof model.value === 'string'
  ? { mode:'solid', color:model.value, from:palette[0], to:palette[1], angle:135 }
  : model.value)
function update(key:string, color:string | number) {
  model.value = props.field.gradient ? { ...value.value, [key]:color } : String(color)
}
</script>

<template>
  <div class="lt-color">
    <div v-if="field.gradient" class="lt-choices">
      <n-button v-for="(label,key) in {solid:'纯色', gradient:'渐变'}" :key="key" size="small"
        :type="(value.mode===key) ? 'primary' : 'default'" :secondary="!!(value.mode===key)" :aria-pressed="value.mode===key" @click="update('mode',key)">{{ label }}</n-button>
    </div>
    <div class="lt-flex">
      <n-color-picker v-for="key in (value.mode==='gradient' ? ['from','to'] : ['color'])" :key="key"
        :value="value[key] || null" :modes="['hex']" :swatches="palette" :show-alpha="field.alpha !== false"
        @update:value="(color:string)=>update(key,color)" />
    </div>
    <div v-if="value.mode==='gradient'" class="lt-flex">
      <n-slider :value="value.angle" :max="360" @update:value="(n:number)=>update('angle',n)" />
      {{ value.angle }}°
    </div>
    <div v-else class="lt-swatches">
      <n-button v-for="(color,i) in palette" :key="i" :title="color" :aria-label="color" :style="{background:color}" text @click="update('color',color)" />
    </div>
  </div>
</template>
