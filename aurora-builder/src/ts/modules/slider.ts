;(() => {
  const instances = new WeakMap<Element, import('swiper').default>()
  async function init(root: ParentNode) {
    const sliders = root.querySelectorAll<HTMLElement>('.lt-swiper')
    if (!sliders.length) return
    const { attach } = await import('../slider')
    sliders.forEach((el) => {
      if (el.isConnected && !instances.has(el)) instances.set(el, attach(el))
    })
  }
  document.addEventListener('lt:mount', (e) => init(e.detail.root))
  document.addEventListener('lt:unmount', (e) =>
    e.detail.root.querySelectorAll('.lt-swiper').forEach((el) => {
      instances.get(el)?.destroy()
      instances.delete(el)
    }),
  )
  init(document)
})()
