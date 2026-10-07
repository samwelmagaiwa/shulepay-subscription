import axios from 'axios'
import { clearSession } from '@/utils/sharedSession'
import { i18n } from '@/i18n'

const api = axios.create({
  baseURL: '/api',
  headers: { 'Accept': 'application/json', 'Content-Type': 'application/json' },
  transformResponse: [
    (data) => {
      if (typeof data === 'string') {
        // Strip UTF-8 BOM that XAMPP PHP outputs before parsing
        data = data.replace(/^﻿/, '')
        try { return JSON.parse(data) } catch { return data }
      }
      return data
    },
  ],
})

api.interceptors.request.use(config => {
  const token = localStorage.getItem('shulepay_token')
  if (token) config.headers.Authorization = `Bearer ${token}`

  const schoolId = localStorage.getItem('active_school_id')
  if (schoolId && Number(schoolId) > 0) {
    config.headers['X-School-Id'] = schoolId
  }

  // Tell the API which language the user picked so server-rendered output
  // (receipt / statement / payslip PDFs, error messages) follows the EN / SW switch.
  config.headers['X-Locale'] = i18n.global.locale.value

  return config
})

api.interceptors.response.use(
  res => res,
  err => {
    const status = err.response?.status

    // Force-logout on 401 if this was an authenticated request.
    // clearSession() removes both localStorage keys AND the shared domain cookie
    // (sp_token / sp_user) so readSession() cannot restore a stale token on the
    // next page load and trigger another 401 cascade.
    if (status === 401) {
      const hadToken = !!localStorage.getItem('shulepay_token')
      clearSession()
      localStorage.removeItem('active_school_id')
      if (hadToken && !window.location.pathname.includes('/login')) {
        window.location.href = '/login'
      }
    }

    // Subscription gate — redirect to expired wall for any 402 from the tenant
    if (status === 402) {
      const code = err.response?.data?.code
      const subCodes = ['NO_SUBSCRIPTION', 'SUSPENDED', 'GRACE_EXPIRED', 'EXPIRED', 'TRIAL_EXPIRED']
      if (subCodes.includes(code) && !window.location.pathname.includes('/subscription-expired')) {
        // Pass the code so the wall page knows what message to show
        window.location.href = `/subscription-expired?code=${code}`
      }
    }

    return Promise.reject(err)
  }
)

export default api
