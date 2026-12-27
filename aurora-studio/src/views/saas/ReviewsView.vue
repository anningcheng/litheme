<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { NTag, NEmpty, useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { saasApi } from '@/services/api'
import type { SaasReviewQueueItem } from '@/types'
import SaveTemplate from './SaveTemplate.vue'
import { localTime } from './useWorkspaceList'

const emit = defineEmits<{ updated: [pendingCount: number] }>()

const message = useMessage()
const filter = ref<'pending' | 'published' | 'rejected' | 'banned' | 'all'>('pending')
const loading = ref(false)
const busyId = ref(0)
const items = ref<SaasReviewQueueItem[]>([])
const notes = reactive<Record<number, string>>({})
const reasons = ref<string[]>([])
const decisionLabels: Record<string, string> = { review: '转人工', approve: '通过', reject: '驳回', ban: '违规下架' }
const selected = ref<number[]>([])
const pending = computed(() => items.value.filter((item) => item.reviewStatus === 'pending' && item.status !== 'banned' && item.lastDecision === 'review'))
const progress = ref('')
const failures = ref<string[]>([])
let active = true
onBeforeUnmount(() => { active = false })

async function load(): Promise<void> {
  loading.value = true
  selected.value = []
  items.value = []
  try {
    const res = await saasApi.listAdminReviews(filter.value)
    items.value = res.items
    reasons.value = res.reasonOptions
    emit('updated', res.pendingCount)
  } catch (e) {
    message.error((e as Error).message || '加载审核队列失败')
  } finally {
    loading.value = false
  }
}

function addReason(id: number, reason: string): void {
  const current = (notes[id] || '').trim()
  if (!current.includes(reason)) notes[id] = current ? current + '；' + reason : reason
}

async function approveSelected(): Promise<void> {
  if (busyId.value || loading.value) return
  const queue = pending.value.filter(item => selected.value.includes(item.id))
  if (!queue.length) return
  failures.value = []
  try {
    // Each approval compiles a release. Keep requests sequential and report partial failures.
    for (const [index, item] of queue.entries()) {
      if (!active) return
      progress.value = `正在发布 ${index + 1} / ${queue.length}`
      busyId.value = item.id
      try {
        await saasApi.decideAdminReview(item.id, 'approve', '', item.history[0].id)
        delete notes[item.id]
      } catch (error) {
        failures.value.push(`${item.name}（#${item.id}） · ${(error as Error).message || '发布失败'}`)
      }
    }
    if (!active) return
    if (!failures.value.length) message.success(`已通过并发布 ${queue.length} 个页面`)
    await load()
  } finally {
    busyId.value = 0
    progress.value = ''
  }
}

async function decide(item: SaasReviewQueueItem, decision: 'approve' | 'reject' | 'ban'): Promise<void> {
  if (busyId.value) return
  const note = (notes[item.id] || '').trim()
  if ((decision === 'reject' || decision === 'ban') && !note) {
    message.warning('请先填写驳回或下架原因，方便通知创作者修改')
    return
  }
  busyId.value = item.id
  try {
    const reviewId = item.reviewStatus === 'pending' && item.lastDecision === 'review' ? item.history[0]?.id : undefined
    await saasApi.decideAdminReview(item.id, decision, note, reviewId)
    delete notes[item.id]
    message.success(decision === 'approve' ? '已审核通过并发布' : decision === 'reject' ? '已驳回并通知创作者' : '已强制违规下架')
    await load()
  } catch (e) {
    message.error((e as Error).message || '审核操作失败')
  } finally {
    busyId.value = 0
  }
}

watch(filter, () => {
  failures.value = []
  void load()
}, { immediate: true })
</script>

<template>
  <div>
    <div class="lt-saas__head">
      <div>
        <h1 class="lt-saas__title">落地页内容审核</h1>
        <p class="lt-saas__subtitle">管理员可在此预览用户提交的落地页并结合 AI 风险提示执行通过上线、驳回修改或违规下架。</p>
      </div>
      <div style="display: flex; gap: 8px; flex-wrap: wrap">
        <n-select
          v-model:value="filter"
          :disabled="loading || !!busyId"
          style="width: 140px"
          :options="[
            { label: '待审核', value: 'pending' },
            { label: '已发布', value: 'published' },
            { label: '已驳回', value: 'rejected' },
            { label: '已下架', value: 'banned' },
            { label: '全部页面', value: 'all' },
          ]"
        />
        <n-button secondary :disabled="loading || !!busyId" @click="load">刷新</n-button>
      </div>
    </div>

    <div v-if="filter === 'pending' && pending.length" class="review-tools">
      <n-button secondary size="small" :disabled="!!busyId" @click="selected = selected.length === pending.length ? [] : pending.map(item => item.id)">
        {{ selected.length === pending.length ? '取消全选' : '全选本页' }}
      </n-button>
      <n-popconfirm @positive-click="approveSelected">
        <template #trigger>
          <n-button type="primary" size="small" :disabled="!selected.length || !!busyId">
            {{ progress || `批量通过（${selected.length}）` }}
          </n-button>
        </template>
        确认通过并发布选中的 {{ selected.length }} 个页面？批量操作不附带单页备注，请停留在此页直到完成。
      </n-popconfirm>
    </div>
    <n-alert v-if="failures.length" type="warning" title="以下页面未能通过批量审核" style="margin-bottom: 12px">
      <div v-for="failure in failures" :key="failure">{{ failure }}</div>
    </n-alert>

    <n-spin :show="loading">
      <div v-if="items.length" style="display: flex; flex-direction: column; gap: 12px">
        <div v-for="item in items" :key="item.id" class="lt-panel-card" style="margin-bottom: 0">
          <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap">
            <div>
              <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap">
                <input
                  v-if="filter === 'pending' && item.lastDecision === 'review'"
                  v-model="selected" type="checkbox" :value="item.id" :disabled="!!busyId"
                  :aria-label="`选择页面 ${item.name}`"
                >
                <strong style="font-size: 15px">{{ item.name }}</strong>
                <n-tag size="small" :type="item.reviewStatus === 'pending' ? 'warning' : item.status === 'published' ? 'success' : 'error'">
                  {{ item.reviewStatus === 'pending' ? '待审核' : item.status === 'published' ? '已发布' : item.status === 'banned' ? '已下架' : item.reviewStatus === 'rejected' ? '已驳回' : '未发布' }}
                </n-tag>
                <n-tag v-if="item.riskScore > 0" size="small" :type="item.riskScore >= 60 ? 'error' : item.riskScore >= 25 ? 'warning' : 'info'">
                  AI 风险分 {{ item.riskScore }}
                </n-tag>
              </div>
              <div style="font-size: 12.5px; color: #64748b; margin-top: 4px">
                创作者：{{ item.creatorName }} ({{ item.creatorEmail || '#' + item.creatorId }}) · 路径 /p/{{ item.slug }} · {{ localTime(item.submittedAt) }}
              </div>
              <div v-if="item.reviewNote || item.lastReasons.length" style="font-size: 12.5px; color: #475569; margin-top: 6px; padding: 6px 10px; background: #f8fafc; border-radius: 6px">
                审核/AI 说明：{{ item.reviewNote || item.lastReasons.join('；') }}
              </div>
            </div>

            <div style="display: flex; gap: 8px; flex-wrap: wrap">
              <n-button size="small" secondary tag="a" :href="item.previewUrl" target="_blank" rel="noopener">
                <template #icon><LtIcon name="eye" :size="14" /></template>
                沙盒预览
              </n-button>
              <n-button v-if="item.status === 'published'" size="small" quaternary tag="a" :href="item.publicUrl" target="_blank" rel="noopener">
                线上页
              </n-button>
              <SaveTemplate :landing-id="item.id" :name="item.name" />
            </div>
          </div>

          <details v-if="item.history.length" class="review-history">
            <summary>审核历史（最近 {{ item.history.length }} 条）</summary>
            <div v-for="entry in item.history" :key="entry.id">
              {{ localTime(entry.createdAt) }} · {{ entry.reviewerId ? `审核员 #${entry.reviewerId}` : '系统' }}
              · {{ decisionLabels[entry.decision] || entry.decision }}
              <span v-if="entry.riskScore"> · 风险分 {{ entry.riskScore }}</span>
              <div v-if="entry.note">{{ entry.note }}</div>
            </div>
          </details>

          <div class="review-tools">
            <span>快捷原因</span>
            <n-button v-for="reason in reasons" :key="reason" size="tiny" secondary :disabled="!!busyId" @click="addReason(item.id, reason)">
              {{ reason }}
            </n-button>
          </div>
          <div style="display: flex; gap: 8px; margin-top: 12px; flex-wrap: wrap">
            <n-input
              v-model:value="notes[item.id]"
              :disabled="!!busyId"
              :maxlength="480"
              size="small"
              placeholder="填写通过备注，或驳回/下架原因（通知创作者）"
              style="flex: 1; min-width: 240px"
            />
            <n-button size="small" type="primary" :disabled="!!busyId" :loading="busyId === item.id" @click="decide(item, 'approve')">
              通过并发布
            </n-button>
            <n-button size="small" secondary type="warning" :disabled="!!busyId" @click="decide(item, 'reject')">
              驳回修改
            </n-button>
            <n-popconfirm v-if="item.status !== 'banned'" @positive-click="decide(item, 'ban')">
              <template #trigger>
                <n-button size="small" quaternary type="error" :disabled="!!busyId">违规下架</n-button>
              </template>
              确认强制下架该落地页？
            </n-popconfirm>
          </div>
        </div>
      </div>
      <n-empty v-else description="当前筛选下暂无待审核或相关落地页" style="padding: 48px 0" />
    </n-spin>
  </div>
</template>

<style scoped>
.review-tools {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin: 12px 0;
  color: #475569;
  font-size: 12.5px;
}
.review-history {
  margin-top: 10px;
  font-size: 12.5px;
  color: #475569;
  overflow-wrap: anywhere;
}
.review-history summary { cursor: pointer; color: #1d4ed8; }
.review-history > div { padding: 8px 0; border-bottom: 1px solid #e2e8f0; }
</style>
