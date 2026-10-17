<template>
  <CContainer fluid class="p-2 p-md-3">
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

    <SuppliersTab v-if="active === 'suppliers'" @changed="loadOverview" @open-bill="goBill" @open-pay="goPay" @open-receive="goReceive" />
    <BillsTab v-else-if="active === 'bills'" :preset="preset" @changed="loadOverview" />
    <PaymentsTab v-else-if="active === 'payments'" :preset="preset" @changed="loadOverview" />
    <GoodsReceiptsTab v-else-if="active === 'receipts'" :preset="preset" @changed="loadOverview" />
    <DocumentsTab v-else-if="active === 'documents'" />
    <ReportsTab v-else-if="active === 'reports'" />
    <SettingsTab v-else-if="active === 'settings'" @changed="loadOverview" />
  </CContainer>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { useI18n } from 'vue-i18n'
import { purchasing, formatMoney } from '@/services/purchasing'
import SuppliersTab from './SuppliersTab.vue'
import BillsTab from './BillsTab.vue'
import PaymentsTab from './PaymentsTab.vue'
import GoodsReceiptsTab from './GoodsReceiptsTab.vue'
import DocumentsTab from './DocumentsTab.vue'
import ReportsTab from './ReportsTab.vue'
import SettingsTab from './SettingsTab.vue'

const { t } = useI18n()

const tabs = ['suppliers', 'bills', 'payments', 'receipts', 'documents', 'reports', 'settings']
const active = ref('suppliers')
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
.sup-toolbar { flex: 1 1 auto; padding-bottom: 0.5rem; }
</style>
