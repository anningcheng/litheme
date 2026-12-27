<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { NEmpty, useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { saasApi } from '@/services/api'
import type { SaasMediaItem, SaasWorkspace } from '@/types'

const props = defineProps<{
  workspace: SaasWorkspace
}>()

const emit = defineEmits<{
  'quota-change': [payload: { used: number; limit: number }]
}>()

const message = useMessage()
const loading = ref(false)
const uploading = ref(false)
const dragOver = ref(false)
const search = ref('')
const items = ref<SaasMediaItem[]>([])
const fileInput = ref<HTMLInputElement | null>(null)
const canEdit = computed(() => props.workspace.role !== 'viewer')

async function load(): Promise<void> {
  if (!props.workspace?.id) return
  loading.value = true
  try {
    const res = await saasApi.listMedia(props.workspace.id, { search: search.value, limit: 80 })
    items.value = res.items
    emit('quota-change', { used: res.storageUsedBytes, limit: res.storageLimitBytes })
  } catch (error) {
    message.error((error as Error).message || '加载媒体库失败')
  } finally {
    loading.value = false
  }
}

async function uploadFiles(files: FileList | File[]): Promise<void> {
  if (!files.length) return
  uploading.value = true
  try {
    for (const file of Array.from(files)) {
      const res = await saasApi.uploadMedia(props.workspace.id, file)
      items.value.unshift(res.item)
      emit('quota-change', { used: res.storageUsedBytes, limit: res.storageLimitBytes })
    }
    message.success('图片已上传至工作空间媒体库')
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

async function copyUrl(url: string): Promise<void> {
  try {
    await navigator.clipboard.writeText(url)
    message.success('图片地址已复制')
  } catch {
    message.info(url)
  }
}

async function removeItem(item: SaasMediaItem): Promise<void> {
  try {
    const res = await saasApi.deleteMedia(props.workspace.id, item.id)
    items.value = items.value.filter((x) => x.id !== item.id)
    emit('quota-change', { used: res.storageUsedBytes, limit: res.storageLimitBytes })
    message.success('已删除图片')
  } catch (error) {
    message.error((error as Error).message || '删除失败')
  }
}

function formatBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`
}

watch(() => props.workspace.id, () => { void load() }, { immediate: true })
</script>

<template>
  <div>
    <div class="lt-saas__head">
      <div>
        <h1 class="lt-saas__title">媒体素材库</h1>
        <p class="lt-saas__subtitle">
          所有图片按当前工作空间物理目录隔离并自动安全重编码，编辑器内可直接选用。
        </p>
      </div>
      <n-button v-if="canEdit" type="primary" :loading="uploading" @click="fileInput?.click()">
        <template #icon><LtIcon name="upload" :size="15" /></template>
        上传图片
      </n-button>
    </div>

    <input
      ref="fileInput"
      type="file"
      accept="image/jpeg,image/png,image/webp,image/gif"
      multiple
      style="display: none"
      @change="onFileChange"
    >

    <div
      v-if="canEdit"
      class="lt-media-dropzone"
      :class="{ 'is-drag': dragOver }"
      @click="fileInput?.click()"
      @dragover.prevent="dragOver = true"
      @dragleave.prevent="dragOver = false"
      @drop.prevent="onDrop"
    >
      <n-spin :show="uploading">
        <LtIcon name="images" :size="24" style="color: #2563eb" />
        <div style="margin-top: 6px; font-weight: 600">拖拽图片到这里，或点击选择文件</div>
        <div style="font-size: 12px; color: #64748b; margin-top: 3px">
          支持 JPG / PNG / WebP / GIF（单张 ≤ 5 MB，自动移除 EXIF 元数据）
        </div>
      </n-spin>
    </div>

    <div class="lt-saas__toolbar">
      <n-input
        v-model:value="search"
        clearable
        placeholder="按文件名筛选..."
        style="max-width: 260px"
        @keyup.enter="load"
      />
      <n-button secondary @click="load">搜索</n-button>
    </div>

    <n-spin :show="loading">
      <div v-if="items.length" class="lt-media-grid">
        <div v-for="item in items" :key="item.id" class="lt-media-card">
          <div class="lt-media-card__thumb">
            <img :src="item.url" :alt="item.filename" loading="lazy">
          </div>
          <div class="lt-media-card__info">
            <div class="lt-media-card__name" :title="item.filename">{{ item.filename }}</div>
            <div class="lt-media-card__foot">
              <span>{{ item.width }}×{{ item.height }} · {{ formatBytes(item.sizeBytes) }}</span>
              <span style="display: inline-flex; gap: 4px">
                <n-button text size="tiny" @click="copyUrl(item.url)">复制</n-button>
                <n-popconfirm v-if="canEdit" @positive-click="removeItem(item)">
                  <template #trigger>
                    <n-button text size="tiny" type="error">删除</n-button>
                  </template>
                  确定删除该图片吗？
                </n-popconfirm>
              </span>
            </div>
          </div>
        </div>
      </div>
      <n-empty v-else description="媒体库暂无图片" style="padding: 48px 0" />
    </n-spin>
  </div>
</template>
