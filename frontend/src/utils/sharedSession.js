/**
 * Shared-session helpers
 *
 * The app runs on multiple subdomains (shule-a.shulepay.nexoryatech.com,
 * shule-b.shulepay.nexoryatech.com, …). localStorage is per-origin, so a
 * token saved on one subdomain is invisible on another.
 *
 * Solution: mirror the token + user in a cookie whose Domain attribute is set
 * to the shared parent domain (.shulepay.nexoryatech.com). Every subdomain
 * can read and write that cookie, so switching schools is a plain navigation —
 * no URL-param juggling needed.
 *
 * On localhost (dev) there is no multi-level domain, so we fall back to
 * localStorage-only and school switching reloads the same origin.
 */

function sharedDomain() {
  const host = window.location.hostname
  // localhost / 127.0.0.1 / single-label hosts → no shared domain possible
  const parts = host.split('.')
  if (parts.length < 3) return null
  // e.g. shule-a.shulepay.nexoryatech.com → .shulepay.nexoryatech.com
  return '.' + parts.slice(1).join('.')
}

function setCookie(name, value, maxAgeDays = 1) {
  const domain = sharedDomain()
  const domainAttr = domain ? `;domain=${domain}` : ''
  const secure = window.location.protocol === 'https:' ? ';Secure' : ''
  document.cookie = `${name}=${encodeURIComponent(value)};path=/${domainAttr};max-age=${maxAgeDays * 86400};SameSite=Lax${secure}`
}

function getCookie(name) {
  const match = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'))
  return match ? decodeURIComponent(match[1]) : null
}

function deleteCookie(name) {
  const domain = sharedDomain()
  const domainAttr = domain ? `;domain=${domain}` : ''
  document.cookie = `${name}=;path=/${domainAttr};max-age=0`
}

// ── Public API ────────────────────────────────────────────────────────────────

export function saveSession(token, user) {
  // localStorage: fast reactive reads within the same origin
  localStorage.setItem('shulepay_token', token)
  localStorage.setItem('shulepay_user', JSON.stringify(user))
  // Shared cookie: readable by all subdomains for cross-origin school switching
  setCookie('sp_token', token)
  setCookie('sp_user', JSON.stringify(user))
}

export function readSession() {
  // Prefer localStorage (same-origin, always fresh)
  let token = localStorage.getItem('shulepay_token')
  let userStr = localStorage.getItem('shulepay_user')

  // Fall back to shared cookie (set by another subdomain via school switch)
  if (!token || token === 'undefined' || token === 'null') {
    token = getCookie('sp_token')
    if (token) {
      // Migrate into localStorage so the rest of the app works normally
      localStorage.setItem('shulepay_token', token)
    }
  }
  if (!userStr || userStr === 'undefined' || userStr === 'null') {
    userStr = getCookie('sp_user')
    if (userStr) localStorage.setItem('shulepay_user', userStr)
  }

  let user = null
  try { user = JSON.parse(userStr) } catch { /* ignore */ }

  return {
    token: (!token || token === 'undefined' || token === 'null') ? null : token,
    user,
  }
}

export function clearSession() {
  localStorage.removeItem('shulepay_token')
  localStorage.removeItem('shulepay_user')
  deleteCookie('sp_token')
  deleteCookie('sp_user')
}
