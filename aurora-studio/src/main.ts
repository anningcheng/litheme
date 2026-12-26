/**
 * Vue admin entry. Loaded as an ES module only on Litheme's two admin
 * screens; Naive UI components are registered selectively and the two screens
 * are code-split via dynamic imports in App.vue.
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
