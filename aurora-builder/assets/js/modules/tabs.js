(() => {
  function select(button) {
    const group = button.closest('[role=tablist]')
    for (const tab of group.querySelectorAll('[role=tab]')) {
      tab.setAttribute('aria-selected',String(tab===button))
      tab.tabIndex=tab===button?0:-1
      document.getElementById(tab.getAttribute('aria-controls')).hidden=tab!==button
    }
  }
  document.addEventListener('pointerover',e=>{
    const tab=e.target.closest('.lt-showcase[data-trigger=hover] [role=tab]')
    if(tab) select(tab)
  })
  document.addEventListener('click',e=>{
    const tab=e.target.closest('.lt-tabs > [role=tablist] > button')
    if(tab) select(tab)
  })
  document.addEventListener('keydown',e=>{
    if (!e.target.matches('.lt-tabs [role=tab]') || !['ArrowRight','ArrowLeft'].includes(e.key)) return
    const items=Array.from(e.target.parentElement.children)
    const target=items[(items.indexOf(e.target)+items.length+(e.key==='ArrowRight'?1:-1))%items.length]
    target.focus()
    select(target)
  })
})()
