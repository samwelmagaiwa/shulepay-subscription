<template>
  <CContainer fluid class="py-3 px-3">

    <!-- Header -->
    <div class="d-flex align-items-center gap-2 mb-3 flex-wrap">
      <div>
        <h5 class="mb-0 fw-bold">My Payslips</h5>
        <small class="text-muted">View and download your salary statements</small>
      </div>
      <div class="ms-auto d-flex gap-2 flex-wrap">
        <select v-model="filterYear" class="form-select form-select-sm" style="width:110px" @change="load">
          <option v-for="y in yearOptions" :key="y" :value="y">{{ y }}</option>
        </select>
        <button class="btn btn-sm btn-outline-secondary" :disabled="dlAnnual" @click="downloadAnnual">
          <span v-if="dlAnnual" class="spinner-border spinner-border-sm me-1"></span>
          📋 Annual Statement {{ filterYear }}
        </button>
      </div>
    </div>

    <CAlert v-if="error" color="danger" dismissible @close="error=''">{{ error }}</CAlert>

    <!-- Empty / no employee record -->
    <CAlert v-if="!loading && !employee" color="warning">
      Your account is not linked to an employee record. Please contact your administrator.
    </CAlert>

    <!-- Loading -->
    <div v-if="loading" class="text-center py-5">
      <CSpinner size="sm" /> Loading payslips…
    </div>

    <!-- Employee info card -->
    <CCard v-if="employee && !loading" class="border-0 shadow-sm mb-3">
      <CCardBody class="py-2 px-3">
        <div class="d-flex flex-wrap gap-3 align-items-center">
          <div>
            <span class="text-muted small">Name</span>
            <div class="fw-semibold">{{ employee.full_name }}</div>
          </div>
          <div>
            <span class="text-muted small">Staff No.</span>
            <div class="fw-semibold">{{ employee.staff_number }}</div>
          </div>
          <div>
            <span class="text-muted small">Role</span>
            <div class="fw-semibold">{{ employee.role ?? '—' }}</div>
          </div>
          <div>
            <span class="text-muted small">Department</span>
            <div class="fw-semibold">{{ employee.department ?? '—' }}</div>
          </div>
          <div>
            <span class="text-muted small">Basic Salary</span>
            <div class="fw-semibold text-success">{{ fmt(employee.basic_salary_cents) }}</div>
          </div>
        </div>
      </CCardBody>
    </CCard>

    <!-- Desktop table -->
    <CCard v-if="!loading && entries.length" class="border-0 shadow-sm d-none d-md-block">
      <CCardBody class="p-0">
        <div class="table-responsive">
          <CTable hover small class="align-middle mb-0">
            <CTableHead class="table-light">
              <CTableRow>
                <CTableHeaderCell>Period</CTableHeaderCell>
                <CTableHeaderCell class="text-end">Gross</CTableHeaderCell>
                <CTableHeaderCell class="text-end">PAYE</CTableHeaderCell>
                <CTableHeaderCell class="text-end">NSSF</CTableHeaderCell>
                <CTableHeaderCell class="text-end">Net Pay</CTableHeaderCell>
                <CTableHeaderCell class="text-center">Status</CTableHeaderCell>
                <CTableHeaderCell class="text-end">Payslip</CTableHeaderCell>
              </CTableRow>
            </CTableHead>
            <CTableBody>
              <CTableRow v-for="e in entries" :key="e.id" class="cursor-pointer" @click="openEntry(e)">
                <CTableDataCell class="fw-semibold">{{ monthName(e.month) }} {{ e.year }}</CTableDataCell>
                <CTableDataCell class="text-end">{{ fmt(e.basic_salary_cents + (e.allowances_cents||0)) }}</CTableDataCell>
                <CTableDataCell class="text-end text-danger small">{{ fmt(e.paye_cents) }}</CTableDataCell>
                <CTableDataCell class="text-end text-danger small">{{ fmt(e.nssf_employee_cents) }}</CTableDataCell>
                <CTableDataCell class="text-end fw-bold text-success">{{ fmt(e.net_salary_cents) }}</CTableDataCell>
                <CTableDataCell class="text-center">
                  <CBadge :color="e.status === 'paid' ? 'success' : 'warning'">
                    {{ e.status === 'paid' ? 'Paid' : 'Pending' }}
                  </CBadge>
                </CTableDataCell>
                <CTableDataCell class="text-end">
                  <button class="btn btn-sm btn-outline-primary" :disabled="dlSlip[e.id]"
                    @click.stop="downloadSlip(e)">
                    <span v-if="dlSlip[e.id]" class="spinner-border spinner-border-sm"></span>
                    <span v-else>📄 PDF</span>
                  </button>
                </CTableDataCell>
              </CTableRow>
            </CTableBody>
          </CTable>
        </div>
      </CCardBody>
    </CCard>

    <!-- Mobile cards -->
    <div class="d-md-none">
      <CCard v-for="e in entries" :key="e.id" class="mb-2 border-0 shadow-sm" @click="openEntry(e)">
        <CCardBody class="py-2 px-3">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <div class="fw-bold">{{ monthName(e.month) }} {{ e.year }}</div>
              <div class="text-success fw-semibold">Net: {{ fmt(e.net_salary_cents) }}</div>
              <div class="text-muted small">PAYE: {{ fmt(e.paye_cents) }} · NSSF: {{ fmt(e.nssf_employee_cents) }}</div>
            </div>
            <div class="d-flex flex-column align-items-end gap-1">
              <CBadge :color="e.status === 'paid' ? 'success' : 'warning'">
                {{ e.status === 'paid' ? 'Paid' : 'Pending' }}
              </CBadge>
              <button class="btn btn-sm btn-outline-primary" :disabled="dlSlip[e.id]"
                @click.stop="downloadSlip(e)">
                <span v-if="dlSlip[e.id]" class="spinner-border spinner-border-sm"></span>
                <span v-else>📄 PDF</span>
              </button>
            </div>
          </div>
        </CCardBody>
      </CCard>
    </div>

    <!-- Empty state -->
    <CCard v-if="!loading && employee && !entries.length" class="border-0 shadow-sm">
      <CCardBody class="text-center py-5 text-muted">
        No payroll entries found for {{ filterYear }}.
      </CCardBody>
    </CCard>

    <!-- Detail modal -->
    <CModal :visible="!!selected" size="lg" @close="selected=null">
      <CModalHeader><CModalTitle>Payslip — {{ selected ? monthName(selected.month) + ' ' + selected.year : '' }}</CModalTitle></CModalHeader>
      <CModalBody v-if="selected">
        <!-- Employee -->
        <div class="row g-2 mb-3">
          <div class="col-6"><span class="text-muted small d-block">Name</span>{{ selected.employee?.full_name }}</div>
          <div class="col-6"><span class="text-muted small d-block">Staff No.</span>{{ selected.employee?.staff_number }}</div>
          <div class="col-6"><span class="text-muted small d-block">Pay Method</span>{{ ucfirst(selected.payment_method) }}</div>
          <div class="col-6"><span class="text-muted small d-block">Pay Date</span>{{ selected.payment_date ?? 'Pending' }}</div>
        </div>
        <hr>
        <!-- Earnings -->
        <h6 class="text-success fw-bold">Earnings</h6>
        <table class="table table-sm table-bordered mb-3">
          <tbody>
            <tr><td>Basic Salary</td><td class="text-end">{{ fmt(selected.basic_salary_cents) }}</td></tr>
            <tr v-if="(selected.allowances_cents||0) > 0"><td>Allowances</td><td class="text-end">{{ fmt(selected.allowances_cents) }}</td></tr>
            <tr class="fw-bold table-light"><td>Gross Salary</td><td class="text-end">{{ fmt((selected.basic_salary_cents||0) + (selected.allowances_cents||0)) }}</td></tr>
          </tbody>
        </table>
        <!-- Deductions -->
        <h6 class="text-danger fw-bold">Statutory Deductions (Employee)</h6>
        <table class="table table-sm table-bordered mb-3">
          <tbody>
            <tr><td>PAYE (Income Tax)</td><td class="text-end text-danger">{{ fmt(selected.paye_cents) }}</td></tr>
            <tr><td>NSSF (Employee 10%)</td><td class="text-end text-danger">{{ fmt(selected.nssf_employee_cents) }}</td></tr>
            <tr class="fw-bold table-light"><td>Total Deductions</td><td class="text-end text-danger">{{ fmt(selected.deductions_cents) }}</td></tr>
          </tbody>
        </table>
        <!-- Net -->
        <div class="alert alert-success d-flex justify-content-between fw-bold fs-5 mb-3">
          <span>NET PAY</span><span>{{ fmt(selected.net_salary_cents) }}</span>
        </div>
        <!-- Employer contributions (informational) -->
        <h6 class="text-muted fw-bold">Employer Contributions (Informational)</h6>
        <table class="table table-sm table-bordered">
          <tbody>
            <tr><td>NSSF (Employer 10%)</td><td class="text-end">{{ fmt(selected.nssf_employer_cents) }}</td></tr>
            <tr><td>WCF (0.5%)</td><td class="text-end">{{ fmt(selected.wcf_cents) }}</td></tr>
            <tr><td>SDL (4.5%)</td><td class="text-end">{{ fmt(selected.sdl_cents) }}</td></tr>
          </tbody>
        </table>
        <p v-if="selected.notes" class="text-muted small mt-2">Notes: {{ selected.notes }}</p>
      </CModalBody>
      <CModalFooter>
        <button class="btn btn-outline-secondary btn-sm" @click="selected=null">Close</button>
        <button class="btn btn-primary btn-sm" :disabled="dlSlip[selected?.id]" @click="downloadSlip(selected)">
          <span v-if="dlSlip[selected?.id]" class="spinner-border spinner-border-sm me-1"></span>
          📄 Download Payslip PDF
        </button>
      </CModalFooter>
    </CModal>

  </CContainer>
</template>

<script setup>
import { ref, onMounted, computed } from 'vue'
import api from '@/services/api'

const loading   = ref(false)
const error     = ref('')
const entries   = ref([])
const employee  = ref(null)
const selected  = ref(null)
const dlSlip    = ref({})
const dlAnnual  = ref(false)

const currentYear = new Date().getFullYear()
const filterYear  = ref(currentYear)
const yearOptions = computed(() => {
  const years = []
  for (let y = currentYear; y >= currentYear - 4; y--) years.push(y)
  return years
})

const MONTHS = ['','January','February','March','April','May','June','July','August','September','October','November','December']
const monthName = (m) => MONTHS[m] ?? m

function fmt(cents) {
  if (cents == null) return 'TZS 0'
  return 'TZS ' + Number(Math.round(cents / 100)).toLocaleString()
}

function ucfirst(s) { return s ? s.charAt(0).toUpperCase() + s.slice(1) : '' }

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get('/my-payroll', { params: { year: filterYear.value } })
    entries.value = data.data ?? []
    if (entries.value.length) {
      employee.value = entries.value[0].employee
    } else {
      // Try fetching without year to see if employee exists at all
      const all = await api.get('/my-payroll')
      if ((all.data.data ?? []).length) {
        employee.value = all.data.data[0].employee
      }
    }
  } catch (e) {
    if (e?.response?.status === 404) {
      employee.value = null
    } else {
      error.value = e?.response?.data?.message ?? 'Failed to load payslips.'
    }
  } finally {
    loading.value = false
  }
}

function openEntry(e) { selected.value = e }

async function downloadSlip(entry) {
  if (!entry) return
  dlSlip.value = { ...dlSlip.value, [entry.id]: true }
  try {
    const res = await api.get(`/my-payroll/${entry.id}/slip`, { responseType: 'blob' })
    const url = URL.createObjectURL(new Blob([res.data], { type: 'application/pdf' }))
    const a = document.createElement('a')
    a.href = url
    a.download = `payslip_${entry.employee?.staff_number}_${String(entry.month).padStart(2,'0')}_${entry.year}.pdf`
    a.click()
    URL.revokeObjectURL(url)
  } catch {
    error.value = 'Failed to download payslip PDF.'
  } finally {
    dlSlip.value = { ...dlSlip.value, [entry.id]: false }
  }
}

async function downloadAnnual() {
  dlAnnual.value = true
  try {
    const res = await api.get('/my-payroll/annual', { params: { year: filterYear.value }, responseType: 'blob' })
    const url = URL.createObjectURL(new Blob([res.data], { type: 'application/pdf' }))
    const a = document.createElement('a')
    a.href = url
    a.download = `annual_statement_${filterYear.value}.pdf`
    a.click()
    URL.revokeObjectURL(url)
  } catch {
    error.value = 'Failed to download annual statement.'
  } finally {
    dlAnnual.value = false
  }
}

onMounted(load)
</script>
