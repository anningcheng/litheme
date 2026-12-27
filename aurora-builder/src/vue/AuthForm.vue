<script setup lang="ts">
import { ref } from 'vue'
import { NButton, NCheckbox, NInput } from 'naive-ui'
import type { AuthView } from './account'

const { view } = defineProps<{ view: AuthView }>()
const remember = ref(false)
const invite = ref(view.invite || '')
const titles = {
  login: '登录',
  register: '注册账号',
  recover: '找回密码',
  registered: '请查收邮件',
  sent: '请查收邮件',
}
const login = view.section === 'login'
const register = view.section === 'register'
const hasAltLogin = login && (!!view.phoneLoginUrl || !!view.qrLoginUrl)
</script>

<template>
  <section class="lt-account-auth">
    <h1>{{ titles[view.section] }}</h1>
    <p v-if="login" class="lt-account-help">使用你的 {{ view.site }} 账号登录</p>
    <p v-if="register" class="lt-account-help">注册后，我们会发邮件邀请你设置密码。</p>
    <p v-if="view.section === 'recover'" class="lt-account-help">重置链接会发送到账号绑定的邮箱。</p>
    <form v-if="view.action" method="post" :action="view.action" class="lt-account-form">
      <input type="hidden" name="redirect_to" :value="view.redirect" />
      <div class="lt-field">
        <label for="lt-login-name">{{ register ? '用户名' : '用户名或邮箱' }}</label>
        <n-input
          size="large"
          :maxlength="register ? 60 : undefined"
          :placeholder="register ? '输入用户名' : '输入用户名或邮箱'"
          :input-props="{
            id: 'lt-login-name',
            name: login ? 'log' : 'user_login',
            required: true,
            autocomplete: 'username',
            autocapitalize: 'none',
          }"
        />
      </div>
      <template v-if="login">
        <div class="lt-field">
          <label for="lt-login-password">密码</label>
          <n-input
            size="large"
            type="password"
            show-password-on="click"
            placeholder="输入密码"
            :input-props="{
              id: 'lt-login-password',
              name: 'pwd',
              autocomplete: 'current-password',
              required: true,
            }"
          />
        </div>
        <div class="lt-account-actions">
          <n-checkbox v-model:checked="remember">记住我</n-checkbox>
          <input v-if="remember" type="hidden" name="rememberme" value="forever" />
          <a :href="view.recover">忘记密码？</a>
        </div>
      </template>
      <div v-if="register" class="lt-field">
        <label for="lt-login-email">邮箱</label>
        <n-input
          size="large"
          placeholder="输入注册邮箱"
          :input-props="{
            id: 'lt-login-email',
            name: 'user_email',
            type: 'email',
            autocomplete: 'email',
            required: true,
          }"
        />
      </div>
      <div v-if="register" class="lt-field">
        <label for="lt-login-invite">邀请码{{ view.inviteRequired ? '' : '（选填）' }}</label>
        <n-input
          v-model:value="invite"
          size="large"
          placeholder="输入好友的邀请码"
          :input-props="{
            id: 'lt-login-invite',
            name: 'lt_invite',
            autocomplete: 'off',
            autocapitalize: 'characters',
            maxlength: 32,
            required: view.inviteRequired,
          }"
        />
        <small v-if="view.inviteRequired">本站需要有效的邀请码才能注册。</small>
        <small v-else>填写好友的邀请码，注册后双方都可获得相应奖励。</small>
      </div>
      <n-button type="primary" attr-type="submit" size="large" block>{{
        view.section === 'recover' ? '发送重置链接' : titles[view.section]
      }}</n-button>
    </form>
    <p v-else role="status">
      {{
        view.section === 'registered'
          ? '打开注册邮件中的链接设置密码，再回来登录。'
          : '打开邮件中的链接设置新密码。如果没有收到邮件，请检查垃圾邮件或联系管理员。'
      }}
    </p>
    <div v-if="hasAltLogin" class="lt-auth-alt">
      <a v-if="view.phoneLoginUrl" :href="view.phoneLoginUrl">手机号登录</a>
      <a v-if="view.qrLoginUrl" :href="view.qrLoginUrl">扫码登录</a>
    </div>
    <div v-if="register && view.phoneRegisterUrl" class="lt-auth-alt">
      <a :href="view.phoneRegisterUrl">手机号注册</a>
    </div>
    <a v-if="!login" class="lt-auth-more" :href="view.login">返回登录</a>
    <div v-else-if="view.register" class="lt-auth-more">还没有账号？ <a :href="view.register">注册账号</a></div>
  </section>
</template>
