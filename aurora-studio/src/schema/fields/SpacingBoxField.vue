<script setup lang="ts">
import type { FieldSchema } from '@/types'

const model = defineModel<Record<string,any>>({ required: true })
defineProps<{ field: FieldSchema; model?: Record<string, any> }>()
function setSide(key:string, n:number|null) {
  if(n===null)return
  model.value = model.value.linked ? { ...model.value,top:n,bottom:n,right:n,left:n } : {...model.value,[key]:n}
}
function lock() {
  const { top, linked } = model.value
  model.value = linked ? { ...model.value,linked:false } : { ...model.value,linked:true,bottom:top,right:top,left:top }
}
</script>

<template>
  <div class="lt-space-box">
    <div class="lt-flex">
      <label v-for="(label,key) in {top:'上',right:'右',bottom:'下',left:'左'}" :key="key">
        <n-input-number size="small" :show-button="false" :value="model[key]" :min="field.name==='padding'?0:-500" :max="1000" @update:value="(v:number|null)=>setSide(key,v)"/>{{label}}
      </label>
    </div>
    <div class="lt-choices"><n-button size="small" :type="(model.linked) ? 'primary' : 'default'" :secondary="!!(model.linked)" :aria-pressed="model.linked" @click="lock">{{model.linked?'四边联动':'分别调整'}}</n-button>
      <n-button v-for="unit in ['px','%']" :key="unit" size="small" :type="(model.unit===unit) ? 'primary' : 'default'" :secondary="!!(model.unit===unit)" :aria-pressed="model.unit===unit" @click="model={...model,unit}">{{unit}}</n-button></div>
  </div>
</template>
