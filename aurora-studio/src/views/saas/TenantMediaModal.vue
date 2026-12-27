<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { NSpace, NEmpty, useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { saasApi } from '@/services/api'
import type { MediaItem, MediaPickOptions } from '@/composables/useMediaPicker'
import type { SaasMediaItem } from '@/types'

const props = defineProps<{
  workspaceId: number
}>()

const emit = defineEmits<{
  'quota-change': [payload: { used: number; limit: number }]
}>()

const message = useMessage()
const visible = ref(false)
const loading = ref(false)
const uploading = ref(false)
const dragOver = ref(false)
const search = ref('')
const items = ref<SaasMediaItem[]>([])
const selectedId = ref<number | null>(null)
const title = ref('选择图片')
const buttonText = ref('使用选中图片')
const fileInput = ref<HTMLInputElement | null>(null)

let resolver: ((items: MediaItem[]) => void) | null = null

const selectedItem = computed(() => items.value.find((i) => i.id === selectedId.value) || null)

function open(options: MediaPickOptions = {}): Promise<MediaItem[]> {
  if (resolver) {
    resolver([])
    resolver = null
  }
  title.value = options.title || '工作空间媒体库'
  buttonText.value = options.buttonText || '使用此图片'
  selectedId.value = null
  visible.value = true
  void load()
  return new Promise((resolve) => {
    resolver = resolve
  })
}

async function load(): Promise<void> {
  if (!props.workspaceId) return
  loading.value = true
  try {
    const res = await saasApi.listMedia(props.workspaceId, { search: search.value, limit: 60 })
    items.value = res.items
    emit('quota-change', { used: res.storageUsedBytes, limit: res.storageLimitBytes })
  } catch (error) {
    message.error((error as Error).message || '加载媒体库失败')
  } finally {
    loading.value = false
  }
}

async function uploadFiles(files: FileList | File[]): Promise<void> {
  if (!props.workspaceId || !files.length) return
  uploading.value = true
  let lastUploaded: SaasMediaItem | null = null
  try {
    for (const file of Array.from(files)) {
      const res = await saasApi.uploadMedia(props.workspaceId, file)
      items.value.unshift(res.item)
      lastUploaded = res.item
      emit('quota-change', { used: res.storageUsedBytes, limit: res.storageLimitBytes })
    }
    if (lastUploaded) {
      selectedId.value = lastUploaded.id
      message.success('图片上传成功')
    }
  } catch (error) {
    message.error((error as Error).message || '上传失败')
  } finally {
    uploading.value = false
    if (fileInput.value) fileInput.value.value = ''
  }
}

function onFileChange(event: Event): void {
  const input = event.target as HTMLInputElement
  if (input.files?.length) void uploadFiles(input.files)
}

function onDrop(event: DragEvent): void {
  dragOver.value = false
  if (event.dataTransfer?.files?.length) void uploadFiles(event.dataTransfer.files)
}

function confirmSelection(): void {
  const chosen = selectedItem.value
  const done = resolver
  resolver = null
  visible.value = false
  if (done) {
    done(chosen ? [{ id: 0, url: chosen.url, title: chosen.filename }] : [])
  }
}

function close(): void {
  const done = resolver
  resolver = null
  visible.value = false
  if (done) done([])
}

function formatBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`
}

watch(visible, (openNow) => {
  if (!openNow && resolver) {
    const done = resolver
    resolver = null
    done([])
  }
})

defineExpose({ open })
</script>

<template>
  <n-modal
    v-model:show="visible"
    preset="card"
    :title="title"
    style="width: 780px; max-width: 94vw"
    :mask-closable="true"
    @close="close"
  >
    <input
      ref="fileInput"
      type="file"
      accept="image/jpeg,image/png,image/webp,image/gif"
      multiple
      style="display: none"
      @change="onFileChange"
    >

    <div
      class="lt-media-dropzone"
      :class="{ 'is-drag': dragOver }"
      @click="fileInput?.click()"
      @dragover.prevent="dragOver = true"
      @dragleave.prevent="dragOver = false"
      @drop.prevent="onDrop"
    >
      <n-spin :show="uploading">
        <LtIcon name="upload" :size="22" style="color: #2563eb" />
        <div style="margin-top: 6px; font-weight: 600">点击或拖拽图片到此上传</div>
        <div style="font-size: 12px; color: #64748b; margin-top: 2px">
          支持 JPG / PNG / WebP / GIF，单张最大 5 MB，按工作空间独立隔离
        </div>
      </n-spin>
    </div>

    <div class="lt-saas__toolbar" style="margin-bottom: 14px">
      <n-input
        v-model:value="search"
        clearable
        placeholder="搜索图片名称..."
        style="max-width: 260px"
        @keyup.enter="load"
      />
      <n-button size="small" @click="load">搜索</n-button>
    </div>

    <n-spin :show="loading">
      <div v-if="items.length" class="lt-media-grid" style="max-height: 360px; overflow-y: auto; padding: 2px">
        <div
          v-for="item in items"
          :key="item.id"
          class="lt-media-card is-selectable"
          :class="{ 'is-selected': selectedId === item.id }"
          @click="selectedId = item.id"
          @dblclick="selectedId = item.id; confirmSelection()"
        >
          <div class="lt-media-card__thumb">
            <img :src="item.url" :alt="item.filename" loading="lazy">
          </div>
          <div class="lt-media-card__info">
            <div class="lt-media-card__name" :title="item.filename">{{ item.filename }}</div>
            <div class="lt-media-card__foot">
              <span>{{ item.width }}×{{ item.height }}</span>
              <span>{{ formatBytes(item.sizeBytes) }}</span>
            </div>
          </div>
        </div>
      </div>
      <n-empty v-else description="当前工作空间还没有图片，先上传一张吧" style="padding: 36px 0" />
    </n-spin>

    <template #footer>
      <n-space justify="end">
        <n-button @click="close">取消</n-button>
        <n-button type="primary" :disabled="!selectedItem" @click="confirmSelection">
          {{ buttonText }}
        </n-button>
      </n-space>
    </template>
  </n-modal>
</template>
