<script setup lang="ts">
/** 商城后台通用指标卡。 */
defineProps<{ label: string; value: string | number; sub?: string }>()
</script>

<template>
  <div class="ltc-stat">
    <div class="ltc-stat__body">
      <span class="ltc-stat__label">{{ label }}</span>
      <strong class="ltc-stat__value">{{ value }}</strong>
      <span v-if="sub" class="ltc-stat__sub">{{ sub }}</span>
    </div>
  </div>
</template>
