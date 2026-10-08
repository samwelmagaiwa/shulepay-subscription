<template>
  <CContainer fluid class="p-2 p-md-4">
    <CRow class="align-items-center mb-3 g-2">
      <CCol xs="12" md="">
        <h4 class="fw-bold mb-0 fs-5">{{ t('payroll.title') }}</h4>
        <p class="text-muted mb-0 small">{{ t('payroll.subtitle') }}</p>
      </CCol>
      <CCol xs="12" md="auto" class="d-flex gap-2 flex-wrap">
        <CButton color="secondary" variant="outline" @click="openRates" style="min-height:44px;">
          {{ t('ui.payrollView.rates') }}
        </CButton>
        <CButton color="info" variant="outline" @click="downloadMonthly" :disabled="dlMonthly" style="min-height:44px;">
          <CSpinner v-if="dlMonthly" size="sm" class="me-1" />{{ t('ui.payrollView.monthlyReport') }}
        </CButton>
        <CButton color="success" :disabled="generating" @click="generatePayroll" style="min-height:44px;">
          <CSpinner v-if="generating" size="sm" class="me-1" />
          <CIcon icon="cilPlus" class="me-1" /> {{ t('payroll.generate') }}
        </CButton>
      </CCol>
    </CRow>

    <!-- Filters -->
    <CCard class="mb-3">
      <CCardBody class="p-2">
        <CRow class="g-2">
          <CCol xs="6" sm="4" md="2">
            <CFormSelect v-model="filters.month" @update:modelValue="page = 1; load()" style="min-height:44px;">
              <option v-for="(m, i) in months" :key="i" :value="String(i+1)">{{ m }}</option>
            </CFormSelect>
          </CCol>
          <CCol xs="6" sm="4" md="2">
            <CFormInput type="number" v-model.number="filters.year" @update:modelValue="page = 1; load()"
                        min="2020" max="2030" style="min-height:44px;" />
          </CCol>
          <CCol xs="12" sm="4" md="3">
            <CFormSelect v-model="filters.school_id" @update:modelValue="page = 1; load()" style="min-height:44px;">
              <option value="">{{ t('common.allSchools') }}</option>
              <option v-for="s in schools" :key="s.id" :value="s.id">{{ s.name }}</option>
            </CFormSelect>
          </CCol>
          <CCol xs="12" sm="4" md="2">
            <CFormSelect v-model="filters.status" @update:modelValue="page = 1; load()" style="min-height:44px;">
              <option value="">{{ t('common.allStatuses') }}</option>
              <option value="pending">{{ t('payroll.pending') }}</option>
              <option value="paid">{{ t('payroll.paid') }}</option>
            </CFormSelect>
          </CCol>
        </CRow>
      </CCardBody>
    </CCard>

    <CAlert v-if="error" color="danger" class="mb-3">{{ error }}</CAlert>
    <div v-if="loading" class="text-center py-5"><CSpinner color="primary" /></div>

    <div v-else>
      <!-- Mobile cards -->
      <div class="d-md-none">
        <div v-if="!entries.length" class="text-center text-muted py-5">{{ t('payroll.noEntries') }}</div>
        <div v-for="e in entries" :key="e.id" class="mb-2 border rounded p-3">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <div class="fw-bold">{{ e.employee?.full_name }}</div>
              <div class="small text-muted">{{ e.employee?.staff_number }} &middot; {{ e.employee?.role }}</div>
            </div>
            <CBadge :color="e.status === 'paid' ? 'success' : 'warning'">
              {{ e.status === 'paid' ? t('payroll.paid') : t('payroll.pending') }}
            </CBadge>
          </div>
          <div class="d-flex justify-content-between mt-2 small">
            <div>
              <div>{{ t('payroll.basic') }}: {{ formatMoney(e.basic_salary_cents) }}</div>
              <div v-if="e.allowances_cents">{{ t('payroll.allowances') }}: +{{ formatMoney(e.allowances_cents) }}</div>
              <div v-if="e.paye_cents" class="text-danger">PAYE: -{{ formatMoney(e.paye_cents) }}</div>
              <div v-if="e.nssf_employee_cents" class="text-danger">NSSF: -{{ formatMoney(e.nssf_employee_cents) }}</div>
            </div>
            <div class="text-end">
              <div class="text-muted small">{{ t('payroll.net') }}:</div>
              <div class="fw-bold fs-5">{{ formatMoney(e.net_salary_cents) }}</div>
            </div>
          </div>
          <div class="mt-2 d-flex gap-2">
            <CButton size="sm" color="info" variant="outline" @click="downloadSlip(e)" style="min-height:44px; flex:1;">
              {{ t('ui.payrollView.payslip') }}
            </CButton>
            <CButton v-if="e.status !== 'paid'" size="sm" color="primary"
                     @click="markPaid(e.id)" style="min-height:44px; flex:1;">
              {{ t('payroll.pay') }}
            </CButton>
          </div>
        </div>
      </div>

      <!-- Pagination (mobile) -->
      <div v-if="meta.last_page > 1" class="d-md-none d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <small class="text-medium-emphasis">
          {{ t('common.showing', { from: (meta.current_page - 1) * meta.per_page + 1, to: Math.min(meta.current_page * meta.per_page, meta.total), total: meta.total }) }}
        </small>
        <CPagination :aria-label="t('ui.installmentList.page')" size="sm">
          <CPaginationItem :disabled="meta.current_page <= 1" @click="page = meta.current_page - 1; load()">{{ t('common.first') }}</CPaginationItem>
          <CPaginationItem v-for="p in visiblePages" :key="p" :active="p === meta.current_page" @click="page = p; load()">{{ p }}</CPaginationItem>
          <CPaginationItem :disabled="meta.current_page >= meta.last_page" @click="page = meta.current_page + 1; load()">{{ t('common.last') }}</CPaginationItem>
        </CPagination>
      </div>

      <!-- Desktop table -->
      <CCard class="d-none d-md-block">
        <CCardBody class="p-0">
          <CTable responsive hover class="mb-0">
            <CTableHead class="table-light">
              <CTableRow>
                <CTableHeaderCell>{{ t('payroll.staffNo') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('payroll.fullName') }}</CTableHeaderCell>
                <CTableHeaderCell class="d-none d-lg-table-cell">{{ t('payroll.role') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('payroll.basic') }}</CTableHeaderCell>
                <CTableHeaderCell class="d-none d-xl-table-cell">PAYE</CTableHeaderCell>
                <CTableHeaderCell class="d-none d-xl-table-cell">NSSF</CTableHeaderCell>
                <CTableHeaderCell>{{ t('payroll.net') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('common.status') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('common.actions') }}</CTableHeaderCell>
              </CTableRow>
            </CTableHead>
            <CTableBody>
              <CTableRow v-for="e in entries" :key="e.id">
                <CTableDataCell class="small">{{ e.employee?.staff_number }}</CTableDataCell>
                <CTableDataCell>
                  <div class="fw-semibold">{{ e.employee?.full_name }}</div>
                  <div class="small text-muted d-lg-none">{{ e.employee?.role }}</div>
                </CTableDataCell>
                <CTableDataCell class="d-none d-lg-table-cell small">{{ e.employee?.role }}</CTableDataCell>
                <CTableDataCell>{{ formatMoney(e.basic_salary_cents) }}</CTableDataCell>
                <CTableDataCell class="d-none d-xl-table-cell text-danger small">{{ formatMoney(e.paye_cents) }}</CTableDataCell>
                <CTableDataCell class="d-none d-xl-table-cell text-danger small">{{ formatMoney(e.nssf_employee_cents) }}</CTableDataCell>
                <CTableDataCell class="fw-bold">{{ formatMoney(e.net_salary_cents) }}</CTableDataCell>
                <CTableDataCell>
                  <CBadge :color="e.status === 'paid' ? 'success' : 'warning'">
                    {{ e.status === 'paid' ? t('payroll.paid') : t('payroll.pending') }}
                  </CBadge>
                </CTableDataCell>
                <CTableDataCell style="position:relative; min-width:56px; text-align:center;">
                  <CButton size="sm" color="secondary" variant="ghost" @click.stop="activeRow = activeRow === e.id ? null : e.id">👁️</CButton>
                  <div v-if="activeRow === e.id"
                       style="position:absolute; bottom:100%; right:0; background:#fff; border:1px solid #dee2e6; border-radius:6px; box-shadow:0 2px 8px rgba(0,0,0,.12); padding:4px; display:flex; flex-direction:column; gap:2px; z-index:100; min-width:160px;"
                       @click.stop>
                    <CButton size="sm" color="info" variant="ghost" class="text-start" @click="openView(e); activeRow = null">👁️ {{ t('common.view') }}</CButton>
                    <CButton size="sm" color="secondary" variant="ghost" class="text-start" @click="downloadSlip(e); activeRow = null">{{ t('ui.payrollView.payslip') }}</CButton>
                    <CButton v-if="e.status !== 'paid'" size="sm" color="primary" variant="ghost" class="text-start" @click="markPaid(e.id); activeRow = null">💵 {{ t('payroll.pay') }}</CButton>
                  </div>
                </CTableDataCell>
              </CTableRow>
              <CTableRow v-if="!entries.length">
                <CTableDataCell colspan="9" class="text-center text-muted py-4">{{ t('payroll.noEntries') }}</CTableDataCell>
              </CTableRow>
            </CTableBody>
          </CTable>
        </CCardBody>
      </CCard>

      <!-- Pagination (desktop) -->
      <div v-if="meta.last_page > 1" class="d-none d-md-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
        <small class="text-medium-emphasis">
          {{ t('common.showing', { from: (meta.current_page - 1) * meta.per_page + 1, to: Math.min(meta.current_page * meta.per_page, meta.total), total: meta.total }) }}
        </small>
        <CPagination :aria-label="t('ui.installmentList.page')" size="sm">
          <CPaginationItem :disabled="meta.current_page <= 1" @click="page = meta.current_page - 1; load()">{{ t('common.first') }}</CPaginationItem>
          <CPaginationItem v-for="p in visiblePages" :key="p" :active="p === meta.current_page" @click="page = p; load()">{{ p }}</CPaginationItem>
          <CPaginationItem :disabled="meta.current_page >= meta.last_page" @click="page = meta.current_page + 1; load()">{{ t('common.last') }}</CPaginationItem>
        </CPagination>
      </div>
    </div>

    <!-- View Payroll Entry Modal -->
    <CModal :visible="showViewModal" @close="showViewModal = false" size="lg" class="modal-fullscreen-sm-down">
      <CModalHeader><CModalTitle>💰 {{ t('payroll.viewTitle') }}</CModalTitle></CModalHeader>
      <CModalBody v-if="viewTarget" class="p-3">
        <div class="d-flex align-items-center gap-3 mb-4 p-3 bg-light rounded">
          <div class="rounded-circle bg-warning text-dark d-flex align-items-center justify-content-center fw-bold"
               style="width:56px;height:56px;font-size:1.4rem;flex-shrink:0;">
            {{ (viewTarget.employee?.full_name || '?').charAt(0).toUpperCase() }}
          </div>
          <div>
            <div class="fw-bold fs-5">{{ viewTarget.employee?.full_name }}</div>
            <div class="text-muted small">{{ viewTarget.employee?.staff_number }} · {{ viewTarget.employee?.role }}</div>
            <CBadge :color="viewTarget.status === 'paid' ? 'success' : 'warning'" class="mt-1">
              {{ viewTarget.status === 'paid' ? t('payroll.paid') : t('payroll.pending') }}
            </CBadge>
          </div>
        </div>

        <!-- Earnings -->
        <div class="fw-semibold text-muted small mb-2 border-bottom pb-1">{{ t('ui.myPayslipsView.earnings') }}</div>
        <CRow class="g-2 mb-3">
          <CCol xs="6">
            <div class="text-muted small">{{ t('payroll.basic') }}</div>
            <div class="fw-bold">{{ formatMoney(viewTarget.basic_salary_cents) }}</div>
          </CCol>
          <CCol xs="6">
            <div class="text-muted small">{{ t('payroll.allowances') }}</div>
            <div class="fw-bold text-success">+ {{ formatMoney(viewTarget.allowances_cents) }}</div>
          </CCol>
          <CCol xs="6">
            <div class="text-muted small">{{ t('ui.myPayslipsView.grossSalary') }}</div>
            <div class="fw-bold">{{ formatMoney((viewTarget.basic_salary_cents || 0) + (viewTarget.allowances_cents || 0)) }}</div>
          </CCol>
        </CRow>

        <!-- Statutory deductions -->
        <div class="fw-semibold text-muted small mb-2 border-bottom pb-1">{{ t('ui.myPayslipsView.statutoryDeductionsEmployee') }}</div>
        <CRow class="g-2 mb-3">
          <CCol xs="6">
            <div class="text-muted small">{{ t('ui.myPayslipsView.payeIncomeTax') }}</div>
            <div class="fw-bold text-danger">- {{ formatMoney(viewTarget.paye_cents) }}</div>
          </CCol>
          <CCol xs="6">
            <div class="text-muted small">{{ t('ui.payrollView.nssfEmployee') }}</div>
            <div class="fw-bold text-danger">- {{ formatMoney(viewTarget.nssf_employee_cents) }}</div>
          </CCol>
          <CCol xs="6">
            <div class="text-muted small">{{ t('ui.myPayslipsView.totalDeductions') }}</div>
            <div class="fw-bold text-danger">- {{ formatMoney(viewTarget.deductions_cents) }}</div>
          </CCol>
          <CCol xs="6">
            <div class="text-muted small">{{ t('ui.myPayslipsView.netPay') }}</div>
            <div class="fw-bold fs-5 text-primary">{{ formatMoney(viewTarget.net_salary_cents) }}</div>
          </CCol>
        </CRow>

        <!-- Employer contributions (informational) -->
        <div class="fw-semibold text-muted small mb-2 border-bottom pb-1">{{ t('ui.myPayslipsView.employerContributionsInformational') }}</div>
        <CRow class="g-2">
          <CCol xs="4">
            <div class="text-muted small">{{ t('ui.payrollView.nssfEmployer') }}</div>
            <div class="fw-semibold">{{ formatMoney(viewTarget.nssf_employer_cents) }}</div>
          </CCol>
          <CCol xs="4">
            <div class="text-muted small">WCF</div>
            <div class="fw-semibold">{{ formatMoney(viewTarget.wcf_cents) }}</div>
          </CCol>
          <CCol xs="4">
            <div class="text-muted small">SDL</div>
            <div class="fw-semibold">{{ formatMoney(viewTarget.sdl_cents) }}</div>
          </CCol>
        </CRow>

        <div v-if="viewTarget.notes" class="mt-3 p-2 bg-light rounded small text-muted">
          <strong>Notes:</strong> {{ viewTarget.notes }}
        </div>
      </CModalBody>
      <CModalFooter class="gap-2">
        <CButton color="secondary" @click="showViewModal = false" style="min-height:44px;">{{ t('common.close') }}</CButton>
        <CButton color="info" variant="outline" @click="downloadSlip(viewTarget)" style="min-height:44px;">{{ t('ui.payrollView.payslipPdf') }}</CButton>
        <CButton v-if="viewTarget?.status !== 'paid'" color="primary" @click="markPaid(viewTarget.id); showViewModal = false" style="min-height:44px;">💵 {{ t('payroll.pay') }}</CButton>
      </CModalFooter>
    </CModal>

    <!-- Generate confirm -->
    <CModal :visible="showGenerateModal" @close="showGenerateModal = false" class="modal-fullscreen-sm-down">
      <CModalHeader><CModalTitle>{{ t('payroll.generateTitle') }}</CModalTitle></CModalHeader>
      <CModalBody>
        <CAlert v-if="generateError" color="danger">{{ generateError }}</CAlert>
        <p>{{ t('payroll.generateMsg', { month: months[filters.month - 1], year: filters.year }) }}</p>
        <p class="text-muted small">{{ t('payroll.generateInfo') }}</p>
        <CAlert color="info" class="small mb-0">
          {{ t('ui.payrollView.statutoryDeductionsPayeNssfWcf') }}
        </CAlert>
      </CModalBody>
      <CModalFooter class="gap-2">
        <CButton color="secondary" @click="showGenerateModal = false" style="min-height:44px;">{{ t('payroll.close') }}</CButton>
        <CButton color="success" :disabled="generating" @click="confirmGenerate" style="min-height:44px;">
          <CSpinner v-if="generating" size="sm" class="me-1" />{{ t('payroll.confirm') }}
        </CButton>
      </CModalFooter>
    </CModal>

    <!-- Rates Settings Modal -->
    <CModal :visible="showRatesModal" @close="showRatesModal = false" size="sm" class="modal-fullscreen-sm-down">
      <CModalHeader><CModalTitle>{{ t('ui.payrollView.statutoryRates') }}</CModalTitle></CModalHeader>
      <CModalBody>
        <CAlert v-if="ratesError" color="danger">{{ ratesError }}</CAlert>
        <p class="text-muted small mb-3">{{ t('ui.payrollView.configureNssfWcfSdlPercentages') }}</p>
        <div class="mb-3">
          <label class="form-label fw-semibold">{{ t('ui.payrollView.nssfEmployee2') }}</label>
          <CFormInput type="number" v-model.number="ratesForm.nssf_employee_pct" min="0" max="100" step="0.5" style="min-height:44px;" />
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">{{ t('ui.payrollView.nssfEmployer2') }}</label>
          <CFormInput type="number" v-model.number="ratesForm.nssf_employer_pct" min="0" max="100" step="0.5" style="min-height:44px;" />
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">{{ t('ui.payrollView.wcf') }}</label>
          <CFormInput type="number" v-model.number="ratesForm.wcf_pct" min="0" max="100" step="0.1" style="min-height:44px;" />
        </div>
        <div class="mb-0">
          <label class="form-label fw-semibold">{{ t('ui.payrollView.sdl') }}</label>
          <CFormInput type="number" v-model.number="ratesForm.sdl_pct" min="0" max="100" step="0.5" style="min-height:44px;" />
        </div>
      </CModalBody>
      <CModalFooter class="gap-2">
        <CButton color="secondary" @click="showRatesModal = false" style="min-height:44px;">{{ t('common.cancel') }}</CButton>
        <CButton color="primary" :disabled="savingRates" @click="saveRates" style="min-height:44px;">
          <CSpinner v-if="savingRates" size="sm" class="me-1" />{{ t('ui.payrollView.saveRates') }}
        </CButton>
      </CModalFooter>
    </CModal>
  </CContainer>
</template>

<script setup>
import { ref, onMounted, computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { CPagination, CPaginationItem } from '@coreui/vue'
import { usePayrollStore }  from '@/stores/payroll'
import { useSchoolsStore }  from '@/stores/schools'
import { useSchoolStore }   from '@/stores/school'
import api from '@/services/api'

const { t, te, tm } = useI18n()

const payrollStore = usePayrollStore()
const schoolStore  = useSchoolsStore()
const navSchool    = useSchoolStore()

const entries  = ref([])
const loading  = ref(false)
const activeRow = ref(null)
const showViewModal = ref(false)
const viewTarget = ref(null)
const error    = ref('')
const generating = ref(false)
const showGenerateModal = ref(false)
const generateError     = ref('')
const schools  = computed(() => schoolStore.schools)
const page     = ref(1)
const meta     = ref({ total: 0, last_page: 1, per_page: 20, current_page: 1 })
const dlMonthly = ref(false)

const showRatesModal = ref(false)
const savingRates    = ref(false)
const ratesError     = ref('')
const ratesForm = ref({ nssf_employee_pct: 10, nssf_employer_pct: 10, wcf_pct: 0.5, sdl_pct: 4.5 })

const visiblePages = computed(() => {
  const total = meta.value.last_page
  const cur   = meta.value.current_page
  const delta = 2
  const start = Math.max(1, cur - delta)
  const end   = Math.min(total, cur + delta)
  return Array.from({ length: end - start + 1 }, (_, i) => start + i)
})

const now = new Date()
const filters = ref({
  month: String(now.getMonth() + 1),
  year:  now.getFullYear(),
  school_id: navSchool.activeSchoolId || '',
  status: '',
})

watch(() => navSchool.activeSchoolId, (id) => {
  filters.value.school_id = id || ''
  load()
})

const monthKeys = ['jan','feb','mar','apr','may','jun','jul','aug','sep','oct','nov','dec']
const months = computed(() => {
  if (te('payroll.months')) {
    const list = tm('payroll.months')
    if (Array.isArray(list) && list.length) return list
  }
  return monthKeys.map(k => t(`common.months.${k}`))
})

function formatMoney(cents) {
  return 'TZS ' + Number((cents || 0) / 100).toLocaleString('sw-TZ', { minimumFractionDigits: 0 })
}

async function load() {
  loading.value = true
  error.value   = ''
  try {
    const params = { month: filters.value.month, year: filters.value.year, page: page.value }
    if (filters.value.school_id) params.school_id = filters.value.school_id
    if (filters.value.status)    params.status    = filters.value.status
    await payrollStore.fetchPayroll(params)
    entries.value = payrollStore.payroll
    meta.value = payrollStore.pagination || meta.value
  } catch (e) {
    error.value = e?.response?.data?.message || 'Imeshindwa kupakia.'
  } finally {
    loading.value = false
  }
}

function generatePayroll() {
  generateError.value  = ''
  showGenerateModal.value = true
}

async function confirmGenerate() {
  generating.value = true
  generateError.value = ''
  try {
    await payrollStore.bulkGenerate({
      month:     filters.value.month,
      year:      filters.value.year,
      school_id: filters.value.school_id || undefined,
    })
    showGenerateModal.value = false
    await load()
  } catch (e) {
    generateError.value = e?.response?.data?.message || 'Imeshindwa kutengeneza mishahara.'
  } finally {
    generating.value = false
  }
}

function openView(entry) { viewTarget.value = entry; showViewModal.value = true }

async function markPaid(id) {
  try {
    await payrollStore.markPaid(id)
    await load()
  } catch (e) {
    alert(e?.response?.data?.message || 'Imeshindwa kulipa.')
  }
}

async function downloadSlip(entry) {
  try {
    const res = await api.get(`/payroll/${entry.id}/slip`, { responseType: 'blob' })
    const url = URL.createObjectURL(new Blob([res.data], { type: 'application/pdf' }))
    const a = document.createElement('a')
    a.href = url
    a.download = `payslip_${entry.employee?.staff_number}_${String(entry.month).padStart(2,'0')}_${entry.year}.pdf`
    a.click()
    URL.revokeObjectURL(url)
  } catch (e) {
    alert(t('ui.payrollView.failedToDownloadPayslip'))
  }
}

async function downloadMonthly() {
  dlMonthly.value = true
  try {
    const params = { month: filters.value.month, year: filters.value.year }
    if (filters.value.school_id) params.school_id = filters.value.school_id
    const res = await api.get('/payroll/report/monthly', { params, responseType: 'blob' })
    const url = URL.createObjectURL(new Blob([res.data], { type: 'application/pdf' }))
    const a = document.createElement('a')
    a.href = url
    a.download = `payroll_summary_${String(filters.value.month).padStart(2,'0')}_${filters.value.year}.pdf`
    a.click()
    URL.revokeObjectURL(url)
  } catch (e) {
    alert(t('ui.payrollView.failedToDownloadMonthlyReport'))
  } finally {
    dlMonthly.value = false
  }
}

async function openRates() {
  ratesError.value = ''
  try {
    const { data } = await api.get('/payroll/rates')
    ratesForm.value = {
      nssf_employee_pct: data.nssf_employee_pct ?? 10,
      nssf_employer_pct: data.nssf_employer_pct ?? 10,
      wcf_pct:           data.wcf_pct           ?? 0.5,
      sdl_pct:           data.sdl_pct           ?? 4.5,
    }
  } catch {}
  showRatesModal.value = true
}

async function saveRates() {
  savingRates.value = true
  ratesError.value  = ''
  try {
    await api.put('/payroll/rates', ratesForm.value)
    showRatesModal.value = false
  } catch (e) {
    ratesError.value = e?.response?.data?.message || 'Failed to save rates.'
  } finally {
    savingRates.value = false
  }
}

onMounted(async () => {
  try {
    await schoolStore.fetchSchools()
    await load()
  } catch {}
})
</script>

<style scoped>
:deep(.table-responsive) { overflow: visible; }
:deep(.card) { overflow: visible; }
</style>
