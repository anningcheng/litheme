import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import type { SettingsGroup, SettingsPayload, SettingsSaveResult } from '@/types'
import { settingsApi } from '@/services/api'
import { cloneJson } from '@/lib/tree'

/**
 * Theme settings store. `values` is bound directly to SchemaForm; `savedState`
 * is a serialized baseline for dirty tracking. The server is authoritative for
 * sanitization and returns the cleaned values, which become the new baseline.
 */
export const useSettingsStore = defineStore('settings', () => {
  const schema = ref<SettingsGroup[]>([])
  const values = ref<Record<string, any>>({})
  const defaults = ref<Record<string, any>>({})
  const savedState = ref('')
  const loading = ref(false)
  const saving = ref(false)
  const loaded = ref(false)

  const dirty = computed(() => loaded.value && JSON.stringify(values.value) !== savedState.value)

  function hydrate(payload: SettingsPayload): void {
    schema.value = cloneJson(payload.schema || [])
    values.value = cloneJson(payload.values || {})
    defaults.value = cloneJson(payload.defaults || {})
    savedState.value = JSON.stringify(values.value)
    loaded.value = true
  }

  async function load(): Promise<void> {
    loading.value = true
    try {
      hydrate(await settingsApi.get())
    } finally {
      loading.value = false
    }
  }

  function applySaved(result: SettingsSaveResult): void {
    values.value = cloneJson(result.values || {})
    savedState.value = JSON.stringify(values.value)
  }

  async function save(): Promise<SettingsSaveResult> {
    saving.value = true
    try {
      const result = await settingsApi.save(values.value)
      applySaved(result)
      return result
    } finally {
      saving.value = false
    }
  }

  async function reset(): Promise<SettingsSaveResult> {
    saving.value = true
    try {
      const result = await settingsApi.reset()
      applySaved(result)
      return result
    } finally {
      saving.value = false
    }
  }

  return { schema, values, defaults, loading, saving, loaded, dirty, hydrate, load, save, reset }
})
