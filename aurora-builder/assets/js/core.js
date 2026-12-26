(() => {
  // Elements are looked up on use: the page builder replaces the header live.
  const q = s => document.querySelector(s)
  function nav(open) {
    q('.navbar-toggle')?.setAttribute('aria-expanded',String(open))
    document.body.classList.toggle('lt-open',open)
  }
  function category(e) {
    const row=e.target.closest?.('.menu-item-style-5 > div > ul > li')
    if(row)for(const child of row.parentNode.children) child.classList.toggle('lt-current',child===row)
  }
  document.addEventListener('pointerover',category)
  document.addEventListener('focusin',category)

  function scroll() {
    document.body.classList.toggle('lt-scrolled',scrollY > 24)
    q('.header-fixed .header')?.classList.toggle('lt-solid',scrollY > 24)
  }

  // Items that don't fit move into a "更多" dropdown, so the menu never wraps.
  let menuItems = [], menu
  function fitMenu() {
    const list = q('.main-menu')
    if (!list) return
    if (list !== menu) { menu = list; menuItems = [...list.children] }
    list.replaceChildren(...menuItems)
    if (!matchMedia('(min-width:1025px)').matches) return
    const gap = parseFloat(getComputedStyle(list).columnGap) || 0
    const room = list.parentElement.clientWidth
    const widths = menuItems.map(el => el.offsetWidth + gap)
    if (widths.reduce((a,b) => a+b, -gap) <= room) return
    const more = document.createElement('li')
    more.className = 'lt-more'
    more.innerHTML = '<a href="#" role="button" aria-haspopup="true">更多</a><ul class="dropdown-menu"></ul>'
    list.append(more)
    let used = more.offsetWidth, keep = 0
    while (keep < widths.length && used + widths[keep] <= room) used += widths[keep++]
    more.lastChild.append(...menuItems.slice(keep))
  }

  function qrcode(src) {
    const dlg=document.createElement('dialog'), image=new Image()
    image.src=src
    image.alt='二维码'
    dlg.append(image)
    dlg.onclick=()=>dlg.close()
    dlg.onclose=()=>dlg.remove()
    document.body.append(dlg)
    dlg.showModal()
  }

  scroll()
  fitMenu()
  document.fonts?.ready.then(fitMenu)
  addEventListener('scroll',scroll,{passive:true})
  let width = innerWidth
  addEventListener('resize',() => { if (innerWidth !== width) { width = innerWidth; fitMenu() } })
  document.addEventListener('lt:chrome',() => { menu = null; scroll(); fitMenu() })

  addEventListener('keydown',e => {
    if (e.key === 'Escape') nav(false)
    if (['Enter',' '].includes(e.key) && e.target.matches('[role=button]:not(button)')) {
      e.preventDefault(); e.target.click()
    }
  })
  addEventListener('click',e => {
    const el = e.target.closest('a,button,[role=button]')
    if (!e.target.closest('.header')) nav(false)
    // A click on the dialog element itself is a click on its backdrop.
    if (e.target.matches('.lt-search')) {
      const r = e.target.getBoundingClientRect()
      if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) e.target.close()
    }
    if (!el) return
    if (el.matches('.navbar-toggle')) nav(el.getAttribute('aria-expanded') !== 'true')
    if (el.matches('.search-icon')) { nav(false); q('.lt-search')?.showModal(); q('.lt-search input')?.select() }
    if (el.matches('.lt-search__close')) el.closest('dialog').close()
    if (el.matches('.lt-more > a')) e.preventDefault()
    if (el.closest('.main-menu')) nav(false)
    if (el.matches('.top-news-close')) el.closest('.top-news').remove()
    if (el.matches('.lt-top')) window.scrollTo({top:0,behavior:'smooth'})
    if (el.matches('.lt-share')) {
      if (navigator.share) navigator.share({title:document.title,url:location.href}).catch(()=>{})
      else navigator.clipboard?.writeText(location.href).then(()=>alert('已复制页面链接'))
    }
    if (el.matches('.lt-footer-bar-qrcode')) { e.preventDefault(); qrcode(el.href) }
    if (el.matches('.lt-footer-bar-copy,.lt-footer-bar-text')) {
      e.preventDefault()
      if (el.matches('.lt-footer-bar-copy')) navigator.clipboard?.writeText(el.dataset.text)
      else alert(el.dataset.text)
    }
  })
  const observer = new IntersectionObserver(entries => entries.forEach(({target,isIntersecting}) => {
    if (!isIntersecting) return
    target.classList.add('lt-enter')
    observer.unobserve(target)
  }))
  function init() { document.querySelectorAll('[data-lt-animate]:not(.lt-enter)').forEach(el=>observer.observe(el)) }
  init()
  document.addEventListener('lt:mount',init)
})()
