<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'
import { useExamsStore } from '@/stores/exams'
import { useNotify } from '@/composables/useNotify'
import { STATUS_COLOR } from '@/utils/examRoles'
import ReportCardView from '@/components/exams/ReportCardView.vue'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const store = useExamsStore()
const notify = useNotify()

const examId = route.params.id

const exam = ref(null)
const classes = ref([])
const classId = ref('')
const results = ref(null)
const loading = ref(false)
const downloading = ref('')

const asRows = (d) => (Array.isArray(d) ? d : d?.data ?? [])
const classLabel = (c) => [c.name, c.stream].filter(Boolean).join(' ')
const fmt = (n) => (n === null || n === undefined ? '—' : Number(Number(n).toFixed(2)))

async function loadSetup() {
  try {
    const [examRes, classRes] = await Promise.all([store.getExam(examId), api.get('/school-classes')])
    exam.value = examRes.data
    classes.value = asRows(classRes.data)
  } catch (e) {
    await notify.fromError(e)
    router.replace('/mitihani')
  }
}

async function loadResults() {
  results.value = null
  if (!classId.value) return
  loading.value = true
  try {
    results.value = (await store.getClassResults(examId, classId.value)).data
  } catch (e) {
    await notify.fromError(e)
  } finally {
    loading.value = false
  }
}

// Watched rather than read in a @change handler: CFormSelect emits `change` before it
// updates the v-model, so a handler would see the previous (empty) class.
watch(classId, loadResults)

// Only the classes this exam covers.
const classOptions = computed(() => classes.value.filter(
  (c) => !exam.value || exam.value.all_classes || (exam.value.class_ids ?? []).includes(c.id),
))

const hasAnyMarks = computed(() => results.value?.rows.some((r) => r.total !== null))

// ── PDFs ────────────────────────────────────────────────────────────────────
async function download(kind, url, params, fallback) {
  downloading.value = kind
  try {
    await store.downloadPdf(url, params, fallback)
  } catch (e) {
    await notify.fromError(e)
  } finally {
    downloading.value = ''
  }
}

const classPdf = () => download('class', `/exams/${examId}/class-results/pdf`, { school_class_id: classId.value }, 'Class-Results.pdf')
const cardsPdf = () => download('cards', `/exams/${examId}/report-cards/pdf`, { school_class_id: classId.value }, 'Report-Cards.pdf')

// ── Report card preview ─────────────────────────────────────────────────────
const cardOpen = ref(false)
const card = ref(null)
const cardStudentId = ref(null)
const cardLoading = ref(false)

async function openCard(row) {
  cardStudentId.value = row.student_id
  card.value = null
  cardOpen.value = true
  cardLoading.value = true
  try {
    card.value = (await store.getReportCard(examId, row.student_id)).data
  } catch (e) {
    cardOpen.value = false
    await notify.fromError(e)
  } finally {
    cardLoading.value = false
  }
}

const cardPdf = () =>
  download('card', `/exams/${examId}/students/${cardStudentId.value}/report-card/pdf`, {}, 'Report-Card.pdf')

onMounted(loadSetup)
</script>

<template>
  <CContainer fluid class="p-2 p-md-3">
    <div class="mb-3">
      <CButton color="link" class="p-0 mb-1" @click="router.push('/mitihani')">‹ {{ t('exams.backToExams') }}</CButton>
      <h4 class="mb-0">📊 {{ t('exams.results.title') }}<template v-if="exam"> — {{ exam.name }}</template></h4>
      <div v-if="exam" class="small text-body-secondary">
        {{ exam.term }} <CBadge :color="STATUS_COLOR[exam.status]" class="ms-1">{{ t(`exams.status.${exam.status}`) }}</CBadge>
      </div>
    </div>

    <CCard class="mb-3">
      <CCardBody>
        <CRow class="g-3 align-items-end">
          <CCol md="6">
            <label class="form-label fw-semibold">{{ t('exams.results.class') }}</label>
            <CFormSelect v-model="classId">
              <option value="">{{ t('exams.results.selectClass') }}</option>
              <option v-for="c in classOptions" :key="c.id" :value="c.id">{{ classLabel(c) }}</option>
            </CFormSelect>
          </CCol>
          <CCol md="6" class="d-flex flex-wrap gap-2 justify-content-md-end">
            <CButton color="secondary" variant="outline" :disabled="!results || !hasAnyMarks || !!downloading" @click="classPdf">
              <CSpinner v-if="downloading === 'class'" size="sm" class="me-1" />📄 {{ t('exams.results.classPdf') }}
            </CButton>
            <CButton color="secondary" variant="outline" :disabled="!results || !results.rows.length || !!downloading" @click="cardsPdf">
              <CSpinner v-if="downloading === 'cards'" size="sm" class="me-1" />🖨️ {{ t('exams.results.cardsPdf') }}
            </CButton>
          </CCol>
        </CRow>
      </CCardBody>
    </CCard>

    <div v-if="!classId" class="text-center text-body-secondary py-5">{{ t('exams.results.pickPrompt') }}</div>
    <div v-else-if="loading" class="text-center py-5"><CSpinner color="primary" /></div>

    <template v-else-if="results">
      <div v-if="exam && exam.status !== 'published'" class="alert alert-info small">
        {{ t('exams.results.statusNote', { status: t(`exams.status.${exam.status}`) }) }}
      </div>

      <CRow class="g-2 mb-3">
        <CCol xs="6" md="3"><CCard class="text-center"><CCardBody class="p-2">
          <div class="fs-4 fw-bold">{{ results.summary.class_size }}</div>
          <div class="small text-body-secondary">{{ t('exams.results.classSize') }}</div>
        </CCardBody></CCard></CCol>
        <CCol xs="6" md="3"><CCard class="text-center"><CCardBody class="p-2">
          <div class="fs-4 fw-bold">{{ results.summary.ranked }}</div>
          <div class="small text-body-secondary">{{ t('exams.results.ranked') }}</div>
        </CCardBody></CCard></CCol>
        <CCol xs="6" md="3"><CCard class="text-center"><CCardBody class="p-2">
          <div class="fs-4 fw-bold">{{ fmt(results.summary.class_average) }}</div>
          <div class="small text-body-secondary">{{ t('exams.results.classAverage') }}</div>
        </CCardBody></CCard></CCol>
        <CCol xs="6" md="3"><CCard class="text-center" :class="results.summary.complete ? 'border-success' : 'border-warning'"><CCardBody class="p-2">
          <div class="fw-bold" :class="results.summary.complete ? 'text-success' : 'text-warning'" style="line-height:2rem;">
            {{ results.summary.complete ? '✓ ' + t('exams.results.complete') : t('exams.results.incomplete', { count: results.summary.missing_cells }) }}
          </div>
        </CCardBody></CCard></CCol>
      </CRow>

      <CCard>
        <CCardBody>
          <div class="small text-body-secondary mb-2">
            <strong>{{ t('exams.results.distribution') }}:</strong>
            <span v-for="(count, grade) in results.summary.grade_distribution" :key="grade" class="ms-2">
              <strong>{{ grade }}</strong> {{ count }}
            </span>
          </div>

          <div v-if="!results.rows.length || !hasAnyMarks" class="text-center text-body-secondary py-4">
            {{ t('exams.results.noResults') }}
          </div>

          <CTable v-else responsive hover align="middle" small class="mb-0">
            <CTableHead>
              <CTableRow>
                <CTableHeaderCell class="text-center">{{ t('exams.results.position') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('exams.results.student') }}</CTableHeaderCell>
                <CTableHeaderCell v-for="s in results.subjects" :key="s.id" class="text-center">{{ s.code || s.name }}</CTableHeaderCell>
                <CTableHeaderCell class="text-center">{{ t('exams.results.total') }}</CTableHeaderCell>
                <CTableHeaderCell class="text-center">{{ t('exams.results.average') }}</CTableHeaderCell>
                <CTableHeaderCell class="text-center">{{ t('exams.results.grade') }}</CTableHeaderCell>
                <CTableHeaderCell></CTableHeaderCell>
              </CTableRow>
            </CTableHead>
            <CTableBody>
              <CTableRow v-for="row in results.rows" :key="row.student_id">
                <CTableDataCell class="text-center fw-bold">{{ row.position ?? '—' }}</CTableDataCell>
                <CTableDataCell class="fw-semibold">
                  {{ row.full_name }}
                  <div v-if="row.missing" class="small text-warning fw-normal">{{ t('exams.results.incomplete', { count: row.missing }) }}</div>
                </CTableDataCell>
                <CTableDataCell v-for="s in results.subjects" :key="s.id" class="text-center">
                  <span v-if="row.cells[s.id].absent" class="text-warning fst-italic">{{ t('exams.results.absentShort') }}</span>
                  <template v-else-if="row.cells[s.id].marks !== null">
                    {{ fmt(row.cells[s.id].marks) }} <small class="text-body-secondary">{{ row.cells[s.id].grade }}</small>
                  </template>
                  <span v-else class="text-body-secondary">—</span>
                </CTableDataCell>
                <CTableDataCell class="text-center fw-semibold">{{ fmt(row.total) }}</CTableDataCell>
                <CTableDataCell class="text-center">{{ fmt(row.average) }}</CTableDataCell>
                <CTableDataCell class="text-center fw-bold">{{ row.grade ?? '—' }}</CTableDataCell>
                <CTableDataCell class="text-end">
                  <CButton size="sm" color="info" variant="outline" :disabled="row.total === null && !row.missing" @click="openCard(row)">
                    {{ t('exams.results.reportCard') }}
                  </CButton>
                </CTableDataCell>
              </CTableRow>
              <CTableRow class="table-light">
                <CTableDataCell colspan="2" class="fw-semibold">{{ t('exams.results.subjectAverage') }}</CTableDataCell>
                <CTableDataCell v-for="s in results.subjects" :key="s.id" class="text-center fw-semibold">{{ fmt(s.average) }}</CTableDataCell>
                <CTableDataCell colspan="4"></CTableDataCell>
              </CTableRow>
            </CTableBody>
          </CTable>
        </CCardBody>
      </CCard>
    </template>

    <CModal :visible="cardOpen" size="lg" alignment="center" scrollable @close="cardOpen = false">
      <CModalHeader><CModalTitle>{{ t('exams.results.reportCard') }}</CModalTitle></CModalHeader>
      <CModalBody>
        <div v-if="cardLoading" class="text-center py-5"><CSpinner color="primary" /></div>
        <ReportCardView v-else-if="card" :card="card" />
      </CModalBody>
      <CModalFooter>
        <CButton color="secondary" variant="outline" @click="cardOpen = false">{{ t('exams.notify.ok') }}</CButton>
        <CButton color="primary" :disabled="!card || downloading === 'card'" @click="cardPdf">
          <CSpinner v-if="downloading === 'card'" size="sm" class="me-1" />📄 {{ t('exams.parent.download') }}
        </CButton>
      </CModalFooter>
    </CModal>
  </CContainer>
</template>
