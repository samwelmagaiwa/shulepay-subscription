<script setup>
import { ref, computed, onMounted } from 'vue'
import api from '@/services/api'

const schools = ref([])
const loading = ref(false)
const error = ref('')
const search = ref('')
const filterStatus = ref('')

// Activate modal
const showActivate = ref(false)
const activateTarget = ref(null)
const activating = ref(false)
const activateError = ref('')
const activateForm = ref({ months: 3, amount: '', reference: '', plan: 'basic' })

// Suspend confirm
const showSuspend = ref(false)
const suspendTarget = ref(null)
const suspending = ref(false)

onMounted(load)

async function load() {
  loading.value = true
  error.value = ''
  try {
    const res = await api.get('/superadmin/subscriptions')
    schools.value = res.data.data
  } catch (e) {
    error.value = e.response?.data?.message || 'Imeshindwa kupakua data.'
  } finally {
    loading.value = false
  }
}

const filtered = computed(() => {
  return schools.value.filter(s => {
    const matchSearch = !search.value || s.name.toLowerCase().includes(search.value.toLowerCase())
    const subStatus = resolveStatus(s)
    const matchFilter = !filterStatus.value || subStatus === filterStatus.value
    return matchSearch && matchFilter
  })
})

function resolveStatus(school) {
  const sub = school.subscription
  if (!sub) return 'none'
  if (!sub.is_active) {
    if (sub.status === 'suspended') return 'suspended'
    if (sub.status === 'trial') return 'trial_expired'
    return 'expired'
  }
  return sub.status // 'trial' | 'active' | 'grace'
}

function statusLabel(school) {
  const s = resolveStatus(school)
  const map = {
    none: 'Haijasajiliwa',
    trial: 'Trial',
    trial_expired: 'Trial Imekwisha',
    active: 'Active',
    grace: 'Grace Period',
    expired: 'Imekwisha',
    suspended: 'Imesimamishwa',
  }
  return map[s] || s
}

function statusClass(school) {
  const s = resolveStatus(school)
  const map = {
    active: 'badge-active',
    trial: 'badge-trial',
    grace: 'badge-grace',
    expired: 'badge-expired',
    trial_expired: 'badge-expired',
    suspended: 'badge-suspended',
    none: 'badge-none',
  }
  return map[s] || 'badge-none'
}

function expiryDate(school) {
  const sub = school.subscription
  if (!sub) return '—'
  if (sub.status === 'trial') return sub.trial_ends_at ? fmtDate(sub.trial_ends_at) : '—'
  return sub.expires_at ? fmtDate(sub.expires_at) : '—'
}

function fmtDate(d) {
  if (!d) return '—'
  return new Date(d).toLocaleDateString('sw-TZ', { day: '2-digit', month: 'short', year: 'numeric' })
}

function fmtAmount(cents) {
  if (!cents) return '—'
  return 'TZS ' + (cents / 100).toLocaleString('en-TZ')
}

// ── Activate flow ────────────────────────────────────────────────────────────

function openActivate(school) {
  activateTarget.value = school
  activateForm.value = { months: 3, amount: '', reference: '', plan: 'basic' }
  activateError.value = ''
  showActivate.value = true
}

function closeActivate() {
  showActivate.value = false
  activateTarget.value = null
}

const activateSummary = computed(() => {
  const amt = parseFloat(activateForm.value.amount) || 0
  return amt > 0 ? `TZS ${amt.toLocaleString('en-TZ')}` : '—'
})

async function confirmActivate() {
  activateError.value = ''
  if (!activateForm.value.reference.trim()) {
    activateError.value = 'Weka nambari ya malipo (reference).'
    return
  }
  if (!activateForm.value.amount || parseFloat(activateForm.value.amount) <= 0) {
    activateError.value = 'Weka kiasi cha malipo.'
    return
  }

  activating.value = true
  try {
    const amountCents = Math.round(parseFloat(activateForm.value.amount) * 100)
    await api.post(`/superadmin/schools/${activateTarget.value.id}/subscription/activate`, {
      months: activateForm.value.months,
      amount_cents: amountCents,
      reference: activateForm.value.reference,
      plan: activateForm.value.plan,
    })
    closeActivate()
    await load()
  } catch (e) {
    activateError.value = e.response?.data?.message || 'Imeshindwa. Jaribu tena.'
  } finally {
    activating.value = false
  }
}

// ── Suspend flow ─────────────────────────────────────────────────────────────

function openSuspend(school) {
  suspendTarget.value = school
  showSuspend.value = true
}

function closeSuspend() {
  showSuspend.value = false
  suspendTarget.value = null
}

async function confirmSuspend() {
  suspending.value = true
  try {
    await api.post(`/superadmin/schools/${suspendTarget.value.id}/subscription/suspend`)
    closeSuspend()
    await load()
  } catch (e) {
    closeSuspend()
  } finally {
    suspending.value = false
  }
}

async function unsuspend(school) {
  try {
    await api.post(`/superadmin/schools/${school.id}/subscription/unsuspend`)
    await load()
  } catch {}
}
</script>

<template>
  <div class="sub-page">
    <div class="page-header">
      <h2>Usimamizi wa Subscription</h2>
      <button class="btn-refresh" @click="load" :disabled="loading">
        {{ loading ? 'Inapakia…' : '↻ Refresh' }}
      </button>
    </div>

    <div class="filters">
      <input v-model="search" placeholder="Tafuta shule…" class="search-input" />
      <select v-model="filterStatus" class="filter-select">
        <option value="">Hali zote</option>
        <option value="active">Active</option>
        <option value="trial">Trial</option>
        <option value="expired">Imekwisha</option>
        <option value="trial_expired">Trial Imekwisha</option>
        <option value="suspended">Imesimamishwa</option>
        <option value="none">Haijasajiliwa</option>
      </select>
    </div>

    <p v-if="error" class="error-msg">{{ error }}</p>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Shule</th>
            <th>Hali</th>
            <th>Plan</th>
            <th>Inaisha</th>
            <th>Malipo ya Mwisho</th>
            <th>Reference</th>
            <th>Hatua</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="loading"><td colspan="7" class="center">Inapakia…</td></tr>
          <tr v-else-if="filtered.length === 0"><td colspan="7" class="center">Hakuna shule zilizopatikana.</td></tr>
          <tr v-for="school in filtered" :key="school.id">
            <td>
              <div class="school-name">{{ school.name }}</div>
              <div class="school-slug">{{ school.slug }}.shulepay.nexoryatech.com</div>
            </td>
            <td><span :class="['badge', statusClass(school)]">{{ statusLabel(school) }}</span></td>
            <td>{{ school.subscription?.plan ?? '—' }}</td>
            <td>{{ expiryDate(school) }}</td>
            <td>{{ fmtAmount(school.subscription?.amount_cents) }}</td>
            <td class="ref-cell">{{ school.subscription?.payment_reference ?? '—' }}</td>
            <td>
              <div class="action-btns">
                <button class="btn-activate" @click="openActivate(school)">
                  {{ resolveStatus(school) === 'active' ? 'Ongeza Muda' : 'Washa' }}
                </button>
                <button
                  v-if="resolveStatus(school) !== 'suspended' && school.subscription"
                  class="btn-suspend"
                  @click="openSuspend(school)"
                >Simamisha</button>
                <button
                  v-if="resolveStatus(school) === 'suspended'"
                  class="btn-unsuspend"
                  @click="unsuspend(school)"
                >Rudisha</button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Activate Modal -->
    <div v-if="showActivate" class="modal-overlay" @click.self="closeActivate">
      <div class="modal">
        <h3>{{ resolveStatus(activateTarget) === 'active' ? 'Ongeza Muda' : 'Washa Subscription' }}</h3>
        <p class="modal-school">{{ activateTarget?.name }}</p>

        <div class="form-group">
          <label>Miezi</label>
          <select v-model="activateForm.months">
            <option v-for="m in [1,2,3,6,12]" :key="m" :value="m">{{ m }} {{ m === 1 ? 'mwezi' : 'miezi' }}</option>
          </select>
        </div>

        <div class="form-group">
          <label>Plan</label>
          <select v-model="activateForm.plan">
            <option value="basic">Basic</option>
            <option value="pro">Pro</option>
            <option value="enterprise">Enterprise</option>
          </select>
        </div>

        <div class="form-group">
          <label>Kiasi (TZS)</label>
          <input v-model="activateForm.amount" type="number" min="0" placeholder="e.g. 196000" />
          <span class="amount-preview">{{ activateSummary }}</span>
        </div>

        <div class="form-group">
          <label>Reference ya Malipo</label>
          <input v-model="activateForm.reference" placeholder="e.g. M-Pesa: QWE1234ABC" />
        </div>

        <p v-if="activateError" class="error-msg">{{ activateError }}</p>

        <div class="modal-actions">
          <button class="btn-cancel" @click="closeActivate">Ghairi</button>
          <button class="btn-confirm" @click="confirmActivate" :disabled="activating">
            {{ activating ? 'Inawasha…' : 'Thibitisha & Washa' }}
          </button>
        </div>
      </div>
    </div>

    <!-- Suspend Confirm -->
    <div v-if="showSuspend" class="modal-overlay" @click.self="closeSuspend">
      <div class="modal modal--sm">
        <h3>Simamisha Akaunti</h3>
        <p>Una uhakika wa kusimamisha <strong>{{ suspendTarget?.name }}</strong>? Watumiaji wa shule hii hawataweza kuingia mara moja.</p>
        <div class="modal-actions">
          <button class="btn-cancel" @click="closeSuspend">Ghairi</button>
          <button class="btn-danger" @click="confirmSuspend" :disabled="suspending">
            {{ suspending ? 'Inasimamisha…' : 'Ndio, Simamisha' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.sub-page { padding: 1.5rem; }

.page-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 1.25rem;
}

.page-header h2 { margin: 0; font-size: 1.25rem; font-weight: 700; }

.btn-refresh {
  background: transparent;
  border: 1px solid #334155;
  color: #94a3b8;
  padding: 0.4rem 0.9rem;
  border-radius: 6px;
  cursor: pointer;
  font-size: 0.85rem;
}
.btn-refresh:hover { border-color: #64748b; color: #e2e8f0; }

.filters {
  display: flex;
  gap: 0.75rem;
  margin-bottom: 1.25rem;
  flex-wrap: wrap;
}

.search-input, .filter-select {
  padding: 0.45rem 0.75rem;
  border-radius: 6px;
  border: 1px solid #334155;
  background: #1e293b;
  color: #e2e8f0;
  font-size: 0.875rem;
}
.search-input { flex: 1; min-width: 200px; }

.table-wrap { overflow-x: auto; }

table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.875rem;
}
thead th {
  text-align: left;
  padding: 0.6rem 0.75rem;
  background: #1e293b;
  color: #64748b;
  font-weight: 600;
  font-size: 0.75rem;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  border-bottom: 1px solid #334155;
}
tbody tr { border-bottom: 1px solid #1e293b; }
tbody tr:hover { background: #1e293b44; }
tbody td { padding: 0.65rem 0.75rem; color: #cbd5e1; vertical-align: middle; }

.school-name { font-weight: 600; color: #e2e8f0; }
.school-slug { font-size: 0.75rem; color: #475569; }

.ref-cell { font-family: monospace; font-size: 0.8rem; }

.center { text-align: center; padding: 2rem; color: #475569; }

/* Status badges */
.badge {
  display: inline-block;
  padding: 0.2rem 0.65rem;
  border-radius: 999px;
  font-size: 0.75rem;
  font-weight: 600;
  white-space: nowrap;
}
.badge-active   { background: #064e3b; color: #6ee7b7; }
.badge-trial    { background: #1e3a5f; color: #93c5fd; }
.badge-grace    { background: #451a03; color: #fcd34d; }
.badge-expired  { background: #450a0a; color: #fca5a5; }
.badge-suspended{ background: #3b0764; color: #d8b4fe; }
.badge-none     { background: #1e293b; color: #475569; }

/* Action buttons */
.action-btns { display: flex; gap: 0.4rem; flex-wrap: wrap; }

.btn-activate {
  background: #1d4ed8;
  color: #fff;
  border: none;
  padding: 0.3rem 0.75rem;
  border-radius: 5px;
  cursor: pointer;
  font-size: 0.8rem;
}
.btn-activate:hover { background: #2563eb; }

.btn-suspend {
  background: transparent;
  border: 1px solid #7c3aed;
  color: #a78bfa;
  padding: 0.3rem 0.75rem;
  border-radius: 5px;
  cursor: pointer;
  font-size: 0.8rem;
}
.btn-suspend:hover { background: #4c1d95; }

.btn-unsuspend {
  background: #065f46;
  color: #6ee7b7;
  border: none;
  padding: 0.3rem 0.75rem;
  border-radius: 5px;
  cursor: pointer;
  font-size: 0.8rem;
}

/* Modal */
.modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0,0,0,0.6);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 1000;
  padding: 1rem;
}

.modal {
  background: #1e293b;
  border: 1px solid #334155;
  border-radius: 12px;
  padding: 1.75rem;
  width: 100%;
  max-width: 420px;
}
.modal--sm { max-width: 360px; }

.modal h3 { margin: 0 0 0.25rem; font-size: 1.1rem; font-weight: 700; }
.modal-school { color: #94a3b8; margin: 0 0 1.25rem; font-size: 0.9rem; }

.form-group { margin-bottom: 1rem; }
.form-group label {
  display: block;
  font-size: 0.8rem;
  color: #64748b;
  margin-bottom: 0.3rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}
.form-group input, .form-group select {
  width: 100%;
  padding: 0.5rem 0.75rem;
  border-radius: 6px;
  border: 1px solid #334155;
  background: #0f172a;
  color: #e2e8f0;
  font-size: 0.9rem;
  box-sizing: border-box;
}
.amount-preview { font-size: 0.8rem; color: #4ade80; margin-top: 0.25rem; display: block; }

.modal-actions { display: flex; gap: 0.75rem; margin-top: 1.25rem; justify-content: flex-end; }

.btn-cancel {
  background: transparent;
  border: 1px solid #334155;
  color: #94a3b8;
  padding: 0.5rem 1rem;
  border-radius: 6px;
  cursor: pointer;
}
.btn-confirm {
  background: #1d4ed8;
  color: #fff;
  border: none;
  padding: 0.5rem 1.25rem;
  border-radius: 6px;
  cursor: pointer;
  font-weight: 600;
}
.btn-confirm:disabled { opacity: 0.6; cursor: not-allowed; }
.btn-danger {
  background: #991b1b;
  color: #fff;
  border: none;
  padding: 0.5rem 1.25rem;
  border-radius: 6px;
  cursor: pointer;
  font-weight: 600;
}

.error-msg { color: #f87171; font-size: 0.85rem; margin: 0.5rem 0; }
</style>
