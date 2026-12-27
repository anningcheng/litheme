/**
 * Ultra-lean runtime bundle dedicated to published SaaS landing pages.
 * Excludes WordPress blog, docs, products, account and admin scripts.
 */
import '../scss/landing.scss'
import './appearance'
import './modules/anchor'
import './modules/countdown'
import './modules/counter'
import './modules/interactions'
import './modules/lightbox'
import './modules/slider'
import './modules/tabs'
import './modules/typewriter'
import './modules/video'
import './modules/conversion'

// Capture first-touch UTM attribution and send lightweight Beacon events when configured.
(() => {
  const root = document.documentElement
  const landingId = root.dataset.ltLandingId || ''
  const variantKey = root.dataset.ltVariant || 'A'
  const locale = root.dataset.ltLocale || 'zh-CN'
  const beaconUrl = root.dataset.ltBeacon || ''

  const UTM_KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid']
  const params = new URLSearchParams(window.location.search)
  const utm: Record<string, string> = {}
  for (const key of UTM_KEYS) {
    const val = params.get(key)
    if (val) utm[key] = val.slice(0, 120)
  }
  try {
    const storeKey = `lt:utm:${landingId}`
    if (Object.keys(utm).length) {
      sessionStorage.setItem(storeKey, JSON.stringify(utm))
    } else {
      const saved = JSON.parse(sessionStorage.getItem(storeKey) || '{}')
      if (saved && typeof saved === 'object') Object.assign(utm, saved)
    }
  } catch {}

  if (!landingId || !beaconUrl || document.body.classList.contains('lt-preview-mode') || document.body.classList.contains('lt-draft-preview')) return

  const send = (event: string, extra: Record<string, unknown> = {}) => {
    const payload = JSON.stringify({
      landingId: Number(landingId),
      variantKey,
      locale,
      event,
      referrer: document.referrer.slice(0, 400),
      utm,
      ...extra,
    })
    if (navigator.sendBeacon) {
      navigator.sendBeacon(beaconUrl, new Blob([payload], { type: 'application/json' }))
    } else {
      fetch(beaconUrl, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: payload, keepalive: true }).catch(() => {})
    }
  }

  send('pageview')

  const reached = new Set<number>()
  const onScroll = () => {
    const doc = document.documentElement
    const scrollable = Math.max(1, doc.scrollHeight - window.innerHeight)
    const pct = Math.round((window.scrollY / scrollable) * 100)
    for (const mark of [25, 50, 75, 100]) {
      if (pct >= mark && !reached.has(mark)) {
        reached.add(mark)
        send('scroll', { depth: mark })
      }
    }
  }
  window.addEventListener('scroll', onScroll, { passive: true })

  document.addEventListener('click', (e) => {
    const target = e.target instanceof Element ? e.target.closest<HTMLElement>('[data-lt-track], .lt-btn') : null
    if (!target) return
    const label = target.dataset.ltTrack || (target.textContent || '').trim().slice(0, 60)
    const node = target.closest<HTMLElement>('.lt-node')
    send('click', { target: label, nodeId: node?.id || '' })
  })
})()
