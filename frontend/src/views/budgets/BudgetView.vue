<template>
  <CContainer fluid class="xg-page">
    <XStats :cards="cards" />

    <CAlert v-if="store.error" color="danger" dismissible class="xg-alert" @close="store.error = ''">{{ store.error }}</CAlert>
    <CAlert v-if="successMsg" color="success" dismissible class="xg-alert" @close="successMsg = ''">{{ successMsg }}</CAlert>
    <CAlert v-if="current" color="light" class="xg-alert small mb-2">ℹ️ {{ t('budgetx.help') }}</CAlert>

    <XBar :meta="{}" no-per-page :total="lines.length">
      <template #actions>
        <select v-model="selectedBudgetId" class="xg-perpage" style="min-width:200px" @change="pickBudget">
          <option v-if="!store.budgets.length" :value="null">{{ t('budgetx.pickBudget') }}</option>
          <option v-for="b in store.budgets" :key="b.id" :value="b.id">{{ b.name }} · {{ statusLabel(b.status) }}</option>
        </select>
        <CButton color="secondary" variant="outline" size="sm" :disabled="!current" @click="printing = true">🖨 {{ t('printing.button') }}</CButton>
        <CButton color="success" size="sm" @click="openCreate"><CIcon icon="cilPlus" class="me-1" /> {{ t('budgetx.newBudget') }}</CButton>
      </template>
      <template #toolbar>
        <button class="xg-tb-btn" :disabled="!editable" @click="openLine(null)">➕ {{ t('budgetx.addLine') }}</button>
        <button class="xg-tb-btn" :disabled="!editable || !selLine" @click="selLine && openLine(selLine)">✏️ {{ t('budgetx.editLine') }}</button>
        <button class="xg-tb-btn is-danger" :disabled="!editable || !selLine" @click="selLine && (lineToDelete = selLine)">🗑️ {{ t('budgetx.deleteLine') }}</button>
        <span class="mx-1">|</span>
        <button class="xg-tb-btn" :disabled="!current" @click="openEdit">✏️ {{ t('budgetx.editBudget') }}</button>
        <button class="xg-tb-btn is-ok" :disabled="!current || current.status !== 'draft'" @click="doActivate">✅ {{ t('budgets.activate') }}</button>
        <button class="xg-tb-btn" :disabled="!current || current.status !== 'active'" @click="doClose">🔒 {{ t('budgetx.close') }}</button>
        <button class="xg-tb-btn is-danger" :disabled="!current" @click="budgetToDelete = current">🗑️ {{ t('budgetx.deleteBudget') }}</button>
      </template>
    </XBar>

    <XGrid v-model:selected-id="selLineId" :columns="columns" :rows="lines" :loading="store.loading" :min-width="980"
           :empty="current ? t('budgetx.noLines') : t('budgetx.none')" :menu="lineMenu" :row-class="rowClass" @open="(l) => editable && openLine(l)">
      <template #cell-line="{ row }">
        <div class="xg-two"><span class="xg-name">{{ lineName(row) }}</span><span v-if="row.description" class="xg-sub">{{ row.description }}</span></div>
      </template>
      <template #cell-source="{ row }"><span class="xg-pill" :class="sourcePill(row.source)">{{ t('budgetx.source.' + row.source) }}</span></template>
      <template #cell-planned_cents="{ row }">{{ formatTZS(row.planned_cents) }}</template>
      <template #cell-actual_cents="{ row }"><span class="xg-strong">{{ formatTZS(row.actual_cents) }}</span></template>
      <template #cell-remaining_cents="{ row }"><span :class="row.remaining_cents < 0 ? 'xg-out' : 'xg-in'">{{ formatTZS(row.remaining_cents) }}</span></template>
      <template #cell-percent="{ row }">
        <div class="d-flex align-items-center gap-2">
          <div class="progress flex-grow-1" style="height:8px;"><div class="progress-bar" :class="barClass(row)" :style="{ width: Math.min(100, row.percent) + '%' }"></div></div>
          <span class="small">{{ row.percent }}%</span>
        </div>
      </template>
      <template #cell-state="{ row }"><span class="xg-pill" :class="statePill(row)">{{ t('budgetx.state.' + stateOf(row)) }}</span></template>
    </XGrid>

    <!-- New / rename budget -->
    <CModal :visible="showForm" class="modal-fullscreen-sm-down" @close="showForm = false">
      <CModalHeader><CModalTitle>{{ editing ? t('budgets.editTitle') : t('budgets.addTitle') }}</CModalTitle></CModalHeader>
      <CModalBody>
        <CAlert v-if="formError" color="danger">{{ formError }}</CAlert>
        <div class="mb-3">
          <label class="form-label fw-semibold">{{ t('budgets.form.name') }} <span class="text-danger">*</span></label>
          <CFormInput v-model="form.name" :placeholder="t('budgets.form.namePlaceholder')" :invalid="!form.name && formTouched" />
        </div>
        <div v-if="!editing" class="mb-3">
          <label class="form-label fw-semibold">{{ t('budgets.form.academicYear') }} <span class="text-danger">*</span></label>
          <CFormSelect v-model="form.academic_year_id" :invalid="!form.academic_year_id && formTouched">
            <option value="">{{ t('budgets.form.selectYear') }}</option>
            <option v-for="y in academicYears" :key="y.id" :value="y.id">{{ y.name }}</option>
          </CFormSelect>
        </div>
      </CModalBody>
      <CModalFooter>
        <CButton color="secondary" variant="outline" @click="showForm = false">{{ t('common.cancel') }}</CButton>
        <CButton color="primary" :disabled="saving" @click="saveForm"><CSpinner v-if="saving" size="sm" class="me-1" />{{ t('common.save') }}</CButton>
      </CModalFooter>
    </CModal>

    <!-- Add / edit line -->
    <CModal :visible="showLine" class="modal-fullscreen-sm-down" backdrop="static" @close="showLine = false">
      <CModalHeader><CModalTitle>{{ lineForm.id ? t('budgetx.editLine') : t('budgetx.addLine') }}</CModalTitle></CModalHeader>
      <CModalBody>
        <CAlert v-if="lineError" color="danger">{{ lineError }}</CAlert>
        <div class="mb-3">
          <label class="form-label fw-semibold">{{ t('budgetx.line.type') }}</label>
          <CFormSelect v-model="lineForm.type">
            <option value="expense">{{ t('budgetx.line.typeExpense') }}</option>
            <option value="refunds">{{ t('budgetx.line.typeRefunds') }}</option>
            <option value="manual">{{ t('budgetx.line.typeManual') }}</option>
          </CFormSelect>
        </div>
        <div v-if="lineForm.type === 'expense'" class="mb-3">
          <label class="form-label fw-semibold">{{ t('budgetx.line.category') }} <span class="text-danger">*</span></label>
          <CFormSelect v-model="lineForm.expense_category_id">
            <option value="">— {{ t('common.select') }} —</option>
            <option v-for="c in expenses.categories" :key="c.id" :value="c.id">{{ c.name }}</option>
          </CFormSelect>
        </div>
        <div v-if="lineForm.type === 'manual'" class="mb-3">
          <label class="form-label fw-semibold">{{ t('budgetx.line.description') }} <span class="text-danger">*</span></label>
          <CFormInput v-model="lineForm.category" />
        </div>
        <div v-if="lineForm.type !== 'manual'" class="mb-3">
          <label class="form-label fw-semibold">{{ t('budgetx.line.description') }}</label>
          <CFormInput v-model="lineForm.description" />
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">{{ t('budgetx.line.planned') }} <span class="text-danger">*</span></label>
          <CFormInput v-model="plannedDisplay" inputmode="numeric" autocomplete="off" placeholder="e.g. 5,000,000" />
        </div>
        <div v-if="lineForm.type === 'manual'" class="mb-3">
          <label class="form-label fw-semibold">{{ t('budgetx.line.actualManual') }}</label>
          <CFormInput v-model="actualDisplay" inputmode="numeric" autocomplete="off" />
        </div>
      </CModalBody>
      <CModalFooter>
        <CButton color="secondary" variant="outline" @click="showLine = false">{{ t('common.cancel') }}</CButton>
        <CButton color="primary" :disabled="saving" @click="saveLine"><CSpinner v-if="saving" size="sm" class="me-1" />{{ t('common.save') }}</CButton>
      </CModalFooter>
    </CModal>

    <!-- Delete a line -->
    <CModal :visible="!!lineToDelete" size="sm" @close="lineToDelete = null">
      <CModalHeader><CModalTitle class="text-danger">{{ t('common.confirmDelete') }}</CModalTitle></CModalHeader>
      <CModalBody>{{ t('budgetx.deleteLineConfirm', { name: lineToDelete ? lineName(lineToDelete) : '' }) }}</CModalBody>
      <CModalFooter>
        <CButton color="light" @click="lineToDelete = null">{{ t('common.cancel') }}</CButton>
        <CButton color="danger" :disabled="saving" @click="doDeleteLine">{{ t('common.yesDelete') }}</CButton>
      </CModalFooter>
    </CModal>

    <!-- Delete a budget -->
    <CModal :visible="!!budgetToDelete" size="sm" @close="budgetToDelete = null">
      <CModalHeader><CModalTitle class="text-danger">{{ t('common.confirmDelete') }}</CModalTitle></CModalHeader>
      <CModalBody>{{ t('common.confirmDeleteMsg', { name: budgetToDelete?.name }) }}</CModalBody>
      <CModalFooter>
        <CButton color="light" @click="budgetToDelete = null">{{ t('common.cancel') }}</CButton>
        <CButton color="danger" :disabled="saving" @click="doDeleteBudget">{{ t('common.yesDelete') }}</CButton>
      </CModalFooter>
    </CModal>

    <PrintSheet v-model="printing" :title="t('budgetx.printTitle') + (current ? ' — ' + current.name : '')" :lines="printLines" :columns="printColumns" :rows="lines" :footer="printFooter" landscape />
  </CContainer>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useBudgetsStore } from '@/stores/budgets'
import { useExpensesStore } from '@/stores/expenses'
import api from '@/services/api'
import XStats from '@/components/XStats.vue'
import XBar from '@/components/XBar.vue'
import XGrid from '@/components/XGrid.vue'
import PrintSheet from '@/components/PrintSheet.vue'

const { t } = useI18n()
const store = useBudgetsStore()
const expenses = useExpensesStore()

const selectedBudgetId = ref(null)
const current = computed(() => store.budgets.find(b => b.id === selectedBudgetId.value) || null)
const lines = computed(() => current.value?.items || [])
const summary = computed(() => current.value?.summary || { planned_cents: 0, actual_cents: 0, over_count: 0 })
const editable = computed(() => !!current.value && current.value.status !== 'closed')
const successMsg = ref('')
const academicYears = ref([])
const saving = ref(false)
const printing = ref(false)

const selLineId = ref(null)
const selLine = computed(() => lines.value.find(l => l.id === selLineId.value) || null)

function formatTZS(cents) { return 'TZS ' + Math.round((cents || 0) / 100).toLocaleString('en-US', { maximumFractionDigits: 0 }) }
const statusLabel = (s) => t('budgets.statuses.' + (['active', 'closed'].includes(s) ? s : 'draft'))
const lineName = (l) => (l.kind === 'refunds' ? t('budgetx.line.refundsName') : (l.category || '—'))
const stateOf = (l) => (l.over ? 'over' : l.percent >= 80 ? 'warn' : 'ok')
const statePill = (l) => ({ over: 'xg-pill--red', warn: 'xg-pill--amber', ok: 'xg-pill--green' }[stateOf(l)])
const barClass = (l) => ({ over: 'bg-danger', warn: 'bg-warning', ok: 'bg-success' }[stateOf(l)])
const rowClass = (l) => (l.over ? 'xg-row--bad' : '')
const sourcePill = (s) => ({ expenses: 'xg-pill--blue', refunds: 'xg-pill--amber', manual: 'xg-pill--gray' }[s])

const columns = computed(() => [
  { key: 'line', label: t('budgetx.col.line'), w: 'minmax(190px, 2fr)' },
  { key: 'source', label: t('budgetx.col.source'), w: 'minmax(150px, 1.3fr)' },
  { key: 'planned_cents', label: t('budgetx.col.planned'), w: 'minmax(120px, 1.1fr)', align: 'end' },
  { key: 'actual_cents', label: t('budgetx.col.actual'), w: 'minmax(120px, 1.1fr)', align: 'end' },
  { key: 'remaining_cents', label: t('budgetx.col.remaining'), w: 'minmax(120px, 1.1fr)', align: 'end' },
  { key: 'percent', label: t('budgetx.col.used'), w: 'minmax(140px, 1.2fr)' },
  { key: 'state', label: t('budgetx.col.status'), w: 'minmax(110px, 1fr)' },
])

const usedPct = computed(() => (summary.value.planned_cents > 0 ? Math.round(summary.value.actual_cents / summary.value.planned_cents * 100) : 0))
const cards = computed(() => [
  { label: t('budgetx.cards.planned'), value: formatTZS(summary.value.planned_cents), tone: 'blue' },
  { label: t('budgetx.cards.spent'), value: formatTZS(summary.value.actual_cents), tone: 'red' },
  { label: t('budgetx.cards.remaining'), value: formatTZS(summary.value.planned_cents - summary.value.actual_cents), tone: summary.value.actual_cents > summary.value.planned_cents ? 'red' : 'green' },
  { label: t('budgetx.cards.used'), value: usedPct.value + '%', tone: usedPct.value > 100 ? 'red' : usedPct.value >= 80 ? 'amber' : 'green' },
  { label: t('budgetx.cards.over'), value: summary.value.over_count, tone: summary.value.over_count ? 'red' : 'gray' },
])

const lineMenu = () => (editable.value ? [
  { label: '✏️ ' + t('budgetx.editLine'), run: openLine },
  { label: '🗑️ ' + t('budgetx.deleteLine'), run: (l) => { lineToDelete.value = l }, danger: true },
] : [])

// ── print ──
const printColumns = computed(() => [
  { label: t('budgetx.col.line'), value: l => lineName(l) + (l.description ? ' — ' + l.description : '') },
  { label: t('budgetx.col.source'), value: l => t('budgetx.source.' + l.source) },
  { label: t('budgetx.col.planned'), value: l => formatTZS(l.planned_cents), align: 'end' },
  { label: t('budgetx.col.actual'), value: l => formatTZS(l.actual_cents), align: 'end' },
  { label: t('budgetx.col.remaining'), value: l => formatTZS(l.remaining_cents), align: 'end' },
  { label: t('budgetx.col.used'), value: l => l.percent + '%', align: 'end' },
  { label: t('budgetx.col.status'), value: l => t('budgetx.state.' + stateOf(l)) },
])
const printLines = computed(() => (current.value ? [`${current.value.academic_year || ''} · ${current.value.period?.[0] || ''} → ${current.value.period?.[1] || ''}`] : []))
const printFooter = computed(() => [[t('common.total'), '', formatTZS(summary.value.planned_cents), formatTZS(summary.value.actual_cents), formatTZS(summary.value.planned_cents - summary.value.actual_cents), usedPct.value + '%', '']])

// ── budgets ──
const showForm = ref(false)
const editing = ref(null)
const form = ref({ name: '', academic_year_id: '' })
const formError = ref('')
const formTouched = ref(false)
const budgetToDelete = ref(null)

function pickBudget() { selLineId.value = null }
function openCreate() { editing.value = null; form.value = { name: '', academic_year_id: '' }; formError.value = ''; formTouched.value = false; showForm.value = true }
function openEdit() { editing.value = current.value; form.value = { name: current.value.name, academic_year_id: current.value.academic_year_id || '' }; formError.value = ''; formTouched.value = false; showForm.value = true }

async function reload(keepId) {
  await store.fetchBudgets()
  selectedBudgetId.value = store.budgets.some(b => b.id === keepId) ? keepId : (store.budgets.find(b => b.status === 'active') || store.budgets[0])?.id ?? null
}

async function saveForm() {
  formTouched.value = true
  if (!form.value.name || (!editing.value && !form.value.academic_year_id)) return
  saving.value = true
  formError.value = ''
  try {
    if (editing.value) {
      await store.updateBudget(editing.value.id, { name: form.value.name })
      await reload(editing.value.id)
    } else {
      const made = await store.createBudget({ name: form.value.name, academic_year_id: form.value.academic_year_id })
      await reload(made?.id)
    }
    showForm.value = false
    successMsg.value = t('budgets.messages.saved')
  } catch (e) {
    formError.value = e?.response?.data?.message || t('budgets.errors.save')
  } finally { saving.value = false }
}

async function doActivate() {
  try { await store.activateBudget(current.value.id); successMsg.value = t('budgets.messages.activated'); await reload(current.value.id) }
  catch (e) { store.error = e?.response?.data?.message || t('common.error') }
}
async function doClose() {
  try { await store.closeBudget(current.value.id); successMsg.value = t('budgets.messages.closed'); await reload(current.value.id) }
  catch (e) { store.error = e?.response?.data?.message || t('common.error') }
}
async function doDeleteBudget() {
  saving.value = true
  try { await store.deleteBudget(budgetToDelete.value.id); budgetToDelete.value = null; successMsg.value = t('budgets.messages.deleted'); await reload(null) }
  catch (e) { budgetToDelete.value = null; store.error = e?.response?.data?.message || t('budgets.errors.delete') }
  finally { saving.value = false }
}

// ── lines ──
const showLine = ref(false)
const lineForm = ref({})
const lineError = ref('')
const lineToDelete = ref(null)
const digits = (raw) => { const d = String(raw ?? '').replace(/[^0-9]/g, ''); return d === '' ? '' : Number(d) }
const grouped = (v) => (v === '' || v == null ? '' : Number(v).toLocaleString('en-US'))
const plannedDisplay = computed({ get: () => grouped(lineForm.value.planned), set: (v) => { lineForm.value.planned = digits(v) } })
const actualDisplay = computed({ get: () => grouped(lineForm.value.actual), set: (v) => { lineForm.value.actual = digits(v) } })

function openLine(l) {
  lineError.value = ''
  lineForm.value = l
    ? { id: l.id, type: l.kind === 'refunds' ? 'refunds' : (l.expense_category_id ? 'expense' : 'manual'), expense_category_id: l.expense_category_id || '', category: l.category, description: l.description || '', planned: Math.round(l.planned_cents / 100), actual: Math.round((l.source === 'manual' ? l.actual_cents : 0) / 100) }
    : { id: null, type: 'expense', expense_category_id: '', category: '', description: '', planned: '', actual: '' }
  showLine.value = true
}

async function saveLine() {
  const f = lineForm.value
  if (f.type === 'expense' && !f.expense_category_id) { lineError.value = t('budgetx.line.needCategory'); return }
  if (f.type === 'manual' && !f.category.trim()) { lineError.value = t('budgetx.line.needCategory'); return }
  if (f.planned === '' || f.planned == null) { lineError.value = t('budgetx.line.needPlanned'); return }
  const cat = expenses.categories.find(c => c.id === f.expense_category_id)
  const item = {
    ...(f.id ? { id: f.id } : {}),
    kind: f.type === 'refunds' ? 'refunds' : 'expense',
    expense_category_id: f.type === 'expense' ? f.expense_category_id : null,
    category: f.type === 'refunds' ? t('budgetx.line.refundsName') : f.type === 'expense' ? (cat?.name || '') : f.category.trim(),
    description: f.description || (f.type === 'manual' ? f.category.trim() : (f.type === 'refunds' ? t('budgetx.line.refundsName') : (cat?.name || ''))),
    planned_cents: Math.round(f.planned * 100),
    ...(f.type === 'manual' ? { actual_cents: Math.round((f.actual || 0) * 100) } : {}),
  }
  saving.value = true
  lineError.value = ''
  try {
    await store.updateBudget(current.value.id, { items: [item] })
    await reload(current.value.id)
    showLine.value = false
  } catch (e) {
    lineError.value = e?.response?.data?.message || Object.values(e?.response?.data?.errors || {})[0]?.[0] || t('common.error')
  } finally { saving.value = false }
}

async function doDeleteLine() {
  saving.value = true
  try { await store.deleteLine(current.value.id, lineToDelete.value.id); lineToDelete.value = null; selLineId.value = null; await reload(current.value.id) }
  catch (e) { lineToDelete.value = null; store.error = e?.response?.data?.message || t('common.error') }
  finally { saving.value = false }
}

onMounted(async () => {
  try { await expenses.fetchCategories() } catch {}
  try { await reload(null) } catch {}
  try { const { data } = await api.get('/academic-years'); academicYears.value = data.data || data } catch {}
})
</script>
