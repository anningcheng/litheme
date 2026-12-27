<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { NTag, NEmpty, useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { saasApi } from '@/services/api'
import type { SaasAnalyticsSummary, SaasLanding, SaasWorkspace } from '@/types'

const props = defineProps<{
  workspace: SaasWorkspace
}>()

const message = useMessage()
const loading = ref(false)
const days = ref(30)
const selectedLanding = ref(0)
const landings = ref<SaasLanding[]>([])
const data = ref<SaasAnalyticsSummary | null>(null)

const pixelSaving = ref(false)
const pixelForm = reactive({ ga4Id: '', metaPixelId: '', tiktokPixelId: '' })

const landingOptions = computed(() => [
  { label: '全部落地页汇总', value: 0 },
  ...landings.value.map((lp) => ({ label: lp.name, value: lp.id })),
])

const activeLandingObj = computed(() => landings.value.find((lp) => lp.id === selectedLanding.value) || null)

async function load(): Promise<void> {
  if (!props.workspace?.id) return
  loading.value = true
  try {
    const [aRes, lRes] = await Promise.all([
      saasApi.getAnalytics(props.workspace.id, { landingId: selectedLanding.value || undefined, days: days.value }),
      saasApi.listLandings(props.workspace.id),
    ])
    data.value = aRes
    landings.value = lRes.items
  } catch (error) {
    message.error((error as Error).message || '加载增长数据失败')
  } finally {
    loading.value = false
  }
}

watch(activeLandingObj, (lp) => {
  pixelForm.ga4Id = lp?.pixels?.ga4Id || ''
  pixelForm.metaPixelId = lp?.pixels?.metaPixelId || ''
  pixelForm.tiktokPixelId = lp?.pixels?.tiktokPixelId || ''
})

async function savePixels(): Promise<void> {
  if (!activeLandingObj.value) return
  pixelSaving.value = true
  try {
    const res = await saasApi.updateLanding(props.workspace.id, activeLandingObj.value.id, {
      pixels: { ...pixelForm },
    })
    const idx = landings.value.findIndex((x) => x.id === res.item.id)
    if (idx >= 0) landings.value[idx] = res.item
    message.success('广告转化 Pixel 已保存（重新静态发布后立即生效）')
  } catch (error) {
    message.error((error as Error).message || '保存失败')
  } finally {
    pixelSaving.value = false
  }
}

watch(() => props.workspace.id, () => { void load() }, { immediate: true })
watch([selectedLanding, days], () => { void load() })
</script>

<template>
  <div>
    <div class="lt-saas__head">
      <div>
        <h1 class="lt-saas__title">第一方增长数据与归因</h1>
        <p class="lt-saas__subtitle">免第三方 Cookie 隐私合规采集：实时追踪 PV/UV、滚屏深度漏斗、CTA 点击与 UTM 广告转化。</p>
      </div>
      <div style="display: flex; gap: 8px; flex-wrap: wrap">
        <n-select v-model:value="selectedLanding" :options="landingOptions" style="width: 210px" />
        <n-select
          v-model:value="days"
          style="width: 120px"
          :options="[
            { label: '近 7 天', value: 7 },
            { label: '近 30 天', value: 30 },
            { label: '近 90 天', value: 90 },
          ]"
        />
      </div>
    </div>

    <n-spin :show="loading">
      <template v-if="data">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 20px">
          <div class="lt-panel-card" style="margin-bottom: 0">
            <div style="font-size: 12.5px; color: #64748b">页面浏览量 (PV)</div>
            <div style="font-size: 28px; font-weight: 700; margin-top: 6px">{{ data.pv }}</div>
          </div>
          <div class="lt-panel-card" style="margin-bottom: 0">
            <div style="font-size: 12.5px; color: #64748b">独立访客 (UV)</div>
            <div style="font-size: 28px; font-weight: 700; margin-top: 6px">{{ data.uv }}</div>
          </div>
          <div class="lt-panel-card" style="margin-bottom: 0">
            <div style="font-size: 12.5px; color: #64748b">留资 / 转化数</div>
            <div style="font-size: 28px; font-weight: 700; margin-top: 6px; color: #16a34a">{{ data.conversions }}</div>
          </div>
          <div class="lt-panel-card" style="margin-bottom: 0">
            <div style="font-size: 12.5px; color: #64748b">整体转化率 (CVR)</div>
            <div style="font-size: 28px; font-weight: 700; margin-top: 6px; color: #2563eb">{{ data.conversionRate }}%</div>
          </div>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 16px; margin-bottom: 18px">
          <div class="lt-panel-card" style="margin-bottom: 0">
            <h3 class="lt-panel-card__title">阅读滚动深度漏斗</h3>
            <p class="lt-panel-card__desc">观察访客是否真正滑到了定价与留资表单区域。</p>
            <div style="display: flex; flex-direction: column; gap: 12px">
              <div v-for="step in data.funnel" :key="step.depth">
                <div style="display: flex; justify-content: space-between; font-size: 12.5px; margin-bottom: 4px">
                  <span>滚动至 {{ step.depth }}%</span>
                  <strong>{{ step.users }} 人 ({{ step.rate }}%)</strong>
                </div>
                <div class="lt-saas__quota-bar">
                  <div class="lt-saas__quota-fill" :style="{ width: `${Math.min(100, step.rate)}%` }"></div>
                </div>
              </div>
            </div>
          </div>

          <div class="lt-panel-card" style="margin-bottom: 0">
            <h3 class="lt-panel-card__title">UTM 流量来源归因</h3>
            <p class="lt-panel-card__desc">快速识别哪条广告渠道带来最高转化率。</p>
            <div v-if="data.sources.length">
              <div v-for="s in data.sources" :key="s.source" class="lt-member-row">
                <span style="font-weight: 600">{{ s.source }}</span>
                <span style="font-size: 12.5px; color: #475569">
                  {{ s.views }} PV · <strong style="color: #16a34a">{{ s.conversions }} 转化</strong> ({{ s.rate }}%)
                </span>
              </div>
            </div>
            <n-empty v-else description="暂无来源数据" style="padding: 20px 0" />
          </div>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 16px; margin-bottom: 18px">
          <div class="lt-panel-card" style="margin-bottom: 0">
            <h3 class="lt-panel-card__title">热门 CTA 按钮点击排行</h3>
            <div v-if="data.topClicks.length">
              <div v-for="c in data.topClicks" :key="c.label" class="lt-member-row">
                <span>{{ c.label }}</span>
                <n-tag size="small" type="info">{{ c.clicks }} 次点击</n-tag>
              </div>
            </div>
            <n-empty v-else description="暂无按钮点击记录" style="padding: 20px 0" />
          </div>

          <div class="lt-panel-card" style="margin-bottom: 0">
            <h3 class="lt-panel-card__title">A/B 变体表现对比</h3>
            <div v-if="data.variants.length">
              <div v-for="v in data.variants" :key="v.variantKey" class="lt-member-row">
                <strong>变体 {{ v.variantKey }}</strong>
                <span style="font-size: 12.5px">
                  {{ v.uv }} UV · {{ v.conversions }} 转化 · <strong style="color: #2563eb">{{ v.rate }}%</strong>
                </span>
              </div>
            </div>
            <n-empty v-else description="暂无变体访问数据" style="padding: 20px 0" />
          </div>
        </div>

        <div v-if="activeLandingObj" class="lt-panel-card">
          <h3 class="lt-panel-card__title">第三方广告 Pixel 白名单配置（{{ activeLandingObj.name }}）</h3>
          <p class="lt-panel-card__desc">仅输入纯 ID，系统按安全白名单模板输出，防止恶意脚本注入。</p>
          <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-bottom: 14px">
            <n-input v-model:value="pixelForm.ga4Id" placeholder="GA4 Measurement ID (如 G-XXXXXXXX)" />
            <n-input v-model:value="pixelForm.metaPixelId" placeholder="Meta Pixel ID (纯数字)" />
            <n-input v-model:value="pixelForm.tiktokPixelId" placeholder="TikTok Pixel ID" />
          </div>
          <n-button type="primary" :loading="pixelSaving" @click="savePixels">
            <template #icon><LtIcon name="check" :size="14" /></template>
            保存广告 Pixel 配置
          </n-button>
        </div>
      </template>
    </n-spin>
  </div>
</template>
