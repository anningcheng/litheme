<script setup lang="ts">
import { ref, shallowRef } from 'vue'
import { NButton, NInput } from 'naive-ui'
import { avatarFileError, type EditorLoader, type Profile } from './account'
import AccountIcon from './AccountIcon.vue'

const props = defineProps<{ profile: Profile; saving: boolean; disabled: boolean; loadEditor: EditorLoader }>()
const emit = defineEmits<{ submit: [data: FormData]; avatar: [url: string, unread: number]; clear: [] }>()
const name = ref(props.profile.name)
const bio = ref(props.profile.bio)
const file = shallowRef<File>()
const picker = ref<HTMLInputElement>()
const imageError = ref('')
const loadingEditor = ref(false)
const AvatarCropper = shallowRef<(typeof import('./AvatarCropper.vue'))['default']>()
async function selectFile() {
  const input = picker.value!
  const picked = input.files?.[0]
  input.value = ''
  if (!picked) return
  emit('clear')
  imageError.value = avatarFileError(picked)
  if (imageError.value) return
  loadingEditor.value = true
  try {
    AvatarCropper.value = (await props.loadEditor()).default
    file.value = picked
  } catch {
    imageError.value = '裁剪组件加载失败，请刷新页面后再试。'
  } finally {
    loadingEditor.value = false
  }
}
function saved(url: string, unread: number) {
  file.value = undefined
  emit('avatar', url, unread)
}
function submit(event: Event) {
  emit('submit', new FormData(event.currentTarget as HTMLFormElement))
}
function revert() {
  name.value = props.profile.name
  bio.value = props.profile.bio
  emit('clear')
}
</script>

<template>
  <div v-if="profile.avatar || profile.upload" class="lt-profile-photo">
    <img v-if="profile.avatar" :src="profile.avatar" width="88" height="88" alt="当前头像" />
    <div v-if="profile.upload" id="lt-avatar">
      <n-button :loading="loadingEditor" :disabled="disabled" @click="picker?.click()">
        <template #icon><AccountIcon name="camera" /></template>更换头像
      </n-button>
      <input ref="picker" type="file" hidden accept="image/jpeg,image/png,image/webp" @change="selectFile" />
      <small>支持 JPG、PNG 和 WebP，最大 5 MB</small>
      <p v-if="imageError" role="alert">{{ imageError }}</p>
    </div>
  </div>
  <form class="lt-account-form" method="post" :action="profile.action" @submit.prevent="submit">
    <div class="lt-field">
      <label for="lt-profile-name">公开显示名</label>
      <n-input
        v-model:value="name"
        size="large"
        placeholder="输入公开显示名"
        :disabled="disabled || !profile.canEdit"
        :input-props="{ id: 'lt-profile-name', name: 'display_name', autocomplete: 'nickname', required: true }"
      />
    </div>
    <div class="lt-field">
      <label for="lt-profile-bio">个人简介</label>
      <n-input
        v-model:value="bio"
        type="textarea"
        :rows="5"
        show-count
        :maxlength="profile.bio.length <= 500 ? 500 : undefined"
        :disabled="disabled || !profile.canEdit"
        :input-props="{ id: 'lt-profile-bio', name: 'bio' }"
        placeholder="向大家介绍一下自己"
      />
      <small>显示名和简介可能出现在公开的作者页面中。</small>
    </div>
    <div class="lt-account-actions">
      <n-button
        type="primary"
        size="large"
        attr-type="submit"
        :loading="saving"
        :disabled="
          disabled || !profile.canEdit || !name.trim() || (name === profile.name && bio === profile.bio)
        "
        >保存资料</n-button
      >
      <n-button
        v-if="name !== profile.name || bio !== profile.bio"
        quaternary
        :disabled="disabled"
        @click="revert"
        >撤销修改</n-button
      >
    </div>
  </form>
  <AvatarCropper
    v-if="AvatarCropper && file && profile.upload"
    :file="file"
    :endpoint="profile.upload.endpoint"
    :nonce="profile.upload.nonce"
    @close="file = undefined"
    @saved="saved"
  />
</template>
