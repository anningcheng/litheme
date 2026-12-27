<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
import { NButton, NInput, NSpin } from 'naive-ui'
import AccountIcon from './AccountIcon.vue'
import ProfileForm from './ProfileForm.vue'
import type { EditorLoader, MenuLink, MemberView, SecurityView } from './account'

const props = defineProps<{ initial: MemberView; loadEditor: EditorLoader }>()
const view = shallowRef(props.initial)
const feedback = ref(props.initial.feedback)
const loading = ref(false)
const saving = ref(false)
const heading = ref<HTMLElement>()
const passwords = ref<HTMLFormElement>()
const formRevision = ref(0)
let navigation: AbortController | undefined

const menuGroups = computed(() => {
  const groups: { name: string; links: { key: string; link: MenuLink }[] }[] = []
  for (const [key, link] of Object.entries(view.value.menu)) {
    const name = link.group || '账户'
    let group = groups.find((entry) => entry.name === name)
    if (!group) {
      group = { name, links: [] }
      groups.push(group)
    }
    group.links.push({ key, link })
  }
  return groups
})
const security = computed<SecurityView | null>(() =>
  view.value.section === 'security' ? view.value : null,
)

const phoneInput = ref('')
const phoneCode = ref('')
const phoneCodeMessage = ref('')
const phoneCodeError = ref(false)
const sendingCode = ref(false)
const bindingPhone = ref(false)
const codeCooldown = ref(0)
let cooldownTimer: ReturnType<typeof setInterval> | undefined

async function request(url: string, options: RequestInit) {
  const response = await fetch(url, {
    mode: 'same-origin',
    cache: 'no-store',
    headers: { Accept: 'application/json' },
    ...options,
  })
  if (!response.headers.get('content-type')?.includes('application/json'))
    throw new Error('页面已变化，请刷新后重试。')
  const result = await response.json()
  if (!response.ok || !result.success)
    throw new Error(typeof result.data === 'string' ? result.data : '请求失败，请刷新后重试。')
  if (!result.data.member) {
    location.assign(result.data.login)
    return null
  }
  return result.data as MemberView
}

function fail(error: unknown) {
  const text =
    error instanceof TypeError || error instanceof SyntaxError
      ? '无法连接站点，请检查网络后重试。'
      : (error as Error).message
  feedback.value = { text, error: true }
}

async function go(url: string, push: boolean) {
  navigation?.abort()
  const controller = new AbortController()
  navigation = controller
  loading.value = true
  feedback.value = null
  try {
    const next = await request(url, { signal: controller.signal })
    if (!next || controller.signal.aborted) return
    view.value = next
    if (push && location.href !== url) history.pushState(null, '', url)
    await nextTick()
    heading.value?.focus({ preventScroll: true })
    if (heading.value && heading.value.getBoundingClientRect().top < 80)
      heading.value.scrollIntoView({ block: 'start' })
  } catch (error) {
    if (controller.signal.aborted) return
    if (!push) location.reload()
    else fail(error)
  } finally {
    if (navigation === controller) loading.value = false
  }
}
function follow(event: MouseEvent) {
  if (event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return
  const anchor = event.currentTarget as HTMLAnchorElement
  if (anchor.origin !== location.origin) return
  // Commerce/social account pages are server-rendered; let the browser navigate.
  if (anchor.dataset.full === '1') return
  event.preventDefault()
  if (!saving.value) void go(anchor.href, true)
}
function back() {
  if (saving.value) location.reload()
  else void go(location.href, false)
}
onMounted(() => window.addEventListener('popstate', back))
onBeforeUnmount(() => {
  navigation?.abort()
  window.removeEventListener('popstate', back)
  if (cooldownTimer) clearInterval(cooldownTimer)
})

async function submit(body: FormData) {
  if (saving.value || loading.value) return
  const { section, action, nonce } = view.value
  const isBind = body.get('lt_action') === 'bind_phone'
  body.set('_lt_nonce', nonce)
  saving.value = true
  feedback.value = null
  try {
    const next = await request(action, { method: 'POST', body })
    if (!next) return
    view.value = next
    if (section === 'favorites') {
      if (location.href !== next.action) history.replaceState(null, '', next.action)
      feedback.value = { text: '已取消收藏。', error: false }
    } else if (section === 'profile' || section === 'security') {
      // Start from the normalized server values and discard any password inputs.
      formRevision.value++
      feedback.value = {
        text:
          section === 'security'
            ? isBind
              ? '手机号已绑定。'
              : '密码已更新，其他设备已退出登录。'
            : '资料已保存。',
        error: false,
      }
    }
  } catch (error) {
    fail(error)
  } finally {
    saving.value = false
  }
}
function savePassword() {
  const fields = new FormData(passwords.value!)
  if (fields.get('new_password') !== fields.get('confirm_password')) {
    feedback.value = { text: '两次输入的新密码不一致。', error: true }
    return
  }
  void submit(fields)
}
function updateItem(action: 'read' | 'remove', id: string) {
  const fields = new FormData()
  fields.set(action, id)
  void submit(fields)
}
function avatarUpdated(url: string, unread: number) {
  view.value = { ...view.value, avatar: url, unread }
  feedback.value = { text: '头像已更新。', error: false }
}

function startCooldown() {
  codeCooldown.value = 60
  if (cooldownTimer) clearInterval(cooldownTimer)
  cooldownTimer = setInterval(() => {
    codeCooldown.value -= 1
    if (codeCooldown.value <= 0) {
      codeCooldown.value = 0
      if (cooldownTimer) clearInterval(cooldownTimer)
      cooldownTimer = undefined
    }
  }, 1000)
}
async function sendPhoneCode() {
  if (sendingCode.value || saving.value || loading.value) return
  const sec = security.value
  if (!sec) return
  const value = phoneInput.value.trim()
  if (!value) {
    phoneCodeError.value = true
    phoneCodeMessage.value = '请先输入手机号。'
    return
  }
  sendingCode.value = true
  phoneCodeError.value = false
  phoneCodeMessage.value = ''
  try {
    const body = new FormData()
    body.set('_lt_nonce', sec.nonce)
    body.set('lt_action', 'send_phone_code')
    body.set('phone', value)
    const response = await fetch(sec.action, {
      method: 'POST',
      mode: 'same-origin',
      cache: 'no-store',
      headers: { Accept: 'application/json' },
      body,
    })
    const result = await response.json().catch(() => null)
    if (!response.ok || !result?.success) {
      phoneCodeError.value = true
      phoneCodeMessage.value =
        typeof result?.data === 'string' ? result.data : '验证码发送失败，请稍后重试。'
      return
    }
    const info = result.data?.phone_code ?? {}
    let text: string = info.message || result.data?.feedback?.text || '验证码已发送，请注意查收。'
    if (info.debug_code) text += ' 测试验证码：' + info.debug_code
    phoneCodeMessage.value = text
    startCooldown()
  } catch {
    phoneCodeError.value = true
    phoneCodeMessage.value = '网络异常，请稍后重试。'
  } finally {
    sendingCode.value = false
  }
}
async function bindPhone() {
  if (bindingPhone.value || saving.value || loading.value) return
  const value = phoneInput.value.trim()
  const code = phoneCode.value.trim()
  if (!value) {
    phoneCodeError.value = true
    phoneCodeMessage.value = '请输入手机号。'
    return
  }
  if (!code) {
    phoneCodeError.value = true
    phoneCodeMessage.value = '请输入短信验证码。'
    return
  }
  const fields = new FormData()
  fields.set('lt_action', 'bind_phone')
  fields.set('phone', value)
  fields.set('code', code)
  bindingPhone.value = true
  try {
    await submit(fields)
    const sec = security.value
    if (sec && !feedback.value?.error) {
      phoneInput.value = sec.phone
      phoneCode.value = ''
      phoneCodeMessage.value = ''
      phoneCodeError.value = false
    }
  } finally {
    bindingPhone.value = false
  }
}
</script>

<template>
  <div class="lt-member container">
    <aside class="lt-member-side">
      <div class="lt-member-id">
        <img v-if="view.avatar" :src="view.avatar" width="56" height="56" alt="" />
        <div>
          <strong>{{ view.name }}</strong
          ><small>{{ view.joined }}加入</small>
        </div>
      </div>
      <nav class="lt-member-nav" aria-label="用户中心">
        <div v-for="group in menuGroups" :key="group.name" class="lt-member-group">
          <p class="lt-member-group-title">{{ group.name }}</p>
          <a
            v-for="item in group.links"
            :key="item.key"
            :href="item.link.url"
            :aria-current="view.section === item.key ? 'page' : undefined"
            :data-full="item.link.full ? '1' : undefined"
            @click="follow"
          >
            <AccountIcon :name="item.link.icon" /><span>{{ item.link.label }}</span>
            <b v-if="item.link.badge" :aria-label="item.link.badge + ' 条未读'">{{
              item.link.badge
            }}</b>
          </a>
        </div>
      </nav>
      <a class="lt-member-logout" :href="view.logout"><AccountIcon name="arrow-left" />退出登录</a>
    </aside>
    <section class="lt-member-main" :aria-busy="saving || loading">
      <div class="lt-member-heading">
        <h1 ref="heading" tabindex="-1">{{ view.menu[view.section].label }}</h1>
        <n-spin v-if="loading" size="small" />
      </div>
      <p v-if="feedback" class="lt-account-feedback" :role="feedback.error ? 'alert' : 'status'">
        {{ feedback.text }}
      </p>
      <ProfileForm
        v-if="view.section === 'profile'"
        :key="formRevision"
        :profile="view"
        :load-editor="loadEditor"
        :disabled="saving || loading"
        :saving="saving"
        @submit="submit"
        @avatar="avatarUpdated"
        @clear="feedback = null"
      />
      <template v-else-if="view.section === 'security'">
        <form
          :key="formRevision"
          ref="passwords"
          class="lt-account-form"
          method="post"
          :action="view.action"
          @submit.prevent="savePassword"
        >
          <input type="hidden" name="username" autocomplete="username" :value="view.username" />
          <div class="lt-field">
            <label for="lt-current">当前密码</label>
            <n-input
              type="password"
              size="large"
              show-password-on="click"
              placeholder="输入当前密码"
              :disabled="saving"
              :input-props="{
                id: 'lt-current',
                name: 'current_password',
                autocomplete: 'current-password',
                required: true,
              }"
            />
          </div>
          <div class="lt-field">
            <label for="lt-new">新密码</label>
            <n-input
              type="password"
              size="large"
              show-password-on="click"
              placeholder="至少 12 个字符"
              :minlength="12"
              :disabled="saving"
              :input-props="{ id: 'lt-new', name: 'new_password', autocomplete: 'new-password', required: true }"
            />
            <small>修改成功后，其他设备需要重新登录。</small>
          </div>
          <div class="lt-field">
            <label for="lt-confirm">确认新密码</label>
            <n-input
              type="password"
              size="large"
              show-password-on="click"
              placeholder="再次输入新密码"
              :minlength="12"
              :disabled="saving"
              :input-props="{
                id: 'lt-confirm',
                name: 'confirm_password',
                autocomplete: 'new-password',
                required: true,
              }"
            />
          </div>
          <div class="lt-account-actions">
            <n-button
              type="primary"
              size="large"
              attr-type="submit"
              :loading="saving"
              :disabled="!view.canEdit || loading"
              >修改密码</n-button
            >
            <a :href="view.recover">忘记当前密码？</a>
          </div>
        </form>
        <section v-if="security && security.phoneEnabled" class="lt-security-phone">
          <h2>手机号绑定</h2>
          <p class="lt-account-help">
            当前绑定：
            <strong>{{ security.phone ? security.phoneMasked || security.phone : '尚未绑定手机号' }}</strong>
            <template v-if="security.phone">（{{ security.phone }}）</template>
          </p>
          <form class="lt-account-form" method="post" :action="security.action" @submit.prevent="bindPhone">
            <div class="lt-field">
              <label for="lt-bind-phone">手机号</label>
              <n-input
                v-model:value="phoneInput"
                size="large"
                placeholder="输入要绑定的手机号"
                :disabled="saving || loading || bindingPhone"
                :input-props="{
                  id: 'lt-bind-phone',
                  name: 'phone',
                  type: 'tel',
                  autocomplete: 'tel',
                  inputmode: 'tel',
                  maxlength: 20,
                }"
              />
            </div>
            <div class="lt-field">
              <label for="lt-bind-code-input">验证码</label>
              <div class="lt-code-row">
                <n-input
                  v-model:value="phoneCode"
                  size="large"
                  placeholder="6 位数字"
                  :disabled="saving || loading || bindingPhone"
                  :input-props="{
                    id: 'lt-bind-code-input',
                    name: 'code',
                    inputmode: 'numeric',
                    autocomplete: 'one-time-code',
                    maxlength: 6,
                  }"
                />
                <n-button
                  attr-type="button"
                  type="primary"
                  secondary
                  size="large"
                  :loading="sendingCode"
                  :disabled="saving || loading || bindingPhone || codeCooldown > 0"
                  @click="sendPhoneCode"
                  >{{ codeCooldown > 0 ? '重新获取（' + codeCooldown + 's）' : '获取验证码' }}</n-button
                >
              </div>
              <small>验证码 5 分钟内有效；绑定后可使用手机号登录。</small>
            </div>
            <p
              v-if="phoneCodeMessage"
              class="lt-account-help lt-code-status"
              :class="{ 'is-error': phoneCodeError }"
              :role="phoneCodeError ? 'alert' : 'status'"
            >
              {{ phoneCodeMessage }}
            </p>
            <n-button
              type="primary"
              size="large"
              attr-type="submit"
              :loading="bindingPhone"
              :disabled="saving || loading || !phoneInput.trim() || !phoneCode.trim()"
              >{{ security.phone ? '更换绑定手机号' : '绑定手机号' }}</n-button
            >
          </form>
        </section>
      </template>
      <template v-else-if="view.section === 'notifications'">
        <p v-if="!view.ready" class="lt-account-empty">系统通知尚未启用，请联系站点管理员。</p>
        <template v-else>
          <div class="lt-inbox-head">
            <span role="status">{{ view.unread ? view.unread + ' 条未读' : '没有未读通知' }}</span>
            <n-button
              v-if="view.unread"
              text
              type="primary"
              :disabled="saving || loading"
              @click="updateItem('read', 'all')"
              >全部标为已读</n-button
            >
          </div>
          <div v-if="!view.items.length" class="lt-account-empty">
            <AccountIcon name="inbox" />这里还没有通知。
          </div>
          <article
            v-for="row in view.items"
            :key="row.id"
            class="lt-inbox-item"
            :class="{ 'is-unread': !row.read }"
          >
            <small>{{ row.date }}</small
            ><strong>{{ row.title }}</strong>
            <p>{{ row.message }}</p>
            <n-button
              v-if="!row.read"
              text
              type="primary"
              :disabled="saving || loading"
              @click="updateItem('read', row.id)"
              >标为已读</n-button
            >
          </article>
        </template>
      </template>
      <template v-else-if="view.section === 'favorites'">
        <div v-if="!view.favorites.length" class="lt-account-empty">
          <AccountIcon name="bookmark" />在文章底部点击「收藏」，就能在这里找到它。
        </div>
        <article v-for="row in view.favorites" :key="row.id" class="lt-inbox-item lt-favorite">
          <div>
            <a v-if="row.url" :href="row.url">
              <strong>{{ row.title }} <AccountIcon name="arrow-up-right" /></strong>
            </a>
            <strong v-else>{{ row.title }}</strong>
            <small v-if="row.date">发布于 {{ row.date }}</small>
          </div>
          <n-button
            text
            type="primary"
            :disabled="saving || loading"
            :aria-label="'取消收藏《' + row.title + '》'"
            @click="updateItem('remove', row.id)"
            >取消收藏</n-button
          >
        </article>
      </template>
      <template v-else>
        <div v-if="!view.comments.length" class="lt-account-empty">
          <AccountIcon name="message-circle" />还没有公开评论。
        </div>
        <p v-else class="lt-account-help">最近发表的公开评论</p>
        <a v-for="comment in view.comments" :key="comment.url" class="lt-inbox-item" :href="comment.url">
          <small>{{ comment.date }}</small
          ><strong>{{ comment.title || '查看原文' }} <AccountIcon name="arrow-up-right" /></strong>
          <p>{{ comment.text }}</p>
        </a>
      </template>
      <nav
        v-if="
          (view.section === 'favorites' || (view.section === 'notifications' && view.ready)) &&
          (view.prev || view.next)
        "
        class="lt-account-actions"
        :aria-label="view.menu[view.section].label + '分页'"
      >
        <a v-if="view.prev" :href="view.prev" @click="follow">上一页</a>
        <a v-if="view.next" :href="view.next" @click="follow">下一页</a>
      </nav>
    </section>
  </div>
</template>
