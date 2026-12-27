/**
 * Conversion & Landing interactive runtime:
 *  - PopupModal triggers (button / delay / scroll / exit-intent + 24h cap)
 *  - StickyShowcase scroll-linked step switcher
 *  - Sticky CTA Bar reveal on scroll
 *  - Viewport scroll-reveal for [data-lt-animate]
 */

const isPreview = () => document.body.classList.contains('lt-preview-mode')
const reducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches

function initPopups(root: ParentNode): void {
  root.querySelectorAll<HTMLElement>('[data-lt-popup]').forEach((wrap) => {
    if (wrap.dataset.ltBound === '1') return
    wrap.dataset.ltBound = '1'
    const id = wrap.dataset.ltPopup || ''
    const dialog = id ? (document.getElementById(id) as HTMLDialogElement | null) : null
    if (!dialog) return

    const openDialog = (auto = false) => {
      if (dialog.open) return
      if (auto && wrap.dataset.once === '1') {
        try {
          const key = `lt:popup:${id}`
          const last = Number(localStorage.getItem(key) || '0')
          if (Date.now() - last < 86_400_000) return
          localStorage.setItem(key, String(Date.now()))
        } catch {}
      }
      if (typeof dialog.showModal === 'function') dialog.showModal()
      else dialog.setAttribute('open', '')
    }

    wrap.querySelectorAll<HTMLElement>('[data-lt-popup-open]').forEach((btn) => {
      btn.addEventListener('click', () => openDialog(false))
    })
    dialog.querySelectorAll<HTMLElement>('[data-lt-popup-close]').forEach((btn) => {
      btn.addEventListener('click', () => dialog.close())
    })
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) dialog.close()
    })

    if (isPreview()) return

    const trigger = wrap.dataset.trigger || 'button'
    if (trigger === 'delay') {
      const sec = Math.max(1, Number(wrap.dataset.delay || '5'))
      window.setTimeout(() => openDialog(true), sec * 1000)
    } else if (trigger === 'scroll') {
      const targetPct = Math.max(10, Math.min(95, Number(wrap.dataset.scroll || '45')))
      const onScroll = () => {
        const doc = document.documentElement
        const scrollable = Math.max(1, doc.scrollHeight - window.innerHeight)
        const pct = (window.scrollY / scrollable) * 100
        if (pct >= targetPct) {
          window.removeEventListener('scroll', onScroll)
          openDialog(true)
        }
      }
      window.addEventListener('scroll', onScroll, { passive: true })
    } else if (trigger === 'exit') {
      const onLeave = (e: MouseEvent) => {
        if (e.clientY <= 4) {
          document.removeEventListener('mouseout', onLeave)
          openDialog(true)
        }
      }
      document.addEventListener('mouseout', onLeave)
    }
  })
}

function initStickyShowcase(root: ParentNode): void {
  root.querySelectorAll<HTMLElement>('[data-lt-sticky-showcase]').forEach((box) => {
    if (box.dataset.ltBound === '1') return
    box.dataset.ltBound = '1'
    const steps = Array.from(box.querySelectorAll<HTMLElement>('[data-lt-sticky-step]'))
    const frames = Array.from(box.querySelectorAll<HTMLElement>('[data-lt-sticky-frame]'))
    if (!steps.length) return

    const activate = (idx: number) => {
      steps.forEach((s, i) => s.classList.toggle('is-active', i === idx))
      frames.forEach((f, i) => f.classList.toggle('is-active', i === idx))
    }

    steps.forEach((step, idx) => {
      step.addEventListener('click', () => activate(idx))
      step.addEventListener('mouseenter', () => activate(idx))
      step.addEventListener('focus', () => activate(idx))
    })

    if ('IntersectionObserver' in window) {
      const observer = new IntersectionObserver(
        (entries) => {
          for (const entry of entries) {
            if (entry.isIntersecting) {
              const idx = Number((entry.target as HTMLElement).dataset.ltStickyStep || '0')
              activate(idx)
            }
          }
        },
        { rootMargin: '-35% 0px -45% 0px', threshold: 0.1 },
      )
      steps.forEach((s) => observer.observe(s))
    }
  })
}

function initAnimations(root: ParentNode): void {
  const nodes = Array.from(root.querySelectorAll<HTMLElement>('.lt-node[data-lt-animate]'))
  if (!nodes.length) return
  if (isPreview() || reducedMotion() || !('IntersectionObserver' in window)) {
    nodes.forEach((n) => n.classList.add('lt-in-view'))
    return
  }
  const io = new IntersectionObserver(
    (entries) => {
      for (const entry of entries) {
        if (entry.isIntersecting) {
          entry.target.classList.add('lt-in-view')
          io.unobserve(entry.target)
        }
      }
    },
    { threshold: 0.12 },
  )
  nodes.forEach((n) => io.observe(n))
}

function initStickyCta(): void {
  const bar = document.querySelector<HTMLElement>('[data-lt-sticky-cta]')
  if (!bar) return
  if (isPreview()) {
    bar.classList.add('is-visible')
    return
  }
  const update = () => {
    bar.classList.toggle('is-visible', window.scrollY > 360)
  }
  update()
  window.addEventListener('scroll', update, { passive: true })
}

function initLeadForms(root: ParentNode): void {
  root.querySelectorAll<HTMLElement>('[data-lt-lead-form]').forEach((card) => {
    if (card.dataset.ltBound === '1') return
    card.dataset.ltBound = '1'
    const form = card.querySelector<HTMLFormElement>('form')
    if (!form) return
    const msgBox = card.querySelector<HTMLElement>('[data-lt-form-msg]')
    const pane1 = card.querySelector<HTMLElement>('[data-step-pane="1"]')
    const pane2 = card.querySelector<HTMLElement>('[data-step-pane="2"]')
    const dots = Array.from(card.querySelectorAll<HTMLElement>('[data-step-dot]'))

    const showMsg = (text: string, isError = false, htmlLink = '') => {
      if (!msgBox) return
      msgBox.hidden = false
      msgBox.classList.toggle('is-error', isError)
      msgBox.textContent = text
      if (htmlLink) {
        const a = document.createElement('a')
        a.href = htmlLink
        a.target = '_blank'
        a.rel = 'noopener'
        a.textContent = ' 点击立即下载资料 →'
        a.style.fontWeight = '600'
        a.style.marginLeft = '6px'
        msgBox.appendChild(a)
      }
    }

    const setStep = (step: 1 | 2) => {
      if (pane1) pane1.hidden = step !== 1
      if (pane2) pane2.hidden = step !== 2
      dots.forEach((d) => d.classList.toggle('is-active', Number(d.dataset.stepDot) === step))
    }

    const english = document.documentElement.lang.startsWith('en')
    const validate = (scope: HTMLElement) => {
      for (const el of scope.querySelectorAll<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>('.lt-lead-field__input')) {
        if ((el.required && !el.value.trim()) || !el.validity.valid) {
          if (pane2) setStep(pane1?.contains(el) ? 1 : 2)
          const label = el.labels?.[0]?.textContent?.replace(/\s*\*$/, '') || el.name
          showMsg(english ? `Please check “${label}”.` : `请检查「${label}」的填写内容。`, true)
          el.focus()
          el.reportValidity()
          return false
        }
      }
      return true
    }
    const next = () => {
      if (!pane1 || !validate(pane1)) return
      if (msgBox) msgBox.hidden = true
      setStep(2)
      pane2?.querySelector<HTMLElement>('.lt-lead-field__input')?.focus()
    }
    card.querySelector('[data-lt-step-next]')?.addEventListener('click', next)

    card.querySelector('[data-lt-step-prev]')?.addEventListener('click', () => setStep(1))

    form.addEventListener('submit', async (event) => {
      event.preventDefault()
      if (pane2 && !pane1?.hidden) return next()
      const submitBtn = form.querySelector<HTMLButtonElement>('button[type="submit"]')
      if (submitBtn?.disabled || !validate(form)) return
      if (isPreview() || document.body.classList.contains('lt-draft-preview')) {
        showMsg(english ? 'Preview only. Nothing was submitted.' : '当前为预览，表单不会提交。发布后可在线索跟进中查看。')
        return
      }
      const fd = new FormData(form)
      const fields: Record<string, string> = {}
      let hp = ''
      fd.forEach((val, key) => {
        if (key === '_lt_hp') hp = String(val)
        else fields[key] = String(val).trim()
      })
      const rootEl = document.documentElement
      const landingId = Number(rootEl.dataset.ltLandingId || '0')
      const endpoint = rootEl.dataset.ltLeadsApi || `${(window as any).LithemeFront?.restUrl || '/wp-json/litheme/v1/'}public/leads`
      let utm: Record<string, string> = {}
      try {
        utm = JSON.parse(sessionStorage.getItem(`lt:utm:${landingId}`) || '{}')
      } catch {}

      if (submitBtn) submitBtn.disabled = true
      try {
        const res = await fetch(endpoint, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            landingId,
            formNodeId: card.dataset.ltLeadForm || '',
            locale: rootEl.dataset.ltLocale || 'zh-CN',
            variantKey: rootEl.dataset.ltVariant || 'A',
            referrer: document.referrer,
            utm,
            _lt_hp: hp,
            fields,
          }),
        })
        const data = await res.json().catch(() => ({}))
        if (!res.ok || data?.ok !== true) {
          showMsg(english ? 'Could not submit. Please try again.' : data?.message || '提交失败，请稍后重试。', true)
          return
        }
        form.reset()
        setStep(1)
        const redirect = card.dataset.redirect || ''
        const download = card.dataset.download || ''
        showMsg(card.dataset.success || '提交成功！', false, download)
        if (redirect) {
          window.setTimeout(() => { window.location.href = redirect }, 900)
        }
      } catch {
        showMsg(english ? 'Network error. Please try again.' : '网络异常，请稍后重试。', true)
      } finally {
        if (submitBtn) submitBtn.disabled = false
      }
    })
  })
}

function initCopyButtons(root: ParentNode): void {
  root.querySelectorAll<HTMLButtonElement>('[data-lt-copy-text]').forEach((btn) => {
    if (btn.dataset.ltBound === '1') return
    btn.dataset.ltBound = '1'
    btn.addEventListener('click', async () => {
      const text = btn.dataset.ltCopyText || ''
      if (!text) return
      try {
        await navigator.clipboard.writeText(text)
      } catch {
        const ta = document.createElement('textarea')
        ta.value = text
        ta.style.position = 'fixed'
        ta.style.opacity = '0'
        document.body.appendChild(ta)
        ta.select()
        document.execCommand('copy')
        ta.remove()
      }
      const span = btn.querySelector('span')
      if (span) {
        const orig = span.textContent
        span.textContent = '已复制 ✓'
        window.setTimeout(() => { span.textContent = orig }, 1800)
      }
    })
  })
}

function initWaitlists(root: ParentNode): void {
  root.querySelectorAll<HTMLElement>('[data-lt-waitlist]').forEach((card) => {
    if (card.dataset.ltBound === '1') return
    card.dataset.ltBound = '1'
    const form = card.querySelector<HTMLFormElement>('form')
    const shareBox = card.querySelector<HTMLElement>('[data-lt-waitlist-share]')
    const linkEl = card.querySelector<HTMLElement>('[data-lt-ref-link]')
    const copyBtn = card.querySelector<HTMLButtonElement>('[data-lt-ref-copy]')
    if (!form) return

    copyBtn?.addEventListener('click', async () => {
      const txt = linkEl?.textContent || ''
      if (!txt) return
      try { await navigator.clipboard.writeText(txt) } catch {}
      copyBtn.textContent = '已复制专属链接 ✓'
      window.setTimeout(() => { copyBtn.textContent = '复制专属链接' }, 1800)
    })

    form.addEventListener('submit', async (event) => {
      event.preventDefault()
      const contactInput = form.querySelector<HTMLInputElement>('input[name="contact"]')
      const contact = (contactInput?.value || '').trim()
      if (!contact) return

      const code = Math.random().toString(36).slice(2, 8).toUpperCase()
      const refUrl = `${window.location.origin}${window.location.pathname}?ref=${code}`

      if (!isPreview() && !document.body.classList.contains('lt-draft-preview')) {
        const rootEl = document.documentElement
        const landingId = Number(rootEl.dataset.ltLandingId || '0')
        const endpoint = rootEl.dataset.ltLeadsApi || `${(window as any).LithemeFront?.restUrl || '/wp-json/litheme/v1/'}public/leads`
        const hp = form.querySelector<HTMLInputElement>('input[name="_lt_hp"]')?.value || ''
        const invitedBy = new URLSearchParams(window.location.search).get('ref') || ''
        await fetch(endpoint, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            landingId,
            formNodeId: card.dataset.ltWaitlist || 'waitlist',
            locale: rootEl.dataset.ltLocale || 'zh-CN',
            variantKey: rootEl.dataset.ltVariant || 'A',
            _lt_hp: hp,
            fields: {
              [contact.includes('@') ? 'email' : 'phone']: contact,
              referral_code: code,
              invited_by: invitedBy,
            },
          }),
        }).catch(() => {})
      }

      if (linkEl) linkEl.textContent = refUrl
      if (shareBox) shareBox.hidden = false
      form.reset()
    })
  })
}

function initCheckoutCards(root: ParentNode): void {
  root.querySelectorAll<HTMLElement>('[data-lt-checkout-card][data-pay-mode="platform"]').forEach((card) => {
    if (card.dataset.ltBound === '1') return
    card.dataset.ltBound = '1'
    const btn = card.querySelector<HTMLButtonElement>('[data-lt-checkout-btn]')
    const inlineBox = card.querySelector<HTMLElement>('[data-lt-checkout-inline]')
    const emailInput = card.querySelector<HTMLInputElement>('input[name="buyerEmail"]')
    const nameInput = card.querySelector<HTMLInputElement>('input[name="buyerName"]')
    const coupon = card.querySelector<HTMLInputElement>('input[name="couponCode"]')
    const sku = card.querySelector<HTMLSelectElement>('[data-lt-sku]')
    const price = card.querySelector<HTMLElement>('[data-lt-price]')
    const countdown = card.querySelector<HTMLElement>('[data-lt-countdown]')
    const msgBox = card.querySelector<HTMLElement>('[data-lt-checkout-msg]')
    if (!btn) return

    const english = document.documentElement.lang.startsWith('en')
    const showMsg = (text: string, isError = false) => {
      if (!msgBox) return
      msgBox.hidden = false
      msgBox.classList.toggle('is-error', isError)
      msgBox.textContent = text
    }

    let busy = false
    const refreshOffer = (initial = false) => {
      if (!sku) {
        btn.disabled = busy
        return false
      }
      const now = Math.floor(Date.now() / 1000)
      let ticking = false
      for (const option of sku.options) {
        const deadline = Number(option.dataset.deadline)
        if (deadline && deadline <= now) option.disabled = true
        if (!option.disabled && deadline > now) ticking = true
      }
      // Do not silently switch a visitor to another price if their offer expires.
      if (initial) sku.selectedIndex = Array.from(sku.options).findIndex(option => !option.disabled)
      const selected = sku.selectedOptions[0]
      const closed = !selected || selected.disabled
      const deadline = Number(selected?.dataset.deadline)
      sku.disabled = busy
      btn.disabled = busy || closed
      if (price && selected) price.textContent = selected.dataset.price || ''
      if (countdown) {
        countdown.hidden = !closed && !deadline
        if (closed) {
          countdown.textContent = english ? 'Sale ended or unavailable' : '已停售或暂无库存'
        } else if (deadline) {
          const remaining = deadline - now
          const clock = [Math.floor(remaining / 3600), Math.floor(remaining / 60) % 60, remaining % 60]
            .map(value => String(value).padStart(2, '0')).join(':')
          countdown.textContent = (english ? 'Sale ends in ' : '距停售还剩 ') + clock
        }
      }
      return ticking
    }
    sku?.addEventListener('change', () => {
      if (msgBox) msgBox.hidden = true
      refreshOffer()
    })
    if (refreshOffer(true)) {
      const timer = window.setInterval(() => {
        if (!card.isConnected || !refreshOffer()) window.clearInterval(timer)
      }, 1000)
    }

    btn.addEventListener('click', async () => {
      refreshOffer()
      if (btn.disabled) return
      if (isPreview() || document.body.classList.contains('lt-draft-preview')) {
        showMsg(english ? 'Preview only. Checkout works after the page is approved and published.' : '当前为预览模式。页面审核上线后，访客点击将直接跳转本站收银台付款。')
        return
      }
      const rootEl = document.documentElement
      const landingId = Number(rootEl.dataset.ltLandingId || '0')
      const endpoint = rootEl.dataset.ltCheckoutApi || `${(window as any).LithemeFront?.restUrl || '/wp-json/litheme/v1/'}public/landing-orders`
      const sessionEndpoint = rootEl.dataset.ltSessionApi || ''
      const buyerEmail = (emailInput?.value || '').trim()
      const buyerName = (nameInput?.value || '').trim()

      busy = true
      refreshOffer()
      try {
        let restNonce = String((window as any).LithemeFront?.restNonce || '')
        if (!restNonce && sessionEndpoint) {
          try {
            const sRes = await fetch(sessionEndpoint, { credentials: 'same-origin', cache: 'no-store' })
            if (sRes.ok) {
              const sData = await sRes.json().catch(() => ({}))
              if (sData?.nonce) restNonce = String(sData.nonce)
            }
          } catch {}
        }
        const headers: Record<string, string> = { 'Content-Type': 'application/json' }
        if (restNonce) headers['X-WP-Nonce'] = restNonce
        const res = await fetch(endpoint, {
          method: 'POST',
          credentials: 'same-origin',
          headers,
          body: JSON.stringify({
            landingId,
            nodeId: card.dataset.ltCheckoutCard || '',
            skuIndex: Number(sku?.value || '0'),
            couponCode: coupon?.value.trim() || '',
            locale: rootEl.dataset.ltLocale || 'zh-CN',
            variantKey: rootEl.dataset.ltVariant || 'A',
            buyerEmail,
            buyerName,
          }),
        })
        const data = await res.json().catch(() => ({}))
        if (res.status === 400 && data?.code === 'lt_buyer_email_required' && inlineBox) {
          inlineBox.hidden = false
          emailInput?.focus()
          showMsg(english ? 'Please enter your email to receive the order & delivery.' : (data.message || '请填写联系邮箱后再继续支付。'), true)
          return
        }
        if (res.status === 401 && data?.data?.loginUrl) {
          showMsg(english ? 'Please log in first. Redirecting...' : '请先登录账号，正在跳转登录页…')
          window.location.href = data.data.loginUrl
          return
        }
        if (!res.ok || !data?.checkoutUrl) {
          showMsg(data?.message || (english ? 'Checkout is temporarily unavailable.' : '暂时无法发起支付，请稍后再试。'), true)
          return
        }
        showMsg(english ? 'Order created. Redirecting to checkout...' : '订单已创建，正在跳转收银台…')
        window.location.href = data.checkoutUrl
      } catch {
        showMsg(english ? 'Network error. Please try again.' : '网络异常，请稍后重试。', true)
      } finally {
        busy = false
        refreshOffer()
      }
    })
  })
}

export function mountConversion(root: ParentNode = document): void {
  initPopups(root)
  initStickyShowcase(root)
  initAnimations(root)
  initLeadForms(root)
  initCopyButtons(root)
  initWaitlists(root)
  initCheckoutCards(root)
}

mountConversion(document)
initStickyCta()
document.addEventListener('lt:mount', (e: Event) => {
  const detail = (e as CustomEvent)?.detail
  if (detail?.root) mountConversion(detail.root)
})
