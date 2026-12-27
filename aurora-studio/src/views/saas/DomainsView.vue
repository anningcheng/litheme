<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { NTag, NEmpty, useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { saasApi } from '@/services/api'
import type { SaasDomain, SaasLanding, SaasWorkspace } from '@/types'

const props = defineProps<{
  workspace: SaasWorkspace
}>()

const message = useMessage()
const loading = ref(false)
const adding = ref(false)
const verifyingId = ref<number | null>(null)
const domains = ref<SaasDomain[]>([])
const landings = ref<SaasLanding[]>([])

const canAdmin = computed(() => props.workspace.role === 'owner' || props.workspace.role === 'admin')

const form = reactive({
  hostname: '',
  landingId: null as number | null,
  region: 'global' as 'global' | 'cn',
})

const landingOptions = computed(() =>
  landings.value.map((lp) => ({ label: `${lp.name} (/p/${lp.slug})`, value: lp.id })),
)

async function load(): Promise<void> {
  if (!props.workspace?.id) return
  loading.value = true
  try {
    const [dRes, lRes] = await Promise.all([
      saasApi.listDomains(props.workspace.id),
      saasApi.listLandings(props.workspace.id),
    ])
    domains.value = dRes.items
    landings.value = lRes.items
    if (!form.landingId && landings.value.length) form.landingId = landings.value[0].id
  } catch (error) {
    message.error((error as Error).message || '加载域名列表失败')
  } finally {
    loading.value = false
  }
}

async function addDomain(): Promise<void> {
  if (!form.hostname.trim() || !form.landingId) {
    message.warning('请填写域名并选择要绑定的落地页')
    return
  }
  adding.value = true
  try {
    const res = await saasApi.createDomain(props.workspace.id, {
      hostname: form.hostname.trim(),
      landingId: form.landingId,
      region: form.region,
    })
    domains.value.unshift(res.item)
    form.hostname = ''
    message.success('域名已添加，请按下方指引配置 CNAME 解析后点击验证')
  } catch (error) {
    message.error((error as Error).message || '添加域名失败')
  } finally {
    adding.value = false
  }
}

async function verify(d: SaasDomain): Promise<void> {
  verifyingId.value = d.id
  try {
    const res = await saasApi.verifyDomain(props.workspace.id, d.id)
    const idx = domains.value.findIndex((x) => x.id === d.id)
    if (idx >= 0) domains.value[idx] = res.item
    message.success(res.item.dnsStatus === 'verified' ? 'DNS 校验通过，SSL 证书已就绪' : '暂未检测到 CNAME 或 TXT 记录，请稍后重试')
  } catch (error) {
    message.error((error as Error).message || '探测失败')
  } finally {
    verifyingId.value = null
  }
}

async function remove(d: SaasDomain): Promise<void> {
  try {
    await saasApi.deleteDomain(props.workspace.id, d.id)
    domains.value = domains.value.filter((x) => x.id !== d.id)
    message.success('已解绑域名')
  } catch (error) {
    message.error((error as Error).message || '解绑失败')
  }
}

watch(() => props.workspace.id, () => { void load() }, { immediate: true })
</script>

<template>
  <div>
    <div class="lt-saas__head">
      <div>
        <h1 class="lt-saas__title">自定义域名与自动 SSL</h1>
        <p class="lt-saas__subtitle">
          将自有品牌域名通过 CNAME 指向边缘静态节点，支持全球自动签发与续期 HTTPS 证书，与平台控制面域硬隔离。
        </p>
      </div>
    </div>

    <div v-if="canAdmin" class="lt-panel-card">
      <h2 class="lt-panel-card__title">绑定新域名</h2>
      <div class="lt-saas__toolbar" style="margin-bottom: 0">
        <n-input
          v-model:value="form.hostname"
          placeholder="例如：promo.yourdomain.com"
          style="max-width: 260px"
        />
        <n-select
          v-model:value="form.landingId"
          :options="landingOptions"
          placeholder="选择目标落地页"
          style="min-width: 220px; max-width: 280px"
        />
        <n-select
          v-model:value="form.region"
          style="width: 140px"
          :options="[
            { label: '全球边缘 (Global)', value: 'global' },
            { label: '中国大陆 (CN)', value: 'cn' },
          ]"
        />
        <n-button type="primary" :loading="adding" @click="addDomain">
          <template #icon><LtIcon name="plus" :size="14" /></template>
          添加绑定
        </n-button>
      </div>
    </div>

    <n-spin :show="loading">
      <div v-if="domains.length" style="display: flex; flex-direction: column; gap: 12px">
        <div v-for="d in domains" :key="d.id" class="lt-panel-card" style="margin-bottom: 0">
          <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap">
            <div>
              <div style="display: flex; align-items: center; gap: 8px">
                <LtIcon name="globe" :size="16" style="color: #2563eb" />
                <strong style="font-size: 15px">{{ d.hostname }}</strong>
                <n-tag size="small" :type="d.dnsStatus === 'verified' ? 'success' : 'warning'">
                  DNS: {{ d.dnsStatus === 'verified' ? '已生效' : '待配置' }}
                </n-tag>
                <n-tag size="small" :type="d.sslStatus === 'active' ? 'success' : 'default'">
                  SSL: {{ d.sslStatus === 'active' ? 'HTTPS 生效' : '等待签发' }}
                </n-tag>
              </div>
              <div style="font-size: 12.5px; color: #64748b; margin-top: 4px">
                指向落地页：{{ d.landingName || '#' + d.landingId }} · 区域：{{ d.region.toUpperCase() }}
              </div>
            </div>

            <div style="display: flex; gap: 8px">
              <n-button v-if="canAdmin" size="small" secondary :loading="verifyingId === d.id" @click="verify(d)">
                <template #icon><LtIcon name="refresh-cw" :size="14" /></template>
                探测 DNS
              </n-button>
              <n-popconfirm v-if="canAdmin" @positive-click="remove(d)">
                <template #trigger>
                  <n-button size="small" quaternary type="error">解绑</n-button>
                </template>
                确定解绑域名「{{ d.hostname }}」吗？
              </n-popconfirm>
            </div>
          </div>

          <div style="margin-top: 12px; padding: 10px 12px; border-radius: 8px; background: #f8fafc; font-size: 12px; font-family: Consolas, monospace; color: #334155">
            <div>CNAME 记录：{{ d.hostname }}  →  {{ d.cnameTarget }}</div>
            <div style="margin-top: 4px">TXT 所有权备选：_lt-verify.{{ d.hostname }}  →  {{ d.txtVerifyToken }}</div>
          </div>
        </div>
      </div>
      <n-empty v-else description="暂未绑定自定义域名" style="padding: 48px 0" />
    </n-spin>
  </div>
</template>
