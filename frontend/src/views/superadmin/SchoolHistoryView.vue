<script setup>
import { intlLocale } from '@/utils/locale'
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'

const { t, te } = useI18n()
const route = useRoute()
const router = useRouter()

const loading = ref(true)
const error = ref('')
const school = ref(null)
const subscription = ref(null)
const payments = ref([])

onMounted(async () => {
  try {
    const { data } = await api.get(`/superadmin/schools/${route.params.id}/history`)
    school.value = data.data.school
    subscription.value = data.data.subscription
    payments.value = data.data.payments
  } catch (e) {
    error.value = e.response?.data?.message || t('common.loadError')
  } finally {
    loading.value = false
  }
})

const statusText = (status) => (status && te(`billing.status.${status}`) ? t(`billing.status.${status}`) : (status ?? ''))
const planLabel = (plan) => ({ basic: 'Basic', pro: 'Pro', enterprise: 'Enterprise', trial: 'Trial' }[plan] ?? plan ?? '–')

const planBadge = (plan) => ({
  basic: 'secondary', pro: 'primary', enterprise: 'warning', trial: 'info',
}[plan] ?? 'secondary')

const statusBadge = (status) => ({
  trial: 'info', active: 'success', grace: 'warning',
  expired: 'danger', suspended: 'danger', cancelled: 'dark',
}[status] ?? 'secondary')

const formatDate = (dt) => dt ? new Date(dt).toLocaleDateString(intlLocale(), { day: 'numeric', month: 'short', year: 'numeric' }) : '–'
const formatMoney = (cents, currency = 'TZS') => cents ? `${currency} ${(cents / 100).toLocaleString(intlLocale())}` : '–'

const daysLeftColor = computed(() => {
  const d = subscription.value?.days_left
  if (d == null) return 'secondary'
  if (d <= 7) return 'danger'
  if (d <= 30) return 'warning'
  return 'success'
})

const currentPeriodLabel = computed(() => {
  const sub = subscription.value
  if (!sub) return null
  if (sub.status === 'trial') return t('billing.trialPeriodLabel', { date: formatDate(sub.trial_ends_at) })
  if (sub.status === 'active') return t('billing.activeUntilLabel', { date: formatDate(sub.expires_at) })
  if (sub.status === 'grace') return t('billing.gracePeriodUntilLabel', { date: formatDate(sub.grace_ends_at) })
  return null
})
</script>

<template>
  <div class="container-lg py-4">
    <!-- Back -->
    <div class="mb-3">
      <button class="btn btn-sm btn-outline-secondary" @click="router.back()">
        ← {{ t('common.back') }}
      </button>
    </div>

    <div v-if="loading" class="text-center py-5 text-secondary">{{ t('common.loading') }}</div>
    <div v-else-if="error" class="alert alert-danger">{{ error }}</div>

    <template v-else>
      <!-- Header card -->
      <div class="card shadow-sm mb-4">
        <div class="card-body">
          <div class="d-flex align-items-start justify-content-between flex-wrap gap-3">
            <div>
              <h4 class="mb-1 fw-bold">{{ school.name }}</h4>
              <div class="text-secondary small">
                <span class="me-3">{{ school.level?.label ?? school.level ?? '–' }}</span>
                <span class="me-3">{{ t('billing.code') }}: <strong>{{ school.code ?? '–' }}</strong></span>
                <span v-if="school.registration_number">{{ t('billing.regNo') }}: <strong>{{ school.registration_number }}</strong></span>
              </div>
              <div class="text-secondary small mt-1">
                <span v-if="school.region">{{ school.region }}<span v-if="school.district">, {{ school.district }}</span></span>
              </div>
            </div>
            <div class="text-end">
              <CBadge :color="school.is_active ? 'success' : 'danger'" class="me-1">
                {{ school.is_active ? t('common.active') : t('billing.inactive') }}
              </CBadge>
              <CBadge :color="school.is_provisioned ? 'success' : 'secondary'">
                {{ school.is_provisioned ? t('billing.provisioned') : t('billing.notProvisioned') }}
              </CBadge>
              <div class="text-secondary small mt-1">{{ t('billing.clientSince', { date: formatDate(school.provisioned_at) }) }}</div>
            </div>
          </div>
        </div>
      </div>

      <CRow class="g-4 mb-4">
        <!-- Current subscription -->
        <CCol :md="6">
          <div class="card shadow-sm h-100">
            <div class="card-header fw-semibold">{{ t('billing.currentSubscription') }}</div>
            <div class="card-body">
              <div v-if="!subscription" class="text-secondary small">{{ t('billing.noSubscription') }}</div>
              <template v-else>
                <div class="d-flex align-items-center gap-2 mb-3">
                  <CBadge :color="planBadge(subscription.plan)" style="font-size:1rem;padding:.4em .8em">
                    {{ planLabel(subscription.plan) }}
                  </CBadge>
                  <CBadge :color="statusBadge(subscription.status)" class="text-capitalize">
                    {{ statusText(subscription.status) }}
                  </CBadge>
                </div>

                <!-- Trial banner -->
                <div v-if="subscription.status === 'trial'" class="alert alert-info py-2 small mb-3">
                  <strong>{{ t('billing.onTrialPlan', { plan: planLabel(subscription.plan) }) }}</strong><br>
                  {{ t('billing.trialEnds', { date: formatDate(subscription.trial_ends_at) }) }}
                  <span v-if="subscription.days_left != null">
                    (<CBadge :color="daysLeftColor">{{ t('billing.daysLeftShort', { n: subscription.days_left }) }}</CBadge>)
                  </span>
                </div>

                <table class="table table-sm table-borderless mb-0">
                  <tbody>
                    <tr v-if="subscription.status !== 'trial' && subscription.starts_at">
                      <td class="text-secondary ps-0">{{ t('billing.activated') }}</td>
                      <td class="fw-medium">{{ formatDate(subscription.starts_at) }}</td>
                    </tr>
                    <tr v-if="subscription.status === 'active' || subscription.status === 'grace'">
                      <td class="text-secondary ps-0">{{ t('billing.expires') }}</td>
                      <td class="fw-medium">{{ formatDate(subscription.expires_at) }}</td>
                    </tr>
                    <tr v-if="subscription.grace_ends_at">
                      <td class="text-secondary ps-0">{{ t('billing.graceEnds') }}</td>
                      <td class="fw-medium text-warning">{{ formatDate(subscription.grace_ends_at) }}</td>
                    </tr>
                    <tr v-if="subscription.days_left != null && subscription.status !== 'trial'">
                      <td class="text-secondary ps-0">{{ t('billing.daysLeftLabel') }}</td>
                      <td><CBadge :color="daysLeftColor">{{ t('billing.daysCount', { n: subscription.days_left }) }}</CBadge></td>
                    </tr>
                    <tr v-if="subscription.amount_cents">
                      <td class="text-secondary ps-0">{{ t('billing.lastAmount') }}</td>
                      <td class="fw-medium">{{ formatMoney(subscription.amount_cents, subscription.currency) }}</td>
                    </tr>
                  </tbody>
                </table>
              </template>
            </div>
          </div>
        </CCol>

        <!-- Contact info -->
        <CCol :md="6">
          <div class="card shadow-sm h-100">
            <div class="card-header fw-semibold">{{ t('billing.contactIdentity') }}</div>
            <div class="card-body">
              <table class="table table-sm table-borderless mb-0">
                <tbody>
                  <tr>
                    <td class="text-secondary ps-0" style="width:40%">{{ t('common.phone') }}</td>
                    <td>{{ school.phone ?? '–' }}</td>
                  </tr>
                  <tr>
                    <td class="text-secondary ps-0">{{ t('common.email') }}</td>
                    <td>{{ school.email ?? '–' }}</td>
                  </tr>
                  <tr>
                    <td class="text-secondary ps-0">{{ t('students.region') }}</td>
                    <td>{{ school.region ?? '–' }}<span v-if="school.district">, {{ school.district }}</span></td>
                  </tr>
                  <tr>
                    <td class="text-secondary ps-0">{{ t('billing.schoolCode') }}</td>
                    <td><code>{{ school.code ?? '–' }}</code></td>
                  </tr>
                  <tr>
                    <td class="text-secondary ps-0">{{ t('billing.regNumber') }}</td>
                    <td>{{ school.registration_number ?? '–' }}</td>
                  </tr>
                  <tr>
                    <td class="text-secondary ps-0">{{ t('billing.clientSinceLabel') }}</td>
                    <td class="fw-medium">{{ formatDate(school.provisioned_at) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </CCol>
      </CRow>

      <!-- Payment / billing history -->
      <div class="card shadow-sm">
        <div class="card-header d-flex align-items-center justify-content-between">
          <span class="fw-semibold">{{ t('billing.history') }}</span>
          <CBadge color="secondary">{{ t(payments.length !== 1 ? 'billing.records' : 'billing.record', { n: payments.length }) }}</CBadge>
        </div>
        <div class="card-body p-0">
          <div v-if="!payments.length" class="text-center text-secondary py-4 small">
            {{ t('billing.noRecords') }}
            <span v-if="subscription?.status === 'trial'">{{ t('billing.noRecordsTrial') }}</span>
          </div>
          <div v-else class="table-responsive">
            <table class="table table-hover mb-0 align-middle small">
              <thead class="table-light">
                <tr>
                  <th>{{ t('common.date') }}</th>
                  <th>{{ t('billing.colPlan') }}</th>
                  <th>{{ t('billing.colPeriod') }}</th>
                  <th>{{ t('billing.colDuration') }}</th>
                  <th>{{ t('common.amount') }}</th>
                  <th>{{ t('billing.colReference') }}</th>
                  <th>{{ t('billing.colActivatedBy') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="p in payments" :key="p.id">
                  <td class="text-nowrap">{{ formatDate(p.created_at) }}</td>
                  <td>
                    <CBadge :color="planBadge(p.plan)">{{ planLabel(p.plan) }}</CBadge>
                  </td>
                  <td class="text-nowrap">
                    {{ formatDate(p.period_starts_at) }}
                    <span class="text-secondary mx-1">→</span>
                    {{ formatDate(p.period_ends_at) }}
                  </td>
                  <td>{{ p.months ? t('billing.monthsShort', { n: p.months }) : '–' }}</td>
                  <td class="fw-medium text-nowrap">{{ formatMoney(p.amount_cents, p.currency) }}</td>
                  <td><code class="small">{{ p.payment_reference ?? '–' }}</code></td>
                  <td>{{ p.activated_by ?? '–' }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </template>
  </div>
</template>
