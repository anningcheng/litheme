import '../scss/menu-meta.scss'

document.addEventListener('change', ({ target }) => {
  if (!(target instanceof HTMLElement)) return
  const box = target.closest('.lt-menu-meta')
  if (!box) return
  if (target.matches('.lt-menu-style-card input')) {
    box
      .querySelectorAll('.lt-menu-style-card')
      .forEach((label) => label.classList.toggle('is-selected', label.contains(target)))
  }
  if (target.matches('.lt-menu-adv-select')) {
    for (const type of ['flag', 'btn'])
      box.querySelector<HTMLElement>('.lt-menu-adv-' + type)!.style.display =
        type === (target as HTMLSelectElement).value ? '' : 'none'
  }
})
document.addEventListener('click', (event) => {
  if (!(event.target instanceof Element)) return
  const button = event.target.closest('.lt-menu-upload-btn')
  if (!button || !window.wp?.media) return
  const input = button.parentElement!.querySelector<HTMLInputElement>('.lt-menu-image-input')!
  const frame = window.wp.media({ title: '选择导航图片', button: { text: '使用此图片' }, multiple: false })
  frame.on('select', () => {
    const item = frame.state().get('selection').first()
    if (item) {
      input.value = item.toJSON().url
      input.dispatchEvent(new Event('change', { bubbles: true }))
    }
  })
  frame.open()
})
