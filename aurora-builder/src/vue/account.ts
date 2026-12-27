import { createApp } from 'vue'
import AccountApp from './AccountApp.vue'

export type AuthView = {
  member: false
  site: string
  section: 'login' | 'register' | 'recover' | 'registered' | 'sent'
  login: string
  register: string
  recover: string
  action: string
  redirect: string
  invite: string
  inviteRequired: boolean
  phoneLoginUrl: string
  phoneRegisterUrl: string
  qrLoginUrl: string
}

export type MenuLink = {
  label: string
  icon: string
  url: string
  group?: string
  full?: boolean
  badge?: number
}

type MemberBase = {
  member: true
  name: string
  avatar: string
  joined: string
  menu: Record<string, MenuLink>
  logout: string
  canEdit: boolean
  action: string
  nonce: string
  unread: number
  feedback: { text: string; error: boolean } | null
}
export type Profile = MemberBase & {
  section: 'profile'
  bio: string
  upload: { endpoint: string; nonce: string } | null
}
export type SecurityView = MemberBase & {
  section: 'security'
  username: string
  recover: string
  phone: string
  phoneMasked: string
  phoneEnabled: boolean
  phoneDraft: string
}
export type MemberView =
  | Profile
  | SecurityView
  | (MemberBase &
      (
        | {
            section: 'favorites'
            prev: string
            next: string
            favorites: { id: string; url: string; date: string; title: string }[]
          }
        | {
            section: 'notifications'
            ready: boolean
            prev: string
            next: string
            items: { id: string; title: string; message: string; date: string; read: boolean }[]
          }
        | { section: 'comments'; comments: { url: string; date: string; title: string; text: string }[] }
      ))

export type EditorLoader = () => Promise<typeof import('./AvatarCropper.vue')>

export function avatarFileError(file: File): string {
  if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024) {
    return '请选择不超过 5 MB 的 JPG、PNG 或 WebP 图片。'
  }
  return file.size ? '' : '图片为空，请重新选择。'
}

export function mount(host: HTMLElement, data: HTMLElement, loadEditor: EditorLoader) {
  const initial: AuthView | MemberView = JSON.parse(data.textContent!)
  // Hand off edits made while the page chunk was loading. Leave an active password
  // form in place so the browser keeps control of autofilled credentials.
  const inputs = Array.from(
    host.querySelectorAll<HTMLInputElement | HTMLTextAreaElement>('input:not([type=hidden]), textarea'),
  )
  const focused = inputs.find((field) => field === document.activeElement)
  const edited = inputs.filter(
    (field) =>
      field.value !== field.defaultValue ||
      (field instanceof HTMLInputElement && field.checked !== field.defaultChecked),
  )
  if (initial.section !== 'profile' && (edited.length || focused)) return
  createApp(AccountApp, { initial, loadEditor }).mount(host)
  for (const field of edited) {
    const input = host.querySelector<HTMLInputElement | HTMLTextAreaElement>('[name="' + field.name + '"]')!
    input.value = field.value
    input.dispatchEvent(new Event('input', { bubbles: true }))
  }
  if (focused) {
    const input = host.querySelector<HTMLInputElement | HTMLTextAreaElement>('[name="' + focused.name + '"]')!
    input.focus({ preventScroll: true })
    input.setSelectionRange(focused.selectionStart, focused.selectionEnd)
  }
  data.remove()
}
