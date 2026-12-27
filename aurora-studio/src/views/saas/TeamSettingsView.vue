<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { NTag, useMessage } from 'naive-ui'
import LtIcon from '@/components/LtIcon.vue'
import { saasApi } from '@/services/api'
import type { SaasWorkspace, SaasWorkspaceMember } from '@/types'

const props = defineProps<{
  workspace: SaasWorkspace
}>()

const emit = defineEmits<{
  updated: [workspace: SaasWorkspace]
}>()

const message = useMessage()
const loading = ref(false)
const saving = ref(false)
const inviting = ref(false)
const members = ref<SaasWorkspaceMember[]>([])

const canAdmin = computed(() => props.workspace.role === 'owner' || props.workspace.role === 'admin')

const wsForm = reactive({
  name: '',
  defaultLocale: 'zh-CN',
  region: 'global' as 'global' | 'cn',
})

const inviteForm = reactive({
  email: '',
  role: 'editor' as 'admin' | 'editor' | 'viewer',
})

const ROLE_LABELS: Record<string, string> = {
  owner: '所有者',
  admin: '管理员',
  editor: '编辑者',
  viewer: '只读成员',
}

async function loadMembers(): Promise<void> {
  if (!props.workspace?.id) return
  loading.value = true
  try {
    const res = await saasApi.listMembers(props.workspace.id)
    members.value = res.items
  } catch (error) {
    message.error((error as Error).message || '加载成员列表失败')
  } finally {
    loading.value = false
  }
}

async function saveWorkspace(): Promise<void> {
  saving.value = true
  try {
    const res = await saasApi.updateWorkspace(props.workspace.id, {
      name: wsForm.name.trim(),
      defaultLocale: wsForm.defaultLocale,
      region: wsForm.region,
    })
    emit('updated', res.item)
    message.success('工作空间设置已保存')
  } catch (error) {
    message.error((error as Error).message || '保存失败')
  } finally {
    saving.value = false
  }
}

async function invite(): Promise<void> {
  if (!inviteForm.email.trim()) {
    message.warning('请输入成员邮箱')
    return
  }
  inviting.value = true
  try {
    const res = await saasApi.addMember(props.workspace.id, {
      email: inviteForm.email.trim(),
      role: inviteForm.role,
    })
    members.value = res.items
    inviteForm.email = ''
    message.success(res.status === 'active' ? '已将注册用户加入工作空间' : '已登记邀请邮箱')
  } catch (error) {
    message.error((error as Error).message || '添加成员失败')
  } finally {
    inviting.value = false
  }
}

async function removeMember(member: SaasWorkspaceMember): Promise<void> {
  try {
    await saasApi.removeMember(props.workspace.id, member.id)
    members.value = members.value.filter((m) => m.id !== member.id)
    message.success('已移出该成员')
  } catch (error) {
    message.error((error as Error).message || '移除失败')
  }
}

watch(
  () => props.workspace,
  (ws) => {
    wsForm.name = ws.name
    wsForm.defaultLocale = ws.defaultLocale
    wsForm.region = ws.region
    void loadMembers()
  },
  { immediate: true },
)
</script>

<template>
  <div>
    <div class="lt-saas__head">
      <div>
        <h1 class="lt-saas__title">空间与团队设置</h1>
        <p class="lt-saas__subtitle">管理当前工作空间的基础偏好、目标区域与协作成员权限。</p>
      </div>
    </div>

    <div class="lt-panel-card">
      <h2 class="lt-panel-card__title">基础设置</h2>
      <p class="lt-panel-card__desc">工作空间用于隔离落地页、媒体素材、已保存模块与后续线索数据。</p>
      <n-form label-placement="top" style="max-width: 560px">
        <n-form-item label="工作空间名称">
          <n-input v-model:value="wsForm.name" :disabled="!canAdmin" />
        </n-form-item>
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px">
          <n-form-item label="默认语言">
            <n-select
              v-model:value="wsForm.defaultLocale"
              :disabled="!canAdmin"
              :options="[
                { label: '简体中文 (zh-CN)', value: 'zh-CN' },
                { label: 'English (en-US)', value: 'en-US' },
                { label: '日本語 (ja-JP)', value: 'ja-JP' },
              ]"
            />
          </n-form-item>
          <n-form-item label="默认发布区域">
            <n-select
              v-model:value="wsForm.region"
              :disabled="!canAdmin"
              :options="[
                { label: '全球边缘节点 (Global)', value: 'global' },
                { label: '中国大陆优化 (CN)', value: 'cn' },
              ]"
            />
          </n-form-item>
        </div>
        <n-button v-if="canAdmin" type="primary" :loading="saving" @click="saveWorkspace">
          保存基础设置
        </n-button>
      </n-form>
    </div>

    <div class="lt-panel-card">
      <h2 class="lt-panel-card__title">团队成员</h2>
      <p class="lt-panel-card__desc">按角色分配权限：所有者 / 管理员可管理成员与空间配置，编辑者可制作并发布落地页。</p>

      <div v-if="canAdmin" class="lt-saas__toolbar" style="margin-bottom: 16px">
        <n-input
          v-model:value="inviteForm.email"
          placeholder="输入协作者邮箱地址..."
          style="max-width: 280px"
          @keyup.enter="invite"
        />
        <n-select
          v-model:value="inviteForm.role"
          style="width: 128px"
          :options="[
            { label: '管理员', value: 'admin' },
            { label: '编辑者', value: 'editor' },
            { label: '只读成员', value: 'viewer' },
          ]"
        />
        <n-button type="primary" :loading="inviting" @click="invite">
          <template #icon><LtIcon name="plus" :size="14" /></template>
          添加成员
        </n-button>
      </div>

      <n-spin :show="loading">
        <div v-for="m in members" :key="m.id" class="lt-member-row">
          <div class="lt-member-row__left">
            <img v-if="m.avatar" :src="m.avatar" :alt="m.name" class="lt-saas__avatar">
            <div style="min-width: 0">
              <div style="font-weight: 600; font-size: 13.5px">{{ m.name }}</div>
              <div style="font-size: 12px; color: #64748b">{{ m.email }}</div>
            </div>
          </div>
          <div style="display: flex; align-items: center; gap: 8px">
            <n-tag size="small" :type="m.role === 'owner' ? 'info' : 'default'">
              {{ ROLE_LABELS[m.role] || m.role }}
            </n-tag>
            <n-tag v-if="m.status === 'invited'" size="small" type="warning">待加入</n-tag>
            <n-popconfirm v-if="canAdmin && m.role !== 'owner'" @positive-click="removeMember(m)">
              <template #trigger>
                <n-button size="tiny" quaternary type="error">移除</n-button>
              </template>
              确定移除成员「{{ m.name }}」吗？
            </n-popconfirm>
          </div>
        </div>
      </n-spin>
    </div>
  </div>
</template>
