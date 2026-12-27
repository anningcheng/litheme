;(() => {
  const box = document.querySelector('.lt-product-editor')
  if (!box) return
  const specs = box.querySelector('.lt-specs')
  const photos = box.querySelector('.lt-product-photos')
  const price = box.querySelector('[name="lt_product[price]"]')
  const error = box.querySelector('.lt-product-error')

  function validate() {
    const incomplete = Array.from(specs.children).some((row) => {
      const [name, value] = row.querySelectorAll('input')
      return !!name.value.trim() !== !!value.value.trim()
    })
    const message = price.validity.patternMismatch
      ? '价格应为非负金额，最多两位小数，也可留空。'
      : incomplete ? '请同时填写参数名和参数值。' : ''
    if (error.textContent !== message) {
      error.textContent = message
      // Gutenberg submits classic meta boxes separately, bypassing HTML form validation.
      const editor = window.wp?.data?.dispatch('core/editor')
      if (message) editor?.lockPostSaving('lt-product')
      else editor?.unlockPostSaving('lt-product')
    }
    return !message
  }
  box.addEventListener('input', validate)
  box.closest('form')?.addEventListener('submit', (event) => {
    if (!validate()) event.preventDefault()
  })

  function pickPhotos() {
    const picker = wp.media({
      title: '选择产品相册图片', button: { text: '添加到相册' }, library: { type: 'image' }, multiple: true,
    })
    picker.on('select', () => {
      const ids = new Set(Array.from(photos.querySelectorAll('input'), (input) => input.value))
      for (const image of picker.state().get('selection').toJSON()) {
        if (ids.has(String(image.id))) continue
        const item = box.querySelector('#lt-photo').content.firstElementChild.cloneNode(true)
        item.querySelector('input').value = image.id
        const thumb = item.querySelector('img')
        thumb.src = image.sizes?.thumbnail?.url || image.url
        thumb.alt = image.alt || image.title || ''
        photos.append(item)
      }
    })
    picker.open()
  }

  box.addEventListener('click', (event) => {
    const button = event.target.closest('button[data-action]')
    if (!button) return
    const action = button.dataset.action
    if (action === 'add-spec') {
      specs.append(box.querySelector('#lt-spec-row').content.cloneNode(true))
      specs.lastElementChild.querySelector('input').focus()
    } else if (action === 'remove-spec') {
      button.closest('.lt-spec').remove()
      box.querySelector('[data-action="add-spec"]').focus()
      validate()
    } else if (action === 'add-photos') {
      pickPhotos()
    } else {
      const item = button.closest('li')
      if (action === 'remove-photo') {
        item.remove()
        box.querySelector('[data-action="add-photos"]').focus()
      } else {
        if (action === 'earlier') item.previousElementSibling?.before(item)
        if (action === 'later') item.nextElementSibling?.after(item)
        button.focus()
      }
    }
  })
})()
