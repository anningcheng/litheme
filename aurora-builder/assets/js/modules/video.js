(() => {
  const players = new WeakMap()
  const visible = new IntersectionObserver(entries=>entries.forEach(async ({target,isIntersecting})=>{
    if(!isIntersecting)return
    visible.unobserve(target)
    const url=target.dataset.ltHls
    if(target.canPlayType('application/vnd.apple.mpegurl')) { target.src=url;return }
    const {default:Hls}=await import(window.LithemeFront.assets+'vendor/hls.light.min.mjs')
    if(!target.isConnected || !Hls.isSupported())return
    const player=new Hls()
    players.set(target,player)
    player.loadSource(url)
    player.attachMedia(target)
  }))
  function init(root) { root.querySelectorAll('[data-lt-hls]').forEach(el=>{if(!players.has(el)&&!el.src)visible.observe(el)}) }
  document.addEventListener('lt:mount',e=>init(e.target))
  document.addEventListener('lt:unmount',e=>e.target.querySelectorAll('[data-lt-hls]').forEach(el=>{
    visible.unobserve(el)
    players.get(el)?.destroy()
  }))
  document.addEventListener('click',e=>{
    const btn=e.target.closest('[data-lt-play]')
    if (!btn)return
    const frame=document.createElement('iframe')
    frame.title=btn.querySelector('img').alt
    frame.src=btn.dataset.ltPlay
    frame.allowFullscreen=true
    btn.replaceWith(frame)
  })
  init(document)
})()
