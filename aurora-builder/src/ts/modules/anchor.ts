type Anchor = { link: HTMLAnchorElement; target: HTMLElement | null }
let groups: { nav: HTMLElement; anchors: Anchor[]; preview: boolean }[] = []
let frame = 0

function update() {
  frame = 0
  const atEnd = scrollY > 0 && scrollY + innerHeight >= document.documentElement.scrollHeight - 1
  let floating = false
  for (const { nav, anchors, preview } of groups) {
    let current: HTMLAnchorElement | undefined
    let nearest = -Infinity
    let visible = false
    for (const { link, target } of anchors) {
      const rect = target?.getClientRects()[0]
      if (!preview && link.hidden !== !rect) link.hidden = !rect
      if (!rect || !target) continue
      visible = true
      // Builder anchors are one-pixel markers. Compare their actual landing positions
      // so jumping over a marker or scrolling back up still selects the right section.
      const margin = parseFloat(getComputedStyle(target).scrollMarginTop)
      if ((atEnd || rect.top <= margin + 1) && rect.top > nearest) {
        nearest = rect.top
        current = link
      }
    }
    if (!preview && nav.hidden !== !visible) nav.hidden = !visible
    if (nav.classList.contains('lt-anchors-dots') && !preview) {
      const useSide = !floating && visible && !!nav.getClientRects().length
      nav.classList.toggle('lt-floating', useSide)
      if (useSide) floating = true
    }
    const previous = nav.querySelector('[aria-current]')
    if (previous === (current ?? null)) continue
    previous?.removeAttribute('aria-current')
    if (!current) continue
    current.setAttribute('aria-current', 'location')
    // Scroll only the navigation itself, never the page.
    if (nav.scrollWidth > nav.clientWidth) {
      nav.scrollLeft = current.offsetLeft - (nav.clientWidth - current.offsetWidth) / 2
    }
    if (nav.scrollHeight > nav.clientHeight) {
      nav.scrollTop = current.offsetTop - (nav.clientHeight - current.offsetHeight) / 2
    }
  }
}

function schedule() {
  if (groups.length && !frame) frame = requestAnimationFrame(update)
}

const observer = new ResizeObserver(schedule)
function init() {
  observer.disconnect()
  groups = Array.from(document.querySelectorAll<HTMLElement>('.lt-anchors'), (nav) => {
    const anchors = Array.from(nav.querySelectorAll('a'), (link) => {
      const target = document.getElementById(link.hash.slice(1))
      if (target) observer.observe(target)
      return { link, target }
    })
    return { nav, anchors, preview: !!nav.closest('[data-lt-id]') }
  })
  if (groups.length) observer.observe(document.body)
  schedule()
}

function expand(toggle: Element, open: boolean) {
  toggle.setAttribute('aria-expanded', String(open))
  toggle.setAttribute('aria-label', open ? '收起导航文字' : '展开导航文字')
}
document.addEventListener('click', (e) => {
  if (!(e.target instanceof Element)) return
  const toggle = e.target.closest('.lt-anchor-toggle')
  if (toggle) expand(toggle, toggle.getAttribute('aria-expanded') !== 'true')
})
document.addEventListener('keydown', (e) => {
  if (e.key !== 'Escape' || !(e.target instanceof Element)) return
  const toggle = e.target.closest('.lt-floating')?.querySelector<HTMLButtonElement>('.lt-anchor-toggle')
  if (!toggle?.getClientRects().length) return
  expand(toggle, false)
  toggle.focus()
})
addEventListener('scroll', schedule, { passive: true })
addEventListener('resize', schedule)
document.addEventListener('lt:mount', init)
document.addEventListener('lt:unmount', () => queueMicrotask(init))
init()
