interface Window {
  LithemeFront: { assets: string; postLightbox: '0' | '1' }
  wp?: {
    media(options: object): {
      on(event: 'select', listener: () => void): void
      state(): { get(key: 'selection'): { first(): { toJSON(): { url: string } } | undefined } }
      open(): void
    }
  }
}
interface DocumentEventMap {
  'lt:mount': CustomEvent<{ root: Element }>
  'lt:unmount': CustomEvent<{ root: Element }>
}
declare module '*.css'
declare module '*.scss'
// The 1.0.3 package's declaration imports its uncompiled Vue source.
declare module 'vue-cropper/dist/vue-cropper.es.js' {
  export const VueCropper: import('vue').Component
}
