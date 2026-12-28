;(() => {
  const toc = document.querySelector<HTMLDetailsElement>('article.entry > .lt-article-toc')
  const content = toc?.nextElementSibling
  if (!toc || !content?.matches('.entry-content')) return
  const existing = content.querySelector(
    'nav a[href^="#"], [role="doc-toc"], [class*="table-of-contents"], .lt-anchors, #toc, #toc_container, #ez-toc-container, .lwptoc',
  )
  if (existing) return

  const headings = Array.from(content.querySelectorAll<HTMLElement>('h2, h3'), (heading) => ({
    heading,
    title: heading.innerText.trim(),
  })).filter(
    ({ heading, title }) =>
      title &&
      !heading.closest('nav, aside, details, [aria-hidden="true"], .wp-block-query') &&
      heading.getClientRects().length &&
      (!heading.id || document.getElementById(heading.id) === heading),
  )
  if (headings.length < 3) return

  // 手工编写的标题链接列表可能不包含导航地标。
  const links = content.querySelectorAll<HTMLAnchorElement>('li a[href^="#"]')
  const anchors = new Set(Array.from(links, (link) => link.hash))
  const linked = headings.filter(({ heading }) => heading.id && anchors.has('#' + encodeURIComponent(heading.id)))
  if (linked.length > 1) return

  const list = toc.querySelector('ol')!
  let section: HTMLLIElement | undefined
  let target: HTMLElement | undefined
  for (const { heading, title } of headings) {
    if (!heading.id) {
      const slug = title.toLowerCase().replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-|-$/g, '')
      const base = 'lt-section-' + (slug || 'heading')
      let id = base
      let suffix = 2
      while (document.getElementById(id)) id = base + '-' + suffix++
      heading.id = id
    }
    if (!heading.hasAttribute('tabindex')) heading.tabIndex = -1
    const link = document.createElement('a')
    link.href = '#' + encodeURIComponent(heading.id)
    link.textContent = title
    if (link.hash === location.hash) target = heading

    const item = document.createElement('li')
    item.append(link)
    if (heading.tagName === 'H3' && section) {
      const children = section.querySelector('ol') || section.appendChild(document.createElement('ol'))
      children.append(item)
    } else {
      list.append(item)
      if (heading.tagName === 'H2') section = item
    }
  }
  toc.querySelector('small')!.textContent = headings.length + ' 节'
  toc.hidden = false
  // 标题获得 ID 之前，浏览器可能已经查找过共享的片段标识。
  target?.scrollIntoView()
})()
