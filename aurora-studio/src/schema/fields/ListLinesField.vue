<script setup lang="ts">
import type { FieldSchema } from '@/types'

const model = defineModel<{text:string; checked:boolean}[]>({ required: true })
defineProps<{ field: FieldSchema; model?: Record<string, any> }>()
function add() { model.value=[...model.value,{text:'',checked:true}] }
</script>

<template>
  <div class="lt-combo">
    <div v-for="(line,i) in model" :key="i" class="lt-flex">
      <n-checkbox v-if="field.checkable" v-model:checked="line.checked" aria-label="包含此项"/>
      <n-input v-model:value="line.text" :style="{textDecoration:line.checked?'':'line-through'}" @keydown.enter.prevent="add" />
      <n-button size="tiny" quaternary type="error" aria-label="移除本行" @click="model=model.filter((_,n)=>n!==i)">×</n-button>
    </div>
    <n-button dashed block :disabled="model.length>=100" @click="add">添加一行</n-button>
  </div>
</template>
