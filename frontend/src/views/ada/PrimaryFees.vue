<template>
  <CContainer fluid class="xg-page">
    <CCard class="border-0 shadow-sm">
      <CCardBody class="p-0">
        <div v-if="loading" class="text-center py-5"><CSpinner color="primary" /></div>
        <CTable v-else responsive align="middle" class="sup-grid mb-0">
          <CTableHead class="table-light">
            <CTableRow>
              <CTableHeaderCell>{{ t('primaryFees.category') }}</CTableHeaderCell>
              <CTableHeaderCell v-for="tier in TIERS" :key="tier">{{ t(TIER_LABEL_KEYS[tier]) }}</CTableHeaderCell>
            </CTableRow>
          </CTableHead>
          <CTableBody>
            <CTableRow v-for="cat in categories" :key="cat">
              <CTableDataCell class="fw-semibold text-nowrap" :title="categoryHint(cat)">
                <span class="pf-dot" :style="{ background: categoryColor(cat) }"></span>{{ categoryLabel(cat) }}
              </CTableDataCell>
              <CTableDataCell v-for="tier in TIERS" :key="tier" class="pf-amount">
                <CInputGroup v-if="cell(tier, cat)" size="sm">
                  <CInputGroupText>TZS</CInputGroupText>
                  <CFormInput
                    type="text"
                    inputmode="numeric"
                    :value="formatAmount(cell(tier, cat).amount)"
                    @input="cell(tier, cat).amount = parseAmount($event.target.value); saved = false"
                  />
                </CInputGroup>
                <span v-else class="text-body-secondary">—</span>
              </CTableDataCell>
            </CTableRow>
          </CTableBody>
        </CTable>
      </CCardBody>
    </CCard>

    <!-- Save sits under the table on the right; the saved note appears beside it so nothing above moves -->
    <div class="d-flex justify-content-end align-items-center gap-3 mt-2">
      <span v-if="saved" class="text-success small">{{ t('primaryFees.saved') }}</span>
      <CButton color="success" size="sm" class="text-nowrap" :disabled="saving || loading" @click="save">
        <CSpinner v-if="saving" size="sm" class="me-1" />
        {{ t('common.save') }}
      </CButton>
    </div>
  </CContainer>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'

const { t } = useI18n()

const loading = ref(true)
const saving = ref(false)
const saved = ref(false)
// Columns run from the lower classes to the upper ones.
const TIERS = ['std_1_3', 'std_4_6']
const tiers = ref({ std_4_6: [], std_1_3: [] })

const TIER_LABEL_KEYS = {
  std_4_6: 'primaryFees.tierStd46',
  std_1_3: 'primaryFees.tierStd13',
}

const CATEGORY_META = {
  day_transport_food: { label: 'primaryFees.dayTransportFood', hint: 'primaryFees.dayTransportFoodHint', color: '#0ea5e9' },
  hostel: { label: 'primaryFees.hostel', hint: 'primaryFees.hostelHint', color: '#8b5cf6' },
  day_food_only: { label: 'primaryFees.dayFoodOnly', hint: 'primaryFees.dayFoodOnlyHint', color: '#10b981' },
  day_none: { label: 'primaryFees.dayNone', hint: 'primaryFees.dayNoneHint', color: '#f59e0b' },
}

// One row per service category, in the order of CATEGORY_META; a category the server did not send is skipped.
const categories = computed(() => Object.keys(CATEGORY_META).filter(cat => TIERS.some(tier => cell(tier, cat))))
const cell = (tier, cat) => (tiers.value[tier] || []).find(c => c.category === cat) || null

const categoryLabel = (category) => t(CATEGORY_META[category]?.label || category)
const categoryHint = (category) => t(CATEGORY_META[category]?.hint || '')
const categoryColor = (category) => CATEGORY_META[category]?.color || '#6b7280'

function formatAmount(value) {
  return (value || 0).toLocaleString('sw-TZ')
}
function parseAmount(str) {
  return parseInt(String(str).replace(/[^0-9]/g, ''), 10) || 0
}

function mapTiers(rawTiers) {
  const mapped = {}
  for (const tier of TIERS) {
    mapped[tier] = (rawTiers[tier] || []).map(c => ({
      category: c.category,
      amount: Math.round((c.amount_cents || 0) / 100),
    }))
  }
  return mapped
}

async function load() {
  loading.value = true
  try {
    const { data } = await api.get('/primary-fee-categories')
    tiers.value = mapTiers(data.tiers || {})
  } catch {} finally { loading.value = false }
}

async function save() {
  saving.value = true
  saved.value = false
  try {
    const payload = {
      tiers: Object.fromEntries(TIERS.map(tier => [
        tier,
        (tiers.value[tier] || []).map(c => ({
          category: c.category,
          amount_cents: Math.round((c.amount || 0) * 100),
        })),
      ])),
    }
    const { data } = await api.put('/primary-fee-categories', payload)
    tiers.value = mapTiers(data.tiers || {})
    saved.value = true
  } catch {} finally { saving.value = false }
}

onMounted(load)
</script>

<style scoped>
.pf-dot { display: inline-block; width: 10px; height: 10px; border-radius: 50%; margin-right: 8px; }
.pf-amount { min-width: 220px; }
</style>
