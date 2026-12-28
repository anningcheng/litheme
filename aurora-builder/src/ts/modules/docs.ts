const directory = document.querySelector<HTMLDetailsElement>('.lt-doc-tree')
if (directory) {
  const current = directory.querySelector<HTMLElement>('a[aria-current]')
  // 没有 JavaScript 时，所有章节链接仍可在原生目录中访问。
  directory.querySelectorAll<HTMLButtonElement>('button[aria-controls]').forEach((toggle) => {
    const branch = document.getElementById(toggle.getAttribute('aria-controls')!)
    if (!branch) return
    const expand = (open: boolean) => {
      toggle.setAttribute('aria-expanded', String(open))
      branch.hidden = !open
    }
    toggle.hidden = false
    expand(branch.contains(current) || toggle.previousElementSibling === current)
    toggle.addEventListener('click', () => expand(Boolean(branch.hidden)))
  })
  const mobile = matchMedia('(max-width: 800px)')
  const layout = () => {
    directory.open = !mobile.matches
  }
  directory.addEventListener('toggle', () => {
    if (!directory.open) return
    const nav = directory.querySelector('nav')
    if (!current || !nav) return
    // 在目录中显示深层章节，同时不改变当前阅读位置。
    const offset = current.getBoundingClientRect().top - nav.getBoundingClientRect().top
    if (offset < 0 || offset + current.offsetHeight > nav.clientHeight) {
      nav.scrollTop += offset - (nav.clientHeight - current.offsetHeight) / 2
    }
  })
  layout()
  mobile.addEventListener('change', layout)
}
