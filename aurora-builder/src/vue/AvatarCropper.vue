<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { NButton, NSpin } from 'naive-ui'
import { VueCropper } from 'vue-cropper/dist/vue-cropper.es.js'
import { avatarFileError } from './account'
import 'vue-cropper/dist/index.css'
import '../scss/avatar.scss'

const props = defineProps<{ file: File; endpoint: string; nonce: string }>()
const emit = defineEmits<{ close: []; saved: [url: string, unread: number] }>()

// vue-cropper 1.0.3 reports the unscaled image's top-left and rotates about its centre.
interface Cropper {
  imgs: string
  w: number
  h: number
  trueWidth: number
  trueHeight: number
  cropW: number
  scale: number
  x: number
  y: number
  rotate: number
  getCropAxis(): { x1: number; y1: number }
  goAutoCrop(): void
  leaveImg(): void
  getCropBlob(callback: (blob: Blob | null) => void): void
}
const dialog = ref<HTMLDialogElement>()
const area = ref<HTMLElement>()
const picker = ref<HTMLInputElement>()
const editor = ref<Cropper>()
const source = ref('')
const size = ref(0)
const ready = ref(false)
const busy = ref(false)
const progress = ref(0)
const error = ref('')
const disabled = computed(() => busy.value || !ready.value)
let request: XMLHttpRequest | undefined

const zoom = computed(() => {
  const c = editor.value
  return c?.cropW ? Math.round((100 * c.scale * Math.min(c.trueWidth, c.trueHeight)) / c.cropW) : 100
})
// Reading the same transform as the crop surface avoids stale previews on the last drag frame.
const preview = computed(() => {
  const c = editor.value
  if (!ready.value || !c?.cropW) return
  const box = c.getCropAxis()
  const percent = (px: number) => (100 * px) / c.cropW + '%'
  return {
    width: percent(c.trueWidth * c.scale),
    height: percent(c.trueHeight * c.scale),
    left: percent(c.x + c.trueWidth / 2 - box.x1),
    top: percent(c.y + c.trueHeight / 2 - box.y1),
    transform: 'translate(-50%, -50%) rotate(' + c.rotate * 90 + 'deg)',
  }
})

function position(c: Cropper, dx: number, dy: number) {
  const vertical = c.rotate % 2 !== 0
  function limit(offset: number, dimension: number) {
    const max = Math.max(0, (dimension * c.scale - size.value) / 2)
    return Math.max(-max, Math.min(max, offset))
  }
  c.x = (c.w - c.trueWidth) / 2 + limit(dx, vertical ? c.trueHeight : c.trueWidth)
  c.y = (c.h - c.trueHeight) / 2 + limit(dy, vertical ? c.trueWidth : c.trueHeight)
}

function transform(value: number, rotate = false) {
  const c = editor.value
  if (!c || disabled.value) return
  const scale = (size.value * Math.max(100, Math.min(400, value))) / 100 / Math.min(c.trueWidth, c.trueHeight)
  const ratio = scale / c.scale
  const dx = (c.x + (c.trueWidth - c.w) / 2) * ratio
  const dy = (c.y + (c.trueHeight - c.h) / 2) * ratio
  c.scale = scale
  c.w = area.value!.clientWidth
  c.h = area.value!.clientHeight
  if (rotate) c.rotate = (c.rotate + 1) % 4
  position(c, rotate ? -dy : dx, rotate ? dx : dy)
}

function reset() {
  const c = editor.value
  if (!c) return
  c.rotate = 0
  transform(125)
  position(c, 0, 0)
}

function nudge(event: KeyboardEvent) {
  const c = editor.value
  if (!c || disabled.value) return
  const step = event.shiftKey ? 10 : 1
  const dx = event.key === 'ArrowLeft' ? -step : event.key === 'ArrowRight' ? step : 0
  const dy = event.key === 'ArrowUp' ? -step : event.key === 'ArrowDown' ? step : 0
  if (!dx && !dy) return
  event.preventDefault()
  position(c, c.x + (c.trueWidth - c.w) / 2 + dx, c.y + (c.trueHeight - c.h) / 2 + dy)
}

// vue-cropper scales by pixels divided by the source image width. Use the
// distance ratio instead and keep the point under the fingers in place.
function fingers(touches: TouchList) {
  const a = touches[0]
  const b = touches[1] || a
  const box = area.value!.getBoundingClientRect()
  return {
    x: (a.clientX + b.clientX - box.left - box.right) / 2,
    y: (a.clientY + b.clientY - box.top - box.bottom) / 2,
    distance: Math.max(1, Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY)),
  }
}
let gesture: { x: number; y: number; distance: number; scale: number } | undefined
function startTouch(event: TouchEvent) {
  const c = editor.value
  gesture = undefined
  if (!c || disabled.value || !event.touches.length) return
  const point = fingers(event.touches)
  gesture = {
    x: point.x - (c.x + (c.trueWidth - c.w) / 2),
    y: point.y - (c.y + (c.trueHeight - c.h) / 2),
    distance: point.distance,
    scale: c.scale,
  }
}
function moveTouch(event: TouchEvent) {
  const c = editor.value
  if (!c || disabled.value || !gesture) return
  const point = fingers(event.touches)
  const minimum = size.value / Math.min(c.trueWidth, c.trueHeight)
  c.scale = Math.max(minimum, Math.min(minimum * 4, (gesture.scale * point.distance) / gesture.distance))
  const ratio = c.scale / gesture.scale
  position(c, point.x - gesture.x * ratio, point.y - gesture.y * ratio)
}

function loaded(state: string) {
  ready.value = state === 'success'
  if (ready.value) reset()
  else error.value = '无法读取图片，请重新选择。'
}
const resize = new ResizeObserver(() => {
  if (!area.value || busy.value) return
  const { clientWidth, clientHeight } = area.value
  const diameter = Math.floor(Math.min(clientWidth, clientHeight) * 0.8)
  const recenter = diameter === size.value
  size.value = diameter
  transform(zoom.value)
  // The cropper watches the box dimensions but ignores changes to the surrounding canvas.
  if (recenter && ready.value) editor.value?.goAutoCrop()
})

function releaseImage() {
  gesture = undefined
  const c = editor.value
  if (c) {
    c.leaveImg()
    if (c.imgs) URL.revokeObjectURL(c.imgs)
  }
  URL.revokeObjectURL(source.value)
}
function replace() {
  const input = picker.value!
  const file = input.files?.[0]
  input.value = ''
  if (!file) return
  error.value = avatarFileError(file)
  if (error.value) return
  releaseImage()
  ready.value = false
  source.value = URL.createObjectURL(file)
}

async function save() {
  const c = editor.value
  if (!c || disabled.value) return
  busy.value = true
  error.value = ''
  progress.value = 0
  // The cropper only calls back after a successful image decode.
  const blob = await new Promise<Blob | null>((resolve) => {
    const timeout = window.setTimeout(() => resolve(null), 10000)
    c.getCropBlob((result) => {
      clearTimeout(timeout)
      resolve(result)
    })
  }).catch(() => null)
  if (!blob) {
    error.value = '裁剪失败，请重新选择图片。'
    busy.value = false
    return
  }
  if (!dialog.value?.open) return
  const endpoint = new URL(props.endpoint, location.href)
  if (endpoint.origin !== location.origin) {
    error.value = '头像上传地址与当前站点不同，请联系管理员。'
    busy.value = false
    return
  }
  const data = new FormData()
  data.set('action', 'lt_avatar')
  data.set('nonce', props.nonce)
  data.set('avatar', blob, 'avatar.jpg')
  const xhr = new XMLHttpRequest()
  request = xhr
  xhr.open('POST', endpoint.href)
  xhr.timeout = 30000
  xhr.responseType = 'json'
  xhr.upload.onprogress = (event) => {
    if (event.lengthComputable) progress.value = Math.round((100 * event.loaded) / event.total)
  }
  xhr.onloadend = () => {
    busy.value = false
    const result = xhr.response
    if (xhr.status === 200 && result?.success && typeof result.data?.url === 'string') {
      emit('saved', result.data.url, result.data.unread)
    } else {
      error.value = typeof result?.data === 'string' ? result.data : '头像保存失败，请检查网络后重试。'
    }
  }
  xhr.send(data)
}

onMounted(() => {
  dialog.value!.showModal()
  resize.observe(area.value!)
  source.value = URL.createObjectURL(props.file)
})
onBeforeUnmount(() => {
  resize.disconnect()
  if (request) {
    request.onloadend = null
    request.abort()
  }
  releaseImage()
  dialog.value?.close()
})
</script>

<template>
  <dialog
    ref="dialog"
    class="lt-avatar-editor"
    aria-labelledby="lt-crop-title"
    @cancel.prevent="!busy && emit('close')"
  >
    <header>
      <div>
        <h2 id="lt-crop-title">裁剪头像</h2>
        <p>拖动图片，让头像位于圆圈内。</p>
      </div>
      <button type="button" aria-label="关闭" :disabled="busy" @click="emit('close')">
        <svg viewBox="0 0 24 24"><path d="m6 6 12 12M6 18 18 6" /></svg>
      </button>
    </header>
    <div class="lt-crop-layout">
      <div class="lt-crop-workspace">
        <div
          ref="area"
          class="lt-crop-surface"
          :class="{ 'is-busy': busy }"
          tabindex="0"
          role="group"
          aria-label="头像裁剪区域，可用方向键移动图片"
          @keydown="nudge"
          @touchstart.capture.stop.prevent="startTouch"
          @touchmove.capture.stop.prevent="moveTouch"
          @touchend="startTouch"
          @touchcancel="startTouch"
          @wheel.prevent="transform(zoom - Math.sign($event.deltaY) * 5)"
        >
          <VueCropper
            v-if="size && source"
            :key="source"
            ref="editor"
            :img="source"
            output-type="jpeg"
            aria-hidden="true"
            :output-size="0.92"
            :high="false"
            :enlarge="400 / size"
            mode="cover"
            auto-crop
            :auto-crop-width="size"
            :auto-crop-height="size"
            fixed
            fixed-box
            center-box
            :info="false"
            :can-move-box="false"
            :can-scale="false"
            @img-load="loaded"
          />
          <div v-if="!ready" class="lt-crop-loading">
            <n-spin v-if="!error" size="small" />{{ error ? '图片不可用' : '正在读取图片…' }}
          </div>
        </div>
        <div class="lt-crop-scale">
          <button
            type="button"
            aria-label="缩小"
            :disabled="disabled || zoom <= 100"
            @click="transform(zoom - 10)"
          >
            <svg viewBox="0 0 24 24"><path d="M5 12h14" /></svg>
          </button>
          <input
            type="range"
            aria-label="缩放比例"
            :aria-valuetext="zoom + '%'"
            min="100"
            max="400"
            :style="{ '--filled': (zoom - 100) / 3 + '%' }"
            :value="zoom"
            :disabled="disabled"
            @input="transform(($event.target as HTMLInputElement).valueAsNumber)"
          />
          <button
            type="button"
            aria-label="放大"
            :disabled="disabled || zoom >= 400"
            @click="transform(zoom + 10)"
          >
            <svg viewBox="0 0 24 24"><path d="M5 12h14M12 5v14" /></svg>
          </button>
          <span>{{ zoom }}%</span>
        </div>
        <div class="lt-crop-tools">
          <n-button quaternary :disabled="disabled" @click="transform(zoom, true)">
            <template #icon
              ><svg viewBox="0 0 24 24"><path d="M21 3v6h-6M21 9a9 9 0 1 0 0 6" /></svg></template
            >旋转 90°
          </n-button>
          <n-button quaternary :disabled="disabled" @click="reset">
            <template #icon
              ><svg viewBox="0 0 24 24"><path d="M3 3v6h6M3 9a9 9 0 1 1 0 6M12 8v4l3 2" /></svg></template
            >重置
          </n-button>
        </div>
      </div>
      <aside class="lt-crop-previews">
        <h3>头像预览</h3>
        <figure
          v-for="[label, diameter] in [
            ['个人中心', 108],
            ['评论区', 40],
          ]"
          :key="label"
        >
          <div :style="{ width: diameter + 'px' }">
            <img v-if="preview && editor" :src="editor.imgs" :style="preview" alt="" />
          </div>
          <figcaption>{{ label }}</figcaption>
        </figure>
      </aside>
    </div>
    <p v-if="error" role="alert">{{ error }}</p>
    <footer>
      <input ref="picker" type="file" accept="image/jpeg,image/png,image/webp" hidden @change="replace" />
      <n-button text :disabled="busy" @click="picker?.click()">
        <template #icon
          ><svg viewBox="0 0 24 24">
            <rect x="3" y="3" width="18" height="18" rx="3" />
            <circle cx="8.5" cy="8.5" r="1.5" />
            <path d="m21 15-5-5-11 11" /></svg></template
        >重新选图
      </n-button>
      <n-button :disabled="busy" @click="emit('close')">取消</n-button>
      <n-button type="primary" :disabled="disabled" :loading="busy" @click="save">
        {{ busy ? (progress < 100 ? '上传 ' + progress + '%' : '正在保存') : '保存头像' }}
      </n-button>
    </footer>
  </dialog>
</template>
