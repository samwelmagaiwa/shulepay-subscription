import { i18n } from '@/i18n'

/**
 * Display text for codes the API sends raw (payment method, ...), in the active
 * language. Falls back to the raw code so an unknown value is still visible.
 */
export function paymentMethodLabel(method) {
  if (!method) return '—'
  const key = `payments.methods.${method}`
  return i18n.global.te(key) ? i18n.global.t(key) : String(method)
}
