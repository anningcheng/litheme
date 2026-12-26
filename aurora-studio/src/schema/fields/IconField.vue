<script setup lang="ts">
import type { FieldSchema } from '@/types'

const model = defineModel<string>({ required: true })
defineProps<{ field: FieldSchema; model?: Record<string, any> }>()
import {computed,ref} from 'vue'
import LtIcon from '@/components/LtIcon.vue'
const query=ref('')
const icons=computed(()=>Object.keys(window.LithemeStudio!.icons).filter(k=>k.includes(query.value.trim().toLowerCase())))
</script>

<template>
  <details class="lt-icon-select">
    <summary><LtIcon v-if="model" :name="model"/> {{model||'选择图标'}}</summary>
    <n-input v-model:value="query" placeholder="搜索图标，如 star" clearable />
    <n-button text size="small" @click="model=''">清空</n-button>
    <div class="lt-icon-picker__grid">
      <n-button v-for="key in icons" :key="key" class="lt-icon-picker__cell" quaternary size="small" :title="key" :class="{'is-active':model===key}" @click="model=key"><LtIcon :name="key"/></n-button>
    </div>
  </details>
</template>
