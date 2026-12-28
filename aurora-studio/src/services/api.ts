import type {
  BuilderPayload,
  ChromePreview,
  HistorySnapshotDetail,
  HistorySnapshotMeta,
  ModuleNode,
  PageSettings,
  PreviewResult,
  PublishResult,
  SaasAbReport,
  SaasAnalyticsSummary,
  SaasEarningsOverview,
  SaasLanding,
  SaasLead,
  SaasMediaItem,
  SaasReadiness,
  SaasRelease,
  SaasReviewQueueItem,
  SaasTemplate,
  SaasWebhook,
  SaasWorkspace,
  SaasWorkspaceMember,
  SavedModule,
  SaveModuleResult,
  SettingsPayload,
  SettingsSaveResult,
} from '@/types'
import { cleanForApi } from '@/lib/tree'

let activeWorkspaceId = 0

export function setActiveWorkspaceId(id: number): void {
  activeWorkspaceId = Math.max(0, Number(id) || 0)
}

export function getActiveWorkspaceId(): number {
  return activeWorkspaceId
}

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

function buildRestUrl(baseUrl: string, path: string): string {
  const cleanBase = baseUrl.replace(/\/+$/, '')
  const qIdx = path.indexOf('?')
  if (qIdx === -1) return cleanBase + path
  const routePart = path.slice(0, qIdx)
  const queryPart = path.slice(qIdx + 1)
  if (!queryPart) return cleanBase + routePart
  const sep = cleanBase.includes('?') ? '&' : '?'
  return `${cleanBase}${routePart}${sep}${queryPart}`
}

async function api<T>(path: string, init: RequestInit = {}): Promise<T> {
  const cfg = config()
  const isFormData = typeof FormData !== 'undefined' && init.body instanceof FormData
  let response: Response
  try {
    response = await fetch(buildRestUrl(cfg.restUrl, path), {
      credentials: 'same-origin',
      ...init,
      headers: {
        Accept: 'application/json',
        ...(init.body && !isFormData ? { 'Content-Type': 'application/json' } : {}),
        ...(activeWorkspaceId > 0 ? { 'X-LT-Workspace': String(activeWorkspaceId) } : {}),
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

  aiGenerate(
    pageId: number,
    payload: { prompt: string; industry?: string; locale?: string; tone?: string },
  ): Promise<{ engine: string; model: string; title: string; modules: ModuleNode[]; tokens?: Record<string, any>; chrome?: Record<string, any>; creditsRemaining?: number }> {
    return api(`/pages/${pageId}/ai/generate`, {
      method: 'POST',
      body: JSON.stringify(payload),
    })
  },

  aiRewrite(
    pageId: number,
    payload: { node: ModuleNode; goal: string; locale?: string },
  ): Promise<{ engine: string; model: string; node: ModuleNode; creditsRemaining?: number }> {
    return api(`/pages/${pageId}/ai/rewrite`, {
      method: 'POST',
      body: JSON.stringify(payload),
    })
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
  saasReadiness(): Promise<SaasReadiness> {
    return api('/saas/admin/readiness')
  },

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

export const saasApi = {
  listWorkspaces(): Promise<{ items: SaasWorkspace[] }> {
    return api<{ items: SaasWorkspace[] }>('/saas/workspaces')
  },

  createWorkspace(payload: { name: string; defaultLocale?: string; region?: 'global' | 'cn' }): Promise<{ item: SaasWorkspace }> {
    return api<{ item: SaasWorkspace }>('/saas/workspaces', {
      method: 'POST',
      body: JSON.stringify(payload),
    })
  },

  updateWorkspace(wid: number, payload: { name?: string; defaultLocale?: string; region?: 'global' | 'cn' }): Promise<{ item: SaasWorkspace }> {
    return api<{ item: SaasWorkspace }>(`/saas/workspaces/${wid}`, {
      method: 'PATCH',
      body: JSON.stringify(payload),
    })
  },

  listMembers(wid: number): Promise<{ items: SaasWorkspaceMember[] }> {
    return api<{ items: SaasWorkspaceMember[] }>(`/saas/workspaces/${wid}/members`)
  },

  addMember(wid: number, payload: { email: string; role: 'admin' | 'editor' | 'viewer' }): Promise<{ memberId: number; status: string; items: SaasWorkspaceMember[] }> {
    return api<{ memberId: number; status: string; items: SaasWorkspaceMember[] }>(`/saas/workspaces/${wid}/members`, {
      method: 'POST',
      body: JSON.stringify(payload),
    })
  },

  removeMember(wid: number, mid: number): Promise<{ deleted: boolean }> {
    return api<{ deleted: boolean }>(`/saas/workspaces/${wid}/members/${mid}`, {
      method: 'DELETE',
    })
  },

  listLandings(wid: number, query: { search?: string; status?: string; limit?: number; offset?: number } = {}): Promise<{ items: SaasLanding[]; total: number }> {
    const params = new URLSearchParams()
    if (query.limit) params.set('limit', String(query.limit))
    if (query.offset) params.set('offset', String(query.offset))
    if (query.search) params.set('search', query.search)
    if (query.status) params.set('status', query.status)
    const qs = params.toString()
    return api(`/saas/workspaces/${wid}/landings${qs ? `?${qs}` : ''}`)
  },

  landingOptions(wid: number): Promise<{ items: Pick<SaasLanding, 'id' | 'name'>[] }> {
    return api(`/saas/workspaces/${wid}/landings?fields=options`)
  },

  createLanding(wid: number, payload: { name: string; slug?: string; preset?: string; locale?: string }): Promise<{ item: SaasLanding }> {
    return api<{ item: SaasLanding }>(`/saas/workspaces/${wid}/landings`, {
      method: 'POST',
      body: JSON.stringify(payload),
    })
  },

  updateLanding(wid: number, lid: number, payload: Record<string, unknown>): Promise<{ item: SaasLanding }> {
    return api<{ item: SaasLanding }>(`/saas/workspaces/${wid}/landings/${lid}`, {
      method: 'PATCH',
      body: JSON.stringify(payload),
    })
  },

  duplicateLanding(wid: number, lid: number): Promise<{ item: SaasLanding }> {
    return api<{ item: SaasLanding }>(`/saas/workspaces/${wid}/landings/${lid}/duplicate`, {
      method: 'POST',
    })
  },

  deleteLanding(wid: number, lid: number): Promise<{ deleted: boolean }> {
    return api<{ deleted: boolean }>(`/saas/workspaces/${wid}/landings/${lid}`, {
      method: 'DELETE',
    })
  },

  listTemplates(query: { category?: string; search?: string } = {}): Promise<{ items: SaasTemplate[] }> {
    const params = new URLSearchParams()
    if (query.category && query.category !== 'all') params.set('category', query.category)
    if (query.search) params.set('search', query.search)
    const qs = params.toString()
    return api<{ items: SaasTemplate[] }>(`/saas/templates${qs ? `?${qs}` : ''}`)
  },

  previewTemplate(wid: number, tid: number): Promise<{ html: string }> {
    return api(`/saas/workspaces/${wid}/templates/${tid}/preview`)
  },

  cloneTemplate(wid: number, payload: { templateId: number; name?: string; slug?: string; brandName?: string }): Promise<{ item: SaasLanding }> {
    return api<{ item: SaasLanding }>(`/saas/workspaces/${wid}/landings/from-template`, {
      method: 'POST',
      body: JSON.stringify(payload),
    })
  },

  saveTemplate(payload: { landingId: number; title: string; vip: boolean }): Promise<{ item: SaasTemplate }> {
    return api<{ item: SaasTemplate }>('/saas/templates/from-landing', {
      method: 'POST',
      body: JSON.stringify(payload),
    })
  },

  listReleases(wid: number, lid: number): Promise<{ items: SaasRelease[] }> {
    return api<{ items: SaasRelease[] }>(`/saas/workspaces/${wid}/landings/${lid}/releases`)
  },

  publishRelease(wid: number, lid: number): Promise<{ item: Record<string, any> }> {
    return api<{ item: Record<string, any> }>(`/saas/workspaces/${wid}/landings/${lid}/releases`, {
      method: 'POST',
    })
  },

  rollbackRelease(wid: number, lid: number, rid: number): Promise<{ activeReleaseId: number; versionNo: number; rolledBack: boolean }> {
    return api<{ activeReleaseId: number; versionNo: number; rolledBack: boolean }>(`/saas/workspaces/${wid}/landings/${lid}/releases/${rid}/rollback`, {
      method: 'POST',
    })
  },

  exportZipUrl(wid: number, lid: number): string {
    const cfg = config()
    const base = cfg.siteUrl.replace(/\/+$/, '') + '/'
    return `${base}?lt_lp_export=${lid}&wid=${wid}&_wpnonce=${encodeURIComponent(cfg.nonce)}`
  },

  aiGenerate(wid: number, payload: { prompt: string; industry?: string; locale?: string; tone?: string; landingId?: number }): Promise<{ engine: string; model: string; title: string; tokens: Record<string, any>; chrome: Record<string, any>; modules: ModuleNode[]; creditsRemaining: number }> {
    return api(`/saas/workspaces/${wid}/ai/generate`, {
      method: 'POST',
      body: JSON.stringify(payload),
    })
  },

  aiRewrite(wid: number, payload: { node: ModuleNode; goal: string; locale?: string; landingId?: number }): Promise<{ engine: string; node: ModuleNode; creditsRemaining: number }> {
    return api(`/saas/workspaces/${wid}/ai/rewrite`, {
      method: 'POST',
      body: JSON.stringify(payload),
    })
  },

  aiTokens(wid: number, payload: { brandDesc: string; baseColor?: string; landingId?: number }): Promise<{ tokens: Record<string, any>; css: string; onPrimary: string; creditsRemaining: number }> {
    return api(`/saas/workspaces/${wid}/ai/tokens`, {
      method: 'POST',
      body: JSON.stringify(payload),
    })
  },

  aiTranslate(wid: number, payload: { landingId: number; targetLocale: string }): Promise<{ engine: string; locale: string; wpPostId: number; previewUrl: string; landing: SaasLanding; creditsRemaining: number }> {
    return api(`/saas/workspaces/${wid}/ai/translate`, {
      method: 'POST',
      body: JSON.stringify(payload),
    })
  },

  listLeads(wid: number, query: { landingId?: number; status?: string; search?: string; limit?: number; offset?: number } = {}): Promise<{ items: SaasLead[]; total: number }> {
    const params = new URLSearchParams()
    if (query.limit) params.set('limit', String(query.limit))
    if (query.offset) params.set('offset', String(query.offset))
    if (query.landingId) params.set('landingId', String(query.landingId))
    if (query.status && query.status !== 'all') params.set('status', query.status)
    if (query.search) params.set('search', query.search)
    const qs = params.toString()
    return api(`/saas/workspaces/${wid}/leads${qs ? `?${qs}` : ''}`)
  },

  updateLead(wid: number, leadId: number, payload: { status?: string; notes?: string }): Promise<{ item: SaasLead }> {
    return api(`/saas/workspaces/${wid}/leads/${leadId}`, {
      method: 'PATCH',
      body: JSON.stringify(payload),
    })
  },

  deleteLead(wid: number, leadId: number): Promise<{ deleted: boolean }> {
    return api(`/saas/workspaces/${wid}/leads/${leadId}`, { method: 'DELETE' })
  },

  listWebhooks(wid: number): Promise<{ items: SaasWebhook[] }> {
    return api(`/saas/workspaces/${wid}/webhooks`)
  },

  createWebhook(wid: number, payload: { name: string; channel: string; target: string; landingId?: number; secret?: string }): Promise<{ item: SaasWebhook }> {
    return api(`/saas/workspaces/${wid}/webhooks`, {
      method: 'POST',
      body: JSON.stringify(payload),
    })
  },

  deleteWebhook(wid: number, whId: number): Promise<{ deleted: boolean }> {
    return api(`/saas/workspaces/${wid}/webhooks/${whId}`, { method: 'DELETE' })
  },

  getAnalytics(wid: number, query: { landingId?: number; days?: number } = {}): Promise<SaasAnalyticsSummary> {
    const params = new URLSearchParams()
    if (query.landingId) params.set('landingId', String(query.landingId))
    if (query.days) params.set('days', String(query.days))
    const qs = params.toString()
    return api(`/saas/workspaces/${wid}/analytics${qs ? `?${qs}` : ''}`)
  },

  getAbReport(wid: number, lid: number, days = 30): Promise<SaasAbReport> {
    return api(`/saas/workspaces/${wid}/landings/${lid}/ab?days=${days}`)
  },

  createAbVariant(wid: number, lid: number, payload: { locale?: string; label?: string } = {}): Promise<{ variantKey: string; wpPostId: number; previewUrl: string; landing: SaasLanding }> {
    return api(`/saas/workspaces/${wid}/landings/${lid}/ab`, {
      method: 'POST',
      body: JSON.stringify(payload),
    })
  },

  promoteAbWinner(wid: number, lid: number, vid: number): Promise<{ winnerVariantId: number; submittedForReview: boolean; landing: SaasLanding }> {
    return api(`/saas/workspaces/${wid}/landings/${lid}/ab/${vid}/promote`, {
      method: 'POST',
    })
  },

  earningsStatement(wid: number, month: string): Promise<{ csv: string }> {
    return api('/saas/workspaces/' + wid + '/earnings/statement?month=' + encodeURIComponent(month))
  },

  getEarnings(wid: number): Promise<SaasEarningsOverview> {
    return api(`/saas/workspaces/${wid}/earnings`)
  },

  listAdminReviews(filter = 'pending'): Promise<{ items: SaasReviewQueueItem[]; pendingCount: number; reasonOptions: string[] }> {
    return api(`/saas/admin/reviews?filter=${encodeURIComponent(filter)}`)
  },

  decideAdminReview(lid: number, decision: 'approve' | 'reject' | 'ban', note = '', pendingReviewId?: number): Promise<{ landing: SaasLanding }> {
    return api(`/saas/admin/reviews/${lid}/${decision}`, {
      method: 'POST',
      body: JSON.stringify({ note, pendingReviewId }),
    })
  },

  listMedia(wid: number, query: { search?: string; limit?: number; offset?: number } = {}): Promise<{ items: SaasMediaItem[]; total: number; storageUsedBytes: number; storageLimitBytes: number }> {
    const params = new URLSearchParams()
    if (query.search) params.set('search', query.search)
    if (query.limit) params.set('limit', String(query.limit))
    if (query.offset) params.set('offset', String(query.offset))
    const qs = params.toString()
    return api<{ items: SaasMediaItem[]; total: number; storageUsedBytes: number; storageLimitBytes: number }>(`/saas/workspaces/${wid}/media${qs ? `?${qs}` : ''}`)
  },

  uploadMedia(wid: number, file: File): Promise<{ item: SaasMediaItem; storageUsedBytes: number; storageLimitBytes: number }> {
    const form = new FormData()
    form.append('file', file)
    return api<{ item: SaasMediaItem; storageUsedBytes: number; storageLimitBytes: number }>(`/saas/workspaces/${wid}/media`, {
      method: 'POST',
      body: form,
    })
  },

  deleteMedia(wid: number, mid: number): Promise<{ deleted: boolean; storageUsedBytes: number; storageLimitBytes: number }> {
    return api<{ deleted: boolean; storageUsedBytes: number; storageLimitBytes: number }>(`/saas/workspaces/${wid}/media/${mid}`, {
      method: 'DELETE',
    })
  },
}
