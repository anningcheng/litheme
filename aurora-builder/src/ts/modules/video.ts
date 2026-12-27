;(() => {
  const players = new WeakMap<Element, import('hls.js').default>()
  const visible = new IntersectionObserver((entries) =>
    entries.forEach(async ({ target, isIntersecting }) => {
      if (!isIntersecting) return
      visible.unobserve(target)
      if (!(target instanceof HTMLVideoElement)) return
      const url = target.dataset.ltHls!
      if (target.canPlayType('application/vnd.apple.mpegurl')) {
        target.src = url
        return
      }
      const { default: Hls }: typeof import('hls.js') = await import(
        window.LithemeFront.assets + 'vendor/hls.light.min.mjs'
      )
      if (!target.isConnected || !Hls.isSupported()) return
      const player = new Hls()
      players.set(target, player)
      player.loadSource(url)
      player.attachMedia(target)
    }),
  )
  function init(root: ParentNode) {
    root.querySelectorAll<HTMLVideoElement>('[data-lt-hls]').forEach((el) => {
      if (!players.has(el) && !el.src) visible.observe(el)
    })
  }
  document.addEventListener('lt:mount', (e) => init(e.detail.root))
  document.addEventListener('lt:unmount', (e) =>
    e.detail.root.querySelectorAll('[data-lt-hls]').forEach((el) => {
      visible.unobserve(el)
      players.get(el)?.destroy()
    }),
  )
  document.addEventListener('click', (e) => {
    if (!(e.target instanceof Element)) return
    const btn = e.target.closest<HTMLElement>('[data-lt-play]')
    if (!btn) return
    const frame = document.createElement('iframe')
    frame.title = btn.querySelector('img')?.alt || ''
    frame.src = btn.dataset.ltPlay!
    frame.allowFullscreen = true
    btn.replaceWith(frame)
  })
  init(document)
})()
