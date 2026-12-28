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
 * 注册自定义媒体选择器（供独立的 SaaS 租户媒体库使用，
 * 使所有字段结构中的 MediaField/UploadField 控件都能无缝绕过 wp.media）。
 */
export function registerMediaPickerHandler(handler: MediaPickerHandler | null): void {
  customPickerHandler = handler
}

/**
 * 打开当前使用的媒体库（SaaS 租户媒体库或 WordPress 媒体弹窗），
 * 并返回选中的媒体项。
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

      // 直接读取当前媒体框架状态中的选择结果，这样即使 WordPress 在切换到
      // 「媒体库」后重新渲染其工具栏按钮，也能正常处理。
      const selection = frame.state?.()?.get?.('selection')?.toJSON?.()
      const items = Array.isArray(selection) ? (selection as MediaItem[]) : []
      if (!items.length) return

      // 本次确认点击由当前处理器接管；阻止 WordPress 内部的工具栏处理器
      // 再执行一次关闭/选择流程。
      event.preventDefault()
      event.stopPropagation()
      event.stopImmediatePropagation()

      finish(items)
      try {
        frame.close()
      } catch {
        // 媒体框架销毁属于尽力而为的操作；已完成的 Promise 已经携带所选数据。
      }

      // 防御性清理：某些版本的 WordPress 媒体弹窗在以编程方式关闭后
      // 仍会残留可见的遮罩层。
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

    // WordPress 以编程方式打开媒体框架时，可能先将其打开在「上传」标签页。
    // 弹窗进入 DOM 后立即切换到媒体库网格，让作者直接看到
    // 已有图片（「上传」标签页仍可使用）。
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
 * 通过 wp.media 缓存的模型，将附件 ID 解析为预览 URL。
 * 媒体脚本不可用时可安全调用（会返回空 URL）。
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
