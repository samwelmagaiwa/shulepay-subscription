<script setup>
import { ref, computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useExpensesStore } from '@/stores/expenses'

const props = defineProps({ visible: Boolean })
const emit = defineEmits(['update:visible', 'changed'])

const { t } = useI18n()
const store = useExpensesStore()

const TYPES = ['operational', 'capital', 'staff', 'other']

// Main category form (parent_id = null)
const form = ref({ id: null, name: '', type: 'operational', description: '' })
const busy = ref(false)
const error = ref('')
const deleteTarget = ref(null)

// Subcategory panel: which parent is expanded
const expandedParentId = ref(null)
// Subcategory add form
const subForm = ref({ id: null, parentId: null, name: '', description: '' })
const subBusy = ref(false)
const subError = ref('')
const subDeleteTarget = ref(null)

function reset() {
  form.value = { id: null, name: '', type: 'operational', description: '' }
  error.value = ''
  deleteTarget.value = null
}

function edit(category) {
  form.value = {
    id: category.id,
    name: category.name || '',
    type: category.type || 'operational',
    description: category.description || '',
  }
  error.value = ''
  expandedParentId.value = null
}

async function save() {
  if (!form.value.name.trim()) {
    error.value = t('expenseCategories.nameRequired')
    return
  }
  busy.value = true
  error.value = ''
  try {
    const payload = {
      name: form.value.name.trim(),
      type: form.value.type,
      description: form.value.description?.trim() || null,
    }
    if (form.value.id) await store.updateCategory(form.value.id, payload)
    else await store.createCategory(payload)
    reset()
    emit('changed')
  } catch (e) {
    error.value = e?.response?.data?.message
      || Object.values(e?.response?.data?.errors || {})[0]?.[0]
      || t('expenseCategories.saveFailed')
  } finally {
    busy.value = false
  }
}

async function remove() {
  busy.value = true
  error.value = ''
  try {
    await store.deleteCategory(deleteTarget.value.id)
    deleteTarget.value = null
    emit('changed')
  } catch (e) {
    error.value = e?.response?.data?.message || t('expenseCategories.deleteFailed')
    deleteTarget.value = null
  } finally {
    busy.value = false
  }
}

// ── Subcategory helpers ───────────────────────────────────────────────────────

function toggleSubcategories(parentId) {
  if (expandedParentId.value === parentId) {
    expandedParentId.value = null
    resetSubForm()
  } else {
    expandedParentId.value = parentId
    resetSubForm(parentId)
    // Clear main form edit if switching panels
    if (form.value.id) reset()
  }
}

function resetSubForm(parentId = null) {
  subForm.value = { id: null, parentId, name: '', description: '' }
  subError.value = ''
  subDeleteTarget.value = null
}

function editSub(sub) {
  subForm.value = {
    id: sub.id,
    parentId: sub.parent_id,
    name: sub.name || '',
    description: sub.description || '',
  }
  subError.value = ''
}

async function saveSub() {
  if (!subForm.value.name.trim()) {
    subError.value = t('expenseCategories.nameRequired')
    return
  }
  subBusy.value = true
  subError.value = ''
  try {
    const payload = {
      name: subForm.value.name.trim(),
      description: subForm.value.description?.trim() || null,
      parent_id: subForm.value.parentId,
      // type is inherited from parent on the backend
      type: 'operational',
    }
    if (subForm.value.id) {
      await store.updateCategory(subForm.value.id, payload)
    } else {
      await store.createCategory(payload)
    }
    resetSubForm(subForm.value.parentId)
    emit('changed')
  } catch (e) {
    subError.value = e?.response?.data?.message
      || Object.values(e?.response?.data?.errors || {})[0]?.[0]
      || t('expenseCategories.saveFailed')
  } finally {
    subBusy.value = false
  }
}

async function removeSub() {
  subBusy.value = true
  subError.value = ''
  try {
    await store.deleteCategory(subDeleteTarget.value.id)
    subDeleteTarget.value = null
    emit('changed')
  } catch (e) {
    subError.value = e?.response?.data?.message || t('expenseCategories.deleteFailed')
    subDeleteTarget.value = null
  } finally {
    subBusy.value = false
  }
}

watch(() => props.visible, (open) => {
  if (open) { reset(); resetSubForm(); expandedParentId.value = null; store.fetchCategories() }
})
</script>

<template>
  <CModal :visible="visible" size="lg" alignment="center" @close="emit('update:visible', false)">
    <CModalHeader>
      <CModalTitle>{{ t('expenseCategories.title') }}</CModalTitle>
    </CModalHeader>

    <CModalBody>
      <CAlert v-if="error" color="danger" class="py-2 small">{{ error }}</CAlert>

      <!-- Add / edit MAIN category form -->
      <CRow class="g-2 align-items-end mb-3">
        <CCol xs="12" md="4">
          <label class="form-label small fw-semibold mb-1">
            {{ t('expenseCategories.name') }} <span class="text-danger">*</span>
          </label>
          <CFormInput v-model="form.name" size="sm"
                      :placeholder="t('expenseCategories.namePlaceholder')"
                      @keyup.enter="save" />
        </CCol>
        <CCol xs="12" md="3">
          <label class="form-label small fw-semibold mb-1">{{ t('expenseCategories.type') }}</label>
          <CFormSelect v-model="form.type" size="sm">
            <option v-for="ty in TYPES" :key="ty" :value="ty">
              {{ t('expenseCategories.types.' + ty) }} — {{ t('expenseCategories.typeHints.' + ty) }}
            </option>
          </CFormSelect>
          <div class="form-text" style="font-size:.72rem; line-height:1.3;">
            {{ t('expenseCategories.typeHints.' + form.type) }}
          </div>
        </CCol>
        <CCol xs="12" md="3">
          <label class="form-label small fw-semibold mb-1">{{ t('expenseCategories.description') }}</label>
          <CFormInput v-model="form.description" size="sm"
                      :placeholder="t('common.optional')" @keyup.enter="save" />
        </CCol>
        <CCol xs="12" md="2" class="d-flex gap-1">
          <CButton color="primary" size="sm" class="flex-fill" :disabled="busy" @click="save">
            <CSpinner v-if="busy" size="sm" class="me-1" />
            {{ form.id ? t('common.save') : t('common.add') }}
          </CButton>
          <CButton v-if="form.id" color="secondary" variant="outline" size="sm" :disabled="busy" @click="reset">
            {{ t('common.cancel') }}
          </CButton>
        </CCol>
      </CRow>

      <div v-if="!store.categories.length" class="text-center text-muted py-4 border rounded">
        {{ t('expenseCategories.none') }}
      </div>

      <!-- Main categories table with subcategory accordion rows -->
      <template v-else>
        <CTable small hover responsive class="mb-0" style="font-size:.85rem;">
          <CTableHead class="table-light">
            <CTableRow>
              <CTableHeaderCell style="width:1.5rem"></CTableHeaderCell>
              <CTableHeaderCell>{{ t('expenseCategories.name') }}</CTableHeaderCell>
              <CTableHeaderCell>{{ t('expenseCategories.type') }}</CTableHeaderCell>
              <CTableHeaderCell>{{ t('expenseCategories.description') }}</CTableHeaderCell>
              <CTableHeaderCell class="text-end" style="width:1%">{{ t('common.actions') }}</CTableHeaderCell>
            </CTableRow>
          </CTableHead>
          <CTableBody>
            <template v-for="c in store.categories" :key="c.id">
              <!-- Parent category row -->
              <CTableRow :class="{ 'table-active': expandedParentId === c.id }">
                <CTableDataCell class="text-center align-middle">
                  <CButton size="sm" variant="ghost" color="secondary"
                           style="padding:0 4px; font-size:.8rem; line-height:1;"
                           :title="t('expenseCategories.manageSubcategories')"
                           @click.prevent="toggleSubcategories(c.id)">
                    {{ expandedParentId === c.id ? '▾' : '▸' }}
                  </CButton>
                </CTableDataCell>
                <CTableDataCell class="fw-semibold align-middle">
                  {{ c.name }}
                  <CBadge v-if="c.subcategories && c.subcategories.length"
                          color="info" shape="rounded-pill" class="ms-1" style="font-size:.65rem;">
                    {{ c.subcategories.length }}
                  </CBadge>
                </CTableDataCell>
                <CTableDataCell class="align-middle">
                  <CBadge color="secondary" shape="rounded-pill">
                    {{ t('expenseCategories.types.' + (c.type || 'other')) }}
                  </CBadge>
                </CTableDataCell>
                <CTableDataCell class="text-muted align-middle">{{ c.description || '—' }}</CTableDataCell>
                <CTableDataCell class="text-end text-nowrap align-middle">
                  <CButton size="sm" color="secondary" variant="ghost" @click.prevent="edit(c)">✏️</CButton>
                  <CButton size="sm" color="danger" variant="ghost" @click.prevent="deleteTarget = c">🗑️</CButton>
                </CTableDataCell>
              </CTableRow>

              <!-- Subcategories accordion panel -->
              <CTableRow v-if="expandedParentId === c.id" :key="'sub-' + c.id">
                <CTableDataCell colspan="5" class="p-0">
                  <div class="bg-light border-start border-4 border-primary p-3" style="margin-left:.5rem;">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                      <span class="small fw-semibold text-muted">
                        {{ t('expenseCategories.subcategoriesOf', { name: c.name }) }}
                      </span>
                    </div>

                    <CAlert v-if="subError" color="danger" class="py-1 small mb-2">{{ subError }}</CAlert>

                    <!-- Existing subcategories list -->
                    <div v-if="c.subcategories && c.subcategories.length" class="mb-2">
                      <div v-for="sub in c.subcategories" :key="sub.id"
                           class="d-flex align-items-center gap-2 py-1 border-bottom">
                        <span class="flex-fill small">
                          <span v-if="subForm.id !== sub.id">{{ sub.name }}</span>
                          <span v-else class="text-muted fst-italic">{{ t('expenseCategories.editing') }}…</span>
                        </span>
                        <span class="text-muted small" style="max-width:200px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                          {{ sub.description || '' }}
                        </span>
                        <CButton size="sm" color="secondary" variant="ghost"
                                 style="padding:1px 5px;"
                                 @click.prevent="editSub(sub)">✏️</CButton>
                        <CButton size="sm" color="danger" variant="ghost"
                                 style="padding:1px 5px;"
                                 @click.prevent="subDeleteTarget = sub">🗑️</CButton>
                      </div>
                    </div>
                    <div v-else class="text-muted small mb-2 fst-italic">
                      {{ t('expenseCategories.noSubcategories') }}
                    </div>

                    <!-- Add / edit subcategory inline form -->
                    <CRow class="g-2 align-items-end">
                      <CCol xs="12" md="5">
                        <CFormInput v-model="subForm.name" size="sm"
                                    :placeholder="t('expenseCategories.subcategoryNamePlaceholder')"
                                    @keyup.enter="saveSub" />
                      </CCol>
                      <CCol xs="12" md="5">
                        <CFormInput v-model="subForm.description" size="sm"
                                    :placeholder="t('common.optional') + ' (' + t('expenseCategories.description') + ')'"
                                    @keyup.enter="saveSub" />
                      </CCol>
                      <CCol xs="12" md="2" class="d-flex gap-1">
                        <CButton color="success" size="sm" class="flex-fill" :disabled="subBusy" @click.prevent="saveSub">
                          <CSpinner v-if="subBusy" size="sm" class="me-1" />
                          {{ subForm.id ? t('common.save') : t('common.add') }}
                        </CButton>
                        <CButton v-if="subForm.id" color="secondary" variant="outline" size="sm"
                                 :disabled="subBusy" @click.prevent="resetSubForm(c.id)">
                          {{ t('common.cancel') }}
                        </CButton>
                      </CCol>
                    </CRow>
                  </div>
                </CTableDataCell>
              </CTableRow>
            </template>
          </CTableBody>
        </CTable>
      </template>
    </CModalBody>

    <CModalFooter>
      <CButton color="secondary" variant="ghost" @click="emit('update:visible', false)">
        {{ t('common.close') }}
      </CButton>
    </CModalFooter>
  </CModal>

  <!-- Delete main category confirm -->
  <CModal :visible="!!deleteTarget" size="sm" alignment="center" @close="deleteTarget = null">
    <CModalHeader><CModalTitle>{{ t('expenseCategories.deleteTitle') }}</CModalTitle></CModalHeader>
    <CModalBody class="small">
      {{ t('expenseCategories.deleteBody', { name: deleteTarget?.name }) }}
    </CModalBody>
    <CModalFooter class="gap-2">
      <CButton color="secondary" @click="deleteTarget = null">{{ t('common.cancel') }}</CButton>
      <CButton color="danger" :disabled="busy" @click="remove">
        <CSpinner v-if="busy" size="sm" class="me-1" />{{ t('common.delete') }}
      </CButton>
    </CModalFooter>
  </CModal>

  <!-- Delete subcategory confirm -->
  <CModal :visible="!!subDeleteTarget" size="sm" alignment="center" @close="subDeleteTarget = null">
    <CModalHeader><CModalTitle>{{ t('expenseCategories.deleteTitle') }}</CModalTitle></CModalHeader>
    <CModalBody class="small">
      {{ t('expenseCategories.deleteBody', { name: subDeleteTarget?.name }) }}
    </CModalBody>
    <CModalFooter class="gap-2">
      <CButton color="secondary" @click="subDeleteTarget = null">{{ t('common.cancel') }}</CButton>
      <CButton color="danger" :disabled="subBusy" @click="removeSub">
        <CSpinner v-if="subBusy" size="sm" class="me-1" />{{ t('common.delete') }}
      </CButton>
    </CModalFooter>
  </CModal>
</template>
