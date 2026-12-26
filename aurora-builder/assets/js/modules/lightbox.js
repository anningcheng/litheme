document.addEventListener('click', event => {
  const link = event.target.closest('[data-lt-lightbox],.entry-content img')
  if (!link || event.defaultPrevented || (link.tagName==='IMG' && link.closest('a'))) return
  event.preventDefault()
  const dialog = document.createElement('dialog')
  const img = new Image()
  const close = document.createElement('button')
  img.alt = link.alt || link.querySelector('img')?.alt || ''
  img.src = link.href || link.src
  close.textContent='×'
  close.setAttribute('aria-label','关闭大图')
  dialog.className = 'lt-lightbox'
  dialog.setAttribute('aria-label',img.alt || '图片预览')
  dialog.append(img,close)
  dialog.onclick=()=>dialog.close()
  dialog.onclose=()=>dialog.remove()
  document.body.append(dialog)
  dialog.showModal()
})
