/**
 * 与 PHP 共享的契约：字段结构、模块定义、搭建器载荷以及 REST 响应。
 * 此文件不得引入框架依赖。
 */

export type Condition =
  | { field: string; op: 'eq' | 'neq' | 'truthy' | 'notEmpty' | 'empty'; value?: unknown }
  | { all: Condition[] }
  | { any: Condition[] }

export interface FieldSchema {
  name: string
  label: string
  type: string
  section?: string
  default?: unknown
  description?: string
  options?: Record<string, string>
  fields?: Record<string, FieldSchema>
  itemFields?: Record<string, FieldSchema>
  responsive?: boolean
  condition?: Condition
  min?: number
  max?: number
  step?: number
  code?: string
  sanitize?: string
  [key: string]: unknown
}

export interface ModuleDefinition {
  id: string
  label: string
  group: string
  groupLabel: string
  icon: string
  description: string
  isContainer: boolean
  fields: Record<string, FieldSchema>
  defaults: Record<string, unknown>
  /** 供移植后的模块定义使用的可选标签页分组。 */
  tabs?: Array<{ name: string; fields: Record<string, FieldSchema> }>
  source?: string
  canDelete?: boolean
}

export interface ModuleNode {
  id: string
  type: string
  settings: Record<string, any>
}

export interface SavedModule {
  id: string
  dbId?: number
  label: string
  type: string
  icon?: string
  settings: Record<string, any>
  hash?: string
  updatedAt?: string
  authorId?: number
  canEdit?: boolean
  canDelete?: boolean
}

export interface SaveModuleResult {
  item: SavedModule
  duplicate: boolean
  message?: string
}

export interface NodeLocation {
  parentId: string
  slot: string
  index: number
  siblingCount: number
}

export interface PageSettings {
  title: string
  setAsFront: boolean
  permalink?: string
  editUrl?: string
  slug?: string
  status?: string
}

export interface BuilderPayload {
  pageId: number
  mode?: 'site' | 'landing'
  workspaceId?: number
  landingId?: number
  landing?: SaasLanding
  revision: number
  modules: ModuleNode[]
  pageSettings: PageSettings
  modulesSchema: ModuleDefinition[]
  savedModules?: SavedModule[]
}

export interface PreviewResult {
  modules?: ModuleNode[]
  html: string
  css: string
  targetId: string | null
  bodyClasses?: string[]
}

export type ChromeArea = 'header' | 'footer'

export interface ChromePreview {
  header: string
  footer: string
  css: string
  bodyClasses: Record<string, boolean>
}

export interface PublishResult {
  revision: number
  savedAt: string
  title: string
  setAsFront: boolean
  publicUrl?: string
  releaseError?: string
  submittedForReview?: boolean
  reviewStatus?: string
  reviewMessage?: string
}

export interface HistorySnapshotMeta {
  id: string
  revision: number
  savedAt: string
  title: string
  nodeCount: number
  author: string
}

export interface HistorySnapshotDetail extends HistorySnapshotMeta {
  modules: ModuleNode[]
}

export interface StyleClipboard {
  type: string
  label: string
  styles: Record<string, any>
}

export interface SectionPreset {
  id: string
  name: string
  category: 'hero' | 'feature' | 'marketing' | 'layout'
  description: string
  icon: string
  nodes: ModuleNode[]
}

export interface SettingsGroup {
  id: string
  category?: string
  title: string
  description: string
  icon: string
  fields: Record<string, FieldSchema>
}

export interface SettingsPayload {
  schema: SettingsGroup[]
  values: Record<string, any>
  defaults: Record<string, any>
}

export interface SettingsSaveResult {
  values: Record<string, any>
  savedAt: string
}

export interface ActiveSlot {
  parentId: string
  slot: string
}

export interface SaasUser {
  id: number
  name: string
  email: string
  avatar: string
}

export interface SaasWorkspace {
  id: number
  uuid: string
  ownerUserId: number
  name: string
  slug: string
  defaultLocale: string
  region: 'global' | 'cn'
  brand: { showBadge?: boolean; logoUrl?: string }
  role: 'owner' | 'admin' | 'editor' | 'viewer' | null
  status: string
  tierCode?: string
  tierName?: string
  membershipExpired?: boolean
  features?: Record<string, boolean>
  commissionRate: number
  storageUsedBytes: number
  storageLimitBytes: number
  landingCount: number
  maxLandings: number
  aiCredits: number
  createdAt: string
}

export interface SaasWorkspaceMember {
  id: number
  userId: number
  name: string
  email: string
  avatar: string
  role: 'owner' | 'admin' | 'editor' | 'viewer'
  status: 'active' | 'invited' | 'revoked'
  joinedAt: string
}

export interface SaasLandingVariant {
  id: number
  wpPostId: number
  locale: string
  variantKey: string
  label: string
  trafficWeight: number
  isControl: boolean
  status: string
  previewUrl: string
}

export interface SaasLanding {
  id: number
  uuid: string
  workspaceId: number
  name: string
  slug: string
  publicUrl: string
  defaultLocale: string
  status: 'draft' | 'pending_review' | 'published' | 'rejected' | 'paused' | 'banned'
  availability?: 'draft' | 'pending_review' | 'published' | 'scheduled' | 'expired' | 'rejected' | 'paused' | 'banned'
  publishAt?: string
  expireAt?: string
  reviewStatus?: 'none' | 'pending' | 'approved' | 'rejected'
  reviewNote?: string
  submittedAt?: string
  reviewedAt?: string
  activeReleaseId?: number
  leadCount?: number
  newLeadCount?: number
  abEnabled?: boolean
  primaryPostId: number
  previewUrl: string
  revision: number
  variants: SaasLandingVariant[]
  seo: { title: string; description: string; ogImage: string; noindex: boolean }
  tokens: Record<string, any>
  chrome: Record<string, any>
  pixels?: { ga4Id?: string; metaPixelId?: string; tiktokPixelId?: string }
  createdAt: string
  updatedAt: string
}

export interface SaasRelease {
  id: number
  versionNo: number
  contentHash: string
  edgeStatus: string
  isActive: boolean
  createdAt: string
}

export interface SaasLead {
  id: number
  workspaceId: number
  landingId: number
  locale: string
  variantKey: string
  contactName: string
  contactEmail: string
  contactPhone: string
  fields: Record<string, string>
  utm: Record<string, string>
  referrer: string
  device: string
  status: 'new' | 'contacted' | 'qualified' | 'won' | 'lost' | 'spam'
  notes: string
  createdAt: string
}

export interface SaasWebhook {
  id: number
  workspaceId: number
  landingId: number
  channel: 'webhook' | 'wecom' | 'feishu' | 'dingtalk' | 'slack' | 'email'
  name: string
  targetPreview: string
  isActive: boolean
  createdAt: string
}

export interface SaasAnalyticsSummary {
  days: number
  pv: number
  uv: number
  conversions: number
  convertedVisitors: number
  conversionRate: number
  funnel: Array<{ depth: number; users: number; rate: number }>
  topClicks: Array<{ label: string; clicks: number }>
  sources: Array<{ source: string; views: number; uv: number; conversions: number; convertedVisitors: number; rate: number }>
  daily: Array<{ date: string; pv: number; conversions: number }>
  variants: Array<{ locale: string; variantKey: string; uv: number; conversions: number; convertedVisitors: number; rate: number }>
}

export interface SaasAbVariantRow {
  id: number
  variantKey: string
  locale: string
  label: string
  wpPostId: number
  previewUrl: string
  trafficWeight: number
  isControl: boolean
  status: string
  uv: number
  conversions: number
  convertedVisitors: number
  rate: number
  uplift: number
  confidence: number
}

export interface SaasAbReport {
  abEnabled: boolean
  variants: SaasAbVariantRow[]
  recommendedWinner: string | null
}

export interface SaasPlanTier {
  planId: number
  tierCode: string
  name: string
  priceCnyMonthly: number
  priceUsdMonthly: number
  maxPages: number
  maxDomains: number
  maxMonthlyUv: number
  maxStorageMb: number
  monthlyAiCredits: number
  maxMembers: number
  maxLocales: number
  features: Record<string, boolean>
  periodEnd?: string
}

export interface SaasTenantMerchant {
  id: number
  provider: string
  label: string
  accountPreview: string
  isLive: boolean
  status: string
  updatedAt: string
}

export interface SaasBillingOverview {
  currentTier: SaasPlanTier
  plans: SaasPlanTier[]
  gateways: Array<{ id: string; label: string; description: string; type: string }>
  usage: {
    landings: number
    domains: number
    members: number
    storageUsedBytes: number
    storageLimitBytes: number
    aiCredits: number
  }
  tenantPayments: SaasTenantMerchant[]
}

export interface SaasDomain {
  id: number
  workspaceId: number
  landingId: number
  landingName: string
  hostname: string
  domainType: string
  region: 'global' | 'cn'
  cnameTarget: string
  txtVerifyToken: string
  dnsStatus: 'pending' | 'verified' | 'error'
  sslStatus: 'pending' | 'active' | 'error'
  lastCheckedAt: string
  createdAt: string
}

export interface SaasTemplate {
  id: number
  slug: string
  title: string
  summary: string
  category: string
  industry: string
  locale: string
  tier: 'free' | 'pro'
  usesCount: number
  tags: string[]
  tokens: Record<string, any>
  chrome: Record<string, any>
}

export interface SaasMediaItem {
  id: number
  url: string
  filename: string
  mimeType: string
  sizeBytes: number
  width: number
  height: number
  createdAt: string
}

export interface SaasSettlementItem {
  id: number
  orderId: number
  orderNo: string
  landingId: number
  landingName: string
  grossAmount: number
  platformFee: number
  netAmount: number
  commissionRate: number
  status: 'pending' | 'settled' | 'cancelled'
  settleAt: string
  settledAt: string
  createdAt: string
}

export interface SaasEarningsOverview {
  statementMonth: string
  paymentsEnabled: boolean
  withdrawEnabled: boolean
  withdrawMode: 'manual' | 'auto'
  commissionRate: number
  settleDays: number
  walletBalance: number
  walletUrl: string
  membershipUrl: string
  availableGateways: Array<{ id: string; label: string; description: string; type: string }>
  summary: {
    orders: number
    gross: number
    fee: number
    settled: number
    pending: number
  }
  items: SaasSettlementItem[]
}

export interface SaasReadiness {
  enabled: boolean
  paymentsEnabled: boolean
  gatewayCount: number
  guestGatewayCount: number
  reviewMode: 'manual' | 'ai_then_manual' | 'ai_auto' | 'off'
  aiConfigured: boolean
  prettyPermalinks: boolean
}

export interface SaasReviewQueueItem {
  id: number
  name: string
  slug: string
  status: string
  reviewStatus: string
  reviewNote: string
  submittedAt: string
  publicUrl: string
  previewUrl: string
  creatorId: number
  creatorName: string
  creatorEmail: string
  riskScore: number
  lastDecision: string
  lastReasons: string[]
  history: Array<{
    id: number
    decision: string
    reviewerId: number
    riskScore: number
    note: string
    createdAt: string
  }>
}

export interface AppConfig {
  icons: Record<string,string>
  palette: string[]
  userId: number
  screen: 'builder' | 'settings' | 'saas' | 'commerce'
  commerceView?: 'overview' | 'orders' | 'products' | 'plans' | 'vouchers' | 'affiliates' | 'groups'
  productAdminUrl?: string
  productNewUrl?: string
  mode?: 'site' | 'landing'
  restUrl: string
  nonce: string
  pageId: number
  previewUrl: string
  siteUrl: string
  appUrl?: string
  accountUrl?: string
  walletUrl?: string
  membershipUrl?: string
  referralsUrl?: string
  inviteUrl?: string
  reviewsUrl?: string
  logoutUrl?: string
  settingsUrl: string
  builderUrl: string
  pagesUrl: string
  menusUrl: string
  canEditTheme: boolean
  isPlatformAdmin?: boolean
  canCreateLandings?: boolean
  accessMessage?: string
  reviewRequired?: boolean
  reviewMode?: string
  paymentsEnabled?: boolean
  allowZipExport?: boolean
  pendingReviews?: number
  commissionRate?: number
  editUrl: string
  version: string
  themeName?: string
  logoUrl?: string
  brandUrl?: string
  user?: SaasUser
  workspaces?: SaasWorkspace[]
  activeWorkspaceId?: number
}

export interface NavContext {
  pageId: number
  previewUrl: string
  nonce: string
  restUrl: string
  siteUrl: string
  editUrl: string
  pagesUrl: string
}
