<script setup lang="ts">
/**
 * Published Version History & One-Click Rollback Modal.
 * Loads the last 10 published snapshots from the WordPress database.
 */
import { ref, watch } from 'vue'
import { useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { builderApi } from '@/services/api'
import type { HistorySnapshotMeta, ModuleNode } from '@/types'

const props = defineProps<{
  show: boolean
  pageId: number
  currentRevision: number
}>()

const emit = defineEmits<{
  'update:show': [value: boolean]
  restore: [modules: ModuleNode[], revision: number]
}>()

const message = useMessage()
const loading = ref(false)
const restoringId = ref<string | null>(null)
const items = ref<HistorySnapshotMeta[]>([])
const errorText = ref('')

async function fetchList(): Promise<void> {
  if (!props.pageId) return
  loading.value = true
  errorText.value = ''
  try {
    const res = await builderApi.listHistory(props.pageId)
    items.value = Array.isArray(res?.items) ? res.items : []
  } catch (error) {
    errorText.value = (error as Error).message || '加载历史版本失败，请重试。'
  } finally {
    loading.value = false
  }
}

async function onRestore(snap: HistorySnapshotMeta): Promise<void> {
  if (restoringId.value) return
  restoringId.value = snap.id
  try {
    const res = await builderApi.getSnapshot(props.pageId, snap.id)
    if (!res?.item) {
      message.error('未能读取该历史版本数据。')
      return
    }
    emit('restore', res.item.modules || [], snap.revision)
    emit('update:show', false)
  } catch (error) {
    message.error((error as Error).message || '回滚失败，请重试。')
  } finally {
    restoringId.value = null
  }
}

watch(
  () => props.show,
  (open) => {
    if (open) void fetchList()
  },
  { immediate: true },
)
</script>

<template>
  <n-modal
    :show="show"
    preset="card"
    title="发布历史版本"
    class="lt-tool-modal"
    :bordered="false"
    :style="{ width: '540px', maxWidth: 'calc(100vw - 32px)' }"
    @update:show="(val: boolean) => emit('update:show', val)"
  >
    <p class="lt-tool-modal__desc">
      每次发布页面时会自动保留最近 10 个版本快照。回滚仅加载到当前画布（支持 Ctrl+Z 撤销），确认后点击「发布页面」生效。
    </p>

    <div v-if="loading" class="lt-tool-modal__loading">
      <n-spin size="medium" />
      <span>正在读取历史版本…</span>
    </div>

    <n-alert v-else-if="errorText" type="error" :show-icon="false">{{ errorText }}</n-alert>

    <div v-else-if="!items.length" class="lt-tool-modal__empty">
      <LtIcon name="history" :size="24" />
      <p>暂无已发布的历史版本快照，点击右上角「发布页面」后将自动记录。</p>
    </div>

    <div v-else class="lt-history-list">
      <div v-for="snap in items" :key="snap.id" class="lt-history-item">
        <div class="lt-history-item__info">
          <div class="lt-history-item__top">
            <span class="lt-history-item__rev">v{{ snap.revision }}</span>
            <span v-if="snap.revision === currentRevision" class="lt-history-item__cur">当前线上</span>
            <span class="lt-history-item__time">{{ snap.savedAt }}</span>
          </div>
          <div class="lt-history-item__meta">
            <span>{{ snap.title || '未命名页面' }}</span>
            <span>共 {{ snap.nodeCount }} 个模块</span>
            <span v-if="snap.author">{{ snap.author }}</span>
          </div>
        </div>
        <n-button
          size="small"
          type="primary"
          secondary
          :loading="restoringId === snap.id"
          :disabled="!!restoringId"
          @click="onRestore(snap)"
        >
          回滚到此版
        </n-button>
      </div>
    </div>
  </n-modal>
</template>
