<script setup lang="ts">
import { computed } from 'vue'
import { useBuilderStore } from '@/stores/builder'
const store=useBuilderStore()
const model=defineModel<string>({required:true})
const choices=computed(()=>store.savedModules.map(item=>({label:item.label,value:String(item.dbId)})))
function locate(){window.dispatchEvent(new CustomEvent('lt:library',{detail:model.value}))}
</script>
<template>
  <div class="lt-combo">
    <n-select filterable :options="choices" v-model:value="model" placeholder="搜索已保存模块"/>
    <n-button v-if="model" @click="locate">在我的模块中定位</n-button>
  </div>
</template>
