import Swiper from 'swiper'
import { Navigation, Autoplay, EffectFade, A11y } from 'swiper/modules'

export function attach(el: HTMLElement) {
  const delay = Number(el.dataset.delay) * 1000
  const reduced = matchMedia('(prefers-reduced-motion:reduce)').matches
  const multi = el.dataset.multi === '1'
  function dimensions() {
    const style = getComputedStyle(el)
    return {slidesPerView:multi ? Number(style.getPropertyValue('--lt-columns')) || 1 : 1,
      spaceBetween:multi ? parseFloat(style.getPropertyValue('--lt-gap')) || 0 : 0}
  }
  return new Swiper(el, {
    modules:[Navigation,Autoplay,EffectFade,A11y],
    ...dimensions(),
    rewind:true,
    speed:reduced ? 0 : 430,
    effect:el.dataset.effect==='fade'?'fade':'slide',
    fadeEffect:{crossFade:true},
    navigation:{prevEl:el.querySelector<HTMLElement>('.lt-prev'),nextEl:el.querySelector<HTMLElement>('.lt-next')},
    autoplay:delay && !reduced ? {delay, pauseOnMouseEnter:true, disableOnInteraction:false} : false,
    on:{beforeResize(swiper){ Object.assign(swiper.params, dimensions()) }}
  })
}
