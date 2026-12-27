const directory = document.querySelector<HTMLDetailsElement>('.lt-doc-tree')
if (directory) {
  const current = directory.querySelector<HTMLElement>('a[aria-current]')
  // Without JavaScript all chapter links remain available in the native directory.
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
    // Reveal deep chapters inside the directory without moving the reading position.
    const offset = current.getBoundingClientRect().top - nav.getBoundingClientRect().top
    if (offset < 0 || offset + current.offsetHeight > nav.clientHeight) {
      nav.scrollTop += offset - (nav.clientHeight - current.offsetHeight) / 2
    }
  })
  layout()
  mobile.addEventListener('change', layout)
}
