/**
 * 商城运营后台 Vue 应用使用的 REST 客户端。
 * 与主题设置/搭建器共用 WordPress 的 Cookie + X-WP-Nonce 认证。
 */

export type CommerceQuery = Record<string, string | number | boolean | undefined | null>

export interface CommerceActionResponse {
  success: boolean
  message: string
  page?: string
  args?: Record<string, unknown>
}

function config() {
  if (!window.LithemeStudio) throw new Error('后台配置缺失，请刷新页面重试。')
  return window.LithemeStudio
}

function buildRestUrl(path: string, query?: CommerceQuery): string {
  const cfg = config()
  const cleanBase = cfg.restUrl.replace(/\/+$/, '')
  const params = new URLSearchParams()
  if (query) {
    for (const [key, value] of Object.entries(query)) {
      if (value !== undefined && value !== null && value !== '') params.set(key, String(value))
    }
  }
  const qs = params.toString()
  const url = `${cleanBase}${path}`
  return qs ? `${url}${url.includes('?') ? '&' : '?'}${qs}` : url
}

export async function commerceFetch<T = Record<string, any>>(
  path: string,
  query?: CommerceQuery,
  init: RequestInit = {},
): Promise<T> {
  const cfg = config()
  let response: Response
  try {
    response = await fetch(buildRestUrl(path, query), {
      credentials: 'same-origin',
      ...init,
      headers: {
        Accept: 'application/json',
        'X-WP-Nonce': cfg.nonce,
        ...(init.body ? { 'Content-Type': 'application/json' } : {}),
        ...(init.headers || {}),
      },
    })
  } catch {
    throw new Error('网络请求失败，请检查站点是否可访问后重试。')
  }
  const text = await response.text()
  let body: any = {}
  try {
    body = text ? JSON.parse(text) : {}
  } catch {
    body = { message: text ? text.slice(0, 200) : '' }
  }
  if (!response.ok) {
    if (response.status === 403) throw new Error('登录状态可能已过期，或当前账号没有权限。请刷新页面后重试。')
    throw new Error(body?.message || `请求失败（${response.status}）`)
  }
  return body as T
}

/** 读取一个商城运营页面的数据（参数与旧后台 URL 查询参数同名）。 */
export function commerceData(screen: string, query: CommerceQuery = {}): Promise<Record<string, any>> {
  return commerceFetch('/commerce-admin/data', { screen, ...query })
}

/** 提交商城后台写操作。 */
export function commerceAction(action: string, payload: Record<string, any> = {}): Promise<CommerceActionResponse> {
  return commerceFetch<CommerceActionResponse>('/commerce-admin/action', undefined, {
    method: 'POST',
    body: JSON.stringify({ action, ...payload }),
  })
}

/** 生成可下载的商城后台 REST 地址（自动附上 REST nonce，供直接导航或 <a download> 使用）。 */
export function commerceExportUrl(path: string, query: CommerceQuery = {}): string {
  const cfg = config()
  return buildRestUrl(path, { ...query, _wpnonce: cfg.nonce })
}

/** 整数分 -> ¥1,234.50 */
export function formatMoney(cents: number | string | null | undefined): string {
  const value = Number(cents || 0)
  const sign = value < 0 ? '-' : ''
  const abs = Math.abs(value)
  return `${sign}¥${(abs / 100).toLocaleString('zh-CN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
}

/** 纯数字金额（分 -> 元） */
export function plainMoney(cents: number | string | null | undefined): string {
  const value = Number(cents || 0)
  return (value / 100).toFixed(2)
}

/** 把数据库 UTC 字符串转成本地时间文本。 */
export function formatDateTime(value: string | null | undefined): string {
  if (!value || value.startsWith('0000')) return '—'
  const text = value.includes('T') ? value : value.replace(' ', 'T') + 'Z'
  const date = new Date(text)
  if (Number.isNaN(date.getTime())) return value
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${pad(date.getHours())}:${pad(date.getMinutes())}`
}

export function xssText(value: unknown): string {
  return value === null || value === undefined ? '' : String(value)
}
