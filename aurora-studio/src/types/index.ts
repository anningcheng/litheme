/**
 * Shared contract with PHP: field schemas, module definitions, builder payloads
 * and REST responses. Keep this file free of framework imports.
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
  /** Optional tab groups used by ported Module definitions. */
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
  status: 'draft' | 'published' | 'paused' | 'banned'
  activeReleaseId?: number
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
  conversionRate: number
  funnel: Array<{ depth: number; users: number; rate: number }>
  topClicks: Array<{ label: string; clicks: number }>
  sources: Array<{ source: string; views: number; conversions: number; rate: number }>
  daily: Array<{ date: string; pv: number; conversions: number }>
  variants: Array<{ variantKey: string; uv: number; conversions: number; rate: number }>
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

export interface AppConfig {
  icons: Record<string,string>
  palette: string[]
  userId: number
  screen: 'builder' | 'settings' | 'saas'
  mode?: 'site' | 'landing'
  restUrl: string
  nonce: string
  pageId: number
  previewUrl: string
  siteUrl: string
  appUrl?: string
  accountUrl?: string
  logoutUrl?: string
  settingsUrl: string
  builderUrl: string
  pagesUrl: string
  menusUrl: string
  canEditTheme: boolean
  isPlatformAdmin?: boolean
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
