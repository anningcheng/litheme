<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue'
import { NTooltip } from 'naive-ui'

const props = defineProps<{ iframe: HTMLIFrameElement }>()
const tip = ref<{ text: string; x: number; y: number; placement: 'top' | 'bottom' } | null>(null)
let active: HTMLButtonElement | null = null
let timer: number | undefined

function hide() {
  clearTimeout(timer)
  active = null
  tip.value = null
}

function enter(event: PointerEvent | FocusEvent) {
  const button = event.target as HTMLButtonElement
  if (!button.matches?.('.lt-node-toolbar button[data-lt-action]')) return
  if ('pointerType' in event && (event.pointerType === 'touch' || event.buttons)) return
  if (event.type === 'focusin' && !button.matches(':focus-visible')) return
  hide()
  active = button
  timer = window.setTimeout(() => {
    if (!button.isConnected || button.closest('.is-popconfirm-open, .lt-is-sorting')) return
    const text = button.getAttribute('aria-description') || button.getAttribute('aria-label')
    if (!text) return
    // Naive UI positions the tooltip in the workbench viewport, outside the iframe.
    const frame = props.iframe.getBoundingClientRect()
    const rect = button.getBoundingClientRect()
    const above = rect.top >= 60
    tip.value = {
      text,
      placement: above ? 'top' : 'bottom',
      x: frame.left + props.iframe.clientLeft + rect.left + rect.width / 2,
      y: frame.top + props.iframe.clientTop + (above ? rect.top : rect.bottom),
    }
  }, 300)
}

function leave(event: Event) {
  if (event.target === active) hide()
}

// Capture non-bubbling pointer events on the button, including disabled buttons.
const controller = new AbortController()
const options = { capture: true, signal: controller.signal }
const doc = props.iframe.contentDocument!
const win = props.iframe.contentWindow!
doc.addEventListener('pointerenter', enter, options)
doc.addEventListener('pointerleave', leave, options)
doc.addEventListener('focusin', enter, options)
doc.addEventListener('focusout', leave, options)
for (const type of ['pointerdown', 'keydown', 'scroll', 'resize', 'lt:unmount']) {
  win.addEventListener(type, hide, options)
}
win.addEventListener('blur', hide, { signal: controller.signal })
window.addEventListener('keydown', hide, options)

onBeforeUnmount(() => {
  controller.abort()
  hide()
})
</script>

<template>
  <n-tooltip v-if="tip" trigger="manual" show :placement="tip.placement" :x="tip.x" :y="tip.y"
    style="pointer-events: none" role="tooltip">
    {{ tip.text }}
  </n-tooltip>
</template>
