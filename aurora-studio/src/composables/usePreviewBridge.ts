import { onBeforeUnmount, onMounted, ref, watch, type Ref } from 'vue'
import { useMessage } from 'naive-ui'
import { builderApi } from '@/services/api'
import { cloneJson } from '@/lib/tree'
import { useBuilderStore } from '@/stores/builder'
import type { ActiveSlot, ChromeArea, ModuleNode, PreviewResult, PublishResult } from '@/types'

interface PendingApply {
  resolve: (ok: boolean) => void
  reject: (error: Error) => void
  timer: ReturnType<typeof setTimeout>
}

interface InsertTarget {
  parentId: string
  slot: string
  index: number
}

type NodeToolbarAction =
  | 'settings'
  | 'insert-after'
  | 'duplicate'
  | 'copy-style'
  | 'paste-style'
  | 'save'
  | 'delete'
  | 'move-up'
  | 'move-down'

type IframeMessage =
  | { type: 'lt:ready' }
  | { type: 'lt:open-panel'; nodeId: string }
  | { type: 'lt:select-node'; nodeId: string }
  | { type: 'lt:node-action'; action: NodeToolbarAction; nodeId: string }
  | { type: 'lt:slot-focus'; parentId: string; slot: string }
  | { type: 'lt:edit-chrome'; area: ChromeArea }
  | { type: 'lt:sync-order'; order: Record<string, string[]> }
  | { type: 'lt:preview-applied'; requestId: number; ok: boolean }

function abortError(): Error {
  const error = new Error('预览请求已被更新')
  error.name = 'AbortError'
  return error
}

/**
 * Parent-side bridge between the Vue builder state and the iframe DOM layer.
 *
 * Performance & UX enhancements:
 *  - 0ms optimistic DOM swap on move-up / move-down (zero PHP round-trip)
 *  - 0ms optimistic DOM removal on delete (full preview only when page becomes empty)
 *  - Incremental single-node subtree insert on add / duplicate (avoids wiping sibling DOM)
 *  - Debounced 120ms single-subtree preview on inspector input with AbortController
 *  - Live style clipboard sync to canvas hover toolbars
 */
export function usePreviewBridge(
  iframe: Ref<HTMLIFrameElement | null>,
  store: ReturnType<typeof useBuilderStore>,
  hooks?: {
    onInsertAfter?: (nodeId: string) => void
    onEditChrome?: (area: ChromeArea) => void
  },
) {
  const message = useMessage()
  const ready = ref(false)
  const previewing = ref(false)
  const publishing = ref(false)
  const pending = new Map<number, PendingApply>()
  let seq = 0
  let previewTimer: ReturnType<typeof setTimeout> | undefined
  let previewAbort: AbortController | null = null

  function send(payload: Record<string, unknown>): void {
    iframe.value?.contentWindow?.postMessage(payload, window.location.origin)
  }

  function setCleanPreview(clean: boolean): void {
    send({ type: 'lt:set-clean-preview', clean })
  }

  function focusNodeInCanvas(nodeId: string | null, scroll = true): void {
    send({ type: 'lt:focus-node', nodeId, scroll })
  }

  let chromeAbort: AbortController | null = null

  /** Re-render the header and footer with theme settings that aren't saved yet. */
  async function previewChrome(values: Record<string, unknown>): Promise<void> {
    chromeAbort?.abort()
    const controller = new AbortController()
    chromeAbort = controller
    try {
      const result = await builderApi.chrome(store.pageId, values, controller.signal)
      if (!controller.signal.aborted) send({ type: 'lt:apply-chrome', ...result })
    } catch (error) {
      if ((error as Error).name !== 'AbortError') message.error((error as Error).message || '页眉页脚预览失败，请重试。')
    }
  }

  function highlightChrome(area: ChromeArea | null, scroll = false): void {
    send({ type: 'lt:show-chrome', area, active: !!area, scroll })
  }

  function syncClipboardToIframe(): void {
    const clip = store.styleClipboard
    send({
      type: 'lt:clipboard-state',
      hasStyle: !!clip,
      label: clip?.label || '',
    })
  }

  watch(
    () => store.styleClipboard,
    () => {
      if (ready.value) syncClipboardToIframe()
    },
  )

  function cancelScheduled(): void {
    if (previewTimer) {
      clearTimeout(previewTimer)
      previewTimer = undefined
    }
  }

  function rejectPending(): void {
    for (const entry of pending.values()) {
      clearTimeout(entry.timer)
      entry.reject(abortError())
    }
    pending.clear()
  }

  function waitForApply(
    requestId: number,
    targetId: string | null,
    result: PreviewResult,
    focusNodeId?: string | null,
    insertTarget?: InsertTarget | null,
  ): Promise<boolean> {
    return new Promise<boolean>((resolve, reject) => {
      const timer = setTimeout(() => {
        pending.delete(requestId)
        reject(new Error('预览超时，请刷新页面后重试。'))
      }, 8000)
      pending.set(requestId, { resolve, reject, timer })
      send({
        type: 'lt:apply-preview',
        requestId,
        targetId,
        insertTarget: insertTarget || null,
        focusNodeId: focusNodeId || null,
        selectedId: store.selectedId,
        html: result.html,
        css: result.css,
        bodyClasses: result.bodyClasses,
      })
    })
  }

  // Keep the undo stack and live model untouched until the iframe accepts the validated tree.
  async function importContent(nodes:ModuleNode[], mode:'append'|'replace'): Promise<void> {
    if (!ready.value || publishing.value) throw new Error('画布尚未就绪，请稍后重试。')
    cancelScheduled()
    rejectPending()
    previewAbort?.abort()
    const candidate = mode==='append' ? [...store.modules,...nodes] : nodes
    const requestId = ++seq
    const result = await builderApi.preview(store.pageId,candidate,null,undefined,true)
    if(!result.modules || result.modules.length!==candidate.length || requestId!==seq) {
      throw new Error('页面状态已变化，请重新检查导入内容。')
    }
    const applied = await waitForApply(requestId,null,result,nodes[0]?.id)
    if (!applied) throw new Error('画布更新失败，未导入内容。')
    store.applyImport(result.modules,mode)
  }

  async function runPreview(
    targetId: string | null,
    focusNodeId?: string | null,
    insertTarget?: InsertTarget | null,
  ): Promise<void> {
    if (!store.pageId) return
    cancelScheduled()
    rejectPending()
    previewAbort?.abort()

    const controller = new AbortController()
    previewAbort = controller
    const requestId = ++seq
    previewing.value = true

    try {
      const result = await builderApi.preview(store.pageId, store.modules, targetId, controller.signal)
      if (controller.signal.aborted) return

      const applied = await waitForApply(requestId, targetId, result, focusNodeId, insertTarget)
      if (!applied) {
        if (targetId !== null) {
          await runPreview(null, focusNodeId)
          return
        }
        throw new Error('预览区域与编辑器状态不一致，请刷新页面重试。')
      }
    } catch (error) {
      if ((error as Error).name !== 'AbortError') {
        message.error((error as Error).message || '预览失败，请重试。')
      }
      throw error
    } finally {
      if (previewAbort === controller) {
        previewing.value = false
        previewAbort = null
      }
    }
  }

  function schedulePreview(targetId: string | null, delay = 120): void {
    cancelScheduled()
    previewTimer = setTimeout(() => {
      previewTimer = undefined
      runPreview(targetId).catch(() => {})
    }, delay)
  }

  /** Fast incremental insert: validates & renders ONLY the new node when possible. */
  async function insertAndPreviewNode(newId: string): Promise<void> {
    const loc = store.findNodeLocation(newId)
    if (loc && store.modules.length > 0) {
      await runPreview(newId, newId, {
        parentId: loc.parentId,
        slot: loc.slot,
        index: loc.index,
      }).catch(() => {})
      return
    }
    await runPreview(null, newId).catch(() => {})
  }

  async function addModule(type: string, target?: ActiveSlot, index?: number): Promise<string | null> {
    store.finishEdit(true)
    const id = store.addModule(type, target, index)
    if (!id) {
      message.error('未能添加模块，请重试。')
      return null
    }
    await insertAndPreviewNode(id)
    return id
  }

  /** Instant 0ms DOM removal with clean empty-page fallback. */
  async function deleteNode(nodeId: string): Promise<boolean> {
    store.finishEdit(true)
    if (!store.removeNode(nodeId)) return false
    if (store.modules.length === 0) {
      await runPreview(null).catch(() => {})
    } else {
      send({ type: 'lt:remove-dom-node', nodeId })
    }
    message.success('模块已删除，可使用 Ctrl+Z 撤销', { duration: 1800 })
    return true
  }

  /** Fast incremental duplicate: renders ONLY the newly cloned subtree. */
  async function duplicateNode(nodeId: string): Promise<string | null> {
    store.finishEdit(true)
    const newId = store.duplicateNode(nodeId)
    if (!newId) {
      message.error('复制模块失败：未找到目标模块。')
      return null
    }
    await insertAndPreviewNode(newId)
    return newId
  }

  /** Instant 0ms sibling DOM swap (no PHP round-trip, no flash). */
  async function moveNode(nodeId: string, direction: 'up' | 'down'): Promise<boolean> {
    if (!store.moveNode(nodeId, direction)) return false
    send({ type: 'lt:move-dom-node', nodeId, direction })
    return true
  }

  /** Drop of a canvas drag: the iframe moves the DOM, then reports lt:sync-order. */
  function relocateNode(nodeId: string, target: InsertTarget): void {
    send({ type: 'lt:relocate-node', nodeId, ...target })
  }

  async function undo(): Promise<void> {
    store.finishEdit(true)
    if (!store.undo()) return
    await runPreview(null).catch(() => {})
  }

  async function redo(): Promise<void> {
    store.finishEdit(true)
    if (!store.redo()) return
    await runPreview(null).catch(() => {})
  }

  async function publish(): Promise<PublishResult | null> {
    if (publishing.value) return null
    store.finishEdit(true)
    const publishedModules = cloneJson(store.modules)
    const publishedPageSettings = cloneJson(store.pageSettings)
    const baseRevision = store.baseRevision
    publishing.value = true
    try {
      const result = await builderApi.publish(store.pageId, {
        modules: publishedModules,
        pageSettings: publishedPageSettings,
        baseRevision,
      })
      store.markSaved(result, publishedModules, publishedPageSettings)
      if (result.releaseError) {
        message.error('页面内容已保存，静态发布失败。' + result.releaseError, { duration: 6000 })
      } else if (store.dirty) {
        message.warning('发布期间产生的新修改尚未发布。')
      } else if (!result.publicUrl) {
        message.success(`发布成功（v${result.revision}），已自动保存历史快照。`)
      }
      return result
    } catch (error) {
      message.error((error as Error).message || '发布失败，请重试。')
      return null
    } finally {
      publishing.value = false
    }
  }

  function onMessage(event: MessageEvent): void {
    if (event.origin !== window.location.origin) return
    if (event.source !== iframe.value?.contentWindow) return
    const msg = event.data as IframeMessage
    if (!msg || typeof msg.type !== 'string') return

    switch (msg.type) {
      case 'lt:ready':
        ready.value = true
        syncClipboardToIframe()
        break

      case 'lt:open-panel':
      case 'lt:select-node':
        if (msg.nodeId) store.selectNode(msg.nodeId)
        break

      case 'lt:node-action': {
        if (msg.action === 'settings') {
          store.selectNode(msg.nodeId)
          break
        }
        if (msg.action === 'insert-after') {
          hooks?.onInsertAfter?.(msg.nodeId)
          break
        }
        if (msg.action === 'duplicate') {
          void duplicateNode(msg.nodeId)
          break
        }
        if (msg.action === 'move-up') {
          void moveNode(msg.nodeId, 'up')
          break
        }
        if (msg.action === 'move-down') {
          void moveNode(msg.nodeId, 'down')
          break
        }
        if (msg.action === 'copy-style') {
          const count = store.copyNodeStyles(msg.nodeId)
          if (count > 0) {
            message.success(`已复制 ${count} 项外观样式，可在其他模块点击粘贴`, { duration: 1800 })
          } else {
            message.info('当前模块暂无可复制的外观样式项')
          }
          break
        }
        if (msg.action === 'paste-style') {
          const count = store.pasteNodeStyles(msg.nodeId)
          if (count > 0) {
            void runPreview(msg.nodeId).catch(() => {})
            message.success(`已粘贴 ${count} 项外观样式`, { duration: 1800 })
          } else {
            message.warning('剪贴板中的样式与当前模块不兼容')
          }
          break
        }
        if (msg.action === 'save') {
          void store
            .saveModuleToLibrary(msg.nodeId)
            .then((res) => {
              if (!res) {
                message.error('保存失败，未找到目标模块。')
              } else if (res.duplicate) {
                message.warning(res.message || `该模块配置已存在（我的模块：${res.item.label}），无需重复保存。`, {
                  duration: 2800,
                })
              } else {
                message.success(`已存为「我的模块」：${res.item.label}`, { duration: 2200 })
              }
            })
            .catch((error) => {
              message.error((error as Error).message || '保存失败，请重试。')
            })
          break
        }
        if (msg.action === 'delete') {
          void deleteNode(msg.nodeId)
        }
        break
      }

      case 'lt:edit-chrome':
        hooks?.onEditChrome?.(msg.area)
        break

      case 'lt:slot-focus':
        if (store.setActiveSlot(msg.parentId, msg.slot)) {
          message.info(`添加位置：${store.activeSlotLabel}`, { duration: 1600 })
        }
        break

      case 'lt:sync-order': {
        store.finishEdit(true)
        if (!store.applyOrder(msg.order || {})) {
          message.warning('页面顺序未能保存，正在重新载入。', { duration: 2000 })
          void runPreview(null).catch(() => {})
        }
        break
      }

      case 'lt:preview-applied': {
        const entry = pending.get(msg.requestId)
        if (entry) {
          clearTimeout(entry.timer)
          pending.delete(msg.requestId)
          entry.resolve(!!msg.ok)
        }
        break
      }
    }
  }

  async function loadBuilder(pageId: number) {
    return builderApi.getBuilder(pageId)
  }

  onMounted(() => {
    window.addEventListener('message', onMessage)
  })

  onBeforeUnmount(() => {
    window.removeEventListener('message', onMessage)
    cancelScheduled()
    rejectPending()
    previewAbort?.abort()
    chromeAbort?.abort()
  })

  return {
    ready,
    previewing,
    publishing,
    loadBuilder,
    runPreview,
    importContent,
    schedulePreview,
    insertAndPreviewNode,
    addModule,
    deleteNode,
    duplicateNode,
    moveNode,
    relocateNode,
    undo,
    redo,
    publish,
    setCleanPreview,
    focusNodeInCanvas,
    previewChrome,
    highlightChrome,
  }
}
