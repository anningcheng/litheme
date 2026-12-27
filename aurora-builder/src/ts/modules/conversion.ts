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

    card.querySelector('[data-lt-step-next]')?.addEventListener('click', () => {
      if (!pane1) return
      const inputs = Array.from(pane1.querySelectorAll<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>('input,textarea,select'))
      for (const el of inputs) {
        if (el.hasAttribute('required') && !el.value.trim()) {
          showMsg('请先完整填写第 1 步中的必填信息。', true)
          el.focus()
          return
        }
      }
      if (msgBox) msgBox.hidden = true
      setStep(2)
    })

    card.querySelector('[data-lt-step-prev]')?.addEventListener('click', () => setStep(1))

    form.addEventListener('submit', async (event) => {
      event.preventDefault()
      if (isPreview()) {
        showMsg('编辑预览模式下不会真实入库；发布后访客提交将自动进入线索 CRM 并触发通知。', false)
        return
      }
      const fd = new FormData(form)
      const fields: Record<string, string> = {}
      let hp = ''
      fd.forEach((val, key) => {
        if (key === '_lt_hp') hp = String(val)
        else fields[key] = String(val).trim()
      })
      const requiredEls = Array.from(form.querySelectorAll<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>('[required]'))
      for (const el of requiredEls) {
        if (!el.value.trim()) {
          showMsg('请完整填写所有必填项。', true)
          el.focus()
          return
        }
      }

      const rootEl = document.documentElement
      const landingId = Number(rootEl.dataset.ltLandingId || '0')
      const endpoint = rootEl.dataset.ltLeadsApi || `${(window as any).LithemeFront?.restUrl || '/wp-json/litheme/v1/'}public/leads`
      let utm: Record<string, string> = {}
      try {
        utm = JSON.parse(sessionStorage.getItem(`lt:utm:${landingId}`) || '{}')
      } catch {}

      const submitBtn = form.querySelector<HTMLButtonElement>('button[type="submit"]')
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
        if (!res.ok) {
          showMsg(data?.message || '提交失败，请稍后重试。', true)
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
        showMsg('网络异常，请稍后重试。', true)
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

      if (!isPreview()) {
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

export function mountConversion(root: ParentNode = document): void {
  initPopups(root)
  initStickyShowcase(root)
  initAnimations(root)
  initLeadForms(root)
  initCopyButtons(root)
  initWaitlists(root)
}

mountConversion(document)
initStickyCta()
document.addEventListener('lt:mount', (e: Event) => {
  const detail = (e as CustomEvent)?.detail
  if (detail?.root) mountConversion(detail.root)
})
