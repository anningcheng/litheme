;(() => {
  const timers = new Map<HTMLElement, number>()
  function init(root: ParentNode) {
    root.querySelectorAll<HTMLElement>('.lt-countdown').forEach((el) => {
      if (timers.has(el)) return
      function tick() {
        const secs = Math.ceil(Number(el.dataset.end) - Date.now() / 1000)
        if (secs <= 0 || !el.isConnected) {
          clearInterval(timers.get(el))
          timers.delete(el)
          if (el.dataset.hide === '1') el.closest<HTMLElement>('.lt-node')!.hidden = true
          else el.textContent = el.dataset.done || ''
          return
        }
        const digits = [Math.floor(secs / 3600) % 24, Math.floor(secs / 60) % 60, secs % 60].map((x) =>
          String(x).padStart(2, '0'),
        )
        el.textContent = Math.floor(secs / 86400) + ' 天 ' + digits.join(' : ')
      }
      timers.set(el, setInterval(tick, 1000))
      tick()
    })
  }
  init(document)
  document.addEventListener('lt:mount', (e) => init(e.detail.root))
})()
