import type { ActiveSlot, FieldSchema, ModuleDefinition, ModuleNode } from '../types'

/**
 * JSON 深拷贝。Pinia 状态是响应式对象，因此 structuredClone() 无法安全处理
 * Proxy；模块树是纯 JSON，采用 JSON 克隆的行为可预期。
 */
export function cloneJson<T>(value: T): T {
  return JSON.parse(JSON.stringify(value)) as T
}

export function serializeState(modules: ModuleNode[], pageSettings: unknown): string {
  // 仅编辑器使用的键（重复行上的 __uid）不得让刚加载的页面
  // 被误判为有未保存修改，也不得产生虚假的撤销步骤。
  return JSON.stringify(cleanForApi({ modules, pageSettings }))
}

/**
 * 返回节点的各个子插槽数组。每个数组都是对 settings 的实时引用，
 * 调用方可以安全地调整顺序或追加节点。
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
 * 生成唯一的模块 ID。现代浏览器提供 crypto.randomUUID；
 * 在很旧的 WebView 中则回退到基于时间的 ID。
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
 * 创建一条新的重复行，并附带不参与持久化的 __uid，用作 React/Vue 列表键。
 * API 序列化会移除所有以 "__" 开头的键。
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
 * 与 PHP 的结构归一化保持一致：grids 的列数始终等于 `columns` 的长度，
 * tabs 的面板数始终等于 `items.length`。被删除的列 / 标签页
 * 会合并到最后一个保留的插槽中，确保不丢失任何子模块。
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
 * 已选容器模块暴露的插槽，用于属性面板中的快捷「添加到此插槽」按钮，
 * 以及添加面板中的当前插槽标签。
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
 * 在发起 REST 调用前，深度移除仅编辑器使用的键（重复行的 __uid）。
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
