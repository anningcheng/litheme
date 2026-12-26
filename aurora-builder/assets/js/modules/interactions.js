document.addEventListener('click',e=>{
  const dismiss = e.target.closest('[data-lt-dismiss]')
  if(dismiss) dismiss.closest('.lt-alert').hidden=true
})

document.addEventListener('click',e=>{
  const btn=e.target.closest('button[data-period]')
  if(!btn)return
  const pricing=btn.closest('.lt-pricing')
  pricing.querySelectorAll('[data-period]').forEach(b=>b.setAttribute('aria-pressed',String(b===btn)))
  pricing.querySelectorAll('[data-cost]').forEach(el=>el.hidden=el.dataset.cost!==btn.dataset.period)
})
