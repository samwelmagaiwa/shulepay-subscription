<script setup>
import { ref, computed, onMounted, onBeforeUnmount, nextTick } from 'vue'
import { useRoute, useRouter, onBeforeRouteLeave } from 'vue-router'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'
import { useExamsStore } from '@/stores/exams'
import { useNotify } from '@/composables/useNotify'
import { STATUS_COLOR } from '@/utils/examRoles'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const store = useExamsStore()
const notify = useNotify()

const examId = route.params.id

const exam = ref(null)
const classes = ref([])
const classSubjects = ref([])
const subjects = ref([])
const ranges = ref([])
const mine = ref({ restricted: false, assignments: [] })

const classId = ref('')
const subjectId = ref('')
const grid = ref(null)
const rows = ref([])
const rowErrors = ref({})
const loadingGrid = ref(false)
const saving = ref(false)

const asRows = (d) => (Array.isArray(d) ? d : d?.data ?? [])
const classLabel = (c) => [c.name, c.stream].filter(Boolean).join(' ')

// ── Setup data ──────────────────────────────────────────────────────────────
async function loadSetup() {
  try {
    const [examRes, classRes, csRes, subjectRes, scaleRes, mineRes] = await Promise.all([
      store.getExam(examId),
      api.get('/school-classes'),
      store.listClassSubjects(),
      store.listSubjects({ active: 1 }),
      store.getGradingScale(),
      store.getMyAssignments(),
    ])
    exam.value = examRes.data
    classes.value = asRows(classRes.data)
    classSubjects.value = csRes.data
    subjects.value = subjectRes.data
    ranges.value = scaleRes.data.ranges
    mine.value = mineRes.data
  } catch (e) {
    await notify.fromError(e)
    router.replace('/mitihani')
  }
}

// A classroom teacher only sees the classes and subjects they are assigned to.
const isAssigned = (cId, sId) => mine.value.assignments.some((a) => a.school_class_id === cId && a.subject_id === sId)

// Only the classes this exam covers, and (for a classroom teacher) only their own.
const classOptions = computed(() => classes.value.filter((c) => {
  const inExam = !exam.value || exam.value.all_classes || (exam.value.class_ids ?? []).includes(c.id)
  const mineOnly = !mine.value.restricted || mine.value.assignments.some((a) => a.school_class_id === c.id)
  return inExam && mineOnly
}))

const subjectOptions = computed(() => {
  const cId = Number(classId.value)
  const cs = classSubjects.value.find((c) => c.id === cId)
  if (!cs) return []
  return subjects.value.filter((s) => cs.subject_ids.includes(s.id) && (!mine.value.restricted || isAssigned(cId, s.id)))
})

// ── Dirty tracking ──────────────────────────────────────────────────────────
const isDirty = computed(() => rows.value.some((r) => r.marks !== r.origMarks || r.absent !== r.origAbsent || r.remarks !== r.origRemarks))

async function confirmDiscard() {
  if (!isDirty.value) return true
  return notify.confirm({
    title: t('exams.confirm.leaveTitle'),
    message: t('exams.confirm.leaveMessage'),
    confirmText: t('exams.confirm.leaveAction'),
    cancelText: t('exams.confirm.cancel'),
    danger: true,
  })
}

onBeforeRouteLeave(async () => (await confirmDiscard()) || false)

const warnOnUnload = (e) => { if (isDirty.value) { e.preventDefault(); e.returnValue = '' } }
window.addEventListener('beforeunload', warnOnUnload)
onBeforeUnmount(() => window.removeEventListener('beforeunload', warnOnUnload))

// ── Grid ────────────────────────────────────────────────────────────────────
function applyGrid(data) {
  grid.value = data
  rows.value = data.students.map((s) => {
    const marks = s.marks === null ? '' : String(s.marks)
    const remarks = s.remarks ?? ''
    return { ...s, marks, remarks, origMarks: marks, origAbsent: s.absent, origRemarks: remarks }
  })
  rowErrors.value = {}
}

async function loadGrid() {
  if (!classId.value || !subjectId.value) return
  loadingGrid.value = true
  try {
    applyGrid((await store.getMarksGrid(examId, classId.value, subjectId.value)).data)
  } catch (e) {
    grid.value = null
    rows.value = []
    await notify.fromError(e)
  } finally {
    loadingGrid.value = false
  }
}

let lastClass = ''
let lastSubject = ''
async function onSelectionChange() {
  if (!(await confirmDiscard())) {
    classId.value = lastClass
    subjectId.value = lastSubject
    return
  }
  // A subject from the previous class may not exist in the new one.
  if (!subjectOptions.value.some((s) => s.id === Number(subjectId.value))) subjectId.value = ''
  lastClass = classId.value
  lastSubject = subjectId.value
  grid.value = null
  rows.value = []
  await loadGrid()
}

// ── Row helpers ─────────────────────────────────────────────────────────────
const gradeFor = (marks) => {
  if (marks === '' || marks === null || Number.isNaN(Number(marks))) return ''
  const value = Number(marks)
  // No grade preview for a mark that is out of range (it is flagged as an error instead).
  if (value < 0 || value > 100) return ''
  return ranges.value.find((r) => value >= r.from)?.grade ?? ''
}

// An absent pupil's mark box is disabled and cleared, so only typed marks need checking.
function clientError(row) {
  if (row.absent || row.marks === '') return ''
  const n = Number(row.marks)
  if (Number.isNaN(n)) return t('exams.marks.errNumber')
  if (n < 0 || n > 100) return t('exams.marks.errRange')
  if (!/^\d{1,3}(\.\d{1,2})?$/.test(String(row.marks).trim())) return t('exams.marks.errDecimals')
  return ''
}

const errorFor = (index) => rowErrors.value[index] || clientError(rows.value[index])

const editable = computed(() => grid.value?.editable === true)
const entered = computed(() => rows.value.filter((r) => r.marks !== '' || r.absent).length)

function onAbsentToggle(row) {
  if (row.absent) row.marks = ''
}

async function focusNext(index) {
  await nextTick()
  document.querySelector(`[data-mark-row="${index + 1}"]`)?.focus()
}

// ── Save ────────────────────────────────────────────────────────────────────
async function save() {
  const changed = rows.value
    .map((r, i) => ({ r, i }))
    .filter(({ r }) => r.marks !== r.origMarks || r.absent !== r.origAbsent || r.remarks !== r.origRemarks)

  if (!changed.length) return notify.info(t('exams.marks.nothingToSave'), { title: '' })

  // Catch obvious mistakes here, with the same row numbers the teacher sees.
  const problems = changed.map(({ i }) => ({ i, message: clientError(rows.value[i]) })).filter((p) => p.message)
  if (problems.length) {
    rowErrors.value = Object.fromEntries(problems.map((p) => [p.i, p.message]))
    return notify.warning(t('exams.marks.fixMarks'), {
      items: problems.map((p) => t('exams.marks.rowError', { row: p.i + 1, message: p.message })),
    })
  }

  saving.value = true
  try {
    const res = await store.saveMarks(examId, classId.value, subjectId.value, changed.map(({ r }) => ({
      student_id: r.student_id,
      marks: r.marks === '' ? null : Number(r.marks),
      absent: r.absent,
      remarks: r.remarks || null,
    })))
    applyGrid(res.data)
    notify.success(res.message)
  } catch (e) {
    const errors = e.response?.status === 422 ? e.response.data?.errors : null
    if (errors) {
      // The server numbers rows within what we sent; map them back to grid rows.
      const items = []
      const mapped = {}
      for (const [key, messages] of Object.entries(errors)) {
        const match = /^entries\.(\d+)\./.exec(key)
        const gridIndex = match ? changed[Number(match[1])]?.i : undefined
        const text = messages[0].replace(/^Row \d+:\s*/, '')
        if (gridIndex === undefined) items.push(messages[0])
        else { mapped[gridIndex] = text; items.push(t('exams.marks.rowError', { row: gridIndex + 1, message: text })) }
      }
      rowErrors.value = mapped
      notify.error(t('exams.marks.fixMarks'), { items })
    } else {
      await notify.fromError(e)
    }
  } finally {
    saving.value = false
  }
}

onMounted(loadSetup)
</script>

<template>
  <CContainer fluid class="p-2 p-md-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <div>
        <CButton color="link" class="p-0 mb-1" @click="router.push('/mitihani')">‹ {{ t('exams.backToExams') }}</CButton>
        <h4 class="mb-0">✍️ {{ t('exams.marks.title') }}<template v-if="exam"> — {{ exam.name }}</template></h4>
        <div v-if="exam" class="small text-body-secondary">
          {{ exam.term }} <CBadge :color="STATUS_COLOR[exam.status]" class="ms-1">{{ t(`exams.status.${exam.status}`) }}</CBadge>
        </div>
      </div>
    </div>

    <CCard class="mb-3">
      <CCardBody>
        <CRow class="g-3">
          <CCol md="6">
            <label class="form-label fw-semibold">{{ t('exams.marks.class') }}</label>
            <CFormSelect v-model="classId" @change="onSelectionChange">
              <option value="">{{ t('exams.marks.selectClass') }}</option>
              <option v-for="c in classOptions" :key="c.id" :value="c.id">{{ classLabel(c) }}</option>
            </CFormSelect>
          </CCol>
          <CCol md="6">
            <label class="form-label fw-semibold">{{ t('exams.marks.subject') }}</label>
            <CFormSelect v-model="subjectId" :disabled="!classId" @change="onSelectionChange">
              <option value="">{{ t('exams.marks.selectSubject') }}</option>
              <option v-for="s in subjectOptions" :key="s.id" :value="s.id">{{ s.name }}</option>
            </CFormSelect>
          </CCol>
        </CRow>
        <div v-if="classId && !subjectOptions.length" class="alert alert-warning mt-3 mb-0 small">
          {{ t('exams.marks.noSubjects') }}
        </div>
      </CCardBody>
    </CCard>

    <div v-if="mine.restricted && !mine.assignments.length" class="alert alert-warning small">{{ t('exams.marks.noAssignments') }}</div>

    <div v-if="!classId || !subjectId" class="text-center text-body-secondary py-5">{{ t('exams.marks.pickPrompt') }}</div>
    <div v-else-if="loadingGrid" class="text-center py-5"><CSpinner color="primary" /></div>

    <CCard v-else-if="grid">
      <CCardBody>
        <div v-if="!editable" class="alert alert-info small">
          {{ t('exams.marks.readOnly', { status: t(`exams.status.${grid.exam.status}`) }) }}
        </div>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <div class="small text-body-secondary">
            {{ t('exams.marks.progress', { entered, total: rows.length }) }}
            <CBadge v-if="isDirty" color="warning" class="ms-2">{{ t('exams.marks.unsaved') }}</CBadge>
          </div>
          <CProgress class="flex-grow-1" style="max-width:220px; height:8px;" color="success"
                     :value="rows.length ? (entered / rows.length) * 100 : 0" />
        </div>

        <div v-if="!rows.length" class="text-center text-body-secondary py-4">{{ t('exams.marks.noStudents') }}</div>

        <CTable v-else responsive hover align="middle" class="mb-3 marks-table">
          <CTableHead>
            <CTableRow>
              <CTableHeaderCell style="width:40px;">#</CTableHeaderCell>
              <CTableHeaderCell>{{ t('exams.marks.student') }}</CTableHeaderCell>
              <CTableHeaderCell class="d-none d-md-table-cell">{{ t('exams.marks.admission') }}</CTableHeaderCell>
              <CTableHeaderCell style="width:130px;">{{ t('exams.marks.marks') }}</CTableHeaderCell>
              <CTableHeaderCell class="text-center" style="width:70px;">{{ t('exams.marks.grade') }}</CTableHeaderCell>
              <CTableHeaderCell class="text-center" style="width:90px;">{{ t('exams.marks.absent') }}</CTableHeaderCell>
              <CTableHeaderCell class="d-none d-lg-table-cell">{{ t('exams.marks.remarks') }}</CTableHeaderCell>
            </CTableRow>
          </CTableHead>
          <CTableBody>
            <CTableRow v-for="(row, i) in rows" :key="row.student_id" :class="{ 'table-danger': errorFor(i) }">
              <CTableDataCell class="text-body-secondary">{{ i + 1 }}</CTableDataCell>
              <CTableDataCell class="fw-semibold">
                {{ row.full_name }}
                <div v-if="errorFor(i)" class="small text-danger fw-normal">{{ errorFor(i) }}</div>
              </CTableDataCell>
              <CTableDataCell class="d-none d-md-table-cell text-body-secondary">{{ row.admission_number }}</CTableDataCell>
              <CTableDataCell>
                <input v-model="row.marks" class="form-control form-control-sm text-end" :class="{ 'is-invalid': errorFor(i) }"
                       inputmode="decimal" autocomplete="off" :data-mark-row="i"
                       :disabled="!editable || row.absent" @keydown.enter.prevent="focusNext(i)" />
              </CTableDataCell>
              <CTableDataCell class="text-center fw-bold">{{ row.absent ? '—' : gradeFor(row.marks) }}</CTableDataCell>
              <CTableDataCell class="text-center">
                <CFormCheck v-model="row.absent" :disabled="!editable" @change="onAbsentToggle(row)" />
              </CTableDataCell>
              <CTableDataCell class="d-none d-lg-table-cell">
                <input v-model="row.remarks" class="form-control form-control-sm" maxlength="255" :disabled="!editable" />
              </CTableDataCell>
            </CTableRow>
          </CTableBody>
        </CTable>

        <div v-if="editable && rows.length" class="d-flex justify-content-end">
          <CButton color="primary" :disabled="saving || !isDirty" @click="save">
            <CSpinner v-if="saving" size="sm" class="me-1" />{{ saving ? t('exams.marks.saving') : t('exams.marks.save') }}
          </CButton>
        </div>
      </CCardBody>
    </CCard>
  </CContainer>
</template>
