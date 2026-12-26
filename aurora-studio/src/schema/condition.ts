import type { Condition, FieldSchema } from '../types'

function evaluate(condition: Condition, model: Record<string, any>): boolean {
  if ('all' in condition) {
    return condition.all.every((item) => evaluate(item, model))
  }
  if ('any' in condition) {
    return condition.any.some((item) => evaluate(item, model))
  }

  const value = model?.[condition.field]
  switch (condition.op) {
    case 'eq':
      return String(value) === String(condition.value)
    case 'neq':
      return String(value) !== String(condition.value)
    case 'truthy':
      return !!value && value !== '0' && value !== 0
    case 'notEmpty':
      return value !== undefined && value !== null && value !== '' && !(Array.isArray(value) && value.length === 0)
    case 'empty':
      return value === undefined || value === null || value === '' || (Array.isArray(value) && value.length === 0)
    default:
      return true
  }
}

/** Evaluate a field-level condition against the current form model. */
export function isFieldVisible(field: FieldSchema, model: Record<string, any>): boolean {
  if (!field.condition) return true
  return evaluate(field.condition, model || {})
}
