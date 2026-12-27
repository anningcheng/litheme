import { computed, ref, shallowRef, watch } from 'vue'

interface PageQuery {
  landingId: number
  search: string
  status: string
  limit: number
  offset: number
}

// The workspace view is keyed by workspace ID. Invalidate requests on filter changes and on unmount.
export function useWorkspaceList<T>(
  fetchPage: (query: PageQuery) => Promise<{ items: T[]; total: number }>,
  initialLanding = 0,
) {
  const items = shallowRef<T[]>([])
  const search = ref('')
  const status = ref('')
  const landingId = ref(initialLanding)
  const page = ref(1)
  const pageSize = 20
  const total = ref(0)
  const pageCount = computed(() => Math.ceil(total.value / pageSize))
  const loading = ref(true)
  const error = ref('')
  const refreshKey = ref(0)
  const filtered = computed(() => !!(search.value.trim() || status.value || landingId.value))

  function refresh() {
    refreshKey.value++
  }

  function reset() {
    search.value = ''
    status.value = ''
    landingId.value = 0
  }

  watch([search, status, landingId], () => { page.value = 1 })
  watch(page, () => window.scrollTo(0, 0))
  watch([search, status, landingId, page, refreshKey], (values, previous, onCleanup) => {
    let current = true
    loading.value = true
    error.value = ''
    const delay = previous.length && values[0] !== previous[0] && values[0].trim() ? 240 : 0
    const timer = window.setTimeout(async () => {
      try {
        const result = await fetchPage({
          search: search.value.trim(), status: status.value, landingId: landingId.value, limit: pageSize, offset: (page.value - 1) * pageSize,
        })
        if (!current) return
        total.value = result.total
        if (page.value > Math.max(1, pageCount.value)) {
          page.value = Math.max(1, pageCount.value)
          return
        }
        items.value = result.items
      } catch (e) {
        if (current) error.value = (e as Error).message || '列表加载失败，请重试'
      } finally {
        if (current) loading.value = false
      }
    }, delay)
    onCleanup(() => {
      current = false
      window.clearTimeout(timer)
    })
  }, { immediate: true })

  return { items, search, status, landingId, page, pageCount, total, loading, error, filtered, refresh, reset }
}

const formatter = new Intl.DateTimeFormat('zh-CN', {
  year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
})

export function localTime(utc: string): string {
  return formatter.format(new Date(utc.replace(' ', 'T') + 'Z'))
}
