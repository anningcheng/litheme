/**
 * Vue 管理后台入口。仅作为 ES 模块加载到 Litheme 的两个管理后台页面；
 * Naive UI 组件按需注册，这两个页面在 App.vue 中
 * 通过动态导入进行代码分割。
 */
import { createApp } from 'vue'
import { createPinia } from 'pinia'
import {
  NAlert,
  NButton,
  NCheckbox,
  NColorPicker,
  NConfigProvider,
  NForm,
  NFormItem,
  NInput,
  NInputNumber,
  NMessageProvider,
  NModal,
  NPopconfirm,
  NPopover,
  NSelect,
  NSlider,
  NSpin,
  NSwitch,
} from 'naive-ui'
import App from './App.vue'
import '@/styles/base/index.css'

const mount = document.getElementById('lt-admin-app')

if (mount) {
  const app = createApp(App).use(createPinia())
  const components = {
    NAlert,
    NButton,
    NCheckbox,
    NColorPicker,
    NConfigProvider,
    NForm,
    NFormItem,
    NInput,
    NInputNumber,
    NMessageProvider,
    NModal,
    NPopconfirm,
    NPopover,
    NSelect,
    NSlider,
    NSpin,
    NSwitch,
  }
  for (const [name, component] of Object.entries(components)) {
    app.component(name, component)
  }
  app.mount(mount)
}
