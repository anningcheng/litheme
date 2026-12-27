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

  let writeChain: Promise<unknown> = Promise.resolve()
  let inFlightSave: { serialized: string; promise: Promise<SettingsSaveResult> } | null = null
  let opSeq = 0
  let activeOps = 0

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
    const mySeq = ++opSeq
    try {
      await writeChain.catch(() => {})
      if (mySeq !== opSeq) return
      const payload = await settingsApi.get()
      if (mySeq === opSeq) hydrate(payload)
    } finally {
      if (mySeq === opSeq) loading.value = false
    }
  }

  /**
   * Apply the server-sanitized response as the new saved baseline while
   * preserving any keys modified locally while the request was in flight.
   */
  function applySavedMerged(
    result: SettingsSaveResult,
    sentSnapshot: Record<string, any>,
    sentSerialized: string,
  ): void {
    const serverValues = cloneJson(result.values || {})
    savedState.value = JSON.stringify(serverValues)
    if (JSON.stringify(values.value) === sentSerialized) {
      values.value = serverValues
      return
    }
    const next: Record<string, any> = { ...serverValues }
    const current = values.value
    const allKeys = new Set([...Object.keys(current), ...Object.keys(sentSnapshot)])
    for (const key of allKeys) {
      if (JSON.stringify(current[key]) !== JSON.stringify(sentSnapshot[key])) {
        if (key in current) next[key] = current[key]
        else delete next[key]
      }
    }
    values.value = next
  }

  function save(): Promise<SettingsSaveResult> {
    const currentSerialized = JSON.stringify(values.value)
    if (inFlightSave && inFlightSave.serialized === currentSerialized) {
      return inFlightSave.promise
    }
    activeOps++
    saving.value = true
    const run = async (): Promise<SettingsSaveResult> => {
      const mySeq = ++opSeq
      const sentSnapshot = cloneJson(values.value)
      const sentSerialized = JSON.stringify(sentSnapshot)
      try {
        const result = await settingsApi.save(sentSnapshot)
        if (mySeq === opSeq) {
          applySavedMerged(result, sentSnapshot, sentSerialized)
        }
        return result
      } finally {
        activeOps--
        saving.value = activeOps > 0
      }
    }
    const promise = writeChain.then(run, run)
    const entry = { serialized: currentSerialized, promise }
    inFlightSave = entry
    writeChain = promise.then(
      () => {
        if (inFlightSave === entry) inFlightSave = null
      },
      () => {
        if (inFlightSave === entry) inFlightSave = null
      },
    )
    return promise
  }

  function reset(): Promise<SettingsSaveResult> {
    activeOps++
    saving.value = true
    const run = async (): Promise<SettingsSaveResult> => {
      const mySeq = ++opSeq
      const beforeReset = cloneJson(values.value)
      const beforeSerialized = JSON.stringify(beforeReset)
      try {
        const result = await settingsApi.reset()
        if (mySeq === opSeq) {
          applySavedMerged(result, beforeReset, beforeSerialized)
        }
        return result
      } finally {
        activeOps--
        saving.value = activeOps > 0
      }
    }
    const promise = writeChain.then(run, run)
    inFlightSave = null
    writeChain = promise.then(
      () => {},
      () => {},
    )
    return promise
  }

  return { schema, values, defaults, loading, saving, loaded, dirty, hydrate, load, save, reset }
})
