const postLightbox = window.LithemeFront.postLightbox === '1'
document.documentElement.classList.toggle('lt-has-lightbox', postLightbox)
document.addEventListener('click', (event) => {
  if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey) return
  if (!(event.target instanceof Element)) return
  let link = event.target.closest<HTMLAnchorElement | HTMLImageElement>('[data-lt-lightbox]')
  if (!link) {
    if (!postLightbox) return
    const image = event.target.closest<HTMLImageElement>('.entry-content img:not(.wp-smiley)')
    // 核心的“点击展开”图片会打开自己的遮罩层。
    if (!image || image.closest('.wp-lightbox-container')) return
    link = image.closest('a') || image
    // 链接到页面的图片保留原有链接；指向图片文件的链接则在此打开。
    if (
      link instanceof HTMLAnchorElement &&
      !/\.(jpe?g|png|webp|gif|avif)$/i.test(new URL(link.href, location.href).pathname)
    )
      return
  }
  event.preventDefault()
  const dialog = document.createElement('dialog')
  const img = new Image()
  const close = document.createElement('button')
  // 没有链接时，取最宽的候选资源，而不是文本中标注的尺寸。
  const source = link instanceof HTMLImageElement ? link : link.querySelector('img')
  const largest = (source?.srcset || '')
    .split(', ')
    .map((item) => item.trim().split(/\s+/))
    .sort((a, b) => parseFloat(b[1]) - parseFloat(a[1]))[0]?.[0]
  img.alt = source?.alt || ''
  img.src = link instanceof HTMLAnchorElement ? link.href : largest || link.currentSrc || link.src
  close.textContent = '×'
  close.setAttribute('aria-label', '关闭大图')
  dialog.className = 'lt-lightbox'
  dialog.setAttribute('aria-label', img.alt || '图片预览')
  dialog.append(img, close)
  dialog.onclick = () => dialog.close()
  dialog.onclose = () => dialog.remove()
  document.body.append(dialog)
  dialog.showModal()
})
