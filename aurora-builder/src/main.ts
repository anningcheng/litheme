import './scss/main.scss'
import './ts/appearance'
import './ts/core'
import './ts/modules/anchor'
import './ts/modules/article'
import './ts/modules/docs'
import './ts/modules/product'
import './ts/modules/favorites'
import './ts/modules/collection'
import './ts/modules/countdown'
import './ts/modules/counter'
import './ts/modules/interactions'
import './ts/modules/lightbox'
import './ts/modules/slider'
import './ts/modules/tabs'
import './ts/modules/typewriter'
import './ts/modules/video'
import './ts/modules/conversion'
import './ts/commerce-public'

const account = document.getElementById('lt-account-root')
const initial = document.getElementById('lt-account-view')
if (account && initial?.textContent) {
  // Keep both dynamic imports here. A chunk importing main.js without WordPress's
  // ?ver= suffix would run the public entry and register page handlers twice.
  const loadEditor = () => import('./vue/AvatarCropper.vue')
  import('./vue/account')
    .then(({ mount }) => mount(account, initial, loadEditor))
    .catch((error) => console.error('用户中心组件加载失败', error))
}
