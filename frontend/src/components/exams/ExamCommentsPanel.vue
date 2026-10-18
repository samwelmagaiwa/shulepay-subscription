<template>
  <div class="sup-page">
    <div v-if="loading" class="text-center py-5"><CSpinner color="primary" /></div>
    <div v-else-if="!rows.length" class="text-center text-body-secondary py-4">{{ t('exams.marks.noStudents') }}</div>
    <template v-else>
      <div v-if="!editable" class="alert alert-info small">{{ t('examx.comments.locked') }}</div>
      <div v-else class="small text-body-secondary mb-2">{{ t('examx.comments.hint', { max: 500 }) }}</div>

      <CCard>
        <CCardBody class="p-0">
          <CTable responsive class="sup-grid mb-0 align-top">
            <CTableHead class="table-light">
              <CTableRow>
                <CTableHeaderCell style="width:32%;">{{ t('exams.marks.student') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('examx.comments.teacher') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ t('examx.comments.head') }}</CTableHeaderCell>
              </CTableRow>
            </CTableHead>
            <CTableBody>
              <CTableRow v-for="r in rows" :key="r.student_id">
                <CTableDataCell>
                  <div class="fw-semibold">{{ r.full_name }}</div>
                  <div class="small text-body-secondary">{{ r.admission_number }}</div>
                </CTableDataCell>
                <CTableDataCell>
                  <CFormTextarea v-model="r.teacher_comment" rows="2" maxlength="500" :disabled="!editable" />
                </CTableDataCell>
                <CTableDataCell>
                  <CFormTextarea v-model="r.head_comment" rows="2" maxlength="500" :disabled="!editable || !canHead"
                                 :placeholder="canHead ? '' : t('examx.comments.headOnly')" />
                </CTableDataCell>
              </CTableRow>
            </CTableBody>
          </CTable>
        </CCardBody>
      </CCard>

      <div v-if="editable" class="d-flex justify-content-end mt-3">
        <CButton color="primary" :disabled="saving || !dirty" @click="save">
          <CSpinner v-if="saving" size="sm" class="me-1" />{{ t('exams.marks.save') }}
        </CButton>
      </div>
    </template>
  </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useExamsStore } from '@/stores/exams'
import { useNotify } from '@/composables/useNotify'

// The class teacher's and the head teacher's comments for each pupil's report card.
const props = defineProps({
  examId: { type: [Number, String], required: true },
  classId: { type: [Number, String], default: '' },
})
const emit = defineEmits(['saved'])

const { t } = useI18n()
const store = useExamsStore()
const notify = useNotify()

const rows = ref([])
const original = ref('')
const editable = ref(false)
const canHead = ref(false)
const loading = ref(false)
const saving = ref(false)

const snapshot = () => JSON.stringify(rows.value.map((r) => [r.teacher_comment ?? '', r.head_comment ?? '']))
const dirty = computed(() => snapshot() !== original.value)

async function load() {
  rows.value = []
  if (!props.classId) return
  loading.value = true
  try {
    const { data } = await store.getComments(props.examId, props.classId)
    rows.value = data.students
    editable.value = data.editable
    canHead.value = data.can_head_comment
    original.value = snapshot()
  } catch (e) {
    await notify.fromError(e)
  } finally {
    loading.value = false
  }
}

async function save() {
  saving.value = true
  try {
    const res = await store.saveComments(props.examId, props.classId, rows.value.map((r) => ({
      student_id: r.student_id,
      teacher_comment: r.teacher_comment || null,
      head_comment: r.head_comment || null,
    })))
    notify.success(res.message)
    original.value = snapshot()
    emit('saved')
  } catch (e) {
    await notify.fromError(e)
  } finally {
    saving.value = false
  }
}

watch(() => [props.examId, props.classId], load, { immediate: true })
</script>
