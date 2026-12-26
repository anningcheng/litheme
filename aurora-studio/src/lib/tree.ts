import type { ActiveSlot, FieldSchema, ModuleDefinition, ModuleNode } from '../types'

/**
 * JSON deep clone. Pinia state is reactive, so structuredClone() is not safe
 * on proxies; module trees are pure JSON, making JSON cloning predictable.
 */
export function cloneJson<T>(value: T): T {
  return JSON.parse(JSON.stringify(value)) as T
}

export function serializeState(modules: ModuleNode[], pageSettings: unknown): string {
  // Editor-only keys (__uid on repeat rows) must not make a freshly loaded
  // page look dirty or create fake undo steps.
  return JSON.stringify(cleanForApi({ modules, pageSettings }))
}

/**
 * Return the child slot arrays of a node. Each array is a live reference into
 * settings, so callers can mutate order or append nodes safely.
 */
export function childSlotArrays(node: ModuleNode): ModuleNode[][] {
  const s = node.settings || {}
  const arrays: ModuleNode[][] = []
  if (Array.isArray(s.modules)) arrays.push(s.modules)
  if (Array.isArray(s.grids)) {
    for (const col of s.grids) if (Array.isArray(col)) arrays.push(col)
  }
  if (Array.isArray(s.tabs)) {
    for (const panel of s.tabs) if (Array.isArray(panel)) arrays.push(panel)
  }
  return arrays
}

export function childrenOf(node: ModuleNode): ModuleNode[] {
  return childSlotArrays(node).flat()
}

export function findNodeIn(nodes: ModuleNode[], id: string | null): ModuleNode | null {
  if (!id) return null
  for (const node of nodes) {
    if (node.id === id) return node
    const found = findNodeIn(childrenOf(node), id)
    if (found) return found
  }
  return null
}

/**
 * Create unique module IDs. crypto.randomUUID is available in modern browsers;
 * fall back to a time-based id in very old WebViews.
 */
export function newModuleId(existing: Set<string>): string {
  for (let i = 0; i < 20; i++) {
    const raw = typeof crypto !== 'undefined' && 'randomUUID' in crypto
      ? crypto.randomUUID().replace(/-/g, '').slice(0, 10)
      : Math.random().toString(36).slice(2, 12) + Date.now().toString(36)
    const id = `m_${raw}`
    if (!existing.has(id)) return id
  }
  return `m_${Date.now().toString(36)}`
}

export function collectIds(nodes: ModuleNode[], out = new Set<string>()): Set<string> {
  for (const node of nodes) {
    out.add(node.id)
    collectIds(childrenOf(node), out)
  }
  return out
}

function makeDefault(field: FieldSchema): unknown {
  if (field.default !== undefined) {
    if (field.responsive) {
      if (field.default && typeof field.default === 'object' && ('pc' in (field.default as object) || 'mobile' in (field.default as object))) {
        return cloneJson(field.default)
      }
      return {pc:cloneJson(field.default),tablet:cloneJson(field.default),mobile:cloneJson(field.default)}
    }
    return cloneJson(field.default)
  }
  switch (field.type) {
    case 'toggle': return '0'
    case 'repeat': return []
    case 'wrapper': return defaultsForFields(field.fields || {})
    case 'range': return typeof field.min === 'number' ? field.min : 0
    case 'color': return '#000000'
    case 'length':
    case 'trbl': return '0px'
    case 'select':
    case 'radio': {
      const first = Object.keys(field.options || {})[0] || ''
      return field.responsive ? { pc:first,tablet:first,mobile:first } : first
    }
    case 'icon': return 'sparkles'
    case 'attachment': return 0
    default: return ''
  }
}

export function defaultsForFields(fields: Record<string, FieldSchema>): Record<string, unknown> {
  const out: Record<string, unknown> = {}
  for (const [name, field] of Object.entries(fields)) {
    out[name] = makeDefault(field)
  }
  return out
}

/**
 * Create a fresh repeat row with a non-persisted __uid for React/Vue list keys.
 * API serialization strips keys that start with "__".
 */
export function newRepeatRow(fields: Record<string, FieldSchema>): Record<string, unknown> {
  return { ...defaultsForFields(fields), __uid: makeRowUid() }
}

export function makeRowUid(): string {
  return typeof crypto !== 'undefined' && 'randomUUID' in crypto
    ? crypto.randomUUID()
    : `row_${Math.random().toString(36).slice(2)}_${Date.now()}`
}

/**
 * Match PHP's structural normalization: grids always has exactly `columns`
 * columns and tabs always has exactly `items.length` panels. Removed columns /
 * tabs are merged into the last remaining slot so no child modules are lost.
 */
export function normalizeStructure(node: ModuleNode): void {
  const s = node.settings
  if (!s) return

  if (node.type === 'grid') {
    if (!Array.isArray(s.columns) || !s.columns.length) s.columns = [12,12]
    if (!Array.isArray(s.grids)) s.grids = []
    while(s.grids.length<s.columns.length) s.grids.push([])
    if(s.grids.length>s.columns.length) s.grids[s.columns.length-1].push(...s.grids.splice(s.columns.length).flat())
  }
  if (node.type === 'tabs') {
    if (!Array.isArray(s.items)) s.items = []
    if (!Array.isArray(s.tabs)) s.tabs = []
    if (!s.items.length) s.items.push({title:'新标签',icon:''})
    while (s.tabs.length < s.items.length) s.tabs.push([])
    while (s.tabs.length > s.items.length) {
      const last = s.tabs.pop()
      if (s.tabs.length) s.tabs[s.tabs.length - 1].push(...(Array.isArray(last) ? last : []))
    }
  }
}

export function getSlotArray(node: ModuleNode, slot: string): ModuleNode[] | null {
  normalizeStructure(node)
  const s = node.settings
  if (slot === 'modules' && Array.isArray(s.modules)) return s.modules
  if (slot.startsWith('grid:')) {
    const idx = Number.parseInt(slot.slice(5), 10)
    if (Array.isArray(s.grids) && idx >= 0 && idx < s.grids.length && Array.isArray(s.grids[idx])) return s.grids[idx]
  }
  if (slot.startsWith('tabs:')) {
    const idx = Number.parseInt(slot.slice(5), 10)
    if (Array.isArray(s.tabs) && idx >= 0 && idx < s.tabs.length && Array.isArray(s.tabs[idx])) return s.tabs[idx]
  }
  return null
}

export interface SlotChoice extends ActiveSlot {
  label: string
}

/**
 * Slots exposed by a selected container module for quick "add to this slot"
 * buttons in the inspector and for the active-slot label in the add panel.
 */
export function slotChoices(node: ModuleNode | null): SlotChoice[] {
  if (!node) return []
  const s = node.settings || {}
  const choices: SlotChoice[] = []
  if (Array.isArray(s.modules)) {
    choices.push({ parentId: node.id, slot: 'modules', label: '容器内部' })
  }
  if (Array.isArray(s.grids)) {
    s.grids.forEach((_: unknown, index: number) => {
      choices.push({ parentId: node.id, slot: `grid:${index}`, label: `第 ${index + 1} 列` })
    })
  }
  if (Array.isArray(s.tabs)) {
    s.tabs.forEach((_: unknown, index: number) => {
      const title = Array.isArray(s.items) && s.items[index] && s.items[index].title ? s.items[index].title : `标签 ${index + 1}`
      choices.push({ parentId: node.id, slot: `tabs:${index}`, label: `标签页：${title}` })
    })
  }
  return choices
}

export function slotLabel(active: ActiveSlot, modules: ModuleNode[], schema: ModuleDefinition[]): string {
  if (active.parentId === 'root') return '页面根容器'
  const parent = findNodeIn(modules, active.parentId)
  if (!parent) return '页面根容器'
  const def = schema.find((d) => d.id === parent.type)
  const choice = slotChoices(parent).find((c) => c.slot === active.slot)
  return `${def?.label || parent.type} · ${choice?.label || active.slot}`
}

/**
 * Deep-strip editor-only keys (repeat row __uid) before REST calls.
 */
export function cleanForApi<T>(value: T): T {
  if (Array.isArray(value)) return value.map((item) => cleanForApi(item)) as unknown as T
  if (value && typeof value === 'object') {
    const out: Record<string, unknown> = {}
    for (const [key, item] of Object.entries(value as Record<string, unknown>)) {
      if (key.startsWith('__')) continue
      out[key] = cleanForApi(item)
    }
    return out as T
  }
  return value
}
