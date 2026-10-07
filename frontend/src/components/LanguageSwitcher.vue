<script setup>
import { useI18n } from 'vue-i18n'
import { setLocale } from '@/i18n'

// EN / SW toggle for pages that sit outside the app header (login, landing,
// subscription wall) — the header's own dropdown is the only other switch.
defineProps({ floating: { type: Boolean, default: false } })

const { t, locale } = useI18n()
</script>

<template>
  <div class="lang-switch" :class="{ 'lang-switch--floating': floating }" role="group" :aria-label="t('common.language')">
    <button type="button" class="lang-btn" :class="{ active: locale === 'sw' }"
            :aria-pressed="locale === 'sw'" title="Kiswahili" @click="setLocale('sw')">🇹🇿 SW</button>
    <button type="button" class="lang-btn" :class="{ active: locale === 'en' }"
            :aria-pressed="locale === 'en'" title="English" @click="setLocale('en')">🇬🇧 EN</button>
  </div>
</template>

<style scoped>
.lang-switch {
  display: inline-flex;
  gap: 2px;
  padding: 3px;
  border-radius: 999px;
  background: rgba(0, 0, 0, 0.35);
  backdrop-filter: blur(6px);
}
.lang-switch--floating {
  position: fixed;
  top: 14px;
  right: 14px;
  z-index: 50;
}
.lang-btn {
  border: 0;
  background: transparent;
  color: rgba(255, 255, 255, 0.8);
  font-size: 0.78rem;
  font-weight: 700;
  line-height: 1;
  padding: 7px 11px;
  border-radius: 999px;
  cursor: pointer;
  min-height: 32px;
}
.lang-btn.active {
  background: #fff;
  color: #0d3d26;
}
.lang-btn:focus-visible {
  outline: 2px solid #fcd116;
  outline-offset: 2px;
}
</style>
