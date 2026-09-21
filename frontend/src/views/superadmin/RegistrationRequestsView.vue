<template>
  <div class="p-6 max-w-7xl mx-auto">
    <div class="flex items-center justify-between mb-6">
      <h1 class="text-2xl font-bold text-gray-900 dark:text-white">
        {{ t('regRequests.title') }}
      </h1>
      <span class="bg-amber-100 text-amber-800 text-sm font-medium px-3 py-1 rounded-full dark:bg-amber-900 dark:text-amber-200">
        {{ pendingCount }} {{ t('regRequests.pending') }}
      </span>
    </div>

    <!-- Filters -->
    <div class="d-flex gap-2 mb-3 flex-wrap">
      <input
        v-model="search"
        type="text"
        :placeholder="t('regRequests.searchPlaceholder')"
        class="form-control form-control-sm flex-grow-1"
        style="max-width:320px"
        @input="load"
      />
      <select v-model="statusFilter" class="form-select form-select-sm" style="max-width:160px" @change="load">
        <option value="">{{ t('regRequests.allStatuses') }}</option>
        <option value="pending">{{ t('regRequests.statusPending') }}</option>
        <option value="approved">{{ t('regRequests.statusApproved') }}</option>
        <option value="rejected">{{ t('regRequests.statusRejected') }}</option>
      </select>
    </div>

    <!-- Table -->
    <CCard>
      <CCardBody class="p-0">
        <div v-if="loading" class="p-4 text-center text-secondary">{{ t('common.loading') }}</div>
        <div v-else-if="!requests.length" class="p-4 text-center text-secondary">{{ t('regRequests.empty') }}</div>
        <CTable v-else hover responsive small class="mb-0">
          <CTableHead color="light">
            <CTableRow>
              <CTableHeaderCell>{{ t('regRequests.colRef') }}</CTableHeaderCell>
              <CTableHeaderCell>{{ t('regRequests.colSchool') }}</CTableHeaderCell>
              <CTableHeaderCell>{{ t('regRequests.colContact') }}</CTableHeaderCell>
              <CTableHeaderCell>{{ t('regRequests.colPlan') }}</CTableHeaderCell>
              <CTableHeaderCell>{{ t('regRequests.colStudents') }}</CTableHeaderCell>
              <CTableHeaderCell>{{ t('regRequests.colStatus') }}</CTableHeaderCell>
              <CTableHeaderCell>{{ t('regRequests.colDate') }}</CTableHeaderCell>
              <CTableHeaderCell>{{ t('regRequests.colActions') }}</CTableHeaderCell>
            </CTableRow>
          </CTableHead>
          <CTableBody>
            <CTableRow
              v-for="req in requests"
              :key="req.id"
              style="cursor:pointer"
              @click="openDetail(req)"
            >
              <CTableDataCell class="font-monospace text-primary small">{{ req.reference }}</CTableDataCell>
              <CTableDataCell>
                <div class="fw-semibold">{{ req.school_name }}</div>
                <div class="text-secondary small text-capitalize">{{ req.school_level }} · {{ req.region }}</div>
              </CTableDataCell>
              <CTableDataCell>
                <div>{{ req.contact_name }}</div>
                <div class="text-secondary small">{{ req.contact_phone }}</div>
              </CTableDataCell>
              <CTableDataCell class="text-capitalize">{{ req.preferred_plan }}</CTableDataCell>
              <CTableDataCell>{{ req.approx_students ?? '–' }}</CTableDataCell>
              <CTableDataCell>
                <CBadge :color="statusColor(req.status)" class="text-capitalize">
                  {{ t('regRequests.status_' + req.status) }}
                </CBadge>
              </CTableDataCell>
              <CTableDataCell class="small text-secondary">{{ formatDate(req.created_at) }}</CTableDataCell>
              <CTableDataCell @click.stop>
                <div v-if="req.status === 'pending'" class="d-flex gap-1">
                  <CButton size="sm" color="success" @click="openAction(req, 'approve')">{{ t('regRequests.approve') }}</CButton>
                  <CButton size="sm" color="danger" @click="openAction(req, 'reject')">{{ t('regRequests.reject') }}</CButton>
                </div>
                <div v-else-if="req.status === 'approved' && !req.school" class="d-flex gap-1">
                  <CButton size="sm" color="primary" @click="openProvision(req)">⚡ {{ t('regRequests.provisionNow') }}</CButton>
                </div>
                <div v-else-if="req.school" class="text-success small fw-semibold">✓ {{ req.school.name }}</div>
                <span v-else class="text-secondary small">–</span>
              </CTableDataCell>
            </CTableRow>
          </CTableBody>
        </CTable>
      </CCardBody>
    </CCard>

    <!-- Detail modal -->
    <Teleport to="body">
      <CModal :visible="!!detailReq" size="lg" @close="detailReq = null">
        <CModalHeader>
          <CModalTitle>{{ detailReq?.reference }}</CModalTitle>
        </CModalHeader>
        <CModalBody v-if="detailReq">
          <CRow class="g-2 small">
            <CCol :sm="6"><strong>{{ t('regRequests.fieldSchoolName') }}:</strong> {{ detailReq.school_name }}</CCol>
            <CCol :sm="6"><strong>{{ t('regRequests.fieldLevel') }}:</strong> <span class="text-capitalize">{{ detailReq.school_level }}</span></CCol>
            <CCol :sm="6"><strong>{{ t('regRequests.fieldContactName') }}:</strong> {{ detailReq.contact_name }}</CCol>
            <CCol :sm="6"><strong>{{ t('regRequests.fieldRole') }}:</strong> {{ detailReq.contact_role || '–' }}</CCol>
            <CCol :sm="6"><strong>{{ t('regRequests.fieldPhone') }}:</strong> {{ detailReq.contact_phone }}</CCol>
            <CCol :sm="6"><strong>{{ t('regRequests.fieldEmail') }}:</strong> {{ detailReq.contact_email || '–' }}</CCol>
            <CCol :sm="6"><strong>{{ t('regRequests.fieldRegion') }}:</strong> {{ detailReq.region || '–' }}</CCol>
            <CCol :sm="6"><strong>{{ t('regRequests.fieldDistrict') }}:</strong> {{ detailReq.district || '–' }}</CCol>
            <CCol :sm="6"><strong>{{ t('regRequests.fieldStudents') }}:</strong> {{ detailReq.approx_students ?? '–' }}</CCol>
            <CCol :sm="6"><strong>{{ t('regRequests.fieldPlan') }}:</strong> <span class="text-capitalize">{{ detailReq.preferred_plan }}</span></CCol>
            <CCol :sm="12"><strong>{{ t('regRequests.fieldNotes') }}:</strong><br/><span class="text-secondary">{{ detailReq.notes || '–' }}</span></CCol>
            <template v-if="detailReq.reviewer">
              <CCol :sm="6"><strong>{{ t('regRequests.fieldReviewer') }}:</strong> {{ detailReq.reviewer }}</CCol>
              <CCol :sm="12"><strong>{{ t('regRequests.fieldReviewNotes') }}:</strong> {{ detailReq.review_notes || '–' }}</CCol>
            </template>
            <CCol v-if="detailReq.school" :sm="12">
              <CAlert color="success" class="mb-0 py-2">
                ✓ {{ t('regRequests.provisionedAs') }}: <strong>{{ detailReq.school.name }}</strong>
              </CAlert>
            </CCol>
          </CRow>
        </CModalBody>
        <CModalFooter>
          <CButton color="secondary" @click="detailReq = null">{{ t('common.close') }}</CButton>
          <template v-if="detailReq?.status === 'pending'">
            <CButton color="danger" @click="openAction(detailReq, 'reject')">{{ t('regRequests.reject') }}</CButton>
            <CButton color="success" @click="openAction(detailReq, 'approve')">{{ t('regRequests.approve') }}</CButton>
          </template>
          <CButton v-else-if="detailReq?.status === 'approved' && !detailReq?.school" color="primary" @click="openProvision(detailReq)">
            ⚡ {{ t('regRequests.provisionNow') }}
          </CButton>
        </CModalFooter>
      </CModal>

      <!-- Approve / Reject modal -->
      <CModal :visible="actionModal.show" @close="actionModal.show = false">
        <CModalHeader>
          <CModalTitle>
            {{ actionModal.type === 'approve' ? t('regRequests.approveTitle') : t('regRequests.rejectTitle') }}
          </CModalTitle>
        </CModalHeader>
        <CModalBody>
          <p class="text-secondary">{{ actionModal.req?.school_name }}</p>
          <CFormLabel>{{ t('regRequests.reviewNotes') }}</CFormLabel>
          <CFormTextarea v-model="actionModal.notes" rows="3" :placeholder="t('regRequests.reviewNotesPlaceholder')" />
        </CModalBody>
        <CModalFooter>
          <CButton color="secondary" @click="actionModal.show = false">{{ t('common.cancel') }}</CButton>
          <CButton
            :color="actionModal.type === 'approve' ? 'success' : 'danger'"
            :disabled="actionModal.saving"
            @click="submitAction"
          >
            {{ actionModal.saving ? t('common.saving') : (actionModal.type === 'approve' ? t('regRequests.approve') : t('regRequests.reject')) }}
          </CButton>
        </CModalFooter>
      </CModal>

      <!-- Provision modal -->
      <CModal :visible="provisionModal.show" size="lg" @close="provisionModal.show = false">
        <CModalHeader>
          <CModalTitle>⚡ {{ t('regRequests.provisionTitle') }}</CModalTitle>
        </CModalHeader>
        <CModalBody v-if="provisionModal.show">
          <!-- Success state -->
          <div v-if="provisionModal.success" class="text-center py-4">
            <div style="font-size:48px">🎉</div>
            <h4 class="mt-2">{{ t('regRequests.provisionSuccess') }}</h4>
            <p class="text-secondary">{{ provisionModal.schoolName }}</p>

            <CAlert color="warning" class="text-start mt-3">
              <strong>{{ t('regRequests.credentialsTitle') }}</strong>
              <hr/>
              <div><strong>Email:</strong> {{ provisionModal.adminEmail }}</div>
              <div><strong>{{ t('regRequests.tempPassword') }}:</strong>
                <code class="ms-1">{{ provisionModal.tempPassword }}</code>
              </div>
              <div class="mt-2 text-secondary small">{{ t('regRequests.credentialsNote') }}</div>
            </CAlert>
          </div>

          <!-- Form -->
          <template v-else>
            <CAlert color="info" class="small mb-3">
              {{ t('regRequests.provisionHint') }}
            </CAlert>
            <CRow class="g-3">
              <CCol :sm="8">
                <CFormLabel>{{ t('regRequests.fieldSchoolName') }} *</CFormLabel>
                <CFormInput v-model="provisionForm.name" required />
              </CCol>
              <CCol :sm="4">
                <CFormLabel>{{ t('regRequests.fieldCode') }} * <span class="text-secondary small">({{ t('regRequests.fieldCodeHint') }})</span></CFormLabel>
                <CFormInput v-model="provisionForm.code" maxlength="10" style="text-transform:uppercase" @input="provisionForm.code = provisionForm.code.toUpperCase()" />
              </CCol>
              <CCol :sm="6">
                <CFormLabel>{{ t('regRequests.fieldLevel') }} *</CFormLabel>
                <CFormSelect v-model="provisionForm.level">
                  <option value="primary">{{ t('landing.levelPrimary') }}</option>
                  <option value="secondary">{{ t('landing.levelSecondary') }}</option>
                </CFormSelect>
              </CCol>
              <CCol :sm="6">
                <CFormLabel>{{ t('regRequests.fieldRegNo') }}</CFormLabel>
                <CFormInput v-model="provisionForm.registration_number" />
              </CCol>
              <CCol :sm="6">
                <CFormLabel>{{ t('regRequests.fieldOwnerName') }}</CFormLabel>
                <CFormInput v-model="provisionForm.owner_name" />
              </CCol>
              <CCol :sm="6">
                <CFormLabel>{{ t('regRequests.fieldPhone') }}</CFormLabel>
                <CFormInput v-model="provisionForm.phone" />
              </CCol>
              <CCol :sm="6">
                <CFormLabel>{{ t('regRequests.fieldEmail') }}</CFormLabel>
                <CFormInput v-model="provisionForm.email" type="email" />
              </CCol>
              <CCol :sm="6">
                <CFormLabel>{{ t('regRequests.fieldRegion') }}</CFormLabel>
                <CFormInput v-model="provisionForm.region" />
              </CCol>
              <CCol :sm="6">
                <CFormLabel>{{ t('regRequests.fieldDistrict') }}</CFormLabel>
                <CFormInput v-model="provisionForm.district" />
              </CCol>
              <CCol :sm="6">
                <CFormLabel>{{ t('regRequests.trialDays') }}</CFormLabel>
                <CFormInput v-model.number="provisionForm.trial_days" type="number" min="0" max="90" />
              </CCol>
            </CRow>

            <CAlert v-if="provisionModal.error" color="danger" class="mt-3 small">{{ provisionModal.error }}</CAlert>
          </template>
        </CModalBody>
        <CModalFooter>
          <template v-if="provisionModal.success">
            <CButton color="primary" @click="provisionModal.show = false; load()">{{ t('common.close') }}</CButton>
          </template>
          <template v-else>
            <CButton color="secondary" @click="provisionModal.show = false">{{ t('common.cancel') }}</CButton>
            <CButton color="primary" :disabled="provisionModal.saving" @click="submitProvision">
              <span v-if="provisionModal.saving">⏳ {{ t('regRequests.provisioning') }}</span>
              <span v-else>⚡ {{ t('regRequests.provisionBtn') }}</span>
            </CButton>
          </template>
        </CModalFooter>
      </CModal>
    </Teleport>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, reactive } from 'vue'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'

const { t } = useI18n()

const requests = ref([])
const loading = ref(false)
const search = ref('')
const statusFilter = ref('pending')
const detailReq = ref(null)

const actionModal = reactive({ show: false, type: '', req: null, notes: '', saving: false })

const provisionModal = reactive({
  show: false,
  req: null,
  saving: false,
  error: '',
  success: false,
  schoolName: '',
  adminEmail: '',
  tempPassword: '',
})

const provisionForm = reactive({
  name: '',
  code: '',
  level: 'primary',
  registration_number: '',
  owner_name: '',
  phone: '',
  email: '',
  region: '',
  district: '',
  trial_days: 14,
})

const pendingCount = computed(() => requests.value.filter(r => r.status === 'pending').length)

async function load() {
  loading.value = true
  try {
    const params = {}
    if (statusFilter.value) params.status = statusFilter.value
    if (search.value.trim()) params.search = search.value.trim()
    const { data } = await api.get('/superadmin/registration-requests', { params })
    requests.value = data.data
  } finally {
    loading.value = false
  }
}

function openDetail(req) { detailReq.value = req }

function openAction(req, type) {
  Object.assign(actionModal, { show: true, type, req, notes: '', saving: false })
}

async function submitAction() {
  actionModal.saving = true
  try {
    const { req, type, notes } = actionModal
    const { data } = await api.post(`/superadmin/registration-requests/${req.id}/${type}`, { review_notes: notes })
    const idx = requests.value.findIndex(r => r.id === req.id)
    if (idx !== -1) requests.value[idx] = data.data
    if (detailReq.value?.id === req.id) detailReq.value = data.data
    actionModal.show = false
  } finally {
    actionModal.saving = false
  }
}

function openProvision(req) {
  // Pre-fill from request data
  Object.assign(provisionForm, {
    name: req.school_name,
    code: '',
    level: req.school_level || 'primary',
    registration_number: '',
    owner_name: req.contact_name,
    phone: req.contact_phone,
    email: req.contact_email || '',
    region: req.region || '',
    district: req.district || '',
    trial_days: 14,
  })
  Object.assign(provisionModal, {
    show: true,
    req,
    saving: false,
    error: '',
    success: false,
    schoolName: '',
    adminEmail: '',
    tempPassword: '',
  })
}

async function submitProvision() {
  if (!provisionForm.name || !provisionForm.code) {
    provisionModal.error = t('regRequests.provisionValidation')
    return
  }
  provisionModal.saving = true
  provisionModal.error = ''
  try {
    const { data } = await api.post(
      `/superadmin/registration-requests/${provisionModal.req.id}/provision`,
      provisionForm
    )
    provisionModal.success = true
    provisionModal.schoolName = data.school?.name
    provisionModal.adminEmail = data.admin?.email || ''
    provisionModal.tempPassword = data.admin?.temp_password || ''
    // Update the request in the list
    const idx = requests.value.findIndex(r => r.id === provisionModal.req.id)
    if (idx !== -1) {
      requests.value[idx] = {
        ...requests.value[idx],
        school: data.school,
      }
    }
    if (detailReq.value?.id === provisionModal.req.id) {
      detailReq.value = { ...detailReq.value, school: data.school }
    }
  } catch (err) {
    provisionModal.error = err.response?.data?.message || t('regRequests.provisionError')
  } finally {
    provisionModal.saving = false
  }
}

function statusColor(status) {
  return { pending: 'warning', approved: 'success', rejected: 'danger' }[status] ?? 'secondary'
}

function formatDate(dt) {
  if (!dt) return '–'
  return new Date(dt).toLocaleDateString()
}

onMounted(load)
</script>
