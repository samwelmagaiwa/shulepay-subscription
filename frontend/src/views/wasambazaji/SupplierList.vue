<template>
  <CContainer fluid class="sup-page p-2 p-md-3">
    <!-- At-a-glance numbers -->
    <CRow class="g-2 mb-3">
      <CCol v-for="card in cards" :key="card.key" xs="6" md="4" xl="2">
        <div class="border rounded p-2 h-100" :class="card.warn && card.value > 0 ? 'border-warning' : ''">
          <div class="small text-muted">{{ t('purchasing.overview.' + card.key) }}</div>
          <div class="fw-bold" :class="card.cls">{{ card.money ? formatMoney(card.value) : card.value }}</div>
        </div>
      </CCol>
    </CRow>

    <!-- Tabs and the active tab's filters / action button share one row that stays put while the data scrolls -->
    <div ref="barEl" class="sup-bar d-flex flex-wrap align-items-center gap-2" :style="{ top: barTop + 'px' }">
      <CNav variant="tabs" class="flex-nowrap sup-tabs">
        <CNavItem v-for="tab in tabs" :key="tab">
          <CNavLink :active="active === tab" class="text-nowrap" @click="selectTab(tab)">
            {{ t('purchasing.tabs.' + tab) }}
            <CBadge v-if="badge(tab)" color="warning" class="ms-1">{{ badge(tab) }}</CBadge>
          </CNavLink>
        </CNavItem>
      </CNav>
      <!-- the active tab teleports its toolbar here -->
      <div id="sup-toolbar" class="sup-toolbar ms-auto d-flex flex-wrap align-items-center justify-content-end gap-2"></div>
    </div>
    <div class="mb-3"></div>

    <SuppliersTab v-if="active === 'suppliers'" :key="tabKey" @created="onSupplierCreated" @changed="loadOverview" @open-bill="goBill" @open-pay="goPay" @open-receive="goReceive" />
    <BillsTab v-else-if="active === 'bills'" :key="tabKey" :preset="preset" @created="onBillCreated" @changed="loadOverview" />
    <PaymentsTab v-else-if="active === 'payments'" :key="tabKey" :preset="preset" @created="onPaymentCreated" @changed="loadOverview" />
    <GoodsReceiptsTab v-else-if="active === 'receipts'" :preset="preset" @changed="loadOverview" />
    <DocumentsTab v-else-if="active === 'documents'" />
    <ReportsTab v-else-if="active === 'reports'" />
    <SettingsTab v-else-if="active === 'settings'" @changed="onSettingsChanged" />

    <NextStepDialog :step="nextStep" :busy="flowBusy" :error="flowError" @yes="flowYes" @no="flowNo" />
  </CContainer>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { purchasing, formatMoney, loadAccess, access } from '@/services/purchasing'
import SuppliersTab from './SuppliersTab.vue'
import BillsTab from './BillsTab.vue'
import PaymentsTab from './PaymentsTab.vue'
import GoodsReceiptsTab from './GoodsReceiptsTab.vue'
import DocumentsTab from './DocumentsTab.vue'
import ReportsTab from './ReportsTab.vue'
import SettingsTab from './SettingsTab.vue'
import NextStepDialog from './NextStepDialog.vue'

const { t } = useI18n()

const tabs = ['suppliers', 'bills', 'payments', 'receipts', 'documents', 'reports', 'settings']
const route = useRoute()
// A notification can open a specific tab (?tab=bills).
const active = ref(tabs.includes(route.query.tab) ? route.query.tab : 'suppliers')
// Lets "New bill" / "Pay" / "Receive goods" on a supplier row open the right tab with that supplier chosen.
const preset = ref(null)

const overview = ref({})
const cards = computed(() => [
  { key: 'totalOwed', value: overview.value.total_owed_cents || 0, money: true, cls: 'text-danger' },
  { key: 'overdue', value: overview.value.overdue_cents || 0, money: true, cls: 'text-danger', warn: true },
  { key: 'dueThisWeek', value: overview.value.due_this_week_cents || 0, money: true },
  { key: 'billsAwaiting', value: overview.value.bills_awaiting_approval || 0, warn: true },
  { key: 'paymentsAwaiting', value: overview.value.payments_awaiting_approval || 0, warn: true },
  { key: 'activeSuppliers', value: overview.value.active_suppliers || 0 },
])

function badge(tab) {
  if (tab === 'bills') return overview.value.bills_awaiting_approval || 0
  if (tab === 'payments') return overview.value.payments_awaiting_approval || 0
  return 0
}

// Access switches are part of the settings: reload both after a save so the menus follow at once.
function onSettingsChanged() {
  loadAccess()
  loadOverview()
}

async function loadOverview() {
  try { overview.value = await purchasing.overview() } catch { /* the strip is optional */ }
}

// Opening a tab by hand must not re-open the "New ..." form a row action asked for earlier.
function selectTab(tab) {
  preset.value = null
  active.value = tab
}

function go(tab, supplier) {
  preset.value = { supplier, openNew: true, at: Date.now() }
  active.value = tab
}
// ── Guided flow: supplier -> bill -> approval -> payment. After each step a card asks whether to carry on. ──
const nextStep = ref(null)   // what the card shows now
const flowBusy = ref(false)
const flowError = ref('')
const tabKey = ref(0)        // bumped to reload the tab behind the card
let onYes = null

function ask(step, yes) { nextStep.value = step; onYes = yes; flowError.value = '' }
function endFlow() { nextStep.value = null; onYes = null; flowError.value = '' }
function refreshTab() { preset.value = null; tabKey.value++ }
const flowNo = () => { endFlow(); refreshTab() }
async function flowYes() {
  flowBusy.value = true
  try { await onYes?.() } finally { flowBusy.value = false }
}

function onSupplierCreated(s) {
  ask({ current: 'supplier', finished: true, title: t('purchasing.flow.supplierTitle'), text: t('purchasing.flow.supplierText', { name: s.name }) },
    () => { endFlow(); go('bills', s) })
}

function onBillCreated(bill) {
  const supplier = bill.supplier || { id: bill.supplier_id, name: '' }
  const num = bill.bill_number
  if (!access.can.bill_approve) {
    ask({ current: 'bill', finished: true, info: true, title: t('purchasing.flow.sentTitle'), text: t('purchasing.flow.sentText', { number: num }) }, null)
    return
  }
  ask({ current: 'bill', finished: true, title: t('purchasing.flow.approveTitle'), text: t('purchasing.flow.approveText', { number: num }) }, async () => {
    try {
      await purchasing.approveBill(bill.id)
    } catch (e) {
      flowError.value = e?.response?.data?.message || t('purchasing.common.saveFailed')
      return
    }
    loadOverview()
    ask({ current: 'approve', finished: true, title: t('purchasing.flow.payTitle'), text: t('purchasing.flow.payText', { number: num }) },
      () => { endFlow(); go('payments', supplier) })
  })
}

function onPaymentCreated(payment) {
  if (!String(payment.status || '').includes('pending')) {
    ask({ current: 'pay', finished: true, info: true, title: t('purchasing.flow.doneTitle'), text: t('purchasing.flow.doneText') }, null)
  } else {
    ask({ current: 'pay', finished: true, info: true, title: t('purchasing.flow.sentTitle'), text: t('purchasing.flow.paymentSentText') }, null)
  }
}

const goBill = (s) => go('bills', s)
const goPay = (s) => go('payments', s)
const goReceive = (s) => go('receipts', s)

// The app header is sticky too; the bar sticks just under it, whatever height the header has (it differs on phones).
const barEl = ref(null)
const barTop = ref(0)
let headerObserver = null
function measureHeader() {
  const header = document.querySelector('.header-sticky, .header')
  barTop.value = header ? Math.round(header.getBoundingClientRect().height) : 0
}

onMounted(() => {
  loadAccess()
  loadOverview()
  measureHeader()
  const header = document.querySelector('.header-sticky, .header')
  if (header && 'ResizeObserver' in window) {
    headerObserver = new ResizeObserver(measureHeader)
    headerObserver.observe(header)
  }
  window.addEventListener('resize', measureHeader)
})
onBeforeUnmount(() => {
  headerObserver?.disconnect()
  window.removeEventListener('resize', measureHeader)
})
</script>

<style scoped>
.sup-bar {
  position: sticky;
  z-index: 1030; /* under the app header (1040), over the page content */
  background: var(--cui-body-bg, #fff);
  padding-top: 0.5rem;
  border-bottom: 1px solid var(--cui-border-color, #dee2e6);
}
/* On a phone the tabs + filters would fill the screen, so they scroll with the page there. */
@media (max-width: 767.98px) {
  .sup-bar { position: static; }
}
.sup-tabs { border-bottom: 0; flex: 0 0 auto; }
.sup-tabs .nav-link { padding: 0.45rem 0.7rem; font-size: 0.9rem; white-space: nowrap; }

.sup-toolbar { flex: 1 1 auto; padding-bottom: 0.5rem; }
</style>

<!-- Not scoped: the tables also appear inside modals, which are teleported out of this component.
     Same look as the students grid (/wanafunzi): blue header, cell borders, zebra rows, blue hover. -->
<style>
.sup-grid {
  font-size: 13px;
  margin-bottom: 0;
  border-collapse: separate;
  border-spacing: 0;
}
.sup-grid thead th {
  background: #dce8f5 !important;
  color: #1a2a3a;
  font-weight: 700;
  font-size: 12px;
  padding: 5px 8px;
  line-height: 1.3;
  white-space: nowrap;
  vertical-align: middle;
  border-bottom: 2px solid #9cb8d8 !important;
  border-right: 1px solid #c8d3e0;
  box-shadow: none;
}
.sup-grid tbody td {
  padding: 5px 8px;
  line-height: 1.3;
  vertical-align: middle;
  background: #fff;
  border-right: 1px solid #c8d3e0;
  border-bottom: 1px solid #d0dae6;
  box-shadow: none;
}
.sup-grid tbody tr:nth-child(even) td { background: #f2f6fb; }
.sup-grid tbody tr:hover td { background: #dbeeff; }
.sup-grid tbody tr.table-light td { background: #eef2f7; }
.sup-grid thead th:last-child,
.sup-grid tbody td:last-child { border-right: none; }
.sup-grid tbody tr:last-child td { border-bottom: 0; }

/* Tabs + the tab's controls on ONE row: compact controls, and no wrapping from desktop width up
   (below that the row wraps rather than overflowing). */
.sup-toolbar .form-control,
.sup-toolbar .form-select {
  font-size: 0.85rem;
  height: 34px;
  min-height: 34px !important;
  padding-top: 0.2rem;
  padding-bottom: 0.2rem;
  max-width: 170px !important;
}
.sup-toolbar .form-select { width: auto !important; min-width: 120px; }
.sup-toolbar .btn { min-height: 34px !important; font-size: 0.85rem; padding: 0.2rem 0.75rem; white-space: nowrap; }
.sup-toolbar .form-check-label,
.sup-toolbar label { font-size: 0.85rem; white-space: nowrap; }
@media (min-width: 1200px) {
  .sup-bar { flex-wrap: nowrap !important; }
  .sup-toolbar { flex-wrap: nowrap !important; flex: 0 1 auto !important; }
}

/* the "⋮" actions button: big enough to see and to tap */
.sup-dots {
  width: 34px;
  height: 34px;
  padding: 0;
  font-size: 22px;
  font-weight: 700;
  line-height: 1;
  color: #1a2a3a;
  border-color: #9cb8d8;
  background: #fff;
}
.sup-dots:hover,
.sup-dots.show { background: #dce8f5; border-color: #1565c0; color: #1565c0; }
.sup-actions { width: 64px; }
/* let the menu open over the table edge instead of being clipped (wide screens; small ones scroll sideways) */
@media (min-width: 992px) {
  .sup-page .table-responsive { overflow: visible; }
}

/* the frame around a table, like the students grid */
.sup-page .card {
  border: 1px solid #c8d3e0;
  border-radius: 4px;
  box-shadow: none;
}
.sup-page .card:hover { transform: none; box-shadow: none; }
.sup-page .card .table-responsive { border-radius: 0; }

[data-coreui-theme='dark'] .sup-grid thead th { background: #243447 !important; color: #e3ebf3; border-bottom-color: #3d5a7a !important; border-right-color: #34465a; }
[data-coreui-theme='dark'] .sup-grid tbody td { background: #1c2530; border-color: #34465a; color: #e3ebf3; }
[data-coreui-theme='dark'] .sup-grid tbody tr:nth-child(even) td { background: #212c39; }
[data-coreui-theme='dark'] .sup-grid tbody tr:hover td { background: #2b3d52; }
[data-coreui-theme='dark'] .sup-grid tbody tr.table-light td { background: #26323f; }
[data-coreui-theme='dark'] .sup-page .card { border-color: #34465a; }
</style>
