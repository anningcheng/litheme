<script setup lang="ts">
import { NButton, NTooltip } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'

defineOptions({ inheritAttrs: false })
defineProps<{ icon:string; label:string; hint?:string; active?:boolean; disabled?:boolean }>()
</script>

<template>
  <n-tooltip placement="bottom" :delay="300" :duration="100">
    <template #trigger>
      <n-button v-bind="$attrs" :aria-label="label" :type="active ? 'primary' : 'default'"
        :secondary="active" :quaternary="!active" :disabled="disabled" :focusable="true">
        <template #icon><LtIcon :name="icon" :size="17"/></template>
      </n-button>
    </template>
    {{ hint || label }}
  </n-tooltip>
</template>
