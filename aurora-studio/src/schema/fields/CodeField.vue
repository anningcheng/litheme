<script setup lang="ts">
import { onMounted, onBeforeUnmount, ref, watch } from 'vue'

interface CodeEditor {
  getValue(): string
  setValue(text: string): void
  on(name: 'change', handler: () => void): void
  toTextArea(): void
}

const model = defineModel<string>({ required: true })
const source = ref<HTMLTextAreaElement>()
let editor: CodeEditor | undefined

onMounted(() => {
  const api = window.wp?.codeEditor
  if (!api || !source.value) return
  const instance: CodeEditor = api.initialize(source.value, {
    codemirror: { mode: 'htmlmixed', lineWrapping: true, lineNumbers: true, tabSize: 2 },
  }).codemirror
  editor = instance
  instance.on('change', () => { model.value = instance.getValue() })
})
watch(model, (text) => {
  if (editor && text !== editor.getValue()) editor.setValue(text)
})
onBeforeUnmount(() => editor?.toTextArea())
</script>

<template>
  <div class="lt-code">
    <textarea ref="source" v-model="model" rows="9" aria-label="嵌入代码" spellcheck="false" />
  </div>
</template>
<style scoped>
.lt-code { min-width:0 }
.lt-code textarea, .lt-code :deep(.CodeMirror) { width:100%; font:13px/1.7 Consolas, monospace; border:1px solid #d9e3ef; border-radius:6px }
</style>
