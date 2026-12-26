import type {
  BuilderPayload,
  ChromePreview,
  HistorySnapshotDetail,
  HistorySnapshotMeta,
  ModuleNode,
  PageSettings,
  PreviewResult,
  PublishResult,
  SavedModule,
  SaveModuleResult,
  SettingsPayload,
  SettingsSaveResult,
} from '@/types'
import { cleanForApi } from '@/lib/tree'

export class ApiError extends Error {
  status: number
  code: string

  constructor(message: string, status = 0, code = '') {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.code = code
  }
}

function config() {
  if (!window.LithemeStudio) throw new ApiError('后台配置缺失，请刷新页面重试。')
  return window.LithemeStudio
}

async function api<T>(path: string, init: RequestInit = {}): Promise<T> {
  const cfg = config()
  const base = cfg.restUrl.replace(/\/+$/, '')
  let response: Response
  try {
    response = await fetch(base + path, {
      credentials: 'same-origin',
      ...init,
      headers: {
        Accept: 'application/json',
        ...(init.body ? { 'Content-Type': 'application/json' } : {}),
        'X-WP-Nonce': cfg.nonce,
        ...(init.headers || {}),
      },
    })
  } catch (error) {
    if ((error as Error).name === 'AbortError') throw error
    throw new ApiError('网络请求失败，请检查站点是否可访问后重试。')
  }

  const text = await response.text()
  let body: any = {}
  try {
    body = text ? JSON.parse(text) : {}
  } catch {
    body = { message: text ? text.slice(0, 200) : '' }
  }

  if (!response.ok) {
    if (response.status === 403) {
      throw new ApiError('登录状态可能已过期，或当前账号没有权限。请刷新页面后重试。', 403, body?.code || '')
    }
    throw new ApiError(body?.message || `请求失败（${response.status}）`, response.status, body?.code || '')
  }
  return body as T
}

export const builderApi = {
  getBuilder(pageId: number): Promise<BuilderPayload> {
    return api<BuilderPayload>(`/pages/${pageId}/builder`)
  },

  preview(pageId: number, modules: ModuleNode[], targetId: string | null, signal?: AbortSignal, includeTree = false): Promise<PreviewResult> {
    return api<PreviewResult>(`/pages/${pageId}/preview`, {
      method: 'POST',
      body: JSON.stringify({ modules: cleanForApi(modules), targetId, includeTree }),
      signal,
    })
  },

  chrome(pageId: number, values: Record<string, unknown>, signal?: AbortSignal): Promise<ChromePreview> {
    return api<ChromePreview>(`/pages/${pageId}/chrome`, { method: 'POST', body: JSON.stringify({ values: cleanForApi(values) }), signal })
  },

  publish(
    pageId: number,
    payload: { modules: ModuleNode[]; pageSettings: PageSettings; baseRevision: number },
  ): Promise<PublishResult> {
    return api<PublishResult>(`/pages/${pageId}/publish`, {
      method: 'POST',
      body: JSON.stringify({
        modules: cleanForApi(payload.modules),
        pageSettings: payload.pageSettings,
        baseRevision: payload.baseRevision,
      }),
    })
  },

  listHistory(pageId: number): Promise<{ items: HistorySnapshotMeta[] }> {
    return api<{ items: HistorySnapshotMeta[] }>(`/pages/${pageId}/history`)
  },

  getSnapshot(pageId: number, snapshotId: string): Promise<{ item: HistorySnapshotDetail }> {
    return api<{ item: HistorySnapshotDetail }>(`/pages/${pageId}/history/${encodeURIComponent(snapshotId)}`)
  },
}

export const savedModulesApi = {
  list(): Promise<{ items: SavedModule[] }> {
    return api<{ items: SavedModule[] }>('/my-modules')
  },

  create(payload: { label: string; type: string; settings: Record<string, any> }): Promise<SaveModuleResult> {
    return api<SaveModuleResult>('/my-modules', {
      method: 'POST',
      body: JSON.stringify(payload),
    })
  },

  rename(dbId: number, label: string): Promise<{ item: SavedModule }> {
    return api<{ item: SavedModule }>(`/my-modules/${dbId}`, {
      method: 'PATCH',
      body: JSON.stringify({ label }),
    })
  },

  remove(dbId: number): Promise<{ deleted: boolean; dbId: number }> {
    return api<{ deleted: boolean; dbId: number }>(`/my-modules/${dbId}`, {
      method: 'DELETE',
    })
  },
}

export const settingsApi = {
  get(): Promise<SettingsPayload> {
    return api<SettingsPayload>('/settings')
  },

  save(values: Record<string, unknown>): Promise<SettingsSaveResult> {
    return api<SettingsSaveResult>('/settings', {
      method: 'POST',
      body: JSON.stringify({ values }),
    })
  },

  reset(): Promise<SettingsSaveResult> {
    return api<SettingsSaveResult>('/settings/reset', {
      method: 'POST',
      body: JSON.stringify({}),
    })
  },
}
