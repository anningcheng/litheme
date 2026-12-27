const notices = new WeakMap<HTMLElement, () => void>()

function initNotices(root: ParentNode) {
  root.querySelectorAll<HTMLElement>('.lt-notice:not([hidden])').forEach((notice) => {
    if (notices.has(notice)) return
    const controls = notice.querySelector<HTMLElement>('.lt-notice-tools')
    if (!controls) return
    controls.hidden = false
    const list = notice.querySelector<HTMLElement>('.lt-notice-list')!
    const items = Array.from(list.children)
    if (items.length < 2) return

    const index = controls.querySelector<HTMLElement>('[data-notice-index]')!
    const pause = controls.querySelector<HTMLButtonElement>('[data-notice-pause]')
    const interval = Number(notice.dataset.interval) * 1000
    const motion = matchMedia('(prefers-reduced-motion: reduce)')
    const controller = new AbortController()
    const options = { signal: controller.signal }
    let timer: number | undefined
    let current = 0
    let paused = false

    function show(step: number) {
      current = (current + step + items.length) % items.length
      items.forEach((item, i) => item.setAttribute('aria-hidden', String(i !== current)))
      index.textContent = String(current + 1)
    }
    function schedule() {
      clearInterval(timer)
      const rotate = pause && !motion.matches && !paused && !document.hidden && !notice.matches(':hover, :focus-within')
      if (pause) pause.hidden = motion.matches
      list.setAttribute('aria-live', rotate ? 'off' : 'polite')
      if (rotate) timer = window.setInterval(() => show(1), interval)
    }
    controls.addEventListener('click', (event) => {
      if (!(event.target instanceof Element)) return
      const button = event.target.closest('button')
      if (button?.dataset.noticeStep) show(Number(button.dataset.noticeStep))
      if (pause && button === pause) {
        paused = !paused
        pause.classList.toggle('is-paused', paused)
        pause.setAttribute('aria-label', paused ? '继续轮换' : '暂停轮换')
        schedule()
      }
    }, options)
    if (pause) {
      for (const event of ['mouseenter', 'mouseleave', 'focusin', 'focusout']) {
        notice.addEventListener(event, schedule, options)
      }
      document.addEventListener('visibilitychange', schedule, options)
      motion.addEventListener('change', schedule, options)
    }
    notices.set(notice, () => {
      controller.abort()
      clearInterval(timer)
      notices.delete(notice)
    })
    show(0)
    schedule()
  })
}

initNotices(document)
document.addEventListener('lt:mount', (e) => initNotices(e.detail.root))
document.addEventListener('lt:unmount', (e) => {
  e.detail.root.querySelectorAll<HTMLElement>('.lt-notice').forEach((el) => notices.get(el)?.())
})
document.addEventListener('click', (e) => {
  if (!(e.target instanceof Element)) return
  const banner = e.target.closest('[data-lt-dismiss]')?.closest<HTMLElement>('.lt-alert, .lt-notice')
  if (banner) {
    notices.get(banner)?.()
    banner.hidden = true
  }
})

document.addEventListener('click', (e) => {
  if (!(e.target instanceof Element)) return
  const btn = e.target.closest<HTMLButtonElement>('.lt-pricing button[data-period]')
  if (!btn) return
  const pricing = btn.closest('.lt-pricing')!
  pricing.querySelectorAll('[data-period]').forEach((b) => b.setAttribute('aria-pressed', String(b === btn)))
  pricing
    .querySelectorAll<HTMLElement>('[data-cost]')
    .forEach((el) => (el.hidden = el.dataset.cost !== btn.dataset.period))
})
