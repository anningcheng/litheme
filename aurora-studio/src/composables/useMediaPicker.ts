import { ref, watch, type Ref } from 'vue'

export interface MediaItem {
  id: number
  url: string
  alt?: string
  title?: string
  sizes?: Record<string, { url?: string }>
}

export interface MediaPickOptions {
  title?: string
  buttonText?: string
  type?: string
  multiple?: boolean
}

type MediaPickerHandler = (options: MediaPickOptions) => Promise<MediaItem[]>

let customPickerHandler: MediaPickerHandler | null = null

/**
 * Register a custom media picker (used by the standalone SaaS Tenant Media Vault
 * so all schema MediaField/UploadField controls bypass wp.media seamlessly).
 */
export function registerMediaPickerHandler(handler: MediaPickerHandler | null): void {
  customPickerHandler = handler
}

/**
 * Open the active media library (SaaS Tenant Media Vault or WordPress media modal)
 * and resolve selected items.
 */
export function pickMedia(options: MediaPickOptions = {}): Promise<MediaItem[]> {
  if (customPickerHandler) {
    return customPickerHandler(options)
  }
  return new Promise((resolve) => {
    const wp = window.wp
    if (!wp || !wp.media) {
      resolve([])
      return
    }

    const frame = wp.media({
      frame: 'select',
      title: options.title || '选择媒体',
      button: { text: options.buttonText || '使用此文件' },
      multiple: !!options.multiple,
      library: { type: options.type || 'image' },
    })

    let settled = false
    const onDocumentClick = (event: MouseEvent) => {
      const target = event.target as HTMLElement | null
      const button = target && typeof target.closest === 'function'
        ? target.closest<HTMLButtonElement>('.media-modal .media-button-select')
        : null
      if (!button || button.disabled) return

      // Read the active frame state's selection directly. This is resilient to
      // WordPress re-rendering its toolbar button after switching to Library.
      const selection = frame.state?.()?.get?.('selection')?.toJSON?.()
      const items = Array.isArray(selection) ? (selection as MediaItem[]) : []
      if (!items.length) return

      // This handler owns the confirmation click; stop WordPress's internal
      // toolbar handler from running a second close/select cycle.
      event.preventDefault()
      event.stopPropagation()
      event.stopImmediatePropagation()

      finish(items)
      try {
        frame.close()
      } catch {
        // Frame teardown is best-effort; the resolved promise already carries data.
      }

      // Defensive cleanup for WordPress media modal versions that leave the
      // backdrop visible after a programmatic close.
      window.setTimeout(() => {
        document.querySelectorAll<HTMLElement>('.media-modal, .media-modal-backdrop').forEach((el) => {
          el.style.display = 'none'
        })
        document.body.classList.remove('modal-open')
      }, 60)
    }

    function cleanup(): void {
      document.removeEventListener('click', onDocumentClick, true)
    }

    function finish(items: MediaItem[]) {
      if (settled) return
      settled = true
      cleanup()
      resolve(items)
    }

    frame.on('select', () => {
      const selection = frame.state().get('selection').toJSON()
      finish(Array.isArray(selection) ? (selection as MediaItem[]) : [])
    })
    frame.on('close', () => finish([]))
    document.addEventListener('click', onDocumentClick, true)
    frame.open()

    // WordPress may open a programmatic media frame on the Upload tab first.
    // Switch to the library grid once the modal is in the DOM so authors land
    // on their existing images immediately (the Upload tab remains available).
    window.setTimeout(() => {
      const modal = document.querySelector('.media-modal')
      if (!modal) return
      const libraryTab = Array.from(modal.querySelectorAll<HTMLElement>('.media-menu-item'))
        .find((el) => /媒体库|Media Library/i.test(el.textContent || ''))
      const uploaderVisible = !!modal.querySelector('.uploader-inline')
      if (libraryTab && uploaderVisible && !libraryTab.classList.contains('active')) {
        libraryTab.click()
      }
    }, 120)
  })
}

/**
 * Resolve an attachment ID to a preview URL through wp.media's cached models.
 * Safe when the media scripts are unavailable (returns an empty URL).
 */
export function useAttachmentUrl(id: Ref<number | string | null | undefined>) {
  const url = ref('')
  let request = 0

  async function load(): Promise<void> {
    const numeric = Number(id.value) || 0
    const current = ++request
    if (!numeric) {
      url.value = ''
      return
    }
    const wp = window.wp
    if (!wp || !wp.media || !wp.media.attachment) {
      url.value = ''
      return
    }
    try {
      const attachment = wp.media.attachment(numeric)
      await attachment.fetch()
      if (current !== request) return
      const data = typeof attachment.toJSON === 'function' ? attachment.toJSON() : attachment.attributes || {}
      url.value = data?.sizes?.medium?.url || data?.sizes?.large?.url || data?.url || ''
    } catch {
      if (current === request) url.value = ''
    }
  }

  watch(id, () => { void load() }, { immediate: true })
  return url
}
