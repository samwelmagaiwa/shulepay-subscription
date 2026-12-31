<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import XStats from '@/components/XStats.vue'
import XGrid from '@/components/XGrid.vue'
import api from '@/services/api'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()

const loading = ref(true)
const error = ref('')
const school = ref(null)
const subscription = ref(null)
const payments = ref([])
const students = ref(null)
const rate = ref(null)

onMounted(async () => {
  try {
    const { data } = await api.get(`/superadmin/schools/${route.params.id}/history`)
    school.value = data.data.school
    subscription.value = data.data.subscription
    payments.value = data.data.payments
    students.value = data.data.students
    rate.value = data.data.rate
  } catch (e) {
    error.value = e.response?.data?.message || t('ui.schoolHistoryView.loadFailed')
  } finally {
    loading.value = false
  }
})

const planLabel = (plan) => ({ basic: 'Basic', pro: 'Pro', enterprise: 'Enterprise', trial: 'Trial' }[plan] ?? plan ?? '–')

const planBadge = (plan) => ({
  basic: 'secondary', pro: 'primary', enterprise: 'warning', trial: 'info',
}[plan] ?? 'secondary')

const statusBadge = (status) => ({
  trial: 'info', active: 'success', grace: 'warning',
  expired: 'danger', suspended: 'danger', cancelled: 'dark',
}[status] ?? 'secondary')

const formatDate = (dt) => dt ? new Date(dt).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '–'
const formatMoney = (cents, currency = 'TZS') => cents ? `${currency} ${(cents / 100).toLocaleString()}` : '–'

const daysLeftColor = computed(() => {
  const d = subscription.value?.days_left
  if (d == null) return 'secondary'
  if (d <= 7) return 'danger'
  if (d <= 30) return 'warning'
  return 'success'
})

const cards = computed(() => {
  const r = rate.value
  const n = students.value
  return [
    { label: t('ui.schoolHistoryView.students'), value: n == null ? '–' : n.toLocaleString(), tone: 'blue' },
    { label: t('ui.schoolHistoryView.ratePerStudent'), value: formatMoney(r?.cents, r?.currency), tone: 'gray' },
    { label: t('ui.schoolHistoryView.monthlyFee'), value: r && n != null ? `${r.currency} ${((r.cents * n) / 100).toLocaleString()}` : '–', tone: 'green' },
    { label: t('ui.schoolHistoryView.daysLeft'), value: subscription.value?.days_left ?? '–', tone: { danger: 'red', warning: 'amber', success: 'green' }[daysLeftColor.value] || 'gray' },
  ]
})

const subscriptionRows = computed(() => {
  const s = subscription.value
  if (!s) return []
  const live = s.status === 'active' || s.status === 'grace'
  return [
    s.status === 'trial' && [t('ui.registrationRequestsView.trialEnds').replace(/:$/, ''), formatDate(s.trial_ends_at)],
    s.status !== 'trial' && s.starts_at && [t('ui.schoolHistoryView.activated'), formatDate(s.starts_at)],
    live && [t('transport.docs.expiry'), formatDate(s.expires_at)],
    s.grace_ends_at && [t('ui.schoolHistoryView.graceEnds'), formatDate(s.grace_ends_at)],
    s.days_left != null && [t('ui.schoolHistoryView.daysLeft'), t('ui.schoolHistoryView.days', { n: s.days_left })],
    s.amount_cents && [t('ui.schoolHistoryView.lastAmount'), formatMoney(s.amount_cents, s.currency)],
  ].filter(Boolean)
})

const contactRows = computed(() => {
  const s = school.value
  if (!s) return []
  return [
    [t('common.phone'), s.phone || '–'],
    [t('common.email'), s.email || '–'],
    [t('students.region'), [s.region, s.district].filter(Boolean).join(', ') || '–'],
    [t('regRequests.fieldCode'), s.code || '–'],
    [t('ui.schoolHistoryView.regNumber'), s.registration_number || '–'],
    [t('ui.billingHistoryView.clientSince'), formatDate(s.provisioned_at)],
  ]
})

const columns = computed(() => [
  { key: 'created_at', label: t('common.date'), w: 'minmax(105px, 1fr)', value: p => formatDate(p.created_at) },
  { key: 'plan', label: t('subscriptions.columns.plan'), w: 'minmax(100px, 1fr)' },
  { key: 'period', label: t('ui.billingHistoryView.period'), w: 'minmax(210px, 2fr)', value: p => `${formatDate(p.period_starts_at)} → ${formatDate(p.period_ends_at)}` },
  { key: 'months', label: t('ui.billingHistoryView.duration'), w: 'minmax(80px, .8fr)', value: p => (p.months ? t('ui.schoolHistoryView.months', { n: p.months }) : '–') },
  { key: 'amount_cents', label: t('common.amount'), w: 'minmax(130px, 1.2fr)', align: 'end', value: p => formatMoney(p.amount_cents, p.currency) },
  { key: 'payment_reference', label: t('common.reference'), w: 'minmax(120px, 1.2fr)' },
  { key: 'activated_by', label: t('ui.schoolHistoryView.activatedBy'), w: 'minmax(120px, 1.2fr)' },
])
const selectedPayment = ref(null)
</script>

<template>
  <CContainer fluid class="xg-page">
    <div v-if="loading" class="text-center py-5 text-secondary">{{ $t('exams.loading') }}</div>
    <template v-else-if="error">
      <button class="xg-tb-btn mb-2" @click="router.back()">{{ $t('ui.schoolHistoryView.back') }}</button>
      <CAlert color="danger" class="xg-alert">{{ error }}</CAlert>
    </template>

    <template v-else>
      <div class="sh-head">
        <button class="xg-tb-btn" @click="router.back()">{{ $t('ui.schoolHistoryView.back') }}</button>
        <span class="sh-name">{{ school.name }}</span>
        <span class="text-secondary small">{{ school.level?.label ?? school.level }}</span>
        <span class="ms-auto d-flex gap-2">
          <span class="xg-pill" :class="school.is_active ? 'xg-pill--green' : 'xg-pill--red'">
            {{ school.is_active ? $t('common.active') : $t('common.inactive') }}
          </span>
          <span class="xg-pill" :class="school.is_provisioned ? 'xg-pill--green' : 'xg-pill--red'">
            {{ school.is_provisioned ? $t('ui.schoolHistoryView.provisioned') : $t('ui.schoolHistoryView.notProvisioned') }}
          </span>
        </span>
      </div>

      <XStats :cards="cards" />

      <CRow class="g-2 mb-2">
        <CCol :md="6">
          <div class="xg-wrap sh-panel">
            <div class="sh-title">
              <span>{{ $t('ui.schoolHistoryView.currentSubscription') }}</span>
              <span v-if="subscription" class="d-flex gap-2">
                <CBadge :color="planBadge(subscription.plan)">{{ planLabel(subscription.plan) }}</CBadge>
                <CBadge :color="statusBadge(subscription.status)">{{ $t(`subscriptions.statuses.${subscription.status}`) }}</CBadge>
              </span>
            </div>
            <div v-if="!subscription" class="xg-empty">{{ $t('ui.schoolHistoryView.noSubscriptionRecordFound') }}</div>
            <div v-for="[label, value] in subscriptionRows" :key="label" class="sh-row">
              <div class="sh-label">{{ label }}</div>
              <div class="sh-value">{{ value }}</div>
            </div>
          </div>
        </CCol>
        <CCol :md="6">
          <div class="xg-wrap sh-panel">
            <div class="sh-title"><span>{{ $t('ui.schoolHistoryView.contactIdentity') }}</span></div>
            <div v-for="[label, value] in contactRows" :key="label" class="sh-row">
              <div class="sh-label">{{ label }}</div>
              <div class="sh-value">{{ value }}</div>
            </div>
          </div>
        </CCol>
      </CRow>

      <div class="sh-title sh-title--grid">
        <span>{{ $t('ui.billingHistoryView.billingHistory') }}</span>
        <span class="xg-pill">{{ payments.length }}</span>
      </div>
      <XGrid
        v-model:selected-id="selectedPayment" :columns="columns" :rows="payments" :min-width="900"
        :empty="$t('ui.billingHistoryView.noBillingRecordsYet')"
      >
        <template #cell-plan="{ row }">
          <CBadge :color="planBadge(row.plan)">{{ planLabel(row.plan) }}</CBadge>
        </template>
      </XGrid>
    </template>
  </CContainer>
</template>

<style scoped>
.sh-head { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 8px; }
.sh-name { font-size: 18px; font-weight: 700; }
.sh-panel { height: 100%; border-radius: 4px; }
.sh-title { display: flex; justify-content: space-between; align-items: center; padding: 6px 8px; font-weight: 700; border-bottom: 1px solid #c8d3e0; }
.sh-title--grid { border: 1px solid #c8d3e0; border-bottom: none; border-radius: 4px 4px 0 0; }
.sh-row { display: grid; grid-template-columns: 40% 60%; border-bottom: 1px solid #d0dae6; }
.sh-row:last-child { border-bottom: none; }
.sh-label { padding: 5px 8px; color: #6c757d; border-right: 1px solid #c8d3e0; }
.sh-value { padding: 5px 8px; font-weight: 500; overflow-wrap: anywhere; }
</style>
