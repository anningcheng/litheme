;(() => {
  // Elements are looked up on use: the page builder replaces the header live.
  const q = <T extends HTMLElement = HTMLElement>(s: string) => document.querySelector<T>(s)
  function nav(open: boolean) {
    q('.navbar-toggle')?.setAttribute('aria-expanded', String(open))
    document.body.classList.toggle('lt-open', open)
  }
  function category(e: Event) {
    if (!(e.target instanceof Element)) return
    const row = e.target.closest?.('.menu-item-style-5 > div > ul > li')
    if (row?.parentElement)
      for (const child of row.parentElement.children) child.classList.toggle('lt-current', child === row)
  }
  document.addEventListener('pointerover', category)
  document.addEventListener('focusin', category)

  function scroll() {
    document.body.classList.toggle('lt-scrolled', scrollY > 24)
    q('.header-fixed .header')?.classList.toggle('lt-solid', scrollY > 24)
  }

  // Items that don't fit move into a "更多" dropdown, so the menu never wraps.
  let menuItems: HTMLElement[] = [],
    menu: HTMLElement | null = null
  function fitMenu() {
    const list = q('.main-menu')
    if (!list?.parentElement) return
    if (list !== menu) {
      menu = list
      menuItems = Array.from(list.children) as HTMLElement[]
    }
    list.replaceChildren(...menuItems)
    if (!matchMedia('(min-width:1025px)').matches) return
    const gap = parseFloat(getComputedStyle(list).columnGap) || 0
    const room = list.parentElement.clientWidth
    const widths = menuItems.map((el) => el.offsetWidth + gap)
    if (widths.reduce((a, b) => a + b, -gap) <= room) return
    const more = document.createElement('li')
    more.className = 'lt-more'
    more.innerHTML = '<a href="#" role="button" aria-haspopup="true">更多</a><ul class="dropdown-menu"></ul>'
    list.append(more)
    let used = more.offsetWidth,
      keep = 0
    while (keep < widths.length && used + widths[keep] <= room) used += widths[keep++]
    more.lastElementChild!.append(...menuItems.slice(keep))
  }

  function qrcode(src: string) {
    const dlg = document.createElement('dialog'),
      image = new Image()
    image.src = src
    image.alt = '二维码'
    dlg.append(image)
    dlg.onclick = () => dlg.close()
    dlg.onclose = () => dlg.remove()
    document.body.append(dlg)
    dlg.showModal()
  }

  // navigator.clipboard only exists on https, so fall back to a selection.
  async function copy(text: string) {
    try {
      await navigator.clipboard.writeText(text)
      return true
    } catch {}
    const field = document.createElement('textarea')
    field.value = text
    field.style.cssText = 'position:fixed;opacity:0'
    // Everything outside an open modal dialog is inert and cannot be selected.
    ;(q('dialog[open]') || document.body).append(field)
    field.select()
    const done = document.execCommand('copy')
    field.remove()
    return done
  }

  async function wechat(url: string) {
    const dlg = document.createElement('dialog')
    dlg.className = 'lt-share-dialog'
    dlg.setAttribute('aria-label', '分享到微信')
    dlg.innerHTML =
      '<button type="button" class="lt-share-close" aria-label="关闭">×</button><h2>分享到微信</h2><div></div><p>用微信扫一扫，打开后点右上角分享</p><button type="button" class="lt-btn">复制链接</button>'
    const button = dlg.querySelector<HTMLButtonElement>('.lt-btn')!
    button.onclick = async () => {
      button.textContent = (await copy(url)) ? '已复制' : '复制失败'
    }
    dlg.addEventListener('click', (e) => {
      if (e.target === dlg || (e.target instanceof Element && e.target.matches('.lt-share-close'))) dlg.close()
    })
    dlg.onclose = () => dlg.remove()
    document.body.append(dlg)
    dlg.showModal()
    try {
      const { svg } = await import('./qrcode')
      dlg.querySelector('div')!.innerHTML = svg(url)
    } catch {
      dlg.querySelector('p')!.textContent = '二维码加载失败，请复制链接后在微信中打开'
    }
  }

  scroll()
  fitMenu()
  document.fonts?.ready.then(fitMenu)
  addEventListener('scroll', scroll, { passive: true })
  let width = innerWidth
  addEventListener('resize', () => {
    if (innerWidth !== width) {
      width = innerWidth
      fitMenu()
    }
  })
  document.addEventListener('lt:chrome', () => {
    menu = null
    scroll()
    fitMenu()
  })

  addEventListener('keydown', (e) => {
    if (e.key === 'Escape') nav(false)
    if (
      e.target instanceof HTMLElement &&
      ['Enter', ' '].includes(e.key) &&
      e.target.matches('[role=button]:not(button)')
    ) {
      e.preventDefault()
      e.target.click()
    }
  })
  addEventListener('click', (e) => {
    if (!(e.target instanceof Element)) return
    const el = e.target.closest<HTMLElement>('a,button,[role=button]')
    if (!e.target.closest('.header')) nav(false)
    // A click on the dialog element itself is a click on its backdrop.
    if (e.target instanceof HTMLDialogElement && e.target.matches('.lt-search')) {
      const r = e.target.getBoundingClientRect()
      if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom)
        e.target.close()
    }
    if (!el) return
    if (el.matches('.navbar-toggle')) nav(el.getAttribute('aria-expanded') !== 'true')
    if (el.matches('.search-icon')) {
      nav(false)
      q<HTMLDialogElement>('dialog.lt-search')?.showModal()
      q<HTMLInputElement>('dialog.lt-search input')?.select()
    }
    if (el.matches('.lt-search__close')) el.closest('dialog')?.close()
    if (el.matches('.lt-more > a')) e.preventDefault()
    if (el.closest('.main-menu')) nav(false)
    if (el.matches('.top-news-close')) el.closest('.top-news')?.remove()
    if (el.matches('.lt-top')) window.scrollTo({ top: 0, behavior: 'smooth' })
    if (el.matches('.lt-share')) {
      if (navigator.share) navigator.share({ title: document.title, url: location.href }).catch(() => {})
      else copy(location.href).then((done) => alert(done ? '已复制页面链接' : '复制失败，请从地址栏复制链接'))
    }
    if (el.matches('.lt-share-wechat')) wechat(el.dataset.url!)
    if (el.matches('.lt-footer-bar-qrcode')) {
      e.preventDefault()
      qrcode((el as HTMLAnchorElement).href)
    }
    if (el.matches('.lt-footer-bar-copy,.lt-footer-bar-text')) {
      e.preventDefault()
      if (el.matches('.lt-footer-bar-copy'))
        copy(el.dataset.text!).then((done) => alert(done ? '已复制' : el.dataset.text!))
      else alert(el.dataset.text!)
    }
  })
  const observer = new IntersectionObserver((entries) =>
    entries.forEach(({ target, isIntersecting }) => {
      if (!isIntersecting) return
      target.classList.add('lt-enter')
      observer.unobserve(target)
    }),
  )
  function init() {
    document.querySelectorAll('[data-lt-animate]:not(.lt-enter)').forEach((el) => observer.observe(el))
  }
  init()
  document.addEventListener('lt:mount', init)
})()
