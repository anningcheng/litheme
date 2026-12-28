<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { NTabs, NTabPane, NTag, useMessage } from 'naive-ui'
import StudioDrawer from './StudioDrawer.vue'
import LtIcon from '@/components/LtIcon.vue'
import { builderApi, saasApi } from '@/services/api'
import type { ModuleNode, SaasLanding } from '@/types'

const show = defineModel<boolean>('show', { required: true })

const props = defineProps<{
  workspaceId?: number
  landing?: SaasLanding | null
  pageId?: number
  selectedNode: ModuleNode | null
}>()

const emit = defineEmits<{
  'apply-generated': [payload: { modules: ModuleNode[]; tokens: Record<string, any>; chrome: Record<string, any>; title: string }]
  'apply-rewritten': [node: ModuleNode]
  'apply-tokens': [payload: { tokens: Record<string, any>; css: string }]
  'translated': [payload: { landing: SaasLanding; locale: string }]
}>()

const message = useMessage()
const tab = ref<'generate' | 'rewrite' | 'tokens' | 'translate'>('generate')
const busy = ref(false)

const genForm = reactive({
  prompt: '',
  industry: 'SaaS',
  locale: 'zh-CN',
  tone: 'professional',
})

const rewriteGoal = ref<'more_conversion' | 'more_concise' | 'more_trust' | 'ab_variant'>('more_conversion')

const tokenForm = reactive({
  brandDesc: '',
  baseColor: '',
})

const targetLocale = ref('en-US')

const selectedLabel = computed(() =>
  props.selectedNode ? `${props.selectedNode.type} (#${props.selectedNode.id})` : '未选中画布模块',
)
const isSiteMode = computed(() => !props.workspaceId || !props.landing)

async function runGenerate(): Promise<void> {
  if (genForm.prompt.trim().length < 4) {
    message.warning('请先用一句话描述你的产品、服务或活动（至少 4 个字）')
    return
  }
  busy.value = true
  try {
    const res = isSiteMode.value
      ? await builderApi.aiGenerate(props.pageId || 0, {
          prompt: genForm.prompt.trim(),
          industry: genForm.industry,
          locale: genForm.locale,
          tone: genForm.tone,
        })
      : await saasApi.aiGenerate(props.workspaceId!, {
          prompt: genForm.prompt.trim(),
          industry: genForm.industry,
          locale: genForm.locale,
          tone: genForm.tone,
          landingId: props.landing!.id,
        })
    emit('apply-generated', {
      modules: res.modules,
      tokens: res.tokens ?? {},
      chrome: res.chrome ?? {},
      title: res.title,
    })
    message.success(isSiteMode.value
      ? `AI 已生成 ${res.modules.length} 个原生可编辑模块`
      : `AI 已生成 ${res.modules.length} 屏原生可编辑落地页（剩余 ${res.creditsRemaining} Credits）`)
    show.value = false
  } catch (error) {
    message.error((error as Error).message || 'AI 生页失败')
  } finally {
    busy.value = false
  }
}

async function runRewrite(): Promise<void> {
  if (!props.selectedNode) {
    message.warning('请先在画布中点击选中一个模块')
    return
  }
  busy.value = true
  try {
    const res = isSiteMode.value
      ? await builderApi.aiRewrite(props.pageId || 0, {
          node: props.selectedNode,
          goal: rewriteGoal.value,
          locale: genForm.locale,
        })
      : await saasApi.aiRewrite(props.workspaceId!, {
          node: props.selectedNode,
          goal: rewriteGoal.value,
          locale: props.landing!.defaultLocale || 'zh-CN',
          landingId: props.landing!.id,
        })
    emit('apply-rewritten', res.node)
    message.success(isSiteMode.value
      ? '已完成 AI 区块改写，支持 Ctrl+Z 撤销'
      : `已完成 AI 区块改写，支持 Ctrl+Z 撤销（剩余 ${res.creditsRemaining} Credits）`)
  } catch (error) {
    message.error((error as Error).message || 'AI 改写失败')
  } finally {
    busy.value = false
  }
}

async function runTokens(): Promise<void> {
  if (isSiteMode.value || !props.workspaceId || !props.landing) return
  if (!tokenForm.brandDesc.trim() && !tokenForm.baseColor) {
    message.warning('请输入品牌风格描述或选择一个基准色')
    return
  }
  busy.value = true
  try {
    const res = await saasApi.aiTokens(props.workspaceId!, {
      brandDesc: tokenForm.brandDesc.trim() || '现代科技品牌',
      baseColor: tokenForm.baseColor || undefined,
      landingId: props.landing!.id,
    })
    emit('apply-tokens', { tokens: res.tokens, css: res.css })
    message.success(`已生成 WCAG 高对比度品牌色板并同步画布（剩余 ${res.creditsRemaining} Credits）`)
  } catch (error) {
    message.error((error as Error).message || 'AI 配色失败')
  } finally {
    busy.value = false
  }
}

async function runTranslate(): Promise<void> {
  if (isSiteMode.value || !props.workspaceId || !props.landing) return
  busy.value = true
  try {
    const res = await saasApi.aiTranslate(props.workspaceId!, {
      landingId: props.landing!.id,
      targetLocale: targetLocale.value,
    })
    emit('translated', { landing: res.landing, locale: res.locale })
    message.success(`已生成 ${res.locale} 多语言页面副本（剩余 ${res.creditsRemaining} Credits）`)
  } catch (error) {
    message.error((error as Error).message || 'AI 翻译失败')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <StudioDrawer :show="show" title="AI 智能建页助手" :width="390" @close="show = false">
    <div class="lt-saas-drawer-body">
    <n-tabs v-model:value="tab" type="segment" size="small" style="margin-bottom: 14px">
      <n-tab-pane name="generate" tab="一键生页">
        <n-form label-placement="top" size="small" style="margin-top: 10px">
          <n-form-item label="描述你的产品、卖点或推广活动">
            <n-input
              v-model:value="genForm.prompt"
              type="textarea"
              :rows="4"
              placeholder="例如：面向跨境电商卖家的 AI 选品与广告优化 SaaS，主打 10 分钟生成高 ROI 投放方案，提供 14 天免费试用"
            />
          </n-form-item>
          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px">
            <n-form-item label="行业场景">
              <n-select
                v-model:value="genForm.industry"
                :options="[
                  { label: 'AI / SaaS', value: 'SaaS' },
                  { label: '外贸 B2B', value: 'b2b' },
                  { label: '课程 / 变现', value: 'commerce' },
                  { label: '活动发布会', value: 'event' },
                  { label: '高端咨询', value: 'agency' },
                ]"
              />
            </n-form-item>
            <n-form-item label="目标语言">
              <n-select
                v-model:value="genForm.locale"
                :options="[
                  { label: '简体中文', value: 'zh-CN' },
                  { label: 'English', value: 'en-US' },
                  { label: '日本語', value: 'ja-JP' },
                ]"
              />
            </n-form-item>
          </div>
          <n-form-item label="视觉与文案风格">
            <n-select
              v-model:value="genForm.tone"
              :options="[
                { label: '专业信任（浅色旗舰）', value: 'professional' },
                { label: '锐利科技（深色沉浸）', value: 'bold' },
              ]"
            />
          </n-form-item>
          <n-button type="primary" block :loading="busy" @click="runGenerate">
            <template #icon><LtIcon name="wand-sparkles" :size="15" /></template>
            {{ isSiteMode ? '立即生成原生页面' : '立即生成原生落地页（消耗 3 Credits）' }}
          </n-button>
          <p style="font-size: 12px; color: #64748b; margin-top: 8px; line-height: 1.5">
            生成的每个模块都经过服务端 Schema 严格校验，可直接继续可视化拖拽与微调。
          </p>
        </n-form>
      </n-tab-pane>

      <n-tab-pane name="rewrite" tab="区块改写">
        <div style="margin-top: 10px; display: flex; flex-direction: column; gap: 12px">
          <div style="padding: 10px 12px; border-radius: 8px; background: #f8fafc; border: 1px solid #e2e8f0; font-size: 12.5px">
            当前目标模块：<n-tag size="small" :type="selectedNode ? 'info' : 'warning'">{{ selectedLabel }}</n-tag>
          </div>
          <n-form label-placement="top" size="small">
            <n-form-item label="改写优化方向">
              <n-select
                v-model:value="rewriteGoal"
                :options="[
                  { label: '更强转化号召（提升点击与留资）', value: 'more_conversion' },
                  { label: '精简 50%（直击核心卖点）', value: 'more_concise' },
                  { label: '增强品牌信任背书', value: 'more_trust' },
                  { label: '生成 A/B 测试对比标题', value: 'ab_variant' },
                ]"
              />
            </n-form-item>
          </n-form>
          <n-button type="primary" block :disabled="!selectedNode" :loading="busy" @click="runRewrite">
            <template #icon><LtIcon name="sparkles" :size="15" /></template>
            {{ isSiteMode ? 'AI 优化此区块文案' : 'AI 优化此区块文案（消耗 1 Credit）' }}
          </n-button>
        </div>
      </n-tab-pane>

      <n-tab-pane v-if="!isSiteMode" name="tokens" tab="AI 换肤">
        <n-form label-placement="top" size="small" style="margin-top: 10px">
          <n-form-item label="描述品牌调性">
            <n-input
              v-model:value="tokenForm.brandDesc"
              type="textarea"
              :rows="3"
              placeholder="例如：深色极客 AI 科技感、高端杂志咨询风、环保医疗翡翠绿..."
            />
          </n-form-item>
          <n-form-item label="可选主色锚点">
            <n-color-picker v-model:value="tokenForm.baseColor" :show-alpha="false" />
          </n-form-item>
          <n-button type="primary" block :loading="busy" @click="runTokens">
            <template #icon><LtIcon name="palette" :size="15" /></template>
            生成品牌配色并实时预览（消耗 1 Credit）
          </n-button>
        </n-form>
      </n-tab-pane>

      <n-tab-pane v-if="!isSiteMode" name="translate" tab="多语言翻译">
        <n-form label-placement="top" size="small" style="margin-top: 10px">
          <n-form-item label="目标语言版本">
            <n-select
              v-model:value="targetLocale"
              :options="[
                { label: 'English (en-US)', value: 'en-US' },
                { label: '日本語 (ja-JP)', value: 'ja-JP' },
                { label: 'Español (es-ES)', value: 'es-ES' },
                { label: '简体中文 (zh-CN)', value: 'zh-CN' },
              ]"
            />
          </n-form-item>
          <n-button type="primary" block :loading="busy" @click="runTranslate">
            <template #icon><LtIcon name="languages" :size="15" /></template>
            整页翻译并创建语言副本（消耗 2 Credits）
          </n-button>
          <p style="font-size: 12px; color: #64748b; margin-top: 8px; line-height: 1.5">
            完整保留页面结构、图片与样式，仅翻译文本并生成独立语言变体用于全球发布。
          </p>
        </n-form>
      </n-tab-pane>
    </n-tabs>
    </div>
  </StudioDrawer>
</template>
