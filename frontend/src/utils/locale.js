import { i18n } from '@/i18n'

/**
 * BCP-47 tag for Intl / toLocale*String that follows the EN / SW switch.
 *
 * Dates were formatted with a hard-coded 'sw-TZ' or 'en-GB' in ~50 places, so the
 * English UI showed Swahili month names (and the Swahili UI English ones) after a
 * switch. Reading i18n.global.locale.value here also makes any template or
 * computed that calls this re-render when the language changes.
 */
export function intlLocale() {
  return i18n.global.locale.value === 'sw' ? 'sw-TZ' : 'en-GB'
}

/** Month name (1-12) in the active language, e.g. "October" / "Oktoba". */
export function monthName(month, style = 'long') {
  const n = Number(month)
  if (!n || n < 1 || n > 12) return String(month ?? '')
  return new Intl.DateTimeFormat(intlLocale(), { month: style }).format(new Date(2000, n - 1, 1))
}
