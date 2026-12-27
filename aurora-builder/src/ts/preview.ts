import '../scss/preview.scss'

/**
 * Litheme — iframe preview controller.
 *
 * High-FPS DOM layer inside the real front-end preview:
 *  - Applies drops from the parent's drag engine (aurora-studio useCanvasDrag.ts)
 *  - Docked floating toolbar (sits above outer top border, never covers titles)
 *  - Complete quick actions: drag, up/down (0ms DOM swap), settings, insert below,
 *    duplicate, copy/paste style, save to DB, and inline Popconfirm delete
 *  - Incremental single-node insert (avoids full-page wipe on add/duplicate)
 *  - Zero-reload Clean Preview mode toggle (lt-clean-preview)
 */
interface InsertTarget {
  parentId: string
  slot: string
  index: number
}
interface Preview {
  targetId?: string
  selectedId?: string
  focusNodeId?: string
  insertTarget?: InsertTarget
  html: string
  css: string
  bodyClasses?: string[]
}

;(function () {
  'use strict'

  var HEADER_BODY_CLASSES = ['lt-overlay']
  var cleanPreview = false
  var focusedNode: Element | null = null
  var selectedNode: Element | null = null
  var openPopconfirmBar: Element | null = null
  var clipboardState = { hasStyle: false, label: '' }
  var dockRaf = 0

  var TOOL_ICONS: Record<string, string> = {
    move: '<path d="M12 2v20M2 12h20"/><path d="M9 5l3-3 3 3M9 19l3 3 3-3M5 9l-3 3 3 3M19 9l3 3-3 3"/>',
    up: '<path d="M12 19V5"/><path d="M6 11l6-6 6 6"/>',
    down: '<path d="M12 5v14"/><path d="M6 13l6 6 6-6"/>',
    edit: '<path d="M4 6h9"/><path d="M19 6h1"/><circle cx="16" cy="6" r="2"/><path d="M4 12h1"/><path d="M11 12h9"/><circle cx="8" cy="12" r="2"/><path d="M4 18h9"/><path d="M19 18h1"/><circle cx="16" cy="18" r="2"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    copy: '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 00-2-2H6a2 2 0 00-2 2v8a2 2 0 002 2h2"/>',
    brush:
      '<path d="M18.37 2.63L14 7l-1.59-1.59a2 2 0 00-2.82 0L8 7l9 9 1.59-1.59a2 2 0 000-2.82L17 10l4.37-4.37a2.12 2.12 0 10-3-3z"/><path d="M9 8c-2 3-4 3.5-7 4l8 10c2-1 6-5 6-7"/>',
    paste:
      '<rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V6a2 2 0 012-2h2"/>',
    save: '<path d="M6 3h12v18l-6-4-6 4V3z"/>',
    delete:
      '<path d="M4 7h16"/><path d="M9 7V4h6v3"/><path d="M6 7l1 14h10l1-14"/><path d="M10 11v6M14 11v6"/>',
  }

  function toolIcon(name: string) {
    return (
      '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
      (TOOL_ICONS[name] || '') +
      '</svg>'
    )
  }

  function escapeHtml(text: string) {
    return String(text || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
  }

  function getPage() {
    return document.querySelector('.lt-page')
  }

  function post(message: Record<string, unknown>) {
    if (window.parent && window.parent !== window) {
      window.parent.postMessage(message, window.location.origin)
    }
  }

  function cssEscape(value: string) {
    if (window.CSS && typeof window.CSS.escape === 'function') {
      return window.CSS.escape(String(value))
    }
    return String(value).replace(/["\\]/g, '\\$&')
  }

  function findNode(id: string) {
    var page = getPage()
    if (!page || !id) {
      return null
    }
    return page.querySelector('.lt-node[data-lt-id="' + cssEscape(id) + '"]')
  }

  function findSlotElement(parentId: string, slotName: string) {
    var page = getPage()
    if (!page) {
      return null
    }
    if (parentId === 'root' && slotName === 'modules') {
      return page
    }
    return page.querySelector(
      '[data-lt-parent-id="' + cssEscape(parentId) + '"][data-lt-slot="' + cssEscape(slotName) + '"]',
    )
  }

  function getDirectToolbar(node: Element | null) {
    if (!node) {
      return null
    }
    for (var i = 0; i < node.children.length; i++) {
      if (node.children[i].classList && node.children[i].classList.contains('lt-node-toolbar')) {
        return node.children[i]
      }
    }
    return null
  }

  function getSiblingNodes(node: Element | null) {
    var parent = node && node.parentElement
    if (!parent) {
      return []
    }
    var list: Element[] = []
    for (var i = 0; i < parent.children.length; i++) {
      var el = parent.children[i]
      if (el.classList && el.classList.contains('lt-node')) {
        list.push(el)
      }
    }
    return list
  }

  function syncToolbarState(node: Element | null) {
    var bar = getDirectToolbar(node)
    if (!bar || !node) {
      return
    }
    // Smart up/down boundary disable
    var siblings = getSiblingNodes(node)
    var idx = siblings.indexOf(node)
    var upBtn = bar.querySelector<HTMLButtonElement>('[data-lt-action="move-up"]')
    var downBtn = bar.querySelector<HTMLButtonElement>('[data-lt-action="move-down"]')
    if (upBtn) {
      upBtn.disabled = idx <= 0
      upBtn.setAttribute('aria-description', upBtn.disabled ? '已是第一个模块，无法上移' : '上移一层')
    }
    if (downBtn) {
      downBtn.disabled = idx < 0 || idx >= siblings.length - 1
      downBtn.setAttribute('aria-description', downBtn.disabled ? '已是最后一个模块，无法下移' : '下移一层')
    }
    // Paste style state
    var pasteBtn = bar.querySelector<HTMLButtonElement>('[data-lt-action="paste-style"]')
    if (pasteBtn) {
      pasteBtn.disabled = !clipboardState.hasStyle
      pasteBtn.classList.toggle('is-ready', !!clipboardState.hasStyle)
      pasteBtn.setAttribute(
        'aria-description',
        clipboardState.hasStyle
          ? '粘贴样式（来自：' + (clipboardState.label || '已复制模块') + '）'
          : '粘贴样式（请先复制其他模块的样式）',
      )
    }
    // Dock inside only when module sits too close to the top of the iframe viewport
    var rect = node.getBoundingClientRect()
    bar.classList.toggle('lt-node-toolbar--inside', rect.top < 46)
  }

  function scheduleToolbarSync(node: Element | null) {
    if (!node || !node.isConnected) {
      return
    }
    if (dockRaf) {
      window.cancelAnimationFrame(dockRaf)
    }
    dockRaf = window.requestAnimationFrame(function () {
      dockRaf = 0
      if (node && node.isConnected) {
        syncToolbarState(node)
      }
    })
  }

  function closeDeletePopconfirm() {
    if (!openPopconfirmBar) {
      return
    }
    var pop = openPopconfirmBar.querySelector('.lt-node-popconfirm')
    if (pop) {
      pop.remove()
    }
    openPopconfirmBar.classList.remove('is-popconfirm-open')
    openPopconfirmBar = null
  }

  function openDeletePopconfirm(bar: Element, nodeId: string, label: string) {
    if (openPopconfirmBar === bar) {
      closeDeletePopconfirm()
      return
    }
    closeDeletePopconfirm()

    var pop = document.createElement('div')
    pop.className = 'lt-node-popconfirm'
    pop.setAttribute('role', 'dialog')
    pop.setAttribute('aria-label', '确认删除模块')
    pop.innerHTML =
      '<div class="lt-node-popconfirm__title">' +
      '<span class="lt-node-popconfirm__icon" aria-hidden="true">!</span>' +
      '<span>确认删除「' +
      escapeHtml(label || '此模块') +
      '」？</span>' +
      '</div>' +
      '<div class="lt-node-popconfirm__actions">' +
      '<button type="button" class="lt-node-popconfirm__btn lt-node-popconfirm__btn--cancel" data-lt-pop="cancel">取消</button>' +
      '<button type="button" class="lt-node-popconfirm__btn lt-node-popconfirm__btn--confirm" data-lt-pop="confirm" data-lt-node-id="' +
      escapeHtml(nodeId) +
      '">删除</button>' +
      '</div>'

    bar.appendChild(pop)
    bar.classList.add('is-popconfirm-open')
    openPopconfirmBar = bar
  }

  function collectNodes(root: Element) {
    var nodes: Element[] = []
    if (!root) {
      return nodes
    }
    if (root.matches && root.matches('.lt-node[data-lt-id]')) {
      nodes.push(root)
    }
    if (root.querySelectorAll) {
      nodes = nodes.concat(Array.prototype.slice.call(root.querySelectorAll('.lt-node[data-lt-id]')))
    }
    return nodes
  }

  function collectSlots(root: Element) {
    var slots: Element[] = []
    if (!root) {
      return slots
    }
    if (root.matches && root.matches('[data-lt-slot]')) {
      slots.push(root)
    }
    if (root.querySelectorAll) {
      slots = slots.concat(Array.prototype.slice.call(root.querySelectorAll('[data-lt-slot]')))
    }
    return slots
  }

  function initNodeTools(root: Element) {
    collectNodes(root).forEach(function (node) {
      if (getDirectToolbar(node)) {
        return
      }

      var label = node.getAttribute('data-lt-label') || '模块'
      var bar = document.createElement('div')
      bar.className = 'lt-node-toolbar'
      bar.setAttribute('contenteditable', 'false')
      bar.setAttribute('role', 'toolbar')
      bar.setAttribute('aria-label', label + '快捷工具栏')
      bar.innerHTML =
        '<button type="button" class="lt-node-toolbar__badge" data-lt-action="settings" aria-description="编辑「' +
        escapeHtml(label) +
        '」">' +
        escapeHtml(label) +
        '</button>' +
        '<button type="button" class="lt-node-drag-handle" data-lt-action="drag" aria-description="拖拽排序，可用滚轮滚动页面" aria-label="拖拽排序">' +
        toolIcon('move') +
        '</button>' +
        '<button type="button" data-lt-action="move-up" aria-label="上移">' +
        toolIcon('up') +
        '</button>' +
        '<button type="button" data-lt-action="move-down" aria-label="下移">' +
        toolIcon('down') +
        '</button>' +
        '<span class="lt-node-toolbar__sep" aria-hidden="true"></span>' +
        '<button type="button" data-lt-action="settings" aria-description="编辑模块设置" aria-label="编辑设置">' +
        toolIcon('edit') +
        '</button>' +
        '<button type="button" data-lt-action="insert-after" aria-description="在下方插入新模块" aria-label="下方插入">' +
        toolIcon('plus') +
        '</button>' +
        '<button type="button" data-lt-action="duplicate" aria-description="复制模块 (Ctrl+D)" aria-label="复制模块">' +
        toolIcon('copy') +
        '</button>' +
        '<span class="lt-node-toolbar__sep" aria-hidden="true"></span>' +
        '<button type="button" data-lt-action="copy-style" aria-label="复制样式">' +
        toolIcon('brush') +
        '</button>' +
        '<button type="button" data-lt-action="paste-style" aria-label="粘贴样式"' +
        (clipboardState.hasStyle ? ' class="is-ready"' : ' disabled') +
        '>' +
        toolIcon('paste') +
        '</button>' +
        '<button type="button" data-lt-action="save" aria-description="存为我的模块（可跨页复用）" aria-label="存为我的模块">' +
        toolIcon('save') +
        '</button>' +
        '<span class="lt-node-toolbar__sep" aria-hidden="true"></span>' +
        '<button type="button" data-lt-action="delete" aria-description="删除模块" aria-label="删除">' +
        toolIcon('delete') +
        '</button>'

      node.insertBefore(bar, node.firstChild)
    })
  }

  function emitOrder() {
    var page = getPage()
    if (!page) {
      return
    }
    var order: Record<string, string[]> = {}
    collectSlots(page).forEach(function (slot) {
      var parentId = slot.getAttribute('data-lt-parent-id') || 'root'
      var slotName = slot.getAttribute('data-lt-slot') || 'modules'
      var ids: string[] = []
      Array.prototype.forEach.call(slot.children, function (child: Element) {
        if (child.classList && child.classList.contains('lt-node')) {
          ids.push(child.getAttribute('data-lt-id') || '')
        }
      })
      order[parentId + '|' + slotName] = ids.filter(Boolean)
    })
    post({ type: 'lt:sync-order', order: order })
  }

  function setFocusedNode(next: Element | null) {
    if (next === focusedNode) {
      return
    }
    if (openPopconfirmBar && (!next || !next.contains(openPopconfirmBar))) {
      closeDeletePopconfirm()
    }
    if (focusedNode) {
      focusedNode.classList.remove('lt-node--focus')
    }
    focusedNode = next && next.isConnected ? next : null
    if (focusedNode) {
      focusedNode.classList.add('lt-node--focus')
      scheduleToolbarSync(focusedNode)
    }
  }

  function setSelectedNode(next: Element | null) {
    if (next === selectedNode) {
      if (selectedNode) {
        scheduleToolbarSync(selectedNode)
      }
      return
    }
    if (selectedNode) {
      selectedNode.classList.remove('lt-node--selected')
    }
    selectedNode = next && next.isConnected ? next : null
    if (selectedNode) {
      selectedNode.classList.add('lt-node--selected')
      scheduleToolbarSync(selectedNode)
    }
  }

  function initFocusTracking() {
    document.addEventListener('focusin', function (event) {
      if (event.target instanceof Element && event.target.closest('.lt-node-toolbar [data-lt-action]')) {
        syncToolbarState(event.target.closest('.lt-node'))
      }
    })
    document.addEventListener(
      'mouseover',
      function (event) {
        if (cleanPreview || document.body.classList.contains('lt-is-sorting')) {
          return
        }
        var target = event.target
        if (!(target instanceof Element)) {
          return
        }
        if (openPopconfirmBar && openPopconfirmBar.contains(target)) {
          return
        }
        var next = target.closest('.lt-node[data-lt-id]')
        if (next !== focusedNode) {
          setFocusedNode(next)
        }
      },
      { passive: true },
    )
    document.addEventListener('mouseleave', function () {
      if (!openPopconfirmBar) {
        setFocusedNode(null)
      }
    })
    window.addEventListener(
      'scroll',
      function () {
        if (focusedNode) {
          scheduleToolbarSync(focusedNode)
        } else if (selectedNode) {
          scheduleToolbarSync(selectedNode)
        }
      },
      { passive: true },
    )
  }

  /** Finish a drag: `index` counts the slot's modules including the moved one. */
  function relocateNode(message: InsertTarget & { nodeId: string }) {
    var node = findNode(message.nodeId)
    var slot = findSlotElement(message.parentId, message.slot)
    if (!node || !slot || node.contains(slot)) {
      return
    }
    var modules = Array.prototype.filter.call(slot.children, function (child: Element) {
      return child.classList.contains('lt-node')
    })
    var before = modules[message.index] || slot.querySelector(':scope > .lt-slot-add')
    if (before === node) {
      return
    }
    slot.insertBefore(node, before)
    setFocusedNode(node)
    if (typeof node.animate === 'function') {
      node.animate([{ opacity: 0.35 }, { opacity: 1 }], { duration: 260, easing: 'ease-out' })
    }
    emitOrder()
  }

  /** Replace the header and footer rendered with unsaved theme settings. */
  function applyChrome(message: {
    header: string
    footer: string
    bodyClasses: Record<string, boolean>
    css: string
  }) {
    ;(['header', 'footer'] as const).forEach(function (part) {
      var host = document.querySelector('[data-lt-chrome="' + part + '"]')
      if (host) {
        var active = host.querySelector('.lt-chrome--active')
        host.innerHTML = message[part] || ''
        var region = host.querySelector('.' + part)
        if (active && region) {
          region.classList.add('lt-chrome--active')
        }
      }
    })
    var style = document.getElementById('lt-base-inline-css')
    if (style) {
      style.textContent = message.css || ''
    }
    Object.keys(message.bodyClasses || {}).forEach(function (cls) {
      document.body.classList.toggle(cls, !!message.bodyClasses[cls])
    })
    dispatch('lt:chrome', document.body)
  }

  function syncBodyClasses(classes?: string[]) {
    if (!Array.isArray(classes)) {
      return
    }
    HEADER_BODY_CLASSES.forEach(function (cls) {
      if (classes.indexOf(cls) !== -1) {
        document.body.classList.add(cls)
      } else {
        document.body.classList.remove(cls)
      }
    })
  }

  function styleKey(id: string) {
    return 'node:' + id
  }

  function ensurePageCssInHead() {
    var cssHost = document.getElementById('lt-page-css')
    if (!cssHost) {
      return null
    }
    var firstLocal = document.head.querySelector('style[data-lt-css-for^="node:"]')
    if (cssHost.parentNode !== document.head) {
      document.head.insertBefore(cssHost, firstLocal)
    } else if (firstLocal && cssHost.compareDocumentPosition(firstLocal) & Node.DOCUMENT_POSITION_PRECEDING) {
      document.head.insertBefore(cssHost, firstLocal)
    }
    return cssHost
  }

  function removeNodeStyle(id: string) {
    if (!id) {
      return
    }
    var styleNode = document.querySelector(
      'style[data-lt-css-for="' + cssEscape(styleKey(id)) + '"]',
    )
    if (styleNode) {
      styleNode.remove()
    }
  }

  function removeSubtreeStyles(root: Element, excludeId?: string) {
    collectNodes(root).forEach(function (node) {
      var id = node.getAttribute('data-lt-id') || ''
      if (id && id !== excludeId) {
        removeNodeStyle(id)
      }
    })
  }

  function upsertStyle(id: string, css: string) {
    ensurePageCssInHead()
    var key = styleKey(id)
    var selector = 'style[data-lt-css-for="' + cssEscape(key) + '"]'
    var style = document.querySelector(selector)
    if (!style) {
      style = document.createElement('style')
      style.setAttribute('data-lt-css-for', key)
    }
    style.textContent = css || ''
    // Always append last in <head> so the latest single-node update wins over
    // #lt-page-css and any earlier ancestor/sibling style blocks.
    document.head.appendChild(style)
  }

  function removeLocalStyles() {
    document.querySelectorAll('style[data-lt-css-for^="node:"]').forEach(function (style) {
      style.remove()
    })
  }

  function dispatch(name: string, root: Element) {
    var event = new CustomEvent(name, { bubbles: true, detail: { root: root } })
    root.dispatchEvent(event)
  }

  function mountFreshSubtree(fresh: Element, message: Preview) {
    initNodeTools(fresh)
    if (message.selectedId && message.selectedId === fresh.getAttribute('data-lt-id')) {
      setSelectedNode(fresh)
    }
    dispatch('lt:mount', fresh)
  }

  function applyPreview(message: Preview) {
    var page = getPage()
    if (!page) {
      return false
    }
    closeDeletePopconfirm()

    // Fast incremental insert path (add / duplicate) — avoids wiping sibling DOM!
    if (message.insertTarget && message.targetId) {
      var slotEl = findSlotElement(
        message.insertTarget.parentId || 'root',
        message.insertTarget.slot || 'modules',
      )
      if (!slotEl) {
        return false
      }
      // Remove empty-page placeholder if present
      var emptyBox = slotEl.querySelector(':scope > .lt-empty-preview')
      if (emptyBox) {
        emptyBox.remove()
      }
      var tpl = document.createElement('template')
      tpl.innerHTML = (message.html || '').trim()
      var freshNode = tpl.content.firstElementChild
      if (!freshNode || !freshNode.classList.contains('lt-node')) {
        return false
      }
      var existingNodes = []
      for (var i = 0; i < slotEl.children.length; i++) {
        if (slotEl.children[i].classList && slotEl.children[i].classList.contains('lt-node')) {
          existingNodes.push(slotEl.children[i])
        }
      }
      var idx =
        typeof message.insertTarget.index === 'number' ? message.insertTarget.index : existingNodes.length
      var refEl = existingNodes[idx] || null
      if (refEl) {
        slotEl.insertBefore(freshNode, refEl)
      } else {
        var addBtn = slotEl.querySelector(':scope > .lt-slot-add')
        if (addBtn) {
          slotEl.insertBefore(freshNode, addBtn)
        } else {
          slotEl.appendChild(freshNode)
        }
      }

      upsertStyle(message.targetId, message.css || '')
      syncBodyClasses(message.bodyClasses)
      mountFreshSubtree(freshNode, message)
      setFocusedNode(freshNode)
      if (message.focusNodeId && typeof freshNode.scrollIntoView === 'function') {
        freshNode.scrollIntoView({ behavior: 'smooth', block: 'center' })
      }
      return true
    }

    // Fast single-node update path (inspector edits & paste-style)
    if (message.targetId) {
      var oldNode = findNode(message.targetId)
      if (!oldNode) {
        return false
      }
      var wasSelected = oldNode === selectedNode
      removeSubtreeStyles(oldNode, message.targetId)
      dispatch('lt:unmount', oldNode)
      oldNode.outerHTML = message.html || ''
      var fresh = findNode(message.targetId)
      if (!fresh) {
        return false
      }
      upsertStyle(message.targetId, message.css || '')
      syncBodyClasses(message.bodyClasses)
      mountFreshSubtree(fresh, message)
      if (wasSelected) {
        setSelectedNode(fresh)
      }
      return true
    }

    // Full page replacement (undo / redo / rollback / batch sync / preset)
    var prevScrollY = window.scrollY
    dispatch('lt:unmount', page)
    page.innerHTML = message.html || ''
    setFocusedNode(null)
    setSelectedNode(null)
    var cssHost = ensurePageCssInHead()
    if (!cssHost) {
      cssHost = document.createElement('style')
      cssHost.id = 'lt-page-css'
      document.head.appendChild(cssHost)
    }
    cssHost.textContent = message.css || ''
    removeLocalStyles()
    syncBodyClasses(message.bodyClasses)
    initNodeTools(page)
    dispatch('lt:mount', page)

    if (message.selectedId) {
      var sel = findNode(message.selectedId)
      if (sel) {
        setSelectedNode(sel)
      }
    }

    if (message.focusNodeId) {
      var inserted = findNode(message.focusNodeId)
      if (inserted) {
        setFocusedNode(inserted)
        if (typeof inserted.scrollIntoView === 'function') {
          inserted.scrollIntoView({ behavior: 'smooth', block: 'center' })
        }
      }
    } else if (prevScrollY > 0) {
      window.scrollTo(0, prevScrollY)
    }
    return true
  }

  function ack(requestId: number, ok: boolean) {
    post({ type: 'lt:preview-applied', requestId: requestId, ok: !!ok })
  }

  window.addEventListener('message', function (event) {
    if (event.origin !== window.location.origin || event.source !== window.parent) {
      return
    }
    var message = event.data
    if (!message || typeof message.type !== 'string') {
      return
    }

    if (message.type === 'lt:set-clean-preview') {
      cleanPreview = !!message.clean
      closeDeletePopconfirm()
      document.body.classList.toggle('lt-clean-preview', cleanPreview)
      if (cleanPreview) {
        setFocusedNode(null)
        setSelectedNode(null)
      }
      return
    }

    if (message.type === 'lt:clipboard-state') {
      clipboardState = {
        hasStyle: !!message.hasStyle,
        label: String(message.label || ''),
      }
      if (focusedNode) {
        syncToolbarState(focusedNode)
      }
      if (selectedNode && selectedNode !== focusedNode) {
        syncToolbarState(selectedNode)
      }
      return
    }

    if (message.type === 'lt:focus-node') {
      var target = message.nodeId ? findNode(message.nodeId) : null
      setSelectedNode(target)
      if (target && message.scroll && typeof target.scrollIntoView === 'function') {
        target.scrollIntoView({ behavior: 'smooth', block: 'center' })
      }
      return
    }

    // 0ms instant sibling DOM swap (zero network round-trip on move up/down!)
    if (message.type === 'lt:move-dom-node') {
      closeDeletePopconfirm()
      var mover = message.nodeId ? findNode(message.nodeId) : null
      if (!mover || !mover.parentElement) {
        return
      }
      var siblings = getSiblingNodes(mover)
      var idx = siblings.indexOf(mover)
      if (idx < 0) {
        return
      }
      var parent = mover.parentElement
      if (message.direction === 'up' && idx > 0) {
        parent.insertBefore(mover, siblings[idx - 1])
      } else if (message.direction === 'down' && idx < siblings.length - 1) {
        var afterNext = siblings[idx + 1].nextSibling
        parent.insertBefore(mover, afterNext)
      }
      syncToolbarState(mover)
      if (typeof mover.scrollIntoView === 'function') {
        mover.scrollIntoView({ behavior: 'smooth', block: 'nearest' })
      }
      return
    }

    if (message.type === 'lt:apply-chrome') {
      applyChrome(message)
      return
    }

    if (message.type === 'lt:landing-tokens') {
      var tokEl = document.getElementById('lt-landing-tokens')
      if (!tokEl) {
        tokEl = document.createElement('style')
        tokEl.id = 'lt-landing-tokens'
        document.head.appendChild(tokEl)
      }
      if (typeof message.css === 'string') {
        tokEl.textContent = message.css
      }
      if (typeof message.colorMode === 'string') {
        var mode = message.colorMode
        document.documentElement.dataset.ltDefault = mode
        document.documentElement.dataset.ltMode = mode
        document.documentElement.dataset.ltTheme =
          mode === 'auto'
            ? (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
            : mode
      }
      return
    }

    if (message.type === 'lt:show-chrome') {
      var region = document.querySelector(message.area === 'footer' ? '.footer' : '.header')
      document.querySelectorAll('.lt-chrome--active').forEach(function (el) {
        el.classList.remove('lt-chrome--active')
      })
      if (region && message.active) {
        region.classList.add('lt-chrome--active')
        if (message.scroll) {
          region.scrollIntoView({ behavior: 'smooth', block: 'end' })
        }
      }
      return
    }

    if (message.type === 'lt:relocate-node') {
      closeDeletePopconfirm()
      relocateNode(message)
      return
    }

    if (message.type === 'lt:remove-dom-node') {
      closeDeletePopconfirm()
      var victim = message.nodeId ? findNode(message.nodeId) : null
      if (victim) {
        dispatch('lt:unmount', victim)
        if (victim === focusedNode) {
          setFocusedNode(null)
        }
        if (victim === selectedNode) {
          setSelectedNode(null)
        }
        removeSubtreeStyles(victim)
        removeNodeStyle(message.nodeId)
        victim.remove()
      }
      return
    }

    if (message.type !== 'lt:apply-preview') {
      return
    }
    var ok = false
    try {
      ok = applyPreview(message)
    } catch (error) {
      ok = false
    }
    ack(message.requestId, ok)
  })

  document.addEventListener(
    'click',
    function (event) {
      if (cleanPreview) {
        return
      }
      var target = event.target
      if (!(target instanceof Element)) {
        return
      }

      // Handle inline delete Popconfirm clicks first
      var popBtn = target.closest('.lt-node-popconfirm [data-lt-pop]')
      if (popBtn) {
        var mode = popBtn.getAttribute('data-lt-pop')
        var confirmedId = popBtn.getAttribute('data-lt-node-id') || ''
        closeDeletePopconfirm()
        if (mode === 'confirm' && confirmedId) {
          post({ type: 'lt:node-action', action: 'delete', nodeId: confirmedId })
        }
        event.preventDefault()
        event.stopPropagation()
        return
      }

      // Clicking outside an open Popconfirm closes it
      if (openPopconfirmBar && !openPopconfirmBar.contains(target)) {
        closeDeletePopconfirm()
      }

      var actionButton = target.closest('.lt-node-toolbar [data-lt-action], .lt-node-empty[data-lt-action]')
      if (actionButton) {
        var action = actionButton.getAttribute('data-lt-action')
        var actionNode = actionButton.closest('.lt-node')
        var actionNodeId = actionNode ? actionNode.getAttribute('data-lt-id') || '' : ''
        if (action === 'delete' && actionNode && actionNodeId) {
          var bar = actionButton.closest('.lt-node-toolbar')
          if (bar) {
            openDeletePopconfirm(bar, actionNodeId, actionNode.getAttribute('data-lt-label') || '模块')
          }
          event.preventDefault()
          event.stopPropagation()
          return
        }
        if (action !== 'drag' && actionNodeId) {
          post({
            type: 'lt:node-action',
            action: action,
            nodeId: actionNodeId,
          })
        }
        event.preventDefault()
        event.stopPropagation()
        return
      }

      var addButton = target.closest('.lt-slot-add')
      if (addButton) {
        var slot = addButton.closest('[data-lt-slot]')
        if (slot) {
          post({
            type: 'lt:slot-focus',
            parentId: slot.getAttribute('data-lt-parent-id') || 'root',
            slot: slot.getAttribute('data-lt-slot') || 'modules',
          })
        }
        event.preventDefault()
        return
      }

      var link = target.closest('a')
      if (link) {
        event.preventDefault()
      }

      if (target.closest('.lt-appearance')) return
      var region = target.closest('.header-panel, .top-news, .footer')
      if (region) {
        event.preventDefault()
        // The menu button still opens the drawer, so it can be checked on phones.
        if (!target.closest('.navbar-toggle')) {
          post({ type: 'lt:edit-chrome', area: region.classList.contains('footer') ? 'footer' : 'header' })
        }
        return
      }

      var clickedNode = target.closest('.lt-page .lt-node[data-lt-id]')
      if (clickedNode) {
        var nodeId = clickedNode.getAttribute('data-lt-id') || ''
        if (nodeId) {
          setSelectedNode(clickedNode)
          post({ type: 'lt:select-node', nodeId: nodeId })
        }
      }
    },
    true,
  )

  document.addEventListener('keydown', function (event) {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
      event.preventDefault()
      post({ type: 'lt:commands' })
      return
    }
    if (event.key === 'Escape' && openPopconfirmBar) {
      closeDeletePopconfirm()
    }
  })

  function boot() {
    var page = getPage()
    if (!page) {
      return
    }
    ensurePageCssInHead()
    initNodeTools(page)
    initFocusTracking()
    dispatch('lt:mount', page)
    post({ type: 'lt:ready' })
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot)
  } else {
    boot()
  }
})()
