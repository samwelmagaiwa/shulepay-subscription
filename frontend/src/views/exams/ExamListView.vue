<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import ExamSetupGuide from '@/components/exams/ExamSetupGuide.vue'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import { useExamsStore } from '@/stores/exams'
import { useNotify } from '@/composables/useNotify'
import { canManageExams, canPublishExams, EXAM_TYPES, STATUS_COLOR } from '@/utils/examRoles'

const { t } = useI18n()
const router = useRouter()
const auth = useAuthStore()
const store = useExamsStore()
const notify = useNotify()

const canManage = computed(() => canManageExams(auth.role))
const canPublish = computed(() => canPublishExams(auth.role))

// ── List ────────────────────────────────────────────────────────────────────
const exams = ref([])
const meta = ref({ current_page: 1, last_page: 1, total: 0 })
const loading = ref(false)
const terms = ref([])
const classes = ref([])
const readiness = ref(null)
const ready = computed(() => readiness.value?.ready !== false)
const filters = ref({ search: '', status: '', term_id: '' })
const page = ref(1)

const asRows = (d) => (Array.isArray(d) ? d : d?.data ?? [])
const termLabel = (term) => [term.name, term.academic_year?.name ?? term.academicYear?.name].filter(Boolean).join(' · ')

async function load() {
  loading.value = true
  try {
    const params = { page: page.value }
    for (const [key, value] of Object.entries(filters.value)) if (value) params[key] = value
    const res = await store.listExams(params)
    exams.value = res.data
    meta.value = res.meta ?? { current_page: 1, last_page: 1, total: res.data.length }
  } catch (e) {
    await notify.fromError(e)
  } finally {
    loading.value = false
  }
}

async function loadLookups() {
  try {
    const [termRes, classRes, readyRes] = await Promise.all([
      api.get('/terms'), api.get('/school-classes'), store.getReadiness(),
    ])
    terms.value = asRows(termRes.data)
    classes.value = asRows(classRes.data)
    readiness.value = readyRes.data
  } catch (e) {
    await notify.fromError(e)
  }
}

const classLabel = (c) => [c.name, c.stream].filter(Boolean).join(' ')

function toggleClass(id) {
  const ids = form.value.class_ids
  form.value.class_ids = ids.includes(id) ? ids.filter((x) => x !== id) : [...ids, id]
}

/** "Whole school", or the classes an exam was limited to. */
const scopeLabel = (exam) => (exam.all_classes ? t('exams.form.wholeSchool') : (exam.classes ?? []).join(', '))

let searchTimer = null
watch(() => filters.value.search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => { page.value = 1; load() }, 350)
})
watch(() => [filters.value.status, filters.value.term_id], () => { page.value = 1; load() })

const goToPage = (p) => { page.value = p; load() }

// ── Create / edit ───────────────────────────────────────────────────────────
const formOpen = ref(false)
const editing = ref(null)
const saving = ref(false)
const form = ref({})
const fieldErrors = ref({})

const blankForm = () => ({ name: '', type: 'midterm', term_id: '', start_date: '', end_date: '', all_classes: true, class_ids: [] })

function openForm(exam = null) {
  editing.value = exam
  fieldErrors.value = {}
  form.value = exam
    ? { name: exam.name, type: exam.type, term_id: exam.term_id, start_date: exam.start_date ?? '', end_date: exam.end_date ?? '',
        all_classes: exam.all_classes, class_ids: [...(exam.class_ids ?? [])] }
    : blankForm()
  formOpen.value = true
}

const firstError = (field) => fieldErrors.value[field]?.[0]

async function saveForm() {
  saving.value = true
  fieldErrors.value = {}
  const payload = { ...form.value, start_date: form.value.start_date || null, end_date: form.value.end_date || null }
  try {
    const res = editing.value ? await store.updateExam(editing.value.id, payload) : await store.createExam(payload)
    formOpen.value = false
    notify.success(res.message)
    await load()
  } catch (e) {
    if (e.response?.status === 422 && e.response.data?.errors) {
      // Shown next to the fields, so no pop-up on top of the form.
      fieldErrors.value = e.response.data.errors
    } else {
      await notify.fromError(e)
    }
  } finally {
    saving.value = false
  }
}

// ── Workflow actions ────────────────────────────────────────────────────────
const busyId = ref(null)

async function run(exam, action, confirmKey) {
  const confirmed = await notify.confirm({
    title: t(`exams.confirm.${confirmKey}Title`),
    message: t(`exams.confirm.${confirmKey}Message`, { name: exam.name }),
    confirmText: t(`exams.confirm.${confirmKey}Action`),
    cancelText: t('exams.confirm.cancel'),
    danger: confirmKey === 'delete' || confirmKey === 'unpublish',
  })
  if (!confirmed) return

  busyId.value = exam.id
  try {
    const res = await action(exam.id)
    notify.success(res.message)
    await load()
  } catch (e) {
    await notify.fromError(e)
  } finally {
    busyId.value = null
  }
}

const openExam = (exam) => run(exam, store.openExam, 'open')
const publishExam = (exam) => run(exam, store.publishExam, 'publish')
const unpublishExam = (exam) => run(exam, store.unpublishExam, 'unpublish')
const deleteExam = (exam) => run(exam, store.deleteExam, 'delete')

const dates = (exam) => [exam.start_date, exam.end_date].filter(Boolean).join(' → ') || '—'

onMounted(() => { load(); loadLookups() })
</script>

<template>
  <CContainer fluid class="p-2 p-md-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <div>
        <h4 class="mb-0">📝 {{ t('exams.title') }}</h4>
        <div class="text-body-secondary small">{{ t('exams.subtitle') }}</div>
      </div>
      <div class="d-flex gap-2">
        <CButton v-if="canManage" color="secondary" variant="outline" @click="router.push('/mitihani/mipangilio')">
          ⚙️ {{ t('exams.setup') }}
        </CButton>
        <CButton v-if="canManage" color="primary" :disabled="!ready" @click="openForm()">＋ {{ t('exams.list.newExam') }}</CButton>
      </div>
    </div>

    <ExamSetupGuide v-if="canManage" :readiness="readiness" />

    <CCard>
      <CCardBody>
        <CRow class="g-2 mb-3">
          <CCol md="5">
            <CFormInput v-model="filters.search" :placeholder="t('exams.list.search')" />
          </CCol>
          <CCol sm="6" md="3">
            <CFormSelect v-model="filters.status">
              <option value="">{{ t('exams.list.allStatuses') }}</option>
              <option v-for="s in ['draft', 'open', 'published']" :key="s" :value="s">{{ t(`exams.status.${s}`) }}</option>
            </CFormSelect>
          </CCol>
          <CCol sm="6" md="4">
            <CFormSelect v-model="filters.term_id">
              <option value="">{{ t('exams.list.allTerms') }}</option>
              <option v-for="term in terms" :key="term.id" :value="term.id">{{ termLabel(term) }}</option>
            </CFormSelect>
          </CCol>
        </CRow>

        <div v-if="loading" class="text-center py-5"><CSpinner color="primary" /></div>

        <div v-else-if="!exams.length" class="text-center text-body-secondary py-5">{{ t('exams.list.noExams') }}</div>

        <CTable v-else responsive hover align="middle" class="mb-0">
          <CTableHead>
            <CTableRow>
              <CTableHeaderCell>{{ t('exams.list.name') }}</CTableHeaderCell>
              <CTableHeaderCell class="d-none d-md-table-cell">{{ t('exams.list.term') }}</CTableHeaderCell>
              <CTableHeaderCell class="d-none d-lg-table-cell">{{ t('exams.list.dates') }}</CTableHeaderCell>
              <CTableHeaderCell>{{ t('exams.list.status') }}</CTableHeaderCell>
              <CTableHeaderCell class="d-none d-sm-table-cell text-center">{{ t('exams.list.marksEntered') }}</CTableHeaderCell>
              <CTableHeaderCell class="text-end">{{ t('exams.list.actions') }}</CTableHeaderCell>
            </CTableRow>
          </CTableHead>
          <CTableBody>
            <CTableRow v-for="exam in exams" :key="exam.id">
              <CTableDataCell>
                <div class="fw-semibold">{{ exam.name }}</div>
                <div class="small text-body-secondary">{{ t(`exams.types.${exam.type}`) }} · {{ scopeLabel(exam) }}</div>
              </CTableDataCell>
              <CTableDataCell class="d-none d-md-table-cell">
                {{ exam.term }}<div class="small text-body-secondary">{{ exam.academic_year }}</div>
              </CTableDataCell>
              <CTableDataCell class="d-none d-lg-table-cell small">{{ dates(exam) }}</CTableDataCell>
              <CTableDataCell>
                <CBadge :color="STATUS_COLOR[exam.status]">{{ t(`exams.status.${exam.status}`) }}</CBadge>
              </CTableDataCell>
              <CTableDataCell class="d-none d-sm-table-cell text-center">{{ exam.results_count ?? 0 }}</CTableDataCell>
              <CTableDataCell class="text-end">
                <div class="d-flex flex-wrap justify-content-end gap-1">
                  <CButton v-if="exam.status === 'draft' && canManage" size="sm" color="primary"
                           :disabled="busyId === exam.id" @click="openExam(exam)">{{ t('exams.list.open') }}</CButton>
                  <CButton v-if="exam.status === 'open'" size="sm" color="primary"
                           @click="router.push(`/mitihani/${exam.id}/alama`)">{{ t('exams.list.enterMarks') }}</CButton>
                  <CButton v-if="exam.status !== 'draft'" size="sm" color="info" variant="outline"
                           @click="router.push(`/mitihani/${exam.id}/matokeo`)">{{ t('exams.list.results') }}</CButton>
                  <CButton v-if="exam.status === 'open' && canPublish" size="sm" color="success"
                           :disabled="busyId === exam.id" @click="publishExam(exam)">{{ t('exams.list.publish') }}</CButton>
                  <CButton v-if="exam.status === 'published' && canPublish" size="sm" color="warning" variant="outline"
                           :disabled="busyId === exam.id" @click="unpublishExam(exam)">{{ t('exams.list.unpublish') }}</CButton>
                  <CButton v-if="exam.status !== 'published' && canManage" size="sm" color="secondary" variant="ghost"
                           @click="openForm(exam)">✏️</CButton>
                  <CButton v-if="exam.status !== 'published' && canManage" size="sm" color="danger" variant="ghost"
                           :disabled="busyId === exam.id" @click="deleteExam(exam)">🗑️</CButton>
                </div>
              </CTableDataCell>
            </CTableRow>
          </CTableBody>
        </CTable>

        <div v-if="meta.last_page > 1" class="d-flex justify-content-between align-items-center mt-3">
          <span class="small text-body-secondary">{{ meta.current_page }} / {{ meta.last_page }} · {{ meta.total }}</span>
          <div class="d-flex gap-1">
            <CButton size="sm" color="secondary" variant="outline" :disabled="meta.current_page <= 1"
                     @click="goToPage(meta.current_page - 1)">‹</CButton>
            <CButton size="sm" color="secondary" variant="outline" :disabled="meta.current_page >= meta.last_page"
                     @click="goToPage(meta.current_page + 1)">›</CButton>
          </div>
        </div>
      </CCardBody>
    </CCard>

    <!-- Create / edit -->
    <CModal :visible="formOpen" alignment="center" backdrop="static" @close="formOpen = false">
      <CModalHeader>
        <CModalTitle>{{ editing ? t('exams.form.editTitle') : t('exams.form.addTitle') }}</CModalTitle>
      </CModalHeader>
      <CModalBody>
        <div class="mb-3">
          <label class="form-label fw-semibold">{{ t('exams.form.name') }} <span class="text-danger">*</span></label>
          <CFormInput v-model="form.name" :placeholder="t('exams.form.namePlaceholder')" :invalid="!!firstError('name')" />
          <div v-if="firstError('name')" class="invalid-feedback d-block">{{ firstError('name') }}</div>
        </div>
        <CRow class="g-3 mb-3">
          <CCol sm="6">
            <label class="form-label fw-semibold">{{ t('exams.form.type') }} <span class="text-danger">*</span></label>
            <CFormSelect v-model="form.type" :invalid="!!firstError('type')">
              <option v-for="type in EXAM_TYPES" :key="type" :value="type">{{ t(`exams.types.${type}`) }}</option>
            </CFormSelect>
            <div v-if="firstError('type')" class="invalid-feedback d-block">{{ firstError('type') }}</div>
          </CCol>
          <CCol sm="6">
            <label class="form-label fw-semibold">{{ t('exams.form.term') }} <span class="text-danger">*</span></label>
            <CFormSelect v-model="form.term_id" :invalid="!!firstError('term_id')">
              <option value="">{{ t('exams.form.selectTerm') }}</option>
              <option v-for="term in terms" :key="term.id" :value="term.id">{{ termLabel(term) }}</option>
            </CFormSelect>
            <div v-if="firstError('term_id')" class="invalid-feedback d-block">{{ firstError('term_id') }}</div>
          </CCol>
        </CRow>
        <div class="mb-3">
          <CFormSwitch v-model="form.all_classes" :label="t('exams.form.wholeSchool')" />
          <div class="small text-body-secondary">{{ t(form.all_classes ? 'exams.form.wholeSchoolHint' : 'exams.form.specificHint') }}</div>
          <div v-if="!form.all_classes" class="mt-2">
            <div class="d-flex flex-wrap gap-2">
              <CFormCheck v-for="c in classes" :key="c.id" :id="`exam-class-${c.id}`" :label="classLabel(c)"
                          :checked="form.class_ids.includes(c.id)" @change="toggleClass(c.id)" />
            </div>
            <div v-if="firstError('class_ids') || firstError('class_ids.0')" class="invalid-feedback d-block">
              {{ firstError('class_ids') || firstError('class_ids.0') }}
            </div>
          </div>
        </div>
        <CRow class="g-3">
          <CCol sm="6">
            <label class="form-label fw-semibold">{{ t('exams.form.startDate') }}</label>
            <CFormInput v-model="form.start_date" type="date" :invalid="!!firstError('start_date')" />
            <div v-if="firstError('start_date')" class="invalid-feedback d-block">{{ firstError('start_date') }}</div>
          </CCol>
          <CCol sm="6">
            <label class="form-label fw-semibold">{{ t('exams.form.endDate') }}</label>
            <CFormInput v-model="form.end_date" type="date" :invalid="!!firstError('end_date')" />
            <div v-if="firstError('end_date')" class="invalid-feedback d-block">{{ firstError('end_date') }}</div>
          </CCol>
        </CRow>
      </CModalBody>
      <CModalFooter>
        <CButton color="secondary" variant="outline" @click="formOpen = false">{{ t('exams.confirm.cancel') }}</CButton>
        <CButton color="primary" :disabled="saving" @click="saveForm">
          <CSpinner v-if="saving" size="sm" class="me-1" />{{ t('exams.form.save') }}
        </CButton>
      </CModalFooter>
    </CModal>
  </CContainer>
</template>
