import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import CoreuiVue from '@coreui/vue'
import CIcon from '@coreui/icons-vue'
import { iconsSet as icons } from '@/assets/icons'
import { useAuthStore } from '@/stores/auth'
import { useBrandingStore } from '@/stores/branding'
import { useSchoolStore } from '@/stores/school'
import { useSubscriptionStore } from '@/stores/subscription'
import { i18n } from '@/i18n'
import { localiseCoreUi } from '@/i18n/coreui'
import { installModalGuard } from '@/utils/modalGuard'

const app = createApp(App)
const pinia = createPinia()

app.use(pinia)
app.use(router)
app.use(CoreuiVue)
app.use(i18n)
localiseCoreUi()
app.provide('icons', icons)
app.component('CIcon', CIcon)

// Restore auth state from localStorage (non-blocking)
const auth = useAuthStore()
const branding = useBrandingStore()
const school = useSchoolStore()
const subscription = useSubscriptionStore()

// Always re-sync user from server on startup so stale localStorage roles are corrected
if (auth.token) {
  auth.fetchMe().catch(() => auth.logout())
}
// Load branding, school list and subscription plan if logged in (non-blocking)
if (auth.token) {
  branding.watchSchool()          // installs watcher; fires immediately for current activeSchoolId
  school.fetchSchools(auth.user?.school_id)
  // Only fetch subscription for non-superadmin (tenant context)
  if (auth.user?.role !== 'superadmin') {
    subscription.fetch()
  }
}

// CoreUI's CModal can leave an invisible full-screen backdrop behind and a
// permanent scroll lock on <body>, which reads to the user as "the UI froze".
// See utils/modalGuard.js.
installModalGuard(router)

app.mount('#app')
