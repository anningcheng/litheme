<script setup lang="ts">
/**
 * Visual 24-column Grid Layout editor.
 * Supports one-click layout presets, proportional preview strip, spacious
 * per-column steppers (1–24), smart auto-balanced column add & equal split.
 */
import { computed } from 'vue'
import type { FieldSchema } from '../../types'

const model = defineModel<unknown>({ default: () => ['12', '12'] })
defineProps<{ field: FieldSchema; model?: Record<string, any> }>()

interface GridPreset {
  label: string
  cols: string[]
}

const PRESETS: GridPreset[] = [
  { label: '两栏等宽', cols: ['12', '12'] },
  { label: '三栏等宽', cols: ['8', '8', '8'] },
  { label: '四栏等宽', cols: ['6', '6', '6', '6'] },
  { label: '左宽右窄', cols: ['16', '8'] },
  { label: '左窄右宽', cols: ['8', '16'] },
  { label: '三栏居中', cols: ['6', '12', '6'] },
]

const widths = computed<string[]>(() => {
  if (Array.isArray(model.value) && model.value.length) {
    return model.value.map((w) => String(w ?? '12'))
  }
  return ['12', '12']
})

const total = computed(() => widths.value.reduce((sum, width) => sum + (Number(width) || 0), 0))

const statusClass = computed(() => {
  if (total.value === 24) return 'is-ok'
  if (total.value > 24) return 'is-over'
  return 'is-under'
})

function isPresetActive(cols: string[]): boolean {
  if (cols.length !== widths.value.length) return false
  return cols.every((c, i) => Number(c) === Number(widths.value[i]))
}

function applyPreset(cols: string[]): void {
  model.value = cols.map(Number)
}

function balanceTo24(count: number): string[] {
  const safe = Math.max(1, Math.min(6, count))
  const base = Math.floor(24 / safe)
  const remainder = 24 - base * safe
  return Array.from({ length: safe }, (_, idx) => String(base + (idx < remainder ? 1 : 0)))
}

function update(index: number, value: number | null): void {
  const next = widths.value.slice()
  const clamped = Math.max(1, Math.min(24, Math.round(Number(value ?? 0))))
  next[index] = String(clamped)
  model.value = next.map(Number)
}

function addColumn(): void {
  if (widths.value.length >= 6) return
  model.value = balanceTo24(widths.value.length + 1).map(Number)
}

function removeColumn(index: number): void {
  if (widths.value.length <= 1) return
  const next = widths.value.slice()
  next.splice(index, 1)
  model.value = next.map(Number)
}

function equalize(): void {
  model.value = balanceTo24(widths.value.length).map(Number)
}
</script>

<template>
  <div class="lt-columns-field">
    <!-- One-click layout presets -->
    <div class="lt-columns-presets" role="group" aria-label="常用栅格比例">
      <n-button
        v-for="preset in PRESETS"
        :key="preset.label"
        size="small"
        class="lt-columns-preset"
        :class="{ 'is-active': isPresetActive(preset.cols) }"
        :title="`${preset.label}（${preset.cols.join(' + ')}）`"
        @click="applyPreset(preset.cols)"
      >
        <span class="lt-columns-preset__bars" aria-hidden="true">
          <i v-for="(c, idx) in preset.cols" :key="idx" :style="{ flex: Number(c) || 1 }"></i>
        </span>
        <span class="lt-columns-preset__name">{{ preset.label }}</span>
      </n-button>
    </div>

    <!-- Live 24-column proportion preview bar -->
    <div class="lt-columns-preview" aria-label="当前栅格比例预览">
      <div
        v-for="(width, index) in widths"
        :key="index"
        class="lt-columns-preview__seg"
        :class="{ 'is-hidden': Number(width) === 0 }"
        :style="{ flex: Math.max(1, Number(width) || 1) }"
      >
        <span>{{ Number(width) === 0 ? '隐藏' : `${width}格` }}</span>
      </div>
    </div>

    <!-- Spacious per-column width controls -->
    <div class="lt-columns-cards">
      <div v-for="(width, index) in widths" :key="index" class="lt-columns-card">
        <div class="lt-columns-card__head">
          <span class="lt-columns-card__label">第 {{ index + 1 }} 列</span>
          <n-button
            v-if="widths.length > 1"
            size="small"
            quaternary type="error" class="lt-columns-card__del"
            title="删除此列"
            @click="removeColumn(index)"
          >
            ×
          </n-button>
        </div>
        <n-input-number
          :value="Number(width) || 0"
          :min="1"
          :max="24"
          size="small"
          button-placement="both"
          :aria-label="`第 ${index + 1} 列宽度`"
          @update:value="(value: number | null) => update(index, value)"
        />
      </div>
    </div>

    <!-- Footer status & quick actions -->
    <div class="lt-columns-field__foot">
      <span class="lt-columns-field__sum" :class="statusClass">
        共 {{ widths.length }} 列 · 合计 {{ total }}/24
        <template v-if="total > 24">（按比例分配）</template>
      </span>
      <span class="lt-columns-field__actions">
        <n-button size="small" class="lt-columns-act" @click="equalize">均分</n-button>
        <n-button size="small" type="primary" secondary class="lt-columns-act" :disabled="widths.length >= 6" @click="addColumn">
          + 添加列
        </n-button>
      </span>
    </div>
  </div>
</template>
