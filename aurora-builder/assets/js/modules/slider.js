(() => {
  const instances = new WeakMap()
  async function init(root) {
    const { attach } = await import(window.LithemeFront.slider)
    root.querySelectorAll('.lt-swiper').forEach(el=>{
      if (el.isConnected && !instances.has(el)) instances.set(el,attach(el))
    })
  }
  document.addEventListener('lt:mount',e=>init(e.target))
  document.addEventListener('lt:unmount',e=>e.target.querySelectorAll('.lt-swiper').forEach(el=>instances.get(el)?.destroy()))
  init(document)
})()
