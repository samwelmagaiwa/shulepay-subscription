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

    <CNav variant="tabs" class="mb-3 flex-nowrap overflow-auto">
      <CNavItem v-for="tab in tabs" :key="tab">
        <CNavLink :active="active === tab" class="text-nowrap" @click="selectTab(tab)">
          {{ t('purchasing.tabs.' + tab) }}
          <CBadge v-if="badge(tab)" color="warning" class="ms-1">{{ badge(tab) }}</CBadge>
        </CNavLink>
      </CNavItem>
    </CNav>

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
import { ref, computed, onMounted } from 'vue'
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

onMounted(loadOverview)
</script>
