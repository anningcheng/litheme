import type { svg as QrSvg } from './qrcode'

/**
 * 商城前台公开行为：按需渲染二维码、轮询支付状态、
 * 复制按钮以及商品数量步进器。
 *
 * 与 templates/commerce/*.php 共享的 DOM 约定：
 * - [data-lt-qr]            二维码文本位于该属性中（或其 textContent 中）；在原位置渲染。
 * - [data-lt-pay-poll]      轮询容器，带有 data-status-url、data-success-url、data-order-no。
 *   [data-lt-pay-status]    可选的实时播报区域，用于接收状态文本。
 *   [data-lt-pay-check]     可选按钮，用于立即触发一次检查。
 *   [data-lt-pay-poll-hint] 可选的等待提示文本。
 * - [data-lt-copy]           复制该属性的值。
 * - [data-lt-copy-target]    复制 CSS 选择器所指向目标的值/文本。
 * - [data-ltc-qty]           [data-ltc-qty-group] 内的 +/- 按钮。
 * 事件：lt:render-qr 会重新扫描二维码容器。
 */

type QrModule = { svg: typeof QrSvg }
type QrLoader = () => Promise<QrModule>

interface PaymentStatus {
  paid?: boolean
  status?: string
  redirect?: string
  data?: PaymentStatus
}

interface ActivePoller {
  check: () => void
}

type CommerceApi = {
  renderQR: (el: HTMLElement, text: string) => Promise<void>
  scanQR: () => void
  checkPayments: () => void
}

declare global {
  interface Window {
    LithemeCommerce?: Partial<CommerceApi>
  }
}

const QR_STATE_LOADING = 'loading'
const QR_STATE_READY = 'ready'
const QR_STATE_ERROR = 'error'
const POLL_INTERVAL = 2500
const POLL_MAX_MS = 10 * 60 * 1000
const COPY_FEEDBACK_MS = 1800

let qrModule: Promise<QrModule> | null = null
const loadQr: QrLoader = () => {
  qrModule ??= import('./qrcode')
  return qrModule
}

const qrTexts = new WeakMap<HTMLElement, string>()
const qrBusy = new WeakSet<HTMLElement>()

/** 在 `el` 内渲染 SVG 二维码。使用相同文本的重复调用会被忽略。 */
async function renderQR(el: HTMLElement, text: string): Promise<void> {
  const value = (text || '').trim()
  if (!value) {
    el.setAttribute('data-lt-qr-state', QR_STATE_ERROR)
    el.textContent = '二维码内容为空，请刷新页面重试。'
    return
  }
  if (qrBusy.has(el)) return
  if (qrTexts.get(el) === value && el.getAttribute('data-lt-qr-state') === QR_STATE_READY) return
  qrTexts.set(el, value)
  qrBusy.add(el)
  el.setAttribute('data-lt-qr-state', QR_STATE_LOADING)
  try {
    const { svg } = await loadQr()
    // 分包加载期间，更新的渲染可能已经替换了文本。
    if (qrTexts.get(el) !== value) return
    el.innerHTML = svg(value)
    el.setAttribute('data-lt-qr-state', QR_STATE_READY)
    el.closest('.ltc-qr-box')?.classList.add('has-qr')
  } catch (error) {
    el.setAttribute('data-lt-qr-state', QR_STATE_ERROR)
    el.textContent = '二维码加载失败，请刷新页面重试或更换支付方式。'
    console.error('二维码生成失败', error)
  } finally {
    qrBusy.delete(el)
  }
}

function scanQR(): void {
  document.querySelectorAll<HTMLElement>('[data-lt-qr]').forEach((el) => {
    const attribute = el.getAttribute('data-lt-qr')?.trim() || ''
    const text = attribute || qrTexts.get(el) || el.textContent?.trim() || ''
    if (!text) return
    // 元素内容变为 SVG 后，仍保留原始文本可供使用。
    if (!qrTexts.has(el)) qrTexts.set(el, text)
    if (el.getAttribute('data-lt-qr-state') === QR_STATE_READY && qrTexts.get(el) === text) return
    void renderQR(el, text)
  })
}

/* ------------------------------------------------------------------ 轮询 */

const pollers = new Set<ActivePoller>()
const pollInitialized = new WeakSet<HTMLElement>()

function startPoller(el: HTMLElement): void {
  if (pollInitialized.has(el)) return
  pollInitialized.add(el)
  const url = (el.dataset.statusUrl || '').trim()
  if (!url) return
  const successUrl = (el.dataset.successUrl || '').trim()
  const statusEl = el.querySelector<HTMLElement>('[data-lt-pay-status]')
  const checkBtn = el.querySelector<HTMLButtonElement>('[data-lt-pay-check]')
  const started = Date.now()
  let stopped = false
  let inFlight = false
  let failures = 0
  let timer = 0

  const poller: ActivePoller = { check: () => { void check(false) } }
  pollers.add(poller)
  el.dataset.ltPayState = 'polling'

  const setStatus = (text: string): void => {
    if (statusEl) statusEl.textContent = text
  }

  const clearTimer = (): void => {
    if (!timer) return
    window.clearInterval(timer)
    timer = 0
  }

  const stop = (text?: string): void => {
    if (stopped) return
    stopped = true
    clearTimer()
    pollers.delete(poller)
    el.dataset.ltPayState = 'stopped'
    if (text) setStatus(text)
  }

  const navigate = (target: string): void => {
    stopped = true
    clearTimer()
    pollers.delete(poller)
    el.dataset.ltPayState = 'paid'
    setStatus('支付成功，正在跳转…')
    window.location.assign(target)
  }

  const waitMessage = (): string => {
    const left = Math.max(1, Math.ceil((POLL_MAX_MS - (Date.now() - started)) / 60000))
    const hint = (el.dataset.ltPayPollHint || '').trim()
    return hint || `正在等待支付结果，支付完成后页面会自动更新（约剩 ${left} 分钟）…`
  }

  async function check(manual: boolean): Promise<void> {
    if (inFlight) return
    if (stopped && !manual) return
    if (!manual && Date.now() - started > POLL_MAX_MS) {
      stop('等待超时。如已完成支付，请点击「检查支付状态」或前往订单页查看。')
      return
    }
    inFlight = true
    if (checkBtn) checkBtn.disabled = true
    try {
      const response = await fetch(url, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
        cache: 'no-store',
      })
      if (!response.ok) {
        if (response.status === 403 || response.status === 404) {
          const text = '无法确认支付状态，请前往订单页查看或联系站点管理员。'
          if (manual) setStatus(text)
          else stop(text)
          return
        }
        failures += 1
        if (!stopped) setStatus('网络异常，正在重试…')
        return
      }
      const raw: unknown = await response.json()
      if (!raw || typeof raw !== 'object') {
        failures += 1
        return
      }
      const payload = raw as PaymentStatus
      const nested = payload.data
      const data: PaymentStatus = nested && typeof nested === 'object' && !('paid' in payload) ? nested : payload
      const status = typeof data.status === 'string' ? data.status : ''
      if (data.paid === true || status === 'paid') {
        const target = (typeof data.redirect === 'string' && data.redirect) || successUrl
        if (target) {
          navigate(target)
          return
        }
        stop('支付成功，请刷新本页查看订单。')
        return
      }
      if (status === 'cancelled' || status === 'refunded' || status === 'expired') {
        const text =
          status === 'cancelled' ? '订单已取消，请重新下单。' : status === 'refunded' ? '订单已退款。' : '订单已超时，请重新下单。'
        if (manual) setStatus(text)
        else stop(text)
        return
      }
      failures = 0
      if (stopped) setStatus(status === 'pending' ? '订单仍为待支付，请完成支付后再试。' : '支付状态已刷新。')
      else setStatus(waitMessage())
    } catch (error) {
      failures += 1
      if (stopped) {
        if (manual) setStatus('暂时无法确认支付状态，请稍后重试。')
      } else {
        setStatus(failures >= 2 ? '网络异常，正在重试…' : '正在确认支付状态…')
      }
      if (failures === 1) console.debug('支付状态查询失败', error)
    } finally {
      inFlight = false
      if (checkBtn) checkBtn.disabled = false
    }
  }

  checkBtn?.addEventListener('click', (event) => {
    event.preventDefault()
    void check(true)
  })

  timer = window.setInterval(() => {
    if (stopped) {
      clearTimer()
      return
    }
    if (!document.body.contains(el)) {
      stopped = true
      clearTimer()
      pollers.delete(poller)
      return
    }
    // 后台标签页不需要那么频繁地轮询。
    if (document.hidden) return
    void check(false)
  }, POLL_INTERVAL)

  void check(false)
}

function checkPayments(): void {
  document.querySelectorAll<HTMLElement>('[data-lt-pay-poll]').forEach(startPoller)
  pollers.forEach((poller) => poller.check())
}

/* ------------------------------------------------------------------ 复制 */

const copyOriginal = new WeakMap<HTMLElement, string>()
const copyTimers = new WeakMap<HTMLElement, number>()

async function copyText(text: string): Promise<boolean> {
  try {
    if (navigator.clipboard?.writeText) {
      await navigator.clipboard.writeText(text)
      return true
    }
  } catch {
    // 非安全上下文或权限被拒绝时，回退到选中文本的复制方法。
  }
  try {
    const holder = document.querySelector('dialog[open]') || document.body
    const field = document.createElement('textarea')
    field.value = text
    field.setAttribute('readonly', '')
    field.style.cssText = 'position:fixed;top:0;left:-9999px;opacity:0'
    holder.append(field)
    const selection = document.getSelection()
    const previous = selection && selection.rangeCount > 0 ? selection.getRangeAt(0) : null
    field.select()
    field.setSelectionRange(0, field.value.length)
    const done = document.execCommand('copy')
    field.remove()
    if (previous && selection) {
      selection.removeAllRanges()
      selection.addRange(previous)
    }
    return done
  } catch {
    return false
  }
}

function copyFeedback(button: HTMLElement, ok: boolean): void {
  if (!(button instanceof HTMLButtonElement)) return
  const previous = copyTimers.get(button)
  if (previous) window.clearTimeout(previous)
  if (!copyOriginal.has(button)) copyOriginal.set(button, button.innerHTML)
  button.setAttribute('aria-live', 'polite')
  button.disabled = true
  button.classList.toggle('is-copied', ok)
  button.classList.toggle('is-copy-error', !ok)
  button.textContent = ok ? '已复制' : '复制失败'
  const timer = window.setTimeout(() => {
    const original = copyOriginal.get(button)
    if (original !== undefined) button.innerHTML = original
    button.disabled = false
    button.classList.remove('is-copied', 'is-copy-error')
    copyTimers.delete(button)
  }, COPY_FEEDBACK_MS)
  copyTimers.set(button, timer)
}

function copyValue(button: HTMLElement): string {
  const direct = button.getAttribute('data-lt-copy')
  if (direct) return direct
  const selector = button.getAttribute('data-lt-copy-target')?.trim() || ''
  if (!selector) return ''
  let target: Element | null = null
  try {
    target = document.querySelector(selector)
  } catch {
    target = null
  }
  if (target instanceof HTMLTextAreaElement || target instanceof HTMLInputElement) return target.value
  return target?.textContent || ''
}

/* ------------------------------------------------------------------ 事件 */

function init(): void {
  scanQR()
  checkPayments()
}

document.addEventListener('click', (event) => {
  if (!(event.target instanceof Element)) return
  const copyButton = event.target.closest<HTMLElement>('[data-lt-copy], [data-lt-copy-target]')
  if (copyButton) {
    event.preventDefault()
    const value = copyValue(copyButton)
    if (!value) {
      copyFeedback(copyButton, false)
      return
    }
    void copyText(value).then((ok) => copyFeedback(copyButton, ok))
    return
  }
  const qtyButton = event.target.closest<HTMLElement>('[data-ltc-qty]')
  if (qtyButton) {
    const group = qtyButton.closest('[data-ltc-qty-group]')
    const input = group?.querySelector<HTMLInputElement>('input[type="number"]')
    if (!input) return
    event.preventDefault()
    const step = Number(qtyButton.getAttribute('data-ltc-qty')) || 0
    const min = input.min !== '' ? Number(input.min) : 1
    const max = input.max !== '' ? Number(input.max) : 999
    const current = Number(input.value) || min
    const next = Math.min(max, Math.max(min, current + step))
    input.value = String(next)
    input.dispatchEvent(new Event('input', { bubbles: true }))
    input.dispatchEvent(new Event('change', { bubbles: true }))
  }
})

document.addEventListener('lt:render-qr', () => scanQR())
document.addEventListener('visibilitychange', () => {
  if (!document.hidden) checkPayments()
})

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init, { once: true })
} else {
  init()
}

const commerce: Partial<CommerceApi> = (window.LithemeCommerce ??= {})
commerce.renderQR = renderQR
commerce.scanQR = scanQR
commerce.checkPayments = checkPayments

export {}
