<template>
  <CContainer fluid class="p-2 p-md-3">

    <div v-if="loading" class="text-center py-5"><CSpinner color="primary" /></div>

    <div v-else-if="!children.length" class="text-center py-5 text-muted">
      <div style="font-size:3rem;">👶</div>
      <div>{{ t('dashboard.noChildren') }}</div>
    </div>

    <div v-else>
      <!-- Summary stat cards -->
      <CRow class="g-3 mb-4">
        <CCol xs="6" md="3">
          <div class="stat-card stat-purple">
            <div class="stat-icon">👶</div>
            <div class="stat-value">{{ children.length }}</div>
            <div class="stat-label">{{ t('dashboard.myChildren') }}</div>
          </div>
        </CCol>
        <CCol xs="6" md="3">
          <div class="stat-card stat-red">
            <div class="stat-icon">💳</div>
            <div class="stat-value" style="font-size:1.05rem;">{{ fmtCents(totalBalance) }}</div>
            <div class="stat-label">{{ t('dashboard.totalBalance') }}</div>
          </div>
        </CCol>
        <CCol xs="6" md="3">
          <div class="stat-card stat-green">
            <div class="stat-icon">✅</div>
            <div class="stat-value">{{ clearedCount }}</div>
            <div class="stat-label">{{ t('dashboard.feesCleared') }}</div>
          </div>
        </CCol>
        <CCol xs="6" md="3">
          <div class="stat-card stat-amber">
            <div class="stat-icon">⏳</div>
            <div class="stat-value">{{ pendingCount }}</div>
            <div class="stat-label">{{ t('dashboard.feesPending') }}</div>
          </div>
        </CCol>
      </CRow>

      <!-- Per-child cards + Recent Payments -->
      <CRow class="g-3">
        <CCol xs="12" xl="8">
          <CRow class="g-3">
            <CCol v-for="child in children" :key="child.id" xs="12" md="6" xl="6">
              <div class="child-card">
                <!-- Card header -->
                <div class="child-header">
                  <div class="child-avatar">{{ childInitials(child) }}</div>
                  <div class="flex-grow-1 overflow-hidden">
                    <div class="child-name text-truncate">{{ child.name }}</div>
                    <div class="child-meta">{{ child.school_class }} &bull; {{ child.admission_number }}</div>
                  </div>
                  <div class="child-school-badge">{{ child.school }}</div>
                </div>

                <div class="child-body" v-if="child.invoice_count">
                  <!-- Fee summary row -->
                  <div class="fee-summary-row">
                    <div class="fee-col">
                      <div class="fee-col-label">{{ t('common.total') }}</div>
                      <div class="fee-col-value">{{ fmtCents(child.billed_cents) }}</div>
                    </div>
                    <div class="fee-col">
                      <div class="fee-col-label">{{ t('invoices.amountPaid') }}</div>
                      <div class="fee-col-value text-success">{{ fmtCents(child.paid_cents) }}</div>
                    </div>
                    <div class="fee-col">
                      <div class="fee-col-label">{{ t('payments.balanceDue') }}</div>
                      <div class="fee-col-value fw-bold"
                           :style="{ color: child.balance_cents === 0 ? '#198754' : '#dc3545' }">
                        {{ fmtCents(child.balance_cents) }}
                      </div>
                    </div>
                  </div>

                  <!-- Payment progress bar -->
                  <div class="progress-wrap mb-3">
                    <div class="progress-bar-track">
                      <div class="progress-bar-fill"
                           :style="{ width: Math.min(100, Math.round(child.paid_cents / child.billed_cents * 100)) + '%',
                                     background: child.balance_cents === 0 ? '#198754' : '#16a34a' }">
                      </div>
                    </div>
                    <div class="progress-label">
                      {{ Math.round(child.paid_cents / child.billed_cents * 100) }}% {{ t('invoices.amountPaid').toLowerCase() }}
                    </div>
                  </div>

                  <!-- Per-term breakdown -->
                  <div v-if="child.terms.length" class="terms-section mb-3">
                    <div class="section-label">{{ t('dashboard.perTerm') }}</div>
                    <div v-for="tr in child.terms" :key="tr.invoice_id" class="term-row">
                      <span class="term-name">{{ tr.term || '—' }}</span>
                      <span class="term-status" :class="tr.balance_cents === 0 ? 'paid' : 'owing'">
                        {{ tr.balance_cents === 0 ? '✓ Paid' : fmtCents(tr.balance_cents) }}
                      </span>
                    </div>
                  </div>

                  <!-- Status badge -->
                  <div class="status-badge" :class="child.balance_cents === 0 ? 'badge-success' : 'badge-danger'">
                    {{ child.balance_cents === 0 ? '✅ ' + t('dashboard.allClear') : '⚠️ ' + t('dashboard.balanceOwing') }}
                  </div>
                </div>
                <div v-else class="child-body text-muted small text-center py-3">{{ t('dashboard.noInvoice') }}</div>

                <!-- Attendance strip -->
                <div class="att-strip">
                  <div class="att-strip-title">📋 {{ t('attendance.title') }} — {{ t('dashboard.last30Days') }}</div>
                  <div v-if="child.attendance?.marked_days" class="att-strip-chips">
                    <span class="att-chip-sm present">✓ {{ child.attendance.present }}</span>
                    <span class="att-chip-sm late">⏱ {{ child.attendance.late }}</span>
                    <span class="att-chip-sm absent">✕ {{ child.attendance.absent }}</span>
                    <span class="att-rate ms-auto"
                          :class="child.attendance.rate >= 80 ? 'text-success' : 'text-danger'">
                      {{ child.attendance.rate }}%
                    </span>
                  </div>
                  <div v-else class="text-muted small">{{ t('dashboard.noAttendance') }}</div>
                </div>

                <!-- Action buttons -->
                <div class="child-actions">
                  <button class="action-btn primary" @click="downloadStatement(child)" :disabled="child._downloading">
                    <CSpinner v-if="child._downloading" size="sm" />
                    <span v-else>📄</span>
                    {{ t('dashboard.downloadStatement') }}
                  </button>
                  <button class="action-btn secondary" @click="openAttendance(child)">
                    📋 {{ t('dashboard.viewAttendance') }}
                  </button>
                  <button v-if="sub.isPro" class="action-btn success" @click="openResults(child)">
                    🎓 {{ t('exams.parent.button') }}
                  </button>
                </div>
              </div>
            </CCol>
          </CRow>
        </CCol>

        <!-- Recent payments -->
        <CCol xs="12" xl="4">
          <div v-if="recentPayments.length" class="payments-panel">
            <div class="payments-header">🧾 {{ t('dashboard.recentPayments') }}</div>
            <div class="payments-list">
              <div v-for="p in recentPayments" :key="p.id" class="payment-row">
                <div class="payment-left">
                  <div class="payment-student">{{ p.student_name }}</div>
                  <div class="payment-meta">{{ p.term || '—' }} &bull; {{ p.method_label }} &bull; {{ p.paid_at || '—' }}</div>
                </div>
                <div class="payment-right">
                  <div class="payment-amount">{{ fmtCents(p.amount_cents) }}</div>
                  <CButton v-if="p.receipt_id" size="sm" color="success" variant="outline"
                           :disabled="printingId === p.receipt_id"
                           @click="printReceipt(p.student_id, p.receipt_id)"
                           style="font-size:.7rem; padding:2px 8px;">
                    <CSpinner v-if="printingId === p.receipt_id" size="sm" />
                    <span v-else>🖨</span>
                  </CButton>
                </div>
              </div>
            </div>
          </div>
        </CCol>
      </CRow>

      <CAlert v-if="actionError" color="danger" dismissible class="mt-3 py-2"
              @close="actionError = ''">
        {{ actionError }}
      </CAlert>
    </div>

    <!-- ── Attendance calendar ─────────────────────────────────────────── -->
    <CModal :visible="attOpen" @close="attOpen = false" size="lg" alignment="center">
      <CModalHeader>
        <CModalTitle>📋 {{ t('attendance.title') }} — {{ attChild?.name }}</CModalTitle>
      </CModalHeader>
      <CModalBody>
        <!-- Month navigation -->
        <div class="d-flex align-items-center justify-content-between mb-3">
          <CButton size="sm" color="light" @click="shiftMonth(-1)" :disabled="attLoading">‹</CButton>
          <div class="fw-bold">{{ attData?.month_label || '—' }}</div>
          <CButton size="sm" color="light" @click="shiftMonth(1)"
                   :disabled="attLoading || attMonth >= currentMonth">›</CButton>
        </div>

        <div v-if="attLoading" class="text-center py-5"><CSpinner color="primary" /></div>

        <template v-else-if="attData">
          <!-- Summary chips, same colour language as the staff register -->
          <div class="d-flex gap-2 flex-wrap mb-3">
            <span class="att-chip" style="background:rgba(25,135,84,.1);color:#198754;">
              ✓ {{ attData.summary.present }} {{ t('attendance.present') }}
            </span>
            <span class="att-chip" style="background:rgba(253,126,20,.1);color:#fd7e14;">
              ⏱ {{ attData.summary.late }} {{ t('attendance.late') }}
            </span>
            <span class="att-chip" style="background:rgba(220,53,69,.1);color:#dc3545;">
              ✕ {{ attData.summary.absent }} {{ t('attendance.absent') }}
            </span>
            <span v-if="attData.summary.rate !== null" class="att-chip ms-auto"
                  :style="attData.summary.rate >= 80
                    ? 'background:rgba(25,135,84,.1);color:#198754;'
                    : 'background:rgba(220,53,69,.1);color:#dc3545;'">
              {{ attData.summary.rate }}% {{ t('dashboard.attendanceRate') }}
            </span>
          </div>

          <div v-if="!attData.summary.marked_days" class="text-center text-muted py-4">
            {{ t('dashboard.noAttendanceMonth') }}
          </div>

          <template v-else>
            <!-- Calendar grid -->
            <div class="att-grid mb-2">
              <div v-for="d in weekdayLabels" :key="d" class="att-head">{{ d }}</div>
              <div v-for="b in (attData.first_weekday - 1)" :key="'b'+b" class="att-cell att-blank"></div>
              <div v-for="day in attData.days_in_month" :key="day"
                   class="att-cell" :style="dayStyle(day)" :title="dayTitle(day)">
                {{ day }}
              </div>
            </div>
            <div class="d-flex gap-3 flex-wrap small text-muted">
              <span><span class="dot" style="background:#198754;"></span> {{ t('attendance.present') }}</span>
              <span><span class="dot" style="background:#fd7e14;"></span> {{ t('attendance.late') }}</span>
              <span><span class="dot" style="background:#dc3545;"></span> {{ t('attendance.absent') }}</span>
              <span><span class="dot" style="background:#e9ecef;"></span> {{ t('dashboard.notMarked') }}</span>
            </div>

            <!-- Days needing attention -->
            <div v-if="flaggedDays.length" class="mt-3">
              <div class="text-muted text-uppercase mb-1" style="font-size:.65rem; letter-spacing:.05em;">
                {{ t('dashboard.daysNeedingAttention') }}
              </div>
              <div v-for="r in flaggedDays" :key="r.date"
                   class="d-flex justify-content-between align-items-center py-1 small"
                   style="border-bottom:1px dotted var(--cui-border-color,#e0e0e0);">
                <span>{{ r.date }}</span>
                <span class="fw-semibold" :style="{ color: statusColor(r.status) }">
                  {{ t('attendance.' + r.status) }}
                  <span v-if="r.remarks" class="text-muted fw-normal ms-1">— {{ r.remarks }}</span>
                </span>
              </div>
            </div>
          </template>
        </template>
      </CModalBody>
      <CModalFooter>
        <CButton color="secondary" variant="outline" @click="attOpen = false">{{ t('common.close') }}</CButton>
      </CModalFooter>
    </CModal>

    <ParentExamResults :visible="resultsOpen" :child="resultsChild" @close="resultsOpen = false" />
  </CContainer>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import api from '@/services/api'
import { useSubscriptionStore } from '@/stores/subscription'
import ParentExamResults from '@/components/exams/ParentExamResults.vue'

const { t } = useI18n()
const auth = useAuthStore()
const sub = useSubscriptionStore()

const children       = ref([])
const recentPayments = ref([])
const summary        = ref(null)
const loading        = ref(true)
const actionError    = ref('')
const printingId     = ref(null)

// Totals come from the server, which computes them from the same invoices it
// scoped to this parent — no client-side re-derivation to drift out of sync.
const totalBalance = computed(() => summary.value?.total_balance_cents ?? 0)
const clearedCount = computed(() => summary.value?.cleared_count ?? 0)
const pendingCount = computed(() => summary.value?.pending_count ?? 0)

function childInitials(child) {
  return (child.name || '').split(' ').filter(Boolean).map(p => p[0]).join('').toUpperCase().slice(0, 2)
}

function fmtCents(cents) {
  if (cents === null || cents === undefined) return '—'
  return 'TZS ' + Math.round(cents / 100).toLocaleString('en-TZ', { maximumFractionDigits: 0 })
}

async function downloadStatement(child) {
  child._downloading = true
  actionError.value = ''
  try {
    const resp = await api.get('/parent/statement/pdf', {
      params: { student_id: child.id },
      responseType: 'blob',
    })
    const url = window.URL.createObjectURL(new Blob([resp.data], { type: 'application/pdf' }))
    const a = document.createElement('a')
    a.href = url
    a.download = `statement-${child.admission_number || child.id}.pdf`
    document.body.appendChild(a)
    a.click()
    a.remove()
    window.URL.revokeObjectURL(url)
  } catch (e) {
    actionError.value = e?.response?.data?.message || t('common.loadFailed')
  } finally {
    child._downloading = false
  }
}

let printFrame = null

// Prints the consolidated all-terms statement for the payment's student,
// not just that one payment's receipt — so "Print Receipt" here shows the
// same full picture (every term's debt/paid/balance) the accountant's
// Invoices page prints, instead of only the single payment clicked.
// Parents use their own scoped route; the staff one is role-gated.
// Fetched via axios so the auth token is attached (a bare iframe src is not).
async function printReceipt(studentId, receiptId) {
  if (!studentId) return
  printingId.value = receiptId
  actionError.value = ''
  try {
    const { data } = await api.get(`/parent/students/${studentId}/statement-receipt`, { responseType: 'blob' })
    if (data.type && !data.type.includes('pdf')) throw new Error('Not a PDF')

    if (printFrame) printFrame.remove()
    const url = URL.createObjectURL(data)
    const frame = document.createElement('iframe')
    frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;'
    frame.src = url
    frame.onload = () => {
      try { frame.contentWindow.focus(); frame.contentWindow.print() }
      catch { window.open(url, '_blank', 'noopener') }
    }
    document.body.appendChild(frame)
    printFrame = frame
  } catch (e) {
    actionError.value = e?.response?.data?.message || t('payments.receiptPrintFailed')
  } finally {
    printingId.value = null
  }
}

// ── Attendance ──────────────────────────────────────────────────────────────
const attOpen    = ref(false)
const attChild   = ref(null)

// ── Exam results ────────────────────────────────────────────────────────────
const resultsOpen  = ref(false)
const resultsChild = ref(null)

function openResults(child) {
  resultsChild.value = child
  resultsOpen.value = true
}
const attData    = ref(null)
const attLoading = ref(false)
const attMonth   = ref('')

const currentMonth = new Date().toISOString().slice(0, 7)
const weekdayLabels = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']

// day number -> record, so the calendar can colour cells without re-scanning.
const recordsByDay = computed(() => {
  const m = {}
  for (const r of attData.value?.records || []) m[r.day] = r
  return m
})

const flaggedDays = computed(() =>
  (attData.value?.records || []).filter(r => r.status !== 'present')
)

function statusColor(status) {
  return { present: '#198754', late: '#fd7e14', absent: '#dc3545' }[status] || '#6c757d'
}

function dayStyle(day) {
  const r = recordsByDay.value[day]
  if (!r) return { background: '#e9ecef', color: '#adb5bd' }
  const c = statusColor(r.status)
  return { background: c, color: '#fff', fontWeight: '600' }
}

function dayTitle(day) {
  const r = recordsByDay.value[day]
  if (!r) return t('dashboard.notMarked')
  return t('attendance.' + r.status) + (r.remarks ? ` — ${r.remarks}` : '')
}

async function loadAttendance() {
  if (!attChild.value) return
  attLoading.value = true
  actionError.value = ''
  try {
    const { data } = await api.get('/parent/attendance', {
      params: { student_id: attChild.value.id, month: attMonth.value },
    })
    attData.value = data
    attMonth.value = data.month
  } catch (e) {
    attData.value = null
    actionError.value = e?.response?.data?.message || t('common.loadFailed')
  } finally {
    attLoading.value = false
  }
}

function openAttendance(child) {
  attChild.value = child
  attMonth.value = currentMonth
  attData.value = null
  attOpen.value = true
  loadAttendance()
}

function shiftMonth(delta) {
  const [y, m] = attMonth.value.split('-').map(Number)
  const d = new Date(y, m - 1 + delta, 1)
  const next = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
  if (next > currentMonth) return   // no future months to show
  attMonth.value = next
  loadAttendance()
}

onMounted(async () => {
  try {
    // One request for the whole page. This previously issued a /parent/children
    // call plus a /parent/statement call per child.
    const { data } = await api.get('/parent/dashboard')
    summary.value        = data.summary || null
    children.value       = (data.children || []).map(c => ({ ...c, _downloading: false }))
    recentPayments.value = data.recent_payments || []
  } catch (e) {
    actionError.value = e?.response?.data?.message || t('common.loadFailed')
  } finally {
    loading.value = false
  }
})
</script>

<style scoped>
/* ── Stat cards ─────────────────────────────────────────────────────────── */
.stat-card {
  border-radius: 16px;
  padding: 1.25rem 1rem;
  text-align: center;
  position: relative;
  overflow: hidden;
  color: #fff;
  box-shadow: 0 4px 20px rgba(0,0,0,.12);
}
.stat-card::before {
  content: '';
  position: absolute;
  top: -30px; right: -30px;
  width: 100px; height: 100px;
  border-radius: 50%;
  background: rgba(255,255,255,.1);
}
.stat-purple { background: linear-gradient(135deg, #7c3aed, #a855f7); }
.stat-red    { background: linear-gradient(135deg, #dc2626, #f87171); }
.stat-green  { background: linear-gradient(135deg, #15803d, #22c55e); }
.stat-amber  { background: linear-gradient(135deg, #b45309, #f59e0b); }
.stat-icon   { font-size: 1.8rem; margin-bottom: .25rem; }
.stat-value  { font-size: 1.6rem; font-weight: 800; line-height: 1.1; }
.stat-label  { font-size: .75rem; opacity: .85; margin-top: .2rem; font-weight: 500; }

/* ── Child card ─────────────────────────────────────────────────────────── */
.child-card {
  border-radius: 16px;
  overflow: hidden;
  box-shadow: 0 2px 16px rgba(0,0,0,.08);
  background: var(--cui-card-bg, #fff);
  border: 1px solid var(--cui-border-color, #e5e7eb);
  display: flex;
  flex-direction: column;
}

.child-header {
  background: linear-gradient(135deg, #5b21b6, #7c3aed, #a855f7);
  padding: 1rem 1rem .85rem;
  display: flex;
  align-items: center;
  gap: .75rem;
}
.child-avatar {
  width: 42px; height: 42px;
  border-radius: 50%;
  background: rgba(255,255,255,.25);
  border: 2px solid rgba(255,255,255,.5);
  display: flex; align-items: center; justify-content: center;
  font-weight: 800; font-size: .85rem; color: #fff;
  flex-shrink: 0;
}
.child-name  { font-weight: 700; font-size: .95rem; color: #fff; }
.child-meta  { font-size: .72rem; color: rgba(255,255,255,.8); margin-top: 1px; }
.child-school-badge {
  margin-left: auto;
  background: rgba(255,255,255,.2);
  color: #fff;
  font-size: .65rem;
  font-weight: 600;
  padding: .2rem .5rem;
  border-radius: 999px;
  white-space: nowrap;
  flex-shrink: 0;
  display: none; /* hide on small cards */
}

.child-body  { padding: 1rem; flex: 1; }

/* Fee summary 3-col strip */
.fee-summary-row {
  display: flex;
  gap: .5rem;
  margin-bottom: .9rem;
}
.fee-col {
  flex: 1;
  background: var(--cui-tertiary-bg, #f8f9fa);
  border-radius: 10px;
  padding: .5rem .4rem;
  text-align: center;
}
.fee-col-label { font-size: .65rem; color: var(--cui-secondary-color, #6c757d); text-transform: uppercase; letter-spacing: .03em; }
.fee-col-value { font-size: .78rem; font-weight: 700; margin-top: .15rem; }

/* Progress bar */
.progress-wrap { }
.progress-bar-track {
  height: 8px;
  background: var(--cui-tertiary-bg, #e9ecef);
  border-radius: 999px;
  overflow: hidden;
}
.progress-bar-fill {
  height: 100%;
  border-radius: 999px;
  transition: width .4s ease;
}
.progress-label {
  font-size: .68rem;
  color: var(--cui-secondary-color, #6c757d);
  margin-top: .25rem;
  text-align: right;
}

/* Per-term breakdown */
.section-label {
  font-size: .65rem;
  text-transform: uppercase;
  letter-spacing: .06em;
  color: var(--cui-secondary-color, #6c757d);
  font-weight: 600;
  margin-bottom: .4rem;
}
.term-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: .3rem 0;
  border-bottom: 1px dashed var(--cui-border-color, #e5e7eb);
  font-size: .8rem;
}
.term-row:last-child { border-bottom: none; }
.term-name { color: var(--cui-body-color, #212529); }
.term-status { font-weight: 700; font-size: .75rem; padding: .15rem .45rem; border-radius: 999px; }
.term-status.paid  { background: #dcfce7; color: #15803d; }
.term-status.owing { background: #fee2e2; color: #dc2626; }

/* Status badge */
.status-badge {
  text-align: center;
  font-size: .78rem;
  font-weight: 600;
  padding: .4rem;
  border-radius: 8px;
  margin-top: .6rem;
}
.badge-success { background: #dcfce7; color: #15803d; }
.badge-danger  { background: #fee2e2; color: #dc2626; }

/* Attendance strip */
.att-strip {
  background: var(--cui-tertiary-bg, #f8f9fa);
  padding: .65rem 1rem;
  border-top: 1px solid var(--cui-border-color, #e5e7eb);
}
.att-strip-title {
  font-size: .65rem;
  text-transform: uppercase;
  letter-spacing: .06em;
  color: var(--cui-secondary-color, #6c757d);
  font-weight: 600;
  margin-bottom: .4rem;
}
.att-strip-chips { display: flex; align-items: center; gap: .4rem; flex-wrap: wrap; }
.att-chip-sm {
  display: inline-flex; align-items: center;
  padding: .2rem .5rem;
  border-radius: 999px;
  font-size: .72rem;
  font-weight: 700;
  white-space: nowrap;
}
.att-chip-sm.present { background: #dcfce7; color: #15803d; }
.att-chip-sm.late    { background: #fef3c7; color: #b45309; }
.att-chip-sm.absent  { background: #fee2e2; color: #dc2626; }
.att-rate { font-weight: 800; font-size: .8rem; }

/* Action buttons */
.child-actions {
  display: flex;
  gap: .5rem;
  padding: .75rem;
  border-top: 1px solid var(--cui-border-color, #e5e7eb);
  flex-wrap: wrap;
}
.action-btn {
  flex: 1;
  min-width: 80px;
  padding: .45rem .6rem;
  border-radius: 999px;
  font-size: .75rem;
  font-weight: 600;
  border: none;
  cursor: pointer;
  transition: opacity .15s, transform .1s;
  white-space: nowrap;
}
.action-btn:hover   { opacity: .85; transform: translateY(-1px); }
.action-btn:active  { transform: translateY(0); }
.action-btn:disabled { opacity: .5; cursor: default; transform: none; }
.action-btn.primary   { background: #7c3aed; color: #fff; }
.action-btn.secondary { background: var(--cui-tertiary-bg, #e9ecef); color: var(--cui-body-color, #374151); }
.action-btn.success   { background: #15803d; color: #fff; }

/* ── Payments panel ─────────────────────────────────────────────────────── */
.payments-panel {
  border-radius: 16px;
  overflow: hidden;
  box-shadow: 0 2px 16px rgba(0,0,0,.08);
  background: var(--cui-card-bg, #fff);
  border: 1px solid var(--cui-border-color, #e5e7eb);
  height: 100%;
  display: flex;
  flex-direction: column;
}
.payments-header {
  background: linear-gradient(135deg, #0f4c81, #1d6fa4);
  color: #fff;
  font-weight: 700;
  font-size: .9rem;
  padding: .85rem 1rem;
}
.payments-list { overflow-y: auto; flex: 1; }
.payment-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: .5rem;
  padding: .65rem 1rem;
  border-bottom: 1px solid var(--cui-border-color, #f0f0f0);
}
.payment-row:last-child { border-bottom: none; }
.payment-row:hover { background: var(--cui-tertiary-bg, #f8f9fa); }
.payment-student { font-size: .82rem; font-weight: 600; }
.payment-meta    { font-size: .7rem; color: var(--cui-secondary-color, #6c757d); margin-top: 1px; }
.payment-right   { display: flex; align-items: center; gap: .4rem; flex-shrink: 0; }
.payment-amount  { font-size: .82rem; font-weight: 700; color: #15803d; }

/* ── Calendar (unchanged from before) ──────────────────────────────────── */
.att-grid {
  display: grid;
  grid-template-columns: repeat(7, 1fr);
  gap: 4px;
}
.att-head {
  text-align: center;
  font-size: .68rem;
  text-transform: uppercase;
  letter-spacing: .04em;
  color: var(--cui-secondary-color, #6c757d);
  padding-bottom: 2px;
}
.att-cell {
  aspect-ratio: 1 / 1;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 6px;
  font-size: .8rem;
}
.att-blank { background: transparent; }
.dot {
  display: inline-block;
  width: 10px; height: 10px;
  border-radius: 50%;
  margin-right: 4px;
  vertical-align: middle;
}
</style>
