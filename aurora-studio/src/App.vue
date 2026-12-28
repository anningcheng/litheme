<script setup lang="ts">
/**
 * 管理后台根组件：根据 PHP 提供的页面标识，仅动态加载 BuilderApp 或 SettingsApp，
 * 避免设置页带入搭建器或拖拽排序相关代码。
 */
import { computed, defineAsyncComponent } from 'vue'
import { zhCN, dateZhCN, type GlobalThemeOverrides } from 'naive-ui'

const BuilderApp = defineAsyncComponent(() => import('@/views/builder/BuilderApp.vue'))
const SettingsApp = defineAsyncComponent(() => import('@/views/settings/SettingsApp.vue'))
const SaasApp = defineAsyncComponent(() => import('@/views/saas/SaasApp.vue'))
const CommerceApp = defineAsyncComponent(() => import('@/views/commerce/CommerceApp.vue'))

const root = computed(() => {
  const screen = window.LithemeStudio?.screen
  if (screen === 'settings') return SettingsApp
  if (screen === 'saas') return SaasApp
  if (screen === 'commerce') return CommerceApp
  return BuilderApp
})

const themeOverrides: GlobalThemeOverrides = {
  common: {
    primaryColor: '#2563eb',
    primaryColorHover: '#1d4ed8',
    primaryColorPressed: '#1e40af',
    primaryColorSuppl: '#3b82f6',
    borderRadius: '8px',
    borderRadiusSmall: '6px',
    fontFamily: '"PingFang SC", "Hiragino Sans GB", "Microsoft YaHei", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
    fontSize: '13px',
    textColorBase: '#0f172a',
    textColor2: '#1e293b',
    textColor3: '#64748b',
    placeholderColor: '#94a3b8',
    borderColor: '#dce3ee',
    heightMedium: '34px',
    heightSmall: '30px',
  },
  Button: {
    fontWeight: '500',
    borderRadiusMedium: '7px',
    borderRadiusSmall: '6px',
    borderRadiusTiny: '5px',
    paddingMedium: '0 14px',
    paddingSmall: '0 12px',
  },
  Input: {
    heightMedium: '34px',
    heightSmall: '30px',
    paddingMedium: '0 12px',
    paddingSmall: '0 10px',
    borderRadius: '7px',
    color: '#ffffff',
    colorFocus: '#ffffff',
    border: '1px solid #d8e1ee',
    borderHover: '1px solid #93c5fd',
    borderFocus: '1px solid #2563eb',
    boxShadowFocus: '0 0 0 3px rgba(37, 99, 235, 0.12)',
    caretColor: '#2563eb',
  },
  Select: {
    peers: {
      InternalSelection: {
        heightMedium: '34px',
        heightSmall: '30px',
        borderRadius: '7px',
        color: '#ffffff',
        colorActive: '#ffffff',
        border: '1px solid #d8e1ee',
        borderHover: '1px solid #93c5fd',
        borderFocus: '1px solid #2563eb',
        borderActive: '1px solid #2563eb',
        boxShadowFocus: '0 0 0 3px rgba(37, 99, 235, 0.12)',
        boxShadowActive: '0 0 0 3px rgba(37, 99, 235, 0.12)',
        paddingSingle: '0 28px 0 12px',
      },
      InternalSelectMenu: {
        borderRadius: '8px',
        optionTextColorActive: '#2563eb',
        optionColorActive: '#eff6ff',
        optionColorPending: '#f8fafc',
      },
    },
  },
  Popover: {
    borderRadius: '10px',
    padding: '12px 14px',
    boxShadow: '0 10px 28px rgba(15, 23, 42, 0.12), 0 2px 6px rgba(15, 23, 42, 0.05)',
  },
  Switch: {
    railColorActive: '#2563eb',
  },
  Slider: {
    fillColor: '#2563eb',
    fillColorHover: '#1d4ed8',
  },
}
</script>

<template>
  <n-config-provider :locale="zhCN" :date-locale="dateZhCN" :theme-overrides="themeOverrides">
    <n-message-provider placement="top" :max="3">
      <component :is="root" />
    </n-message-provider>
  </n-config-provider>
</template>
