;(() => {
  if (matchMedia('(prefers-reduced-motion:reduce)').matches) return
  const active = new WeakSet()
  function init(root: ParentNode) {
    root.querySelectorAll<HTMLElement>('.lt-typewriter [data-words]').forEach((el) => {
      const lines = (JSON.parse(el.dataset.words!) as string[]).map((s) => Array.from(s))
      if (!lines.length || active.has(el)) return
      active.add(el)
      let i = 0,
        n = 0
      function next() {
        if (!el.isConnected) return
        el.textContent = lines[i].slice(0, ++n).join('')
        if (n < lines[i].length) return setTimeout(next, Number(el.dataset.speed))
        i = (i + 1) % lines.length
        n = 0
        if (i || el.dataset.loop === '1') setTimeout(next, Number(el.dataset.pause) * 1000)
      }
      next()
    })
  }
  init(document)
  document.addEventListener('lt:mount', (e) => init(e.detail.root))
})()
