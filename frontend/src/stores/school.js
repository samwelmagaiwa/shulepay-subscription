import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import api from '@/services/api'

export const useSchoolStore = defineStore('school', () => {
  const schools = ref([])
  const loading = ref(false)

  const activeSchoolId = ref(
    parseInt(localStorage.getItem('active_school_id')) || null,
  )

  const activeSchool = computed(() =>
    schools.value.find((s) => s.id === activeSchoolId.value) ?? null,
  )

  /**
   * Detect the school slug from the current subdomain.
   * shule-a.shulepay.nexoryatech.com → "shule-a"
   * localhost / shulepay.nexoryatech.com → null
   */
  function slugFromHostname() {
    const parts = window.location.hostname.split('.')
    if (parts.length < 2) return null            // bare localhost
    const candidate = parts[0]
    if (candidate === 'www' || candidate === '') return null
    // 2-part hostname ending in 'localhost' (e.g. stmarys.localhost) — valid subdomain
    if (parts.length === 2 && parts[1] === 'localhost') return candidate
    // Apex domain without subdomain (e.g. shulepay.nexoryatech.com) — no school slug
    if (parts.length < 3) return null
    return candidate
  }

  /** Strip subdomain from current hostname → base origin URL. */
  function baseOrigin() {
    const parts = window.location.host.split('.')
    const baseHost = parts.length > 1 ? parts.slice(1).join('.') : parts[0]
    return `${window.location.protocol}//${baseHost}`
  }

  /** Redirect to base domain, preserving path (minus the subdomain context). */
  function redirectToBase(path = '/admin/schools') {
    window.location.replace(`${baseOrigin()}${path}`)
  }

  async function fetchSchools() {
    loading.value = true
    try {
      const res = await api.get('/schools')
      const list = res.data.data ?? res.data
      schools.value = list

      const slug = slugFromHostname()

      // Subdomain present but no matching school in the list → school was deleted
      // or never existed. Get off this subdomain immediately.
      if (slug && !list.find((s) => s.slug === slug)) {
        localStorage.removeItem('active_school_id')
        redirectToBase()
        return
      }

      // Detect school from subdomain — takes priority over stored active_school_id
      // so that switching subdomains always shows the correct school in the header.
      const subdomainSchool = slug ? list.find((s) => s.slug === slug) : null
      if (subdomainSchool) {
        setActive(subdomainSchool.id)
        return
      }

      // If no active school yet, default to first in the accessible list
      if (!activeSchoolId.value && list.length > 0) {
        setActive(list[0].id)
        return
      }

      // Stored active_school_id points to a school that no longer exists — clear it
      if (activeSchoolId.value && !list.find((s) => s.id === activeSchoolId.value)) {
        setActive(list.length > 0 ? list[0].id : null)
        return
      }

      // Active school is in the list — apply its branding now that we have the data.
      if (activeSchoolId.value) {
        const active = list.find((s) => s.id === activeSchoolId.value)
        if (active?.branding) {
          import('@/stores/branding').then(({ useBrandingStore }) => {
            const brandingStore = useBrandingStore()
            if (!brandingStore.apiLoaded) {
              brandingStore.applyFromSchool(active.branding)
            }
          })
        }
      }
    } catch {
      // silently skip — user might not have access yet
    } finally {
      loading.value = false
    }
  }

  function setActive(id) {
    activeSchoolId.value = id ? Number(id) : null
    if (id) {
      localStorage.setItem('active_school_id', id)
    } else {
      localStorage.removeItem('active_school_id')
    }

    if (id) {
      import('@/stores/branding').then(({ useBrandingStore }) => {
        const brandingStore = useBrandingStore()
        // Apply branding instantly from the already-loaded school object (no API round-trip).
        // Always call — even when the school has no branding — so stale branding from the
        // previous school is cleared immediately instead of persisting until fetchBranding returns.
        const school = schools.value.find((s) => s.id === Number(id))
        brandingStore.applyFromSchool(school?.branding ?? {})
        // Then refresh from the API in the background to pick up any recent changes
        brandingStore.fetchBranding(Number(id))
      })
    }
  }

  return { schools, loading, activeSchoolId, activeSchool, fetchSchools, setActive, redirectToBase }
})
