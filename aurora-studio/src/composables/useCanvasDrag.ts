import { nextTick, onBeforeUnmount, ref, watch, type Ref } from 'vue'
import type { ModuleDefinition } from '@/types'

export interface CanvasDropTarget {
  parentId: string
  slot: string
  index: number
}

interface InternalDropTarget extends CanvasDropTarget {
  slotEl: HTMLElement
  left: number
  top: number
  width: number
  hint: string
  /** The dragged module already sits here, so dropping changes nothing. */
  unchanged: boolean
}

interface CachedChild {
  el: HTMLElement
  top: number
  bottom: number
}

interface CachedSlot {
  el: HTMLElement
  parentId: string
  slot: string
  depth: number
  left: number
  top: number
  right: number
  bottom: number
  children: CachedChild[]
}

type DragSource =
  | { kind: 'new'; def: ModuleDefinition }
  | { kind: 'node'; nodeId: string; el: HTMLElement; frameWin: Window }

interface DragState {
  source: DragSource
  pointerId: number
  startX: number
  startY: number
  active: boolean
}

const DRAG_THRESHOLD = 6
/** Pause before edge scrolling starts, so picking up a module near an edge doesn't jump. */
const EDGE_DELAY = 220
const EDGE_MIN_SPEED = 120
const EDGE_MAX_SPEED = 1500
/** Strip along a nested container's edge that still targets its parent. */
const NESTED_EDGE = 10
const GHOST_WIDTH = 230

const INTERACTIVE = 'input, textarea, select, video, audio, iframe, [contenteditable="true"]'

/**
 * Pointer-based drag engine shared by "library → canvas" and "reorder in canvas".
 *
 * Native HTML5 drag-and-drop is avoided on purpose: it drags a full-size bitmap
 * of the module and the browser stops delivering wheel events until the drop.
 * Here a compact card follows the pointer, and the canvas scrolls with the
 * wheel, near the top/bottom edges, and with PageUp / PageDown / Home / End.
 *
 * Coordinates: pointer positions are in the parent viewport; cached module
 * geometry is in iframe document space so scrolling never invalidates it.
 */
export function useCanvasDrag(options: {
  iframe: Ref<HTMLIFrameElement | null>
  ghostEl: Ref<HTMLElement | null>
  ready: Ref<boolean>
  loading: Ref<boolean>
  iconOf: (type: string) => string
  onDrop: (def: ModuleDefinition, target: CanvasDropTarget) => void | Promise<void>
  onMove: (nodeId: string, target: CanvasDropTarget) => void
}) {
  const suppressClick = ref(false)
  const ghostLabel = ref('')
  const ghostIcon = ref('box')
  const ghostImage = ref('')

  let drag: DragState | null = null
  let pointerX = 0
  let pointerY = 0
  let raf = 0
  let lastFrame = 0
  let edgeSince = 0
  let frameRect: DOMRect | null = null
  let slots: CachedSlot[] = []
  let cacheDirty = true
  let currentDrop: InternalDropTarget | null = null
  let highlighted: HTMLElement | null = null
  let indicator: HTMLElement | null = null
  let canvasWin: Window | null = null
  let resizeObserver: ResizeObserver | null = null
  let boundWin: Window | null = null

  function getDoc(): Document | null {
    if (!options.ready.value || options.loading.value) return null
    try {
      return options.iframe.value?.contentDocument || null
    } catch {
      return null
    }
  }

  /* ---------------------------------------------------------------- Geometry */

  function depthOf(el: HTMLElement): number {
    let depth = 0
    for (let p = el.parentElement; p; p = p.parentElement) depth++
    return depth
  }

  function rebuildCache(): void {
    cacheDirty = false
    slots = []
    const doc = getDoc()
    const win = canvasWin
    frameRect = options.iframe.value?.getBoundingClientRect() || null
    if (!doc || !win || !frameRect) return
    const sourceEl = drag?.source.kind === 'node' ? drag.source.el : null

    doc.querySelectorAll<HTMLElement>('[data-lt-slot]').forEach((el) => {
      // A module can't be dropped inside itself, nor inside a shared library block.
      if (sourceEl?.contains(el) || el.closest('.lt-node--saved-block')) return
      const r = el.getBoundingClientRect()
      const isRoot = el.classList.contains('lt-page')
      if (!r.width && !r.height && !isRoot) return
      const children: CachedChild[] = []
      for (const child of Array.from(el.children) as HTMLElement[]) {
        if (!child.classList.contains('lt-node')) continue
        const cr = child.getBoundingClientRect()
        children.push({ el: child, top: cr.top + win.scrollY, bottom: cr.bottom + win.scrollY })
      }
      const inset = isRoot ? 0 : Math.min(NESTED_EDGE, r.height * 0.15)
      slots.push({
        el,
        parentId: el.getAttribute('data-lt-parent-id') || 'root',
        slot: el.getAttribute('data-lt-slot') || 'modules',
        depth: depthOf(el),
        left: r.left + win.scrollX,
        top: r.top + win.scrollY + inset,
        right: r.right + win.scrollX,
        bottom: r.bottom + win.scrollY - inset,
        children,
      })
    })
    slots.sort((a, b) => b.depth - a.depth)
  }

  function markDirty(): void {
    cacheDirty = true
    schedule()
  }

  /** Drawers float above the canvas; the pointer over them is not a drop. */
  function overCanvas(): boolean {
    if (!frameRect) return false
    if (pointerX < frameRect.left || pointerX > frameRect.right || pointerY < frameRect.top || pointerY > frameRect.bottom) {
      return false
    }
    return !!document.elementFromPoint(pointerX, pointerY)?.closest('.lt-ve__stage')
  }

  function labelOf(el: HTMLElement): string {
    return el.getAttribute('data-lt-label') || '模块'
  }

  function hitTest(): InternalDropTarget | null {
    if (!canvasWin || !frameRect || !overCanvas()) return null
    const x = pointerX - frameRect.left + canvasWin.scrollX
    const y = pointerY - frameRect.top + canvasWin.scrollY
    // Anywhere outside a container, even below the last module, means the page itself.
    const match =
      slots.find((s) => x >= s.left && x <= s.right && y >= s.top && y <= s.bottom) ||
      slots.find((s) => s.parentId === 'root' && s.slot === 'modules')
    if (!match) return null

    const kids = match.children
    let index = kids.findIndex((kid) => y < (kid.top + kid.bottom) / 2)
    if (index < 0) index = kids.length

    let top = (match.top + match.bottom) / 2
    let hint = '放到此处'
    if (kids.length) {
      if (index === 0) top = Math.max(4, kids[0].top - 2)
      else if (index === kids.length) top = kids[index - 1].bottom + 2
      else top = (kids[index - 1].bottom + kids[index].top) / 2
      hint = index < kids.length ? `放到「${labelOf(kids[index].el)}」上方` : `放到「${labelOf(kids[index - 1].el)}」下方`
    }
    // Next to a module taller than the screen the real line may be off-screen;
    // keep it at the viewport edge so the target is always visible.
    const viewTop = canvasWin.scrollY + 14
    top = Math.min(Math.max(top, viewTop), viewTop + canvasWin.innerHeight - 28)

    const sourceEl = drag?.source.kind === 'node' ? drag.source.el : null
    const wide = match.right - match.left > 40
    return {
      parentId: match.parentId,
      slot: match.slot,
      index,
      slotEl: match.el,
      left: Math.round((wide ? match.left : 0) + 8),
      top: Math.round(top),
      width: Math.max(24, Math.round((wide ? match.right - match.left : frameRect.width) - 16)),
      hint,
      unchanged: !!sourceEl && (kids[index]?.el === sourceEl || kids[index - 1]?.el === sourceEl),
    }
  }

  /* ------------------------------------------------------------ Drop visuals */

  function showDrop(target: InternalDropTarget | null): void {
    currentDrop = target && !target.unchanged ? target : null
    const slotEl = currentDrop?.slotEl || null
    if (highlighted !== slotEl) {
      highlighted?.classList.remove('lt-drop-target')
      slotEl?.classList.add('lt-drop-target')
      highlighted = slotEl
    }
    const doc = getDoc()
    if (!doc) return
    if (!currentDrop) {
      if (indicator) indicator.style.opacity = '0'
      return
    }
    if (!indicator || !indicator.isConnected) {
      indicator = doc.createElement('div')
      indicator.className = 'lt-drop-indicator'
      const tag = doc.createElement('span')
      tag.className = 'lt-drop-indicator__tag'
      indicator.appendChild(tag)
      doc.body.appendChild(indicator)
    }
    const tag = indicator.firstElementChild as HTMLElement
    if (tag.textContent !== currentDrop.hint) tag.textContent = currentDrop.hint
    indicator.style.width = `${currentDrop.width}px`
    indicator.style.transform = `translate3d(${currentDrop.left}px, ${currentDrop.top}px, 0)`
    indicator.style.opacity = '1'
  }

  function moveGhost(): void {
    if (!options.ghostEl.value) return
    const x = Math.max(8, Math.min(pointerX + 14, window.innerWidth - GHOST_WIDTH - 8))
    const y = Math.max(8, Math.min(pointerY + 14, window.innerHeight - 60))
    options.ghostEl.value.style.transform = `translate3d(${x}px, ${y}px, 0)`
  }

  /* --------------------------------------------------------------- Scrolling */

  /** Pixels per second, signed; 0 when the pointer is away from both edges. */
  function edgeSpeed(): number {
    if (!frameRect || pointerX < frameRect.left || pointerX > frameRect.right) return 0
    const inside = pointerY >= frameRect.top && pointerY <= frameRect.bottom
    if (inside && !overCanvas()) return 0
    const zone = Math.min(110, frameRect.height * 0.18)
    const up = zone - (pointerY - frameRect.top)
    const down = zone - (frameRect.bottom - pointerY)
    const depth = Math.min(1, Math.max(up, down) / zone)
    if (depth <= 0) return 0
    return (up > down ? -1 : 1) * (EDGE_MIN_SPEED + depth * depth * (EDGE_MAX_SPEED - EDGE_MIN_SPEED))
  }

  function scrollCanvas(top: number, behavior: ScrollBehavior = 'instant'): void {
    canvasWin?.scrollBy({ top, behavior })
  }

  function onParentWheel(event: WheelEvent): void {
    if (!drag?.active || event.ctrlKey || !frameRect) return
    // Let the library panel keep its own scrolling while the pointer is over it.
    if (drag.source.kind === 'new' && !overCanvas()) return
    event.preventDefault()
    const unit = event.deltaMode === 1 ? 32 : event.deltaMode === 2 ? frameRect.height : 1
    scrollCanvas(event.deltaY * unit)
  }

  function onKeydown(event: KeyboardEvent): void {
    if (!drag) return
    if (event.key === 'Escape') {
      event.preventDefault()
      event.stopPropagation()
      swallowClick()
      cleanup()
      return
    }
    if (!drag.active || !canvasWin) return
    // Editor shortcuts must not change the page in the middle of a drag.
    event.preventDefault()
    event.stopPropagation()
    const page = canvasWin.innerHeight * 0.85
    if (event.key === 'PageDown') scrollCanvas(page, 'smooth')
    else if (event.key === 'PageUp') scrollCanvas(-page, 'smooth')
    else if (event.key === 'ArrowDown') scrollCanvas(90)
    else if (event.key === 'ArrowUp') scrollCanvas(-90)
    else if (event.key === 'Home') canvasWin.scrollTo({ top: 0, behavior: 'smooth' })
    else if (event.key === 'End') canvasWin.scrollTo({ top: canvasWin.document.documentElement.scrollHeight, behavior: 'smooth' })
  }

  /* -------------------------------------------------------------- Frame loop */

  function runFrame(now: number): void {
    raf = 0
    if (!drag?.active || !canvasWin) return
    const source = drag.source
    if (source.kind === 'node' && !source.el.isConnected) {
      // A finished preview request replaced the module's DOM mid-drag.
      const fresh = getDoc()?.querySelector<HTMLElement>(`.lt-node[data-lt-id="${CSS.escape(source.nodeId)}"]`)
      if (!fresh) {
        cleanup()
        return
      }
      source.el = fresh
      fresh.classList.add('lt-drag-source')
      cacheDirty = true
    }
    if (cacheDirty || !frameRect) rebuildCache()
    moveGhost()

    const speed = edgeSpeed()
    if (speed) {
      if (!edgeSince) edgeSince = now
      if (now - edgeSince > EDGE_DELAY) {
        scrollCanvas((speed * Math.min(40, now - lastFrame)) / 1000)
      }
    } else {
      edgeSince = 0
    }
    lastFrame = now
    showDrop(hitTest())
    if (speed) schedule()
  }

  function schedule(): void {
    if (!raf && drag?.active) raf = window.requestAnimationFrame(runFrame)
  }

  /* ---------------------------------------------------------------- Lifecycle */

  function activate(state: DragState): void {
    const doc = getDoc()
    state.active = true
    canvasWin = options.iframe.value?.contentWindow || null
    const source = state.source
    if (source.kind === 'new') {
      ghostLabel.value = source.def.label
      ghostIcon.value = source.def.icon || 'box'
      ghostImage.value = ''
    } else {
      const img = source.el.querySelector('img')
      ghostLabel.value = labelOf(source.el)
      ghostIcon.value = options.iconOf(source.el.getAttribute('data-lt-type') || '')
      ghostImage.value = img?.complete && img.naturalWidth ? img.currentSrc || img.src : ''
      source.el.classList.add('lt-drag-source')
      try {
        // Keeps events coming while the pointer is over the toolbar or outside the window.
        source.frameWin.document.documentElement.setPointerCapture(state.pointerId)
      } catch {
        // The pointer was released in the meantime; pointerup ends the drag.
      }
      source.frameWin.getSelection()?.removeAllRanges()
    }
    document.body.classList.add('lt-dragging-module', `lt-dragging-module--${source.kind}`)
    if (options.ghostEl.value) options.ghostEl.value.style.display = 'flex'
    void nextTick(moveGhost)

    if (doc && canvasWin) {
      doc.body.classList.add('lt-is-sorting')
      canvasWin.addEventListener('scroll', schedule, { passive: true })
      canvasWin.addEventListener('resize', markDirty, { passive: true })
      // Lazy images change module heights while scrolling through the page.
      resizeObserver = new ResizeObserver(markDirty)
      resizeObserver.observe(doc.body)
    }
    window.addEventListener('resize', markDirty, { passive: true })
    window.addEventListener('wheel', onParentWheel, { passive: false })
    lastFrame = performance.now()
    edgeSince = 0
    cacheDirty = true
  }

  function moveTo(event: PointerEvent, x: number, y: number): void {
    if (!drag || event.pointerId !== drag.pointerId) return
    pointerX = x
    pointerY = y
    if (!drag.active) {
      if (Math.hypot(x - drag.startX, y - drag.startY) < DRAG_THRESHOLD) return
      activate(drag)
    }
    event.preventDefault()
    schedule()
  }

  function onParentMove(event: PointerEvent): void {
    moveTo(event, event.clientX, event.clientY)
  }

  function onFrameMove(event: PointerEvent): void {
    const rect = options.iframe.value?.getBoundingClientRect()
    if (rect) moveTo(event, event.clientX + rect.left, event.clientY + rect.top)
  }

  /** Releasing a drag also fires a click, which would select or add a module. */
  function swallowClick(): void {
    if (!drag?.active) return
    if (drag.source.kind === 'new') {
      suppressClick.value = true
      window.setTimeout(() => (suppressClick.value = false), 80)
      return
    }
    const win = drag.source.frameWin
    const stop = (event: Event): void => {
      event.preventDefault()
      event.stopImmediatePropagation()
    }
    win.addEventListener('click', stop, true)
    window.setTimeout(() => win.removeEventListener('click', stop, true), 80)
  }

  function onPointerUp(event: PointerEvent): void {
    if (!drag || event.pointerId !== drag.pointerId) return
    const { source, active } = drag
    if (active) {
      // Resolve against the final position rather than the last painted frame.
      if (cacheDirty) rebuildCache()
      showDrop(hitTest())
    }
    const drop = currentDrop
    swallowClick()
    cleanup()
    if (!active || !drop) return
    const target = { parentId: drop.parentId, slot: drop.slot, index: drop.index }
    if (source.kind === 'new') void options.onDrop(source.def, target)
    else options.onMove(source.nodeId, target)
  }

  function onPointerCancel(event: PointerEvent): void {
    if (event.pointerId === drag?.pointerId) cleanup()
  }

  function begin(event: PointerEvent, source: DragSource, x: number, y: number): void {
    drag = { source, pointerId: event.pointerId, startX: x, startY: y, active: false }
    pointerX = x
    pointerY = y
    const win = source.kind === 'node' ? source.frameWin : window
    win.addEventListener('pointermove', source.kind === 'node' ? onFrameMove : onParentMove, { passive: false })
    win.addEventListener('pointerup', onPointerUp)
    win.addEventListener('pointercancel', onPointerCancel)
    window.addEventListener('keydown', onKeydown, true)
    if (win !== window) win.addEventListener('keydown', onKeydown, true)
  }

  function cleanup(): void {
    if (raf) window.cancelAnimationFrame(raf)
    raf = 0
    const wins = new Set<Window>([window])
    if (drag?.source.kind === 'node') {
      const { el, frameWin } = drag.source
      wins.add(frameWin)
      el.classList.remove('lt-drag-source')
      const root = frameWin.document?.documentElement
      if (root?.hasPointerCapture?.(drag.pointerId)) root.releasePointerCapture(drag.pointerId)
    }
    for (const win of wins) {
      win.removeEventListener('pointermove', onFrameMove)
      win.removeEventListener('pointermove', onParentMove)
      win.removeEventListener('pointerup', onPointerUp)
      win.removeEventListener('pointercancel', onPointerCancel)
      win.removeEventListener('keydown', onKeydown, true)
    }
    window.removeEventListener('resize', markDirty)
    window.removeEventListener('wheel', onParentWheel)
    canvasWin?.removeEventListener('scroll', schedule)
    canvasWin?.removeEventListener('resize', markDirty)
    resizeObserver?.disconnect()
    resizeObserver = null

    highlighted?.classList.remove('lt-drop-target')
    highlighted = null
    indicator?.remove()
    indicator = null
    getDoc()?.body.classList.remove('lt-is-sorting')
    if (options.ghostEl.value) options.ghostEl.value.style.display = 'none'
    document.body.classList.remove('lt-dragging-module', 'lt-dragging-module--new', 'lt-dragging-module--node')
    drag = null
    canvasWin = null
    currentDrop = null
    slots = []
    frameRect = null
    cacheDirty = true
  }

  /* ----------------------------------------------------------------- Sources */

  function startDrag(event: PointerEvent, def: ModuleDefinition): void {
    if (event.button !== 0 || drag) return
    begin(event, { kind: 'new', def }, event.clientX, event.clientY)
  }

  function isEditing(): boolean {
    const doc = getDoc()
    return !!doc && !doc.body.classList.contains('lt-clean-preview')
  }

  /** Press-and-drag anywhere on a module (mouse), or on its handle (any pointer). */
  function onCanvasPointerDown(event: PointerEvent): void {
    if (event.button !== 0 || !event.isPrimary || drag || !isEditing()) return
    const target = event.target as HTMLElement | null
    const el = target?.closest?.<HTMLElement>('.lt-node[data-lt-id]')
    const rect = options.iframe.value?.getBoundingClientRect()
    if (!target || !el || !rect || !boundWin) return
    const onHandle = !!target.closest('.lt-node-drag-handle')
    if (!onHandle) {
      if (event.pointerType !== 'mouse') return
      if (target.closest(`${INTERACTIVE}, .lt-node-popconfirm`)) return
      if (target.closest('.lt-node-toolbar') && !target.closest('.lt-node-toolbar__badge')) return
    }
    // Otherwise a carousel would swipe along with the module being dragged.
    event.stopPropagation()
    begin(
      event,
      { kind: 'node', nodeId: el.getAttribute('data-lt-id') || '', el, frameWin: boundWin },
      event.clientX + rect.left,
      event.clientY + rect.top,
    )
  }

  /** Images and links would otherwise start the browser's own full-size drag. */
  function onNativeDragStart(event: Event): void {
    if (isEditing()) event.preventDefault()
  }

  function unbindCanvas(): void {
    boundWin?.removeEventListener('pointerdown', onCanvasPointerDown, true)
    boundWin?.removeEventListener('dragstart', onNativeDragStart, true)
    boundWin = null
  }

  watch(options.ready, (ready) => {
    unbindCanvas()
    if (!ready) return
    boundWin = options.iframe.value?.contentWindow || null
    boundWin?.addEventListener('pointerdown', onCanvasPointerDown, true)
    boundWin?.addEventListener('dragstart', onNativeDragStart, true)
  })

  onBeforeUnmount(() => {
    cleanup()
    unbindCanvas()
  })

  return { ghostLabel, ghostIcon, ghostImage, suppressClick, startDrag, cleanup }
}
