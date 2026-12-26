<script setup lang="ts">
import type { FieldSchema } from '@/types'

const model = defineModel<string>({ required: true })
defineProps<{ field: FieldSchema; model?: Record<string, any> }>()
import { ref,watch } from 'vue'
const presets = ['auto','16:9','4:3','3:2','1:1','9:16']
const custom=ref(!presets.includes(model.value))
const sizes=ref(model.value==='auto'?[16,9]:model.value.split(':').map(Number))
watch(model,v=>{if(v==='auto')custom.value=false})
</script>

<template>
  <div class="lt-combo">
    <div class="lt-choices">
      <n-button v-for="r in presets" :key="r" size="small" :type="(!custom&&model===r) ? 'primary' : 'default'" :secondary="!!(!custom&&model===r)" :aria-pressed="!custom&&model===r" @click="custom=false;model=r">{{r==='auto'?'自动':r}}</n-button>
      <n-button size="small" :type="(custom) ? 'primary' : 'default'" :secondary="!!(custom)" :aria-pressed="custom" @click="custom=true;model=sizes.join(':')">自定义</n-button>
    </div>
    <div v-if="custom" class="lt-flex">
      <label v-for="(label,i) in ['宽','高']" :key="i">{{label}}
        <n-input-number :value="sizes[i]" :min="1" :max="9999" @update:value="(v:number|null)=>{if(v){sizes[i]=v;model=sizes.join(':')}}"/>
      </label>
    </div>
  </div>
</template>
