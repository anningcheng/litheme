(() => {
  const observer=new IntersectionObserver(entries=>{
    for(const entry of entries){
      if(!entry.isIntersecting)continue
      document.querySelectorAll('.lt-anchors').forEach(nav=>{
        const links=Array.from(nav.querySelectorAll('a'))
        const active=links.find(a=>a.hash==='#'+entry.target.id)
        if(!active)return
        links.forEach(a=>a.removeAttribute('aria-current'))
        active.setAttribute('aria-current','location')
      })
    }
  },{rootMargin:'-10% 0px -45% 0px'})
  function init(){
    observer.disconnect()
    document.querySelectorAll('.lt-anchors a').forEach(a=>{
      const target=document.getElementById(a.hash.slice(1))
      if(target)observer.observe(target)
    })
  }
  init()
  document.addEventListener('lt:mount',init)
})()
