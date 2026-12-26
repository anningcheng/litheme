document.addEventListener('change', ({target})=>{
  const box=target.closest('.lt-menu-meta')
  if(!box)return
  if(target.matches('.lt-menu-style-card input')){
    box.querySelectorAll('.lt-menu-style-card').forEach(label=>label.classList.toggle('is-selected',label.contains(target)))
  }
  if(target.matches('.lt-menu-adv-select')){
    for(const type of ['flag','btn'])box.querySelector('.lt-menu-adv-'+type).style.display=type===target.value?'':'none'
  }
})
document.addEventListener('click',event=>{
  const button=event.target.closest('.lt-menu-upload-btn')
  if(!button || !window.wp?.media)return
  const input=button.parentElement.querySelector('.lt-menu-image-input')
  const frame=wp.media({title:'选择导航图片',button:{text:'使用此图片'},multiple:false})
  frame.on('select',()=>{
    const item=frame.state().get('selection').first()
    if(item) {
      input.value=item.toJSON().url
      input.dispatchEvent(new Event('change',{bubbles:true}))
    }
  })
  frame.open()
})
