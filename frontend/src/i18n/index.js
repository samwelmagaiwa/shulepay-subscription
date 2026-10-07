import { createI18n } from 'vue-i18n'
import en from './en.js'
import sw from './sw.js'

export const SUPPORTED_LOCALES = ['en', 'sw']

function readSavedLocale() {
  try {
    const saved = localStorage.getItem('shulepay_lang')
    return SUPPORTED_LOCALES.includes(saved) ? saved : 'en'
  } catch {
    // Storage can be blocked (private mode, embedded views) — fall back to English.
    return 'en'
  }
}

const saved = readSavedLocale()

export const i18n = createI18n({
  legacy: false,
  locale: saved,
  fallbackLocale: 'en',
  messages: { en, sw },
})

// <html lang> is otherwise only touched on a manual switch, so a user who had
// chosen Swahili last visit started every session announced to screen readers
// and browser translation as English.
if (typeof document !== 'undefined') {
  document.documentElement.setAttribute('lang', saved)
}

export function setLocale(lang) {
  if (!SUPPORTED_LOCALES.includes(lang)) return
  i18n.global.locale.value = lang
  try {
    localStorage.setItem('shulepay_lang', lang)
  } catch {
    // Not persisted, but the switch still applies for this session.
  }
  document.documentElement.setAttribute('lang', lang)
}
