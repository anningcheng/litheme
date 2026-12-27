import Swiper from 'swiper'
import { Navigation, Pagination, Autoplay, EffectFade, A11y } from 'swiper/modules'

export function attach(el: HTMLElement) {
  const delay = Number(el.dataset.delay) * 1000
  const reduced = matchMedia('(prefers-reduced-motion:reduce)').matches
  const multi = el.dataset.multi === '1'
  const controls = el.querySelector<HTMLElement>('.lt-swiper-controls')!
  const pages = controls.querySelector<HTMLElement>('.lt-swiper-pages')!
  const play = controls.querySelector<HTMLButtonElement>('.lt-swiper-play')
  function dimensions() {
    const style = getComputedStyle(el)
    return {
      slidesPerView: multi ? Number(style.getPropertyValue('--lt-columns')) || 1 : 1,
      spaceBetween: multi ? parseFloat(style.getPropertyValue('--lt-gap')) || 0 : 0,
    }
  }
  const swiper = new Swiper(el, {
    modules: [Navigation, Pagination, Autoplay, EffectFade, A11y],
    ...dimensions(),
    rewind: true,
    speed: reduced ? 0 : 430,
    effect: el.dataset.effect === 'fade' ? 'fade' : 'slide',
    fadeEffect: { crossFade: true },
    navigation: {
      prevEl: el.querySelector<HTMLElement>('.lt-prev'),
      nextEl: el.querySelector<HTMLElement>('.lt-next'),
    },
    pagination: { el: pages, clickable: true },
    a11y: {
      prevSlideMessage: '上一张',
      nextSlideMessage: '下一张',
      paginationBulletMessage: '切换至第 {{index}} 张',
    },
    autoplay: delay && !reduced ? { delay, pauseOnMouseEnter: true, disableOnInteraction: false } : false,
    on: {
      beforeResize(swiper) {
        Object.assign(swiper.params, dimensions())
      },
      paginationUpdate(swiper) {
        const active = swiper.pagination.bullets[swiper.snapIndex]
        if (active && pages.scrollWidth > pages.clientWidth) {
          pages.scrollLeft = active.offsetLeft - (pages.clientWidth - active.offsetWidth) / 2
        }
      },
    },
  })

  // Swiper activates its pagination buttons on Space but leaves page scrolling enabled.
  const events = new AbortController()
  const { signal } = events
  pages.addEventListener('keydown', (event) => {
    if (event.key === ' ') event.preventDefault()
  }, { signal })

  let paused = false
  function updatePlayback() {
    controls.hidden = swiper.isLocked
    if (!play || reduced) return
    const running = !paused && !swiper.isLocked
    if (running !== swiper.autoplay.running) {
      if (running) swiper.autoplay.start()
      else swiper.autoplay.stop()
    }
    play.classList.toggle('lt-paused', paused)
    play.setAttribute('aria-label', paused ? '开始自动播放' : '暂停自动播放')
    swiper.wrapperEl.setAttribute('aria-live', running ? 'off' : 'polite')
  }
  if (play) {
    play.hidden = reduced
    play.addEventListener('click', () => {
      paused = !paused
      updatePlayback()
    }, { signal })
    el.addEventListener('focusin', (event) => {
      if (event.target !== play && event.target instanceof Element && event.target.matches(':focus-visible')) {
        paused = true
        updatePlayback()
      }
    }, { signal })
  }
  function updateSlides() {
    const start = swiper.activeIndex
    const end = start + Number(swiper.params.slidesPerView)
    swiper.slides.forEach((slide, index) => {
      slide.inert = index < start || index >= end
    })
  }
  swiper.on('lock', updatePlayback)
  swiper.on('unlock', updatePlayback)
  swiper.on('slideChange', updateSlides)
  swiper.on('resize', updateSlides)
  swiper.on('destroy', () => events.abort())
  updatePlayback()
  updateSlides()
  return swiper
}
