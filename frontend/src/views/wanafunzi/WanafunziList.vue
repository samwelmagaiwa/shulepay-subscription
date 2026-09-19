<template>
  <CContainer fluid>
    <!-- Filters -->
    <CCard class="mb-2">
      <CCardBody class="py-2">
        <CRow class="g-2">
          <CCol sm="4" md="2">
            <CFormInput v-model="filters.search" :placeholder="t('students.searchPlaceholder')" @input="debouncedFetch" />
          </CCol>
          <CCol sm="3" md="2">
            <CFormSelect v-model="filters.school_id" @update:modelValue="page = 1; fetchData()">
              <option value="">{{ t('common.allSchools') }}</option>
              <option v-for="s in schools" :key="s.id" :value="s.id">{{ s.name }}</option>
            </CFormSelect>
          </CCol>
          <CCol sm="3" md="2">
            <CFormSelect v-model="filters.status" @update:modelValue="page = 1; fetchData()">
              <option value="">{{ t('common.allStatuses') }}</option>
              <option value="active">{{ t('students.statuses.active') }}</option>
              <option value="sponsored">{{ t('students.statuses.sponsored') }}</option>
              <option value="half_sponsored">{{ t('students.statuses.half_sponsored') }}</option>
              <option value="orphaned">{{ t('students.statuses.orphaned') }}</option>
              <option value="transferred">{{ t('students.statuses.transferred') }}</option>
              <option value="graduated">{{ t('students.statuses.graduated') }}</option>
              <option value="dropped">{{ t('students.statuses.dropped') }}</option>
            </CFormSelect>
          </CCol>
          <CCol sm="3" md="2">
            <CFormSelect v-model="filters.sponsorship_type" @update:modelValue="page = 1; fetchData()">
              <option value="">🎗️ {{ t('students.allSponsorshipTypes') }}</option>
              <option value="none">{{ t('students.notSponsored') }}</option>
              <option value="half">{{ t('students.halfSponsored') }}</option>
              <option value="full_paid">{{ t('students.fullySponsoredPaid') }}</option>
              <option value="full">{{ t('students.fullySponsoredFree') }}</option>
            </CFormSelect>
          </CCol>
          <CCol sm="3" md="2">
            <CFormSelect v-model="filters.has_debt" @update:modelValue="page = 1; fetchData()">
              <option value="">💰 {{ t('students.allPaymentStatus') }}</option>
              <option value="1">🔴 {{ t('students.hasDebt') }}</option>
              <option value="partial">🟡 {{ t('students.partialPaid') }}</option>
              <option value="0">✅ {{ t('students.noDebt') }}</option>
            </CFormSelect>
          </CCol>
          <CCol sm="2" md="2">
            <CButton color="secondary" variant="outline" @click="resetFilters" class="w-100">{{ t('common.reset') }}</CButton>
          </CCol>
        </CRow>
      </CCardBody>
    </CCard>

    <!-- Count + per-page + Add button + Pagination — all on one row -->
    <div class="d-flex align-items-center justify-content-between mb-2 flex-wrap gap-2">
      <div class="d-flex align-items-center gap-2">
        <small class="text-medium-emphasis text-nowrap">
          {{ t('common.showing', { from: meta.total === 0 ? 0 : (meta.current_page - 1) * meta.per_page + 1, to: Math.min(meta.current_page * meta.per_page, meta.total), total: meta.total }) }}
        </small>
        <CFormSelect v-model="perPage" @update:modelValue="onPerPageChange" size="sm" style="width:80px;">
          <option value="10">10</option>
          <option value="20">20</option>
          <option value="50">50</option>
          <option value="100">100</option>
        </CFormSelect>
        <small class="text-medium-emphasis text-nowrap">{{ t('common.perPage') }}</small>
      </div>
      <div class="d-flex align-items-center gap-2">
        <CButton color="primary" size="sm" @click="showAddModal = true">
          <CIcon icon="cilPlus" class="me-1" /> {{ t('students.add') }}
        </CButton>
        <CPagination v-if="meta.last_page > 1" aria-label="Page" size="sm" class="mb-0">
          <CPaginationItem :disabled="meta.current_page <= 1" @click="page = meta.current_page - 1; fetchData()">{{ t('common.prev') }}</CPaginationItem>
          <CPaginationItem v-for="p in visiblePages" :key="p" :active="p === meta.current_page" @click="page = p; fetchData()">{{ p }}</CPaginationItem>
          <CPaginationItem :disabled="meta.current_page >= meta.last_page" @click="page = meta.current_page + 1; fetchData()">{{ t('common.next') }}</CPaginationItem>
        </CPagination>
      </div>
    </div>

    <!-- Table -->
    <div class="student-grid-wrap">
      <div v-if="studentsStore.loading" class="text-center py-5">
        <CSpinner color="primary" />
      </div>
      <template v-else>
        <div class="student-grid">
          <!-- Header -->
          <div class="sg-head">
            <div class="sg-cell sg-sort" @click="toggleSort('full_name')">
              {{ t('students.fullName') }}
              <span class="sg-arrow">{{ sortKey==='full_name' ? (sortDir==='asc' ? '▲' : '▼') : '⇅' }}</span>
            </div>
            <div class="sg-cell sg-sort" @click="toggleSort('admission_number')">
              {{ t('students.admission') }}
              <span class="sg-arrow">{{ sortKey==='admission_number' ? (sortDir==='asc' ? '▲' : '▼') : '⇅' }}</span>
            </div>
            <div class="sg-cell">{{ t('common.class') }}</div>
            <div class="sg-cell">{{ t('students.gender') }}</div>
            <div class="sg-cell">{{ t('common.status') }}</div>
            <div class="sg-cell sg-sort" @click="toggleSort('outstanding_balance_cents')">
              {{ t('students.debt') }}
              <span class="sg-arrow">{{ sortKey==='outstanding_balance_cents' ? (sortDir==='asc' ? '▲' : '▼') : '⇅' }}</span>
            </div>
            <div class="sg-cell sg-actions-head">{{ t('common.actions') }}</div>
          </div>
          <!-- Rows -->
          <div
            v-for="(s, idx) in sortedStudents"
            :key="s.id"
            class="sg-row"
            :class="{ 'sg-row--selected': selectedRowId === s.id, 'sg-row--alt': idx % 2 === 1 }"
            @click="selectRow(s)"
          >
            <div class="sg-cell sg-name">{{ s.full_name }}</div>
            <div class="sg-cell sg-mono">{{ s.admission_number }}</div>
            <div class="sg-cell">{{ s.school_class?.name || '—' }}</div>
            <div class="sg-cell">
              {{ s.gender === 'male' || s.gender === 'me' ? t('students.male') : s.gender === 'female' || s.gender === 'ke' ? t('students.female') : '—' }}
            </div>
            <div class="sg-cell"><StatusBadge :status="s.status" /></div>
            <div class="sg-cell">
              <span v-if="!s.outstanding_balance_cents || s.outstanding_balance_cents <= 0" class="sg-paid">✓ Amelipa</span>
              <span v-else class="sg-debt">{{ formatMoney(s.outstanding_balance_cents) }}</span>
            </div>
            <div class="sg-cell sg-actions" @click.stop>
              <div class="sg-menu-wrap">
                <button class="sg-btn sg-btn--eye" @click="toggleMenu(s.id, $event)">👁️</button>
              </div>
            </div>
          </div>
          <div v-if="sortedStudents.length === 0" class="sg-empty">
            {{ t('students.noStudents') }}
          </div>
        </div>
      </template>
    </div>


    <!-- Action dropdown — teleported to body so it escapes all overflow clipping -->
    <Teleport to="body">
      <div v-if="activeRow && menuPos" class="sg-dropdown"
           :style="{ top: menuPos.top + 'px', left: menuPos.left + 'px' }"
           @click.stop>
        <button class="sg-dd-item" @click="openDetail(menuStudent); activeRow = null">👁️ {{ t('common.view') }}</button>
        <button class="sg-dd-item" @click="openEdit(menuStudent); activeRow = null">✏️ {{ t('common.edit') }}</button>
        <button class="sg-dd-item" @click="router.push({ name: 'MwanafunziDetail', params: { id: menuStudent.id }, query: { tab: 'ahadi' } }); activeRow = null">🤝 {{ t('students.summary.recordPromise') }}</button>
        <button class="sg-dd-item sg-dd-item--danger" @click="confirmDelete(menuStudent); activeRow = null">🗑️ {{ t('common.delete') }}</button>
      </div>
    </Teleport>

    <!-- Student Detail Drawer -->
    <MwanafunziDrawer v-if="selectedStudent" :student="selectedStudent" @close="selectedStudent = null" />

    <!-- Invoices left behind by the student just deleted. -->
    <OrphanedInvoicesModal v-model:visible="showOrphanModal" />

    <!-- Delete Confirm -->
    <CModal :visible="showDeleteModal" @close="showDeleteModal = false" size="lg" class="modal-fullscreen-sm-down">
      <CModalHeader><CModalTitle>{{ t('students.deleteTitle') }}</CModalTitle></CModalHeader>
      <CModalBody>
        <p class="mb-2">{{ t('students.confirmDeleteMsg', { name: deleteTarget?.full_name }) }}</p>

        <div v-if="previewLoading" class="text-center py-3">
          <CSpinner size="sm" />
        </div>

        <!-- What the deletion leaves behind. Invoices are no longer destroyed
             with the student, so this is a statement of what survives, not a
             warning that it is about to be lost. -->
        <template v-else-if="preview && preview.invoice_count">
          <CTable small responsive class="mb-2" style="font-size:.82rem;">
            <CTableHead class="table-light">
              <CTableRow>
                <CTableHeaderCell>{{ t('students.invoiceNoColumn') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('common.term') }}</CTableHeaderCell>
                <CTableHeaderCell class="text-end">{{ t('students.billedColumn') }}</CTableHeaderCell>
                <CTableHeaderCell class="text-end">{{ t('students.paidColumn') }}</CTableHeaderCell>
              </CTableRow>
            </CTableHead>
            <CTableBody>
              <CTableRow v-for="inv in preview.invoices" :key="inv.id">
                <CTableDataCell>{{ inv.invoice_number }}</CTableDataCell>
                <CTableDataCell>{{ inv.term }}</CTableDataCell>
                <CTableDataCell class="text-end">{{ fmtCents(inv.total_cents) }}</CTableDataCell>
                <CTableDataCell class="text-end text-success">{{ fmtCents(inv.paid_cents) }}</CTableDataCell>
              </CTableRow>
            </CTableBody>
          </CTable>

          <CAlert :color="preview.total_paid_cents > 0 ? 'warning' : 'info'" class="py-2 mb-0 small">
            {{ t('students.deleteKeepsInvoices', {
              invoices: preview.invoice_count,
              billed: fmtCents(preview.total_billed_cents),
              payments: preview.payment_count,
              paid: fmtCents(preview.total_paid_cents),
            }) }}
          </CAlert>
        </template>

        <CAlert v-else-if="preview" color="info" class="py-2 mb-0 small">
          {{ t('students.deleteNoInvoices') }}
        </CAlert>
      </CModalBody>
      <CModalFooter class="gap-2">
        <CButton color="secondary" @click="showDeleteModal = false" style="min-height:44px;">{{ t('common.cancel') }}</CButton>
        <CButton color="danger" :disabled="deleting" @click="doDelete" style="min-height:44px;">
          <CSpinner v-if="deleting" size="sm" class="me-1" />{{ t('common.delete') }}
        </CButton>
      </CModalFooter>
    </CModal>

    <!-- Add / Edit Student Modal — the full registration wizard doubles as the
         edit flow when opened with mode="edit" and an editStudentId. -->
    <AddStudentModal
      :visible="showAddModal || showEditModal"
      :mode="showEditModal ? 'edit' : 'create'"
      :edit-student-id="showEditModal ? editStudent?.id : null"
      @close="showAddModal = false; showEditModal = false"
      @saved="onStudentSaved"
      @registered="onStudentRegistered"
    />
  </CContainer>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { CPagination, CPaginationItem } from '@coreui/vue'
import { useStudentsStore } from '@/stores/students'
import api from '@/services/api'
import OrphanedInvoicesModal from '@/components/OrphanedInvoicesModal.vue'
import { useSchoolsStore }  from '@/stores/schools'
import { useSchoolStore }   from '@/stores/school'
import StatusBadge         from '@/components/StatusBadge.vue'
import MwanafunziDrawer    from '@/components/MwanafunziDrawer.vue'
import AddStudentModal     from '@/components/AddStudentModal.vue'

const { t } = useI18n()
const router = useRouter()
const studentsStore = useStudentsStore()
const schoolsStore  = useSchoolsStore()
const schoolStore   = useSchoolStore()

const filters        = ref({ search: '', school_id: '', status: '', sponsorship_type: '', has_debt: '' })
const selectedStudent  = ref(null)
const selectedRowId    = ref(null)
const showAddModal     = ref(false)
const showEditModal    = ref(false)
const editStudent      = ref(null)
const activeRow        = ref(null)
const showDeleteModal  = ref(false)
const sortKey          = ref('full_name')
const sortDir          = ref('asc')
const menuPos          = ref(null)
const menuStudent      = ref(null)

const sortedStudents = computed(() => {
  const list = [...(studentsStore.students || [])]
  if (!sortKey.value) return list
  return list.sort((a, b) => {
    const av = a[sortKey.value] ?? ''
    const bv = b[sortKey.value] ?? ''
    if (typeof av === 'number' && typeof bv === 'number') {
      return sortDir.value === 'asc' ? av - bv : bv - av
    }
    return sortDir.value === 'asc'
      ? String(av).localeCompare(String(bv))
      : String(bv).localeCompare(String(av))
  })
})

function toggleSort(key) {
  if (sortKey.value === key) {
    sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc'
  } else {
    sortKey.value = key
    sortDir.value = 'asc'
  }
}

function selectRow(student) {
  selectedRowId.value = student.id
  openDetail(student)
}

function toggleMenu(id, event) {
  if (activeRow.value === id) { activeRow.value = null; menuPos.value = null; return }
  const btn = event.currentTarget
  const r = btn.getBoundingClientRect()
  // Open upward, aligned to right edge of button
  menuPos.value = {
    top: r.top - 4,   // will be adjusted after mount; start above button
    left: r.right - 175, // 175 = min-width of dropdown, align right edge
  }
  menuStudent.value = sortedStudents.value.find(s => s.id === id) || null
  activeRow.value = id
  // After Vue renders, shift so bottom of menu sits at top of button
  requestAnimationFrame(() => {
    const dd = document.querySelector('.sg-dropdown')
    if (dd) {
      const h = dd.offsetHeight
      menuPos.value = { ...menuPos.value, top: r.top - h - 2 }
    }
  })
}
const deleteTarget     = ref(null)
const deleting         = ref(false)
const page            = ref(1)
const perPage         = ref('20')
const meta            = ref({ total: 0, last_page: 1, per_page: 20, current_page: 1 })
let   debounceTimer   = null

const visiblePages = computed(() => {
  const total = meta.value.last_page
  const cur   = meta.value.current_page
  const delta = 2
  const start = Math.max(1, cur - delta)
  const end   = Math.min(total, cur + delta)
  return Array.from({ length: end - start + 1 }, (_, i) => start + i)
})

const schools = computed(() => schoolsStore.schools)

// Sync with nav school switcher
watch(() => schoolStore.activeSchoolId, (id) => {
  filters.value.school_id = id ? String(id) : ''
  page.value = 1
  fetchData()
})

function formatMoney(cents) {
  return 'TZS ' + Number(cents / 100).toLocaleString('sw-TZ', { minimumFractionDigits: 0 })
}

async function fetchData() {
  const params = { page: page.value, per_page: perPage.value }
  if (filters.value.search)    params.search    = filters.value.search
  if (filters.value.school_id) params.school_id = filters.value.school_id
  if (filters.value.status)    params.status    = filters.value.status
  if (filters.value.sponsorship_type) params.sponsorship_type = filters.value.sponsorship_type
  if (filters.value.has_debt !== '') params.has_debt = filters.value.has_debt
  await studentsStore.fetchStudents(params)
  meta.value = studentsStore.pagination || meta.value
}

function onPerPageChange() {
  page.value = 1
  fetchData()
}

function debouncedFetch() {
  clearTimeout(debounceTimer)
  debounceTimer = setTimeout(() => { page.value = 1; fetchData() }, 350)
}

function resetFilters() {
  filters.value = { search: '', school_id: '', status: '', sponsorship_type: '', has_debt: '' }
  if (schoolStore.activeSchoolId) {
    filters.value.school_id = String(schoolStore.activeSchoolId)
  }
  page.value = 1
  fetchData()
}

function openDetail(student) {
  selectedStudent.value = student
}

function openEdit(student) {
  editStudent.value = student
  showEditModal.value = true
}

const showOrphanModal = ref(false)
const preview = ref(null)
const previewLoading = ref(false)

const fmtCents = (c) => 'TZS ' + Math.round((c || 0) / 100).toLocaleString()

async function confirmDelete(student) {
  deleteTarget.value = student
  preview.value = null
  showDeleteModal.value = true

  // Fetched per open rather than cached: an invoice may have been raised or paid
  // since the list was loaded, and this is the number the decision rests on.
  previewLoading.value = true
  try {
    const { data } = await api.get(`/students/${student.id}/deletion-preview`)
    preview.value = data
  } catch {
    // A failed preview must not block the delete — it is context, not a gate.
    preview.value = null
  } finally {
    previewLoading.value = false
  }
}

async function doDelete() {
  deleting.value = true
  // Captured before the request, because the preview is cleared with the modal
  // and this decides whether there is anything left to review afterwards.
  const hadInvoices = (preview.value?.invoice_count || 0) > 0
  try {
    await studentsStore.deleteStudent(deleteTarget.value.id)
    showDeleteModal.value = false
    fetchData()

    // The student is gone but their invoices are not. Open the list of invoices
    // left behind so they can be cleared now, rather than leaving the user to
    // find the screen later and remember why they wanted it.
    if (hadInvoices) showOrphanModal.value = true
  } catch (e) {
    alert(e?.response?.data?.message || 'Imeshindwa kufuta.')
  } finally {
    deleting.value = false
  }
}

// A completed registration refreshes the list but leaves the modal open on its
// confirmation card. Closing here would put the operator straight back on the
// list with nothing said, which is the ambiguity that produced duplicate
// registrations; the modal closes when they acknowledge it.
function onStudentRegistered() {
  fetchData()
}

function onStudentSaved() {
  showAddModal.value = false
  showEditModal.value = false
  fetchData()
}

function onDocClick() { activeRow.value = null }

onMounted(async () => {
  document.addEventListener('click', onDocClick)
  // Initialize school_id filter from store
  if (schoolStore.activeSchoolId) {
    filters.value.school_id = String(schoolStore.activeSchoolId)
  }
  try { await schoolsStore.fetchSchools() } catch {}
  try { await fetchData() } catch {}
})

onUnmounted(() => {
  document.removeEventListener('click', onDocClick)
})
</script>

<style scoped>
/* ── DICOM-style student grid ── */
.student-grid-wrap {
  border: 1px solid #c8d3e0;
  border-radius: 4px;
  overflow: visible;
  background: #fff;
  font-size: 13px;
}

.student-grid {
  display: flex;
  flex-direction: column;
  overflow: visible;
}

/* 7-column layout */
.sg-head,
.sg-row {
  display: grid;
  grid-template-columns:
    minmax(120px, 1.4fr)  /* Name */
    minmax(130px, 1.3fr)  /* Admission */
    minmax(90px,  1fr)    /* Class */
    68px                  /* Gender */
    minmax(80px,  0.9fr)  /* Status */
    minmax(100px, 1fr)    /* Balance */
    72px;                 /* Actions — fixed, never shrink */
  align-items: center;
  border-bottom: 1px solid #d0dae6;
}

/* Header */
.sg-head {
  background: #dce8f5;
  font-weight: 700;
  font-size: 12px;
  color: #1a2a3a;
  user-select: none;
  border-bottom: 2px solid #9cb8d8;
}

.sg-cell {
  padding: 5px 10px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  border-right: 1px solid #c8d3e0;
  line-height: 1.3;
}
.sg-cell:last-child { border-right: none; }

/* Sortable header cells */
.sg-sort {
  cursor: pointer;
  display: flex;
  align-items: center;
  gap: 4px;
}
.sg-sort:hover { background: #c6d9ef; }
.sg-arrow { font-size: 10px; color: #5a7a9a; flex-shrink: 0; }

/* Data rows */
.sg-row {
  background: #fff;
  cursor: pointer;
  transition: background 0.08s;
  overflow: visible;
  position: relative;
}
.sg-row--alt { background: #f2f6fb; }
.sg-row:hover:not(.sg-row--selected) { background: #dbeeff; }

/* Selected row — solid blue like the reference */
.sg-row--selected {
  background: #1565c0 !important;
  color: #fff !important;
}
.sg-row--selected .sg-paid,
.sg-row--selected .sg-debt { color: #fff !important; }
.sg-row--selected .sg-btn { color: #fff; opacity: 0.85; }
.sg-row--selected .sg-btn:hover { opacity: 1; }

/* Cell variants */
.sg-name { font-weight: 600; }
.sg-mono { font-family: 'Consolas', 'Courier New', monospace; color: #0d47a1; letter-spacing: .02em; }

.sg-paid { color: #1b7a3e; font-weight: 600; font-size: 12px; }
.sg-debt { color: #c62828; font-weight: 700; font-size: 12px; }

/* Actions column */
.sg-actions-head { text-align: center; }
.sg-actions { display: flex; align-items: center; justify-content: center; }

.sg-menu-wrap { position: relative; }

.sg-btn {
  background: none;
  border: none;
  padding: 3px 6px;
  border-radius: 3px;
  cursor: pointer;
  font-size: 14px;
  line-height: 1;
  transition: background 0.1s;
}
.sg-btn--eye:hover { background: rgba(0,0,0,.1); }

/* dropdown styles intentionally left empty here — see global block below */

/* Empty state */
.sg-empty {
  padding: 32px;
  text-align: center;
  color: #6c757d;
  font-size: 14px;
}
</style>

<!-- Dropdown is teleported to <body>; must be un-scoped -->
<style>
.sg-dropdown {
  position: fixed;
  background: #fff;
  border: 1px solid #c8d3e0;
  border-radius: 5px;
  box-shadow: 0 6px 20px rgba(0,0,0,.18);
  z-index: 9999;
  min-width: 175px;
  padding: 3px;
  display: flex;
  flex-direction: column;
}
.sg-dd-item {
  background: none;
  border: none;
  text-align: left;
  padding: 7px 12px;
  font-size: 13px;
  cursor: pointer;
  border-radius: 3px;
  color: #1a2a3a;
  white-space: nowrap;
  width: 100%;
}
.sg-dd-item:hover { background: #eaf2ff; }
.sg-dd-item--danger { color: #c62828; }
.sg-dd-item--danger:hover { background: #fdecea; }
</style>
