import { createI18n } from 'vue-i18n'
import en from './en.js'
import sw from './sw.js'
import purchasingEn from './purchasing.en.js'
import purchasingSw from './purchasing.sw.js'
import accessEn from './access.en.js'
import accessSw from './access.sw.js'
import examxEn from './examx.en.js'
import attendxEn from './attendx.en.js'
import attendxSw from './attendx.sw.js'
import printEn from './printing.en.js'
import printSw from './printing.sw.js'
import examxSw from './examx.sw.js'
import expensexEn from './expensex.en.js'
import budgetxEn from './budgetx.en.js'
import budgetxSw from './budgetx.sw.js'
import expensexSw from './expensex.sw.js'

const saved = localStorage.getItem('shulepay_lang') || 'en'

export const i18n = createI18n({
  legacy: false,
  locale: saved,
  fallbackLocale: 'en',
  messages: {
    en: { ...en, purchasing: purchasingEn, access: accessEn, examx: examxEn, printing: printEn, attendx: attendxEn, expensex: expensexEn, budgetx: budgetxEn },
    sw: { ...sw, purchasing: purchasingSw, access: accessSw, examx: examxSw, printing: printSw, attendx: attendxSw, expensex: expensexSw, budgetx: budgetxSw },
  },
})

export function setLocale(lang) {
  i18n.global.locale.value = lang
  localStorage.setItem('shulepay_lang', lang)
  document.documentElement.setAttribute('lang', lang)
}

/** Month name in the language the app is showing ('long' = January / Januari, 'short' = Jan). */
export function formatMonth(month, style = 'long') {
  const lang = i18n.global.locale.value === 'sw' ? 'sw-TZ' : 'en-GB'
  return new Date(2000, Number(month) - 1, 1).toLocaleString(lang, { month: style })
}
