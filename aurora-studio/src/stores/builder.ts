import { defineStore } from 'pinia'
import { computed, markRaw, ref, shallowRef } from 'vue'
import { savedModulesApi } from '@/services/api'
import type {
  ActiveSlot,
  BuilderPayload,
  ModuleDefinition,
  ModuleNode,
  NodeLocation,
  PageSettings,
  PublishResult,
  SavedModule,
  SaveModuleResult,
  StyleClipboard,
} from '@/types'
import {
  childSlotArrays,
  defaultsForFields,
  cleanForApi,
  cloneJson,
  collectIds,
  findNodeIn,
  getSlotArray,
  newModuleId,
  normalizeStructure,
  serializeState,
  slotChoices,
  slotLabel,
} from '@/lib/tree'

interface Snapshot {
  label: string
  modules: ModuleNode[]
  pageSettings: PageSettings
  serialized?: string
  staleBaseRevision?: number | null
}

const HISTORY_LIMIT = 60
const ROOT_SLOT: ActiveSlot = { parentId: 'root', slot: 'modules' }

const STRUCTURAL_KEYS = new Set(['modules', 'grids', 'tabs'])

function stripUiKeys(value: any): any {
  if (Array.isArray(value)) return value.map(stripUiKeys)
  if (value && typeof value === 'object') {
    const out: Record<string, any> = {}
    for (const [key, item] of Object.entries(value)) {
      if (!key.startsWith('__')) out[key] = stripUiKeys(item)
    }
    return out
  }
  return value
}

/**
 * Deterministic canonical signature mirroring PHP SavedBlocks::fingerprint().
 * Ignores volatile node IDs and internal UI keys so identical configurations
 * are caught immediately before even hitting the network.
 */
function canonicalValue(value: any): any {
  if (Array.isArray(value)) return value.map(canonicalValue)
  if (value && typeof value === 'object') {
    const keys = Object.keys(value)
      .filter((k) => !(k==='id' && value.type && value.settings) && !k.startsWith('__'))
      .sort()
    const out: Record<string, any> = {}
    for (const k of keys) out[k] = canonicalValue(value[k])
    return out
  }
  return value
}

function canonicalModuleSignature(type: string, settings: Record<string, any>): string {
  return JSON.stringify({ type, settings: canonicalValue(settings || {}) })
}

/**
 * Single source of truth for the builder.
 *
 * - `modules` is the only page content state; the iframe DOM is never stored.
 * - `savedModules` is persisted in WordPress DB (`lt_saved_module` CPT).
 * - Undo/Redo snapshots carry human-readable action labels (e.g. "添加 手风琴").
 * - Supports node reordering (up/down), style copy/paste, batch apply styles
 *   across all same-type modules on the page, preset insertion, JSON import/export,
 *   and published version snapshot rollback.
 */
export const useBuilderStore = defineStore('builder', () => {
  const pageId = ref(0)
  const modules = ref<ModuleNode[]>([])
  const pageSettings = ref<PageSettings>({ title: '', setAsFront: false })
  // Static 54-module schema is read-only; shallowRef + markRaw avoids wrapping
  // thousands of nested field descriptors in reactive Proxies on startup.
  const device = ref<'pc'|'tablet'|'mobile'>('pc')
  const schema = shallowRef<ModuleDefinition[]>([])
  const revision = ref(0)
  const staleBaseRevision = ref<number | null>(null)
  const baseRevision = computed(() => staleBaseRevision.value ?? revision.value)
  const selectedId = ref<string | null>(null)
  const activeSlot = ref<ActiveSlot>({ ...ROOT_SLOT })
  const savedState = ref('')
  const past = ref<Snapshot[]>([])
  const future = ref<Snapshot[]>([])
  const editBaseline = shallowRef<Snapshot | null>(null)
  const hydrated = ref(false)
  const savedModules = ref<SavedModule[]>([])
  const styleClipboard = ref<StyleClipboard | null>(null)

  const schemaById = computed(() => {
    const map = new Map<string, ModuleDefinition>()
    for (const def of schema.value) map.set(def.id, def)
    return map
  })

  // Shared serialized state computed once per mutation instead of separately
  // inside both `dirty` and `hasLiveEditDelta`.
  const currentSerialized = computed(() => (hydrated.value ? serializeState(modules.value, pageSettings.value) : ''))

  const dirty = computed(() => hydrated.value && currentSerialized.value !== savedState.value)
  const selectedNode = computed(() => findNodeIn(modules.value, selectedId.value))
  const selectedDef = computed(() => (selectedNode.value ? schemaById.value.get(selectedNode.value.type) || null : null))
  const selectedSlots = computed(() => slotChoices(selectedNode.value))
  const activeSlotLabel = computed(() => slotLabel(activeSlot.value, modules.value, schema.value))
  const totalNodeCount = computed(() => collectIds(modules.value).size)

  const hasLiveEditDelta = computed(() => {
    const baseline = editBaseline.value
    if (!baseline) return false
    const baseStr = baseline.serialized ?? serializeState(baseline.modules, baseline.pageSettings)
    return currentSerialized.value !== baseStr
  })

  const canUndo = computed(() => past.value.length > 0 || hasLiveEditDelta.value)
  const canRedo = computed(() => future.value.length > 0)

  const undoLabel = computed(() => {
    if (hasLiveEditDelta.value && editBaseline.value) return editBaseline.value.label
    if (past.value.length) return past.value[past.value.length - 1].label
    return ''
  })

  const redoLabel = computed(() => {
    if (future.value.length) return future.value[future.value.length - 1].label
    return ''
  })

  function defLabel(type: string): string {
    return schemaById.value.get(type)?.label || type
  }

  function snapshot(label = '修改', withSerialized = false): Snapshot {
    const mods = cloneJson(modules.value)
    const ps = cloneJson(pageSettings.value)
    return {
      label,
      modules: mods,
      pageSettings: ps,
      serialized: withSerialized ? serializeState(mods, ps) : undefined,
      staleBaseRevision: staleBaseRevision.value,
    }
  }

  function pushHistorySnapshot(snap: Snapshot): void {
    past.value.push(snap)
    if (past.value.length > HISTORY_LIMIT) past.value.shift()
    future.value = []
  }

  function sanitizeSelection(): void {
    if (selectedId.value && !findNodeIn(modules.value, selectedId.value)) {
      selectedId.value = null
      editBaseline.value = null
    }
    if (activeSlot.value.parentId !== 'root' && !findNodeIn(modules.value, activeSlot.value.parentId)) {
      activeSlot.value = { ...ROOT_SLOT }
    }
  }

  function restoreSnapshot(snap: Snapshot): void {
    modules.value = cloneJson(snap.modules)
    pageSettings.value = cloneJson(snap.pageSettings)
    staleBaseRevision.value = snap.staleBaseRevision ?? null
    editBaseline.value = null
    sanitizeSelection()
  }

  function hydrate(payload: BuilderPayload): void {
    pageId.value = payload.pageId
    modules.value = cloneJson(payload.modules || [])
    pageSettings.value = { ...payload.pageSettings }
    schema.value = cloneJson(payload.modulesSchema || []).map((def) => markRaw(def))
    savedModules.value = Array.isArray(payload.savedModules) ? cloneJson(payload.savedModules) : []
    revision.value = payload.revision
    staleBaseRevision.value = null
    savedState.value = serializeState(modules.value, pageSettings.value)
    past.value = []
    future.value = []
    selectedId.value = null
    activeSlot.value = { ...ROOT_SLOT }
    editBaseline.value = null
    hydrated.value = true
  }

  function commit(mutate: () => void, label = '修改页面'): void {
    const before = snapshot(label)
    mutate()
    pushHistorySnapshot(before)
    editBaseline.value = null
    sanitizeSelection()
  }

  function selectNode(id: string | null): void {
    finishEdit(true)
    selectedId.value = id
    editBaseline.value = null
  }

  function beginEdit(): void {
    if (!editBaseline.value) {
      const node = selectedNode.value
      editBaseline.value = snapshot(node ? `编辑 ${defLabel(node.type)}` : '编辑属性', true)
    }
  }

  function finishEdit(commitEdit = true): void {
    if (!editBaseline.value) return
    const baseline = editBaseline.value
    editBaseline.value = null
    const baseStr = baseline.serialized ?? serializeState(baseline.modules, baseline.pageSettings)
    if (serializeState(modules.value, pageSettings.value) === baseStr) {
      return
    }
    if (commitEdit) {
      pushHistorySnapshot(baseline)
    } else {
      restoreSnapshot(baseline)
    }
  }

  function undo(): boolean {
    finishEdit(true)
    if (!past.value.length) return false
    const prev = past.value.pop() as Snapshot
    future.value.push(snapshot(prev.label))
    restoreSnapshot(prev)
    return true
  }

  function redo(): boolean {
    finishEdit(true)
    if (!future.value.length) return false
    const next = future.value.pop() as Snapshot
    past.value.push(snapshot(next.label))
    restoreSnapshot(next)
    return true
  }

  function insertNode(node: ModuleNode, target?: ActiveSlot, index?: number): void {
    const destination = target || activeSlot.value
    let added = false
    if (destination.parentId !== 'root') {
      const parent = findNodeIn(modules.value, destination.parentId)
      if (parent) {
        normalizeStructure(parent)
        const list = getSlotArray(parent, destination.slot)
        if (list) {
          const position = typeof index === 'number' ? Math.max(0, Math.min(list.length, index)) : list.length
          list.splice(position, 0, node)
          added = true
        }
      }
    }
    if (!added) {
      const position = typeof index === 'number' ? Math.max(0, Math.min(modules.value.length, index)) : modules.value.length
      modules.value.splice(position, 0, node)
      activeSlot.value = { ...ROOT_SLOT }
    }
  }

  function addModule(type: string, target?: ActiveSlot, index?: number): string | null {
    const def = schema.value.find((item) => item.id === type)
    if (!def) return null
    finishEdit(true)

    const before = snapshot(`添加 ${def.label}`)
    const ids = collectIds(modules.value)
    const node: ModuleNode = {
      id: newModuleId(ids),
      type,
      settings: cloneJson(def.defaults || {}),
    }

    insertNode(node, target, index)
    pushHistorySnapshot(before)
    editBaseline.value = null
    return node.id
  }

  function reassignIds(node: ModuleNode, ids: Set<string>): void {
    const def = schemaById.value.get(node.type)
    if (!def) throw new Error('无法识别模块 ' + node.type)
    node.settings = { ...cloneJson(def.defaults), ...node.settings }
    for (const [key, field] of Object.entries(def.fields)) {
      if(field.itemFields && Array.isArray(node.settings[key])) {
        node.settings[key]=node.settings[key].map((row:Record<string,unknown>)=>({...defaultsForFields(field.itemFields!),...row}))
      }
    }
    normalizeStructure(node)
    node.id = newModuleId(ids)
    ids.add(node.id)
    for (const children of childSlotArrays(node)) {
      for (const child of children) reassignIds(child, ids)
    }
  }

  /** Insert a curated section preset (one or more composite nodes). */
  function insertPreset(presetNodes: ModuleNode[], presetName: string, target?: ActiveSlot, index?: number): string | null {
    if (!Array.isArray(presetNodes) || !presetNodes.length) return null
    finishEdit(true)
    const before = snapshot(`插入模板 ${presetName}`)
    const ids = collectIds(modules.value)
    const copies = cloneJson(presetNodes)
    let firstId: string | null = null
    copies.forEach((node, offset) => {
      reassignIds(node, ids)
      if (!firstId) firstId = node.id
      const pos = typeof index === 'number' ? index + offset : undefined
      insertNode(node, target, pos)
    })
    pushHistorySnapshot(before)
    editBaseline.value = null
    return firstId
  }

  /** Find parentId, slot, index and siblingCount for any node in the tree. */
  function findNodeLocation(nodeId: string): NodeLocation | null {
    const walk = (list: ModuleNode[], parentId: string, slot: string): NodeLocation | null => {
      for (let i = 0; i < list.length; i++) {
        const node = list[i]
        if (node.id === nodeId) {
          return { parentId, slot, index: i, siblingCount: list.length }
        }
        const s = node.settings || {}
        if (Array.isArray(s.modules)) {
          const hit = walk(s.modules, node.id, 'modules')
          if (hit) return hit
        }
        if (Array.isArray(s.grids)) {
          for (let g = 0; g < s.grids.length; g++) {
            if (Array.isArray(s.grids[g])) {
              const hit = walk(s.grids[g], node.id, `grid:${g}`)
              if (hit) return hit
            }
          }
        }
        if (Array.isArray(s.tabs)) {
          for (let t = 0; t < s.tabs.length; t++) {
            if (Array.isArray(s.tabs[t])) {
              const hit = walk(s.tabs[t], node.id, `tabs:${t}`)
              if (hit) return hit
            }
          }
        }
      }
      return null
    }
    return walk(modules.value, 'root', 'modules')
  }

  async function saveModuleToLibrary(nodeId: string, customLabel?: string): Promise<SaveModuleResult | null> {
    const node = findNodeIn(modules.value, nodeId)
    const def = node ? schemaById.value.get(node.type) : null
    if (!node || !def) return null

    const cleanSettings = stripUiKeys(cloneJson(node.settings || {}))
    const sig = canonicalModuleSignature(node.type, cleanSettings)
    const localDup = savedModules.value.find(
      (item) => item.type === node.type && canonicalModuleSignature(item.type, item.settings || {}) === sig,
    )
    if (localDup) {
      return {
        item: localDup,
        duplicate: true,
        message: `该模块配置已存在（我的模块：${localDup.label}），无需重复保存。`,
      }
    }

    const titleHint =
      typeof node.settings?.title === 'string' && node.settings.title.trim()
        ? `${def.label} - ${node.settings.title.trim().slice(0, 14)}`
        : `${def.label} · 模板`

    const label = (customLabel || titleHint).trim()
    const res = await savedModulesApi.create({
      label,
      type: node.type,
      settings: cleanSettings,
    })
    if (res?.item) {
      if (!res.duplicate) {
        savedModules.value = [res.item, ...savedModules.value.filter((item) => item.id !== res.item.id)]
      }
      return res
    }
    return null
  }

  async function deleteSavedModule(savedId: string): Promise<boolean> {
    const item = savedModules.value.find((entry) => entry.id === savedId)
    if (!item || !item.dbId) return false
    await savedModulesApi.remove(item.dbId)
    savedModules.value = savedModules.value.filter((entry) => entry.id !== savedId)
    return true
  }

  function addSavedModule(savedId: string, target?: ActiveSlot, index?: number): string | null {
    const saved = savedModules.value.find((item) => item.id === savedId)
    const def = schema.value.find((item) => item.id === saved?.type)
    if (!saved || !def) return null
    finishEdit(true)
    const before = snapshot(`插入 ${saved.label}`)
    const ids = collectIds(modules.value)
    const node: ModuleNode = {
      id: '',
      type: saved.type,
      settings: cloneJson(saved.settings || def.defaults || {}),
    }
    reassignIds(node, ids)
    insertNode(node, target, index)
    pushHistorySnapshot(before)
    editBaseline.value = null
    return node.id
  }

  function removeFromList(list: ModuleNode[], id: string): ModuleNode | null {
    const index = list.findIndex((node) => node.id === id)
    if (index >= 0) {
      return list.splice(index, 1)[0]
    }
    for (const node of list) {
      for (const children of childSlotArrays(node)) {
        const hit = removeFromList(children, id)
        if (hit) return hit
      }
    }
    return null
  }

  function removeNode(id: string): boolean {
    finishEdit(true)
    const target = findNodeIn(modules.value, id)
    if (!target) return false
    const before = snapshot(`删除 ${defLabel(target.type)}`)
    const removed = removeFromList(modules.value, id)
    if (!removed) return false
    pushHistorySnapshot(before)
    editBaseline.value = null
    sanitizeSelection()
    return true
  }

  function duplicateInList(list: ModuleNode[], id: string, ids: Set<string>): ModuleNode | null {
    const index = list.findIndex((node) => node.id === id)
    if (index >= 0) {
      const copy = cloneJson(list[index])
      reassignIds(copy, ids)
      list.splice(index + 1, 0, copy)
      return copy
    }
    for (const node of list) {
      for (const children of childSlotArrays(node)) {
        const copy = duplicateInList(children, id, ids)
        if (copy) return copy
      }
    }
    return null
  }

  function duplicateNode(id: string): string | null {
    finishEdit(true)
    const target = findNodeIn(modules.value, id)
    if (!target) return null
    const before = snapshot(`复制 ${defLabel(target.type)}`)
    const copy = duplicateInList(modules.value, id, collectIds(modules.value))
    if (!copy) return null
    pushHistorySnapshot(before)
    editBaseline.value = null
    return copy.id
  }

  function moveInList(list: ModuleNode[], id: string, delta: -1 | 1): boolean {
    const index = list.findIndex((node) => node.id === id)
    if (index >= 0) {
      const next = index + delta
      if (next < 0 || next >= list.length) return false
      const [item] = list.splice(index, 1)
      list.splice(next, 0, item)
      return true
    }
    for (const node of list) {
      for (const children of childSlotArrays(node)) {
        if (moveInList(children, id, delta)) return true
      }
    }
    return false
  }

  /** Move a node one position up or down within its current container slot. */
  function moveNode(id: string, direction: 'up' | 'down'): boolean {
    finishEdit(true)
    const target = findNodeIn(modules.value, id)
    if (!target) return false
    const before = snapshot(`${direction === 'up' ? '上移' : '下移'} ${defLabel(target.type)}`)
    const moved = moveInList(modules.value, id, direction === 'up' ? -1 : 1)
    if (!moved) return false
    pushHistorySnapshot(before)
    editBaseline.value = null
    return true
  }

  /** Extract only style-tab / appearance keys from a node so content & children are untouched. */
  function extractStyleKeys(node: ModuleNode): Record<string, any> {
    const def = schema.value.find((item) => item.id === node.type)
    const styleKeySet = new Set<string>()
    if (def && Array.isArray(def.tabs) && def.tabs.length > 1) {
      for (const tab of def.tabs) {
        if (/样式/i.test(tab.name || '')) {
          for (const key of Object.keys(tab.fields || {})) {
            if (!STRUCTURAL_KEYS.has(key)) styleKeySet.add(key)
          }
        }
      }
    }
    const out: Record<string, any> = {}
    const raw = stripUiKeys(cloneJson(node.settings || {}))
    for (const [key, val] of Object.entries(raw)) {
      if (STRUCTURAL_KEYS.has(key)) continue
      if (styleKeySet.has(key)) {
        out[key] = val
      }
    }
    return out
  }

  function copyNodeStyles(nodeId: string): number {
    const node = findNodeIn(modules.value, nodeId)
    if (!node) return 0
    const styles = extractStyleKeys(node)
    const count = Object.keys(styles).length
    if (!count) return 0
    styleClipboard.value = {
      type: node.type,
      label: defLabel(node.type),
      styles,
    }
    return count
  }

  function pasteNodeStyles(nodeId: string): number {
    const clip = styleClipboard.value
    const target = findNodeIn(modules.value, nodeId)
    if (!clip || !target) return 0
    const def = schema.value.find((item) => item.id === target.type)
    const origin=schemaById.value.get(clip.type)
    const allowed = new Set(Object.keys(def?.tabs?.[1]?.fields || {}).filter(key=>{
      const from=origin?.fields[key], to=def?.fields[key]
      return from && to && from.type===to.type && !!from.responsive===!!to.responsive &&
        !!from.gradient===!!to.gradient && JSON.stringify(from.options)===JSON.stringify(to.options)
    }))

    const applicable: Array<[string, any]> = []
    for (const [key, val] of Object.entries(clip.styles)) {
      if (STRUCTURAL_KEYS.has(key)) continue
      if (clip.type === target.type || allowed.has(key)) {
        applicable.push([key, cloneJson(val)])
      }
    }
    if (!applicable.length) return 0

    finishEdit(true)
    const before = snapshot(`粘贴样式到 ${defLabel(target.type)}`)
    for (const [key, val] of applicable) {
      target.settings[key] = val
    }
    pushHistorySnapshot(before)
    editBaseline.value = selectedId.value === target.id ? snapshot(`编辑 ${defLabel(target.type)}`) : null
    return applicable.length
  }

  /** Batch-apply style keys from one node to EVERY module of the same type on this page. */
  function batchApplyStylesToSameType(sourceNodeId: string): number {
    const source = findNodeIn(modules.value, sourceNodeId)
    if (!source) return 0
    const styles = extractStyleKeys(source)
    const styleEntries = Object.entries(styles)
    if (!styleEntries.length) return 0

    const targets: ModuleNode[] = []
    const walk = (list: ModuleNode[]): void => {
      for (const node of list) {
        if (node.id !== source.id && node.type === source.type) {
          targets.push(node)
        }
        for (const children of childSlotArrays(node)) walk(children)
      }
    }
    walk(modules.value)
    if (!targets.length) return 0

    finishEdit(true)
    const before = snapshot(`批量同步 ${targets.length} 个「${defLabel(source.type)}」样式`)
    for (const node of targets) {
      for (const [key, val] of styleEntries) {
        node.settings[key] = cloneJson(val)
      }
    }
    pushHistorySnapshot(before)
    editBaseline.value = selectedId.value === source.id ? snapshot(`编辑 ${defLabel(source.type)}`) : null
    return targets.length
  }

  function exportNodeJson(nodeId: string): string | null {
    const node = findNodeIn(modules.value, nodeId)
    if (!node) return null
    return JSON.stringify(cleanForApi(node), null, 2)
  }

  function applyImport(nodes:ModuleNode[],mode:'append'|'replace'):void {
    finishEdit(true)
    commit(()=>{
      modules.value=nodes
      selectedId.value=null
      activeSlot.value={...ROOT_SLOT}
    },mode==='append'?'追加模块':'替换页面模块')
  }

  /** Restore a local session draft while preserving its optimistic-lock base revision. */
  function restoreDraft(draftModules: ModuleNode[], draftSettings: PageSettings, draftRevision?: number): void {
    finishEdit(true)
    const before = snapshot('恢复草稿')
    modules.value = cloneJson(draftModules || [])
    pageSettings.value = cloneJson(draftSettings || pageSettings.value)
    const validRev =
      typeof draftRevision === 'number' && Number.isInteger(draftRevision) && draftRevision > 0 ? draftRevision : 0
    staleBaseRevision.value = validRev !== revision.value ? validRev : null
    pushHistorySnapshot(before)
    editBaseline.value = null
    sanitizeSelection()
  }

  /** Roll back canvas to a historical published snapshot (undoable via Ctrl+Z). */
  function restoreHistoryModules(snapshotModules: ModuleNode[], revisionNum: number): void {
    finishEdit(true)
    const before = snapshot(`回滚到历史版本 v${revisionNum}`)
    modules.value = cloneJson(snapshotModules || [])
    pushHistorySnapshot(before)
    editBaseline.value = null
    sanitizeSelection()
  }

  function applyOrder(order: Record<string, string[]>): boolean {
    finishEdit(true)
    try {
      const before = snapshot('调整模块排序')
      const byId = new Map<string, ModuleNode>()
      const collect = (nodes: ModuleNode[]): void => {
        for (const node of nodes) {
          byId.set(node.id, node)
          collect(childrenOfNode(node))
        }
      }
      collect(modules.value)

      const seen = new Set<string>()
      const take = (ids: string[]): ModuleNode[] =>
        ids.map((id) => {
          if (seen.has(id)) throw new Error(`节点被重复引用：${id}`)
          const node = byId.get(id)
          if (!node) throw new Error(`未知节点：${id}`)
          seen.add(id)
          return rebuild(node)
        })

      const rebuild = (node: ModuleNode): ModuleNode => {
        const s = node.settings || {}
        const next: ModuleNode = { ...node, settings: { ...s } }
        if (Array.isArray(s.modules)) {
          const ids = order[`${node.id}|modules`] ?? s.modules.map((child: ModuleNode) => child.id)
          next.settings.modules = take(ids)
        }
        if (Array.isArray(s.grids)) {
          next.settings.grids = s.grids.map((col: ModuleNode[], index: number) => {
            const ids = order[`${node.id}|grid:${index}`] ?? col.map((child) => child.id)
            return take(ids)
          })
        }
        if (Array.isArray(s.tabs)) {
          next.settings.tabs = s.tabs.map((panel: ModuleNode[], index: number) => {
            const ids = order[`${node.id}|tabs:${index}`] ?? panel.map((child) => child.id)
            return take(ids)
          })
        }
        return next
      }

      const top = take(order['root|modules'] ?? modules.value.map((node) => node.id))
      if (seen.size !== byId.size) throw new Error('顺序快照未覆盖全部节点')

      pushHistorySnapshot(before)
      modules.value = top
      editBaseline.value = null
      sanitizeSelection()
      return true
    } catch (error) {
      console.error('[Litheme] 排序同步失败', error)
      return false
    }
  }

  function childrenOfNode(node: ModuleNode): ModuleNode[] {
    return childSlotArrays(node).flat()
  }

  function normalizeSelectedStructure(): void {
    const node = selectedNode.value
    if (node) normalizeStructure(node)
  }

  function setActiveSlot(parentId: string, slot: string): boolean {
    if (parentId === 'root') {
      activeSlot.value = { ...ROOT_SLOT }
      return true
    }
    const parent = findNodeIn(modules.value, parentId)
    if (!parent) return false
    normalizeStructure(parent)
    if (!getSlotArray(parent, slot)) return false
    activeSlot.value = { parentId, slot }
    return true
  }

  function updatePageSettings(next: Partial<PageSettings>): void {
    finishEdit(true)
    const before = snapshot('修改页面设置')
    pageSettings.value = { ...pageSettings.value, ...next }
    pushHistorySnapshot(before)
  }

  function markSaved(
    result: PublishResult,
    publishedModules?: ModuleNode[],
    publishedPageSettings?: PageSettings,
  ): void {
    revision.value = result.revision
    staleBaseRevision.value = null
    const sentSettings = publishedPageSettings ?? pageSettings.value
    const persistedSettings: PageSettings = {
      ...sentSettings,
      title: result.title,
      setAsFront: result.setAsFront,
    }
    // Preserve any pageSettings edits made while publish was in flight.
    const nextPageSettings: PageSettings = { ...pageSettings.value }
    if (nextPageSettings.title === sentSettings.title) {
      nextPageSettings.title = result.title
    }
    if (nextPageSettings.setAsFront === sentSettings.setAsFront) {
      nextPageSettings.setAsFront = result.setAsFront
    }
    pageSettings.value = nextPageSettings
    savedState.value = serializeState(publishedModules ?? modules.value, persistedSettings)
    // Do not wipe editBaseline: publish() flushed pre-publish edits beforehand,
    // so any active baseline belongs to edits started while publish was in flight.
  }

  return {
    pageId,
    modules,
    pageSettings,
    schema,
    revision,
    baseRevision,
    selectedId,
    activeSlot,
    hydrated,
    device,
    savedModules,
    styleClipboard,
    dirty,
    selectedNode,
    selectedDef,
    selectedSlots,
    activeSlotLabel,
    totalNodeCount,
    canUndo,
    canRedo,
    undoLabel,
    redoLabel,
    hydrate,
    commit,
    selectNode,
    beginEdit,
    finishEdit,
    undo,
    redo,
    addModule,
    insertPreset,
    saveModuleToLibrary,
    deleteSavedModule,
    addSavedModule,
    removeNode,
    duplicateNode,
    moveNode,
    copyNodeStyles,
    pasteNodeStyles,
    batchApplyStylesToSameType,
    findNodeLocation,
    exportNodeJson,
    applyImport,
    restoreDraft,
    restoreHistoryModules,
    applyOrder,
    normalizeSelectedStructure,
    setActiveSlot,
    updatePageSettings,
    markSaved,
  }
})
