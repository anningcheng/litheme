/// <reference types="vite/client" />

import type { AppConfig } from './types'

declare global {
  interface Window {
    LithemeStudio?: AppConfig
    wp?: any
    tinymce?: any
    jQuery?: any
  }
}

declare module '*.vue' {
  import type { DefineComponent } from 'vue'
  const component: DefineComponent<Record<string, unknown>, Record<string, unknown>, any>
  export default component
}

export {}
