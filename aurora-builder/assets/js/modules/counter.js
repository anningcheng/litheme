(() => {
  if(matchMedia('(prefers-reduced-motion:reduce)').matches)return
  const observer=new IntersectionObserver(entries=>entries.forEach(({isIntersecting,target})=>{
    if(!isIntersecting) return
    observer.unobserve(target)
    const end=Number(target.dataset.ltCount), start=performance.now()
    function frame(now) {
      const t=Math.min(1,Math.max(0,(now-start)/1150))
      target.textContent=String(Math.round(end*(1-(1-t)**3)*100)/100)
      if(t<1 && target.isConnected) requestAnimationFrame(frame)
    }
    requestAnimationFrame(frame)
  }))
  function init(root) {root.querySelectorAll('[data-lt-count]').forEach(el=>observer.observe(el))}
  init(document)
  document.addEventListener('lt:mount',e=>init(e.target))
  document.addEventListener('lt:unmount',e=>e.target.querySelectorAll('[data-lt-count]').forEach(el=>observer.unobserve(el)))
})()
