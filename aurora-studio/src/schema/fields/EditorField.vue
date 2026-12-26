<script setup lang="ts">
/**
 * Thin wrapper around WordPress TinyMCE.
 *
 * The hidden textarea is initialized with wp.editor.initialize(); content is
 * synced through TinyMCE change events into defineModel. On unmount the editor
 * is destroyed so repeat rows / switching modules never leak instances.
 * If TinyMCE is unavailable, a plain HTML textarea remains as a safe fallback.
 */
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import type { FieldSchema } from '../../types'

const props = defineProps<{ field: FieldSchema; model?: Record<string, any> }>()
const model = defineModel<string>({ default: '' })

const uid = Math.random().toString(36).slice(2, 10)
const editorId = `lt-editor-${uid}`
const failed = ref(false)
const ready = ref(false)
const fallback = ref(model.value || '')
let editor: any = null
let syncing = false

async function init(): Promise<void> {
  await nextTick()
  const wp = window.wp
  if (!wp || !wp.editor || typeof wp.editor.initialize !== 'function' || !window.tinymce) {
    failed.value = true
    return
  }
  try {
    wp.editor.initialize(editorId, {
      tinymce: {
        wpautop: true,
        toolbar1: 'formatselect,bold,italic,bullist,numlist,link,blockquote,alignleft,aligncenter,alignright',
        toolbar2: '',
        toolbar3: '',
        plugins: 'lists,link,wordpress,wplink,wptextpattern,hr',
        content_style: 'body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC",sans-serif;font-size:14px;line-height:1.75;color:#334155;padding:8px} p{margin:0 0 10px} ul,ol{padding-left:1.3em}',
        setup: (instance: any) => {
          instance.on('change keyup SetContent', () => {
            if (syncing) return
            const html = instance.getContent() || ''
            if (html !== model.value) model.value = html
          })
        },
      },
      quicktags: false,
      mediaButtons: false,
    })
    await new Promise((resolve) => setTimeout(resolve, 40))
    editor = window.tinymce.get(editorId) || null
    ready.value = !!editor
    if (!editor) failed.value = true
  } catch (error) {
    console.error('[Litheme] TinyMCE init failed', error)
    failed.value = true
  }
}

watch(model, (value) => {
  if (failed.value) fallback.value = value || ''
  if (!editor) return
  const current = editor.getContent() || ''
  if (current !== value) {
    syncing = true
    editor.setContent(value || '')
    syncing = false
  }
})

function onFallback(value: string): void {
  fallback.value = value
  model.value = value
}

onMounted(() => { void init() })

onBeforeUnmount(() => {
  try {
    window.wp?.editor?.remove(editorId)
  } catch {
    // Editor may already be removed by TinyMCE.
  }
  const remaining = window.tinymce?.get(editorId)
  if (remaining) remaining.remove()
  editor = null
})
</script>

<template>
  <div class="lt-editor-field">
    <textarea
      v-show="!failed"
      :id="editorId"
      :value="model"
      class="lt-editor-field__source"
      aria-hidden="true"
    ></textarea>
    <template v-if="failed">
      <n-input
        type="textarea"
        :value="fallback"
        :autosize="{ minRows: 6, maxRows: 16 }"
        @update:value="onFallback"
      />
      <p class="lt-field__hint">富文本编辑器未就绪，已切换为 HTML 文本编辑。</p>
    </template>
  </div>
</template>
