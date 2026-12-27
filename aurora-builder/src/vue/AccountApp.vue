<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue'
import { darkTheme, NConfigProvider, type GlobalThemeOverrides } from 'naive-ui'
import type { AuthView, EditorLoader, MemberView } from './account'
import AuthForm from './AuthForm.vue'
import MemberCenter from './MemberCenter.vue'

defineProps<{ initial: AuthView | MemberView; loadEditor: EditorLoader }>()
const css = getComputedStyle(document.documentElement)
const isDark = ref(document.documentElement.dataset.ltTheme === 'dark')
function updateTheme() {
  isDark.value = document.documentElement.dataset.ltTheme === 'dark'
}
document.addEventListener('lt:theme', updateTheme)
onBeforeUnmount(() => document.removeEventListener('lt:theme', updateTheme))
const primary = css.getPropertyValue('--lt-brand').trim()
const hover = css.getPropertyValue('--lt-brand-hover').trim()
const theme: GlobalThemeOverrides = {
  common: {
    primaryColor: primary,
    primaryColorHover: hover,
    primaryColorPressed: hover,
    primaryColorSuppl: primary,
    fontFamily: 'var(--lt-font-family)',
    textColorBase: '#172c45',
    textColor2: '#233c56',
    borderColor: '#d7e0eb',
    borderRadius: '8px',
    heightLarge: '44px',
    heightMedium: '38px',
  },
  Button: { fontWeight: '550' },
  Input: { colorFocus: '#fff', borderHover: '1px solid ' + primary },
}
const darkOverrides: GlobalThemeOverrides = {
  common: {
    ...theme.common,
    primaryColor: '#82baff', primaryColorHover: '#a6ceff', primaryColorPressed: '#70a9f2',
    primaryColorSuppl: '#82baff', textColorBase: '#edf3fc', textColor2: '#d3e1f3', borderColor: '#34455a',
    placeholderColor: '#b3c3d8',
  },
  Button: theme.Button,
  Input: { colorFocus: '#101722', borderHover: '1px solid #82baff' },
}
</script>

<template>
  <n-config-provider abstract cls-prefix="ltu" :theme="isDark ? darkTheme : null" :theme-overrides="isDark ? darkOverrides : theme">
    <MemberCenter v-if="initial.member" :initial="initial" :load-editor="loadEditor" />
    <AuthForm v-else :view="initial" />
  </n-config-provider>
</template>
