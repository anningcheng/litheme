const loading = new WeakMap<HTMLElement, AbortController>()

// Reuse the public page's rendering and access rules. Links also work on their own.
document.addEventListener('click', async (event) => {
  if (event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
  if (!(event.target instanceof Element)) return
  const link = event.target.closest<HTMLAnchorElement>('.lt-feed-categories a, .lt-pagination a')
  if (!link || link.origin !== location.origin || link.pathname !== location.pathname) return
  const node = link.closest<HTMLElement>('.lt-node--post-collection, .lt-node--product-showcase')
  if (!node || !node.querySelector(':scope > .lt-feed-head') || node.closest('.lt-preview-mode')) return

  event.preventDefault()
  loading.get(node)?.abort()
  const request = new AbortController()
  loading.set(node, request)
  node.setAttribute('aria-busy', 'true')
  const paginating = !!link.closest('.lt-pagination')
  try {
    const response = await fetch(link.href, { signal: request.signal, mode: 'same-origin' })
    if (!response.ok) throw new Error(String(response.status))
    const html = await response.text()
    if (request.signal.aborted || !node.isConnected) return
    const page = document.createElement('template')
    page.innerHTML = html
    const next = page.content.getElementById(node.id)
    if (!next?.querySelector(':scope > .lt-feed-head')) throw new Error('列表不可用')

    // The footer sprite only contains icons used in the initial query.
    next.querySelectorAll<SVGUseElement>('use[href^="#lt-svg-"]').forEach((use) => {
      const id = use.getAttribute('href')!.slice(1)
      if (document.getElementById(id)) return
      const symbol = page.content.getElementById(id)
      if (symbol instanceof SVGSymbolElement) use.replaceWith(...Array.from(symbol.children, (path) => path.cloneNode(true)))
    })

    document.dispatchEvent(new CustomEvent('lt:unmount', { detail: { root: node } }))
    node.replaceChildren(...next.childNodes)
    document.dispatchEvent(new CustomEvent('lt:mount', { detail: { root: node } }))
    const current = node.querySelector<HTMLElement>('.lt-feed-categories [aria-current]')
    if (paginating) {
      const first = node.querySelector<HTMLElement>('article a')
      first?.focus({ preventScroll: true })
      node.scrollIntoView({ block: 'start' })
    } else if (current) {
      current.focus({ preventScroll: true })
      current.scrollIntoView({ block: 'nearest', inline: 'nearest' })
    }
  } catch {
    if (!request.signal.aborted && node.isConnected) location.assign(link.href)
  } finally {
    if (loading.get(node) === request) {
      loading.delete(node)
      node.removeAttribute('aria-busy')
    }
  }
})
