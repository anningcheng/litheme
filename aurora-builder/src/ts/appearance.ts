const root = document.documentElement
const system = matchMedia('(prefers-color-scheme: dark)')
const { ltDefault, ltStorage } = root.dataset
const themeColor = document.querySelector<HTMLMetaElement>('meta[name="theme-color"]')
const brandColor = themeColor?.content

function closePicker(returnFocus = false) {
  const picker = document.querySelector<HTMLDetailsElement>('.lt-appearance[open]')
  if (!picker) return
  picker.open = false
  if (returnFocus) picker.querySelector('summary')?.focus()
}

function refresh() {
  const mode = root.dataset.ltMode || ltDefault
  const theme = mode === 'auto' ? (system.matches ? 'dark' : 'light') : mode
  if (root.dataset.ltTheme !== theme) {
    root.dataset.ltTheme = theme
    document.dispatchEvent(new CustomEvent('lt:theme', { detail: theme }))
  }
  if (themeColor && brandColor) themeColor.content = theme === 'dark' ? '#101722' : brandColor
  const picker = document.querySelector<HTMLDetailsElement>('.lt-appearance')
  if (!picker) return
  picker.hidden = false
  picker.querySelectorAll<HTMLButtonElement>('button[data-lt-mode]').forEach((button) => {
    button.setAttribute('aria-pressed', String(button.dataset.ltMode === mode))
  })
}

refresh()
system.addEventListener('change', refresh)
document.addEventListener('lt:chrome', refresh)
if (ltStorage) {
  document.addEventListener('click', (event) => {
    if (!(event.target instanceof Element)) return
    if (!event.target.closest('.lt-appearance')) return closePicker()
    const choice = event.target.closest<HTMLButtonElement>('button[data-lt-mode]')?.dataset.ltMode
    if (!choice) return
    root.dataset.ltMode = choice
    try {
      localStorage.setItem(ltStorage, choice)
    } catch {
      // Private browsing may disallow storage. Keep the choice for this page.
    }
    refresh()
    closePicker(true)
  })
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closePicker(true)
  })
  document.addEventListener('focusin', (event) => {
    if (event.target instanceof Element && !event.target.closest('.lt-appearance')) closePicker()
  })
  window.addEventListener('storage', (event) => {
    if (event.key !== null && event.key !== ltStorage) return
    const value = event.newValue
    root.dataset.ltMode = value && ['light', 'dark', 'auto'].includes(value) ? value : ltDefault
    refresh()
  })
}
