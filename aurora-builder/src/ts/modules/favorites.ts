const form = document.querySelector<HTMLFormElement>('form#lt-favorite')
form?.addEventListener('submit', async (event) => {
  event.preventDefault()
  const button = form.querySelector('button')!
  if (button.disabled) return
  const status = form.querySelector<HTMLElement>('[role="status"]')!
  status.textContent = ''
  button.disabled = true
  try {
    const response = await fetch(form.action, {
      method: 'POST',
      mode: 'same-origin',
      headers: { Accept: 'application/json' },
      body: new FormData(form),
    })
    const result = await response.json()
    if (!response.ok || !result.success || typeof result.data?.saved !== 'boolean') {
      status.textContent = typeof result.data === 'string' ? result.data : '收藏状态未确认，请刷新页面。'
      return
    }
    const saved = result.data.saved
    form.querySelector<HTMLInputElement>('[name="lt_favorite"]')!.value = saved ? '0' : '1'
    button.setAttribute('aria-pressed', String(saved))
    button.querySelector('span')!.textContent = saved ? '已收藏' : '收藏'
  } catch {
    status.textContent = '收藏状态未确认，请检查网络并刷新页面。'
  } finally {
    button.disabled = false
  }
})
