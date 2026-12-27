const gallery = document.querySelector('.lt-product-gallery')
if (gallery) {
  const images = gallery.querySelectorAll<HTMLAnchorElement>('.lt-product-stage a')
  const thumbs = gallery.querySelectorAll<HTMLAnchorElement>('.lt-product-thumbs a')
  function select(index: number) {
    thumbs.forEach((thumb, i) => {
      images[i].hidden = i !== index
      if (i === index) thumb.setAttribute('aria-current', 'true')
      else thumb.removeAttribute('aria-current')
    })
  }
  thumbs.forEach((thumb, index) => {
    thumb.addEventListener('click', (event) => {
      if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
      event.preventDefault()
      select(index)
    })
    thumb.addEventListener('keydown', (event) => {
      if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return
      event.preventDefault()
      const next = (index + (event.key === 'ArrowRight' ? 1 : -1) + thumbs.length) % thumbs.length
      select(next)
      thumbs[next].focus()
    })
  })
}
