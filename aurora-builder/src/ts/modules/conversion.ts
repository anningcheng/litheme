/**
 * Conversion & Landing interactive runtime:
 *  - PopupModal triggers (button / delay / scroll / exit-intent + 24h cap)
 *  - StickyShowcase scroll-linked step switcher
 *  - Sticky CTA Bar reveal on scroll
 *  - Viewport scroll-reveal for [data-lt-animate]
 */

const isPreview = () => document.body.classList.contains('lt-preview-mode')
const reducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches

function initPopups(root: ParentNode): void {
  root.querySelectorAll<HTMLElement>('[data-lt-popup]').forEach((wrap) => {
    if (wrap.dataset.ltBound === '1') return
    wrap.dataset.ltBound = '1'
    const id = wrap.dataset.ltPopup || ''
    const dialog = id ? (document.getElementById(id) as HTMLDialogElement | null) : null
    if (!dialog) return

    const openDialog = (auto = false) => {
      if (dialog.open) return
      if (auto && wrap.dataset.once === '1') {
        try {
          const key = `lt:popup:${id}`
          const last = Number(localStorage.getItem(key) || '0')
          if (Date.now() - last < 86_400_000) return
          localStorage.setItem(key, String(Date.now()))
        } catch {}
      }
      if (typeof dialog.showModal === 'function') dialog.showModal()
      else dialog.setAttribute('open', '')
    }

    wrap.querySelectorAll<HTMLElement>('[data-lt-popup-open]').forEach((btn) => {
      btn.addEventListener('click', () => openDialog(false))
    })
    dialog.querySelectorAll<HTMLElement>('[data-lt-popup-close]').forEach((btn) => {
      btn.addEventListener('click', () => dialog.close())
    })
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) dialog.close()
    })

    if (isPreview()) return

    const trigger = wrap.dataset.trigger || 'button'
    if (trigger === 'delay') {
      const sec = Math.max(1, Number(wrap.dataset.delay || '5'))
      window.setTimeout(() => openDialog(true), sec * 1000)
    } else if (trigger === 'scroll') {
      const targetPct = Math.max(10, Math.min(95, Number(wrap.dataset.scroll || '45')))
      const onScroll = () => {
        const doc = document.documentElement
        const scrollable = Math.max(1, doc.scrollHeight - window.innerHeight)
        const pct = (window.scrollY / scrollable) * 100
        if (pct >= targetPct) {
          window.removeEventListener('scroll', onScroll)
          openDialog(true)
        }
      }
      window.addEventListener('scroll', onScroll, { passive: true })
    } else if (trigger === 'exit') {
      const onLeave = (e: MouseEvent) => {
        if (e.clientY <= 4) {
          document.removeEventListener('mouseout', onLeave)
          openDialog(true)
        }
      }
      document.addEventListener('mouseout', onLeave)
    }
  })
}

function initStickyShowcase(root: ParentNode): void {
  root.querySelectorAll<HTMLElement>('[data-lt-sticky-showcase]').forEach((box) => {
    if (box.dataset.ltBound === '1') return
    box.dataset.ltBound = '1'
    const steps = Array.from(box.querySelectorAll<HTMLElement>('[data-lt-sticky-step]'))
    const frames = Array.from(box.querySelectorAll<HTMLElement>('[data-lt-sticky-frame]'))
    if (!steps.length) return

    const activate = (idx: number) => {
      steps.forEach((s, i) => s.classList.toggle('is-active', i === idx))
      frames.forEach((f, i) => f.classList.toggle('is-active', i === idx))
    }

    steps.forEach((step, idx) => {
      step.addEventListener('click', () => activate(idx))
      step.addEventListener('mouseenter', () => activate(idx))
      step.addEventListener('focus', () => activate(idx))
    })

    if ('IntersectionObserver' in window) {
      const observer = new IntersectionObserver(
        (entries) => {
          for (const entry of entries) {
            if (entry.isIntersecting) {
              const idx = Number((entry.target as HTMLElement).dataset.ltStickyStep || '0')
              activate(idx)
            }
          }
        },
        { rootMargin: '-35% 0px -45% 0px', threshold: 0.1 },
      )
      steps.forEach((s) => observer.observe(s))
    }
  })
}

function initAnimations(root: ParentNode): void {
  const nodes = Array.from(root.querySelectorAll<HTMLElement>('.lt-node[data-lt-animate]'))
  if (!nodes.length) return
  if (isPreview() || reducedMotion() || !('IntersectionObserver' in window)) {
    nodes.forEach((n) => n.classList.add('lt-in-view'))
    return
  }
  const io = new IntersectionObserver(
    (entries) => {
      for (const entry of entries) {
        if (entry.isIntersecting) {
          entry.target.classList.add('lt-in-view')
          io.unobserve(entry.target)
        }
      }
    },
    { threshold: 0.12 },
  )
  nodes.forEach((n) => io.observe(n))
}

function initStickyCta(): void {
  const bar = document.querySelector<HTMLElement>('[data-lt-sticky-cta]')
  if (!bar) return
  if (isPreview()) {
    bar.classList.add('is-visible')
    return
  }
  const update = () => {
    bar.classList.toggle('is-visible', window.scrollY > 360)
  }
  update()
  window.addEventListener('scroll', update, { passive: true })
}

export function mountConversion(root: ParentNode = document): void {
  initPopups(root)
  initStickyShowcase(root)
  initAnimations(root)
}

mountConversion(document)
initStickyCta()
document.addEventListener('lt:mount', (e: Event) => {
  const detail = (e as CustomEvent)?.detail
  if (detail?.root) mountConversion(detail.root)
})
