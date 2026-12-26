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
}

export interface BuilderPayload {
  pageId: number
  revision: number
  modules: ModuleNode[]
  pageSettings: PageSettings
  modulesSchema: ModuleDefinition[]
  savedModules?: SavedModule[]
}

export interface ScriptDescriptor {
  handle: string
  src: string
}

export interface PreviewResult {
  modules?: ModuleNode[]
  html: string
  css: string
  scripts: ScriptDescriptor[]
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

export interface AppConfig {
  icons: Record<string,string>
  palette: string[]
  userId: number
  screen: 'builder' | 'settings'
  restUrl: string
  nonce: string
  pageId: number
  previewUrl: string
  siteUrl: string
  settingsUrl: string
  builderUrl: string
  pagesUrl: string
  menusUrl: string
  canEditTheme: boolean
  editUrl: string
  version: string
  themeName?: string
  logoUrl?: string
  brandUrl?: string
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
