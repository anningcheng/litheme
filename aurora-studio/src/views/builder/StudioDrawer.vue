<script setup lang="ts">
import { NDrawer, NDrawerContent } from 'naive-ui'

withDefaults(defineProps<{
  show: boolean
  title: string
  placement?: 'left' | 'right'
  width?: number
  panelClass?: string
}>(), { placement: 'right', width: 390, panelClass: '' })
defineEmits<{ close: [] }>()
</script>

<template>
  <n-drawer
    to=".lt-ve__body"
    :show="show"
    :class="['lt-studio-drawer', panelClass]"
    :placement="placement"
    :width="width"
    :z-index="25"
    :show-mask="false"
    :mask-closable="false"
    :trap-focus="false"
    :auto-focus="false"
    :block-scroll="false"
    :close-on-esc="false"
    :aria-label="title"
    @update:show="(open: boolean) => { if (!open) $emit('close') }"
  >
    <n-drawer-content closable :body-content-style="{ padding: 0, height: '100%' }"
      :header-style="{ padding: '16px 18px' }" :footer-style="{ padding: '14px 18px' }">
      <template #header><slot name="header">{{ title }}</slot></template>
      <slot/>
      <template v-if="$slots.footer" #footer><slot name="footer"/></template>
    </n-drawer-content>
  </n-drawer>
</template>
