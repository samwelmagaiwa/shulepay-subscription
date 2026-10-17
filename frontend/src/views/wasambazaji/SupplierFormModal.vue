<template>
  <CModal :visible="visible" size="lg" scrollable backdrop="static" class="modal-fullscreen-sm-down" @close="close">
    <CModalHeader>
      <CModalTitle>{{ supplier ? t('purchasing.supplier.edit') : t('purchasing.supplier.add') }}</CModalTitle>
    </CModalHeader>
    <CModalBody>
      <div v-if="formError" class="alert alert-danger py-2">{{ formError }}</div>

      <div v-if="duplicates.length" class="alert alert-warning">
        <div class="fw-semibold">{{ t('purchasing.supplier.duplicate.title') }}</div>
        <div class="small">{{ t('purchasing.supplier.duplicate.body') }}</div>
        <ul class="mb-0 small"><li v-for="d in duplicates" :key="d.id">{{ d.name }} ({{ d.code }})<span v-if="d.phone"> · {{ d.phone }}</span></li></ul>
      </div>

      <h6 class="text-uppercase text-muted small">{{ t('purchasing.supplier.sections.identity') }}</h6>
      <CRow class="g-3 mb-3">
        <CCol md="8">
          <label class="form-label fw-semibold">{{ t('purchasing.supplier.name') }} *</label>
          <CFormInput v-model="form.name" :invalid="!!errs.name" />
          <div v-if="errs.name" class="text-danger small">{{ errs.name }}</div>
        </CCol>
        <CCol md="4">
          <label class="form-label fw-semibold">{{ t('purchasing.supplier.category') }}</label>
          <CFormSelect v-model="form.supplier_category_id">
            <option value="">—</option>
            <option v-for="c in categories.filter(c => c.is_active)" :key="c.id" :value="c.id">{{ c.label }}</option>
          </CFormSelect>
        </CCol>
      </CRow>

      <h6 class="text-uppercase text-muted small">{{ t('purchasing.supplier.sections.contact') }}</h6>
      <CRow class="g-3 mb-3">
        <CCol md="6"><label class="form-label">{{ t('purchasing.supplier.contactName') }}</label><CFormInput v-model="form.contact_name" /></CCol>
        <CCol md="6"><label class="form-label">{{ t('purchasing.supplier.contactTitle') }}</label><CFormInput v-model="form.contact_title" /></CCol>
        <CCol md="6">
          <label class="form-label">{{ t('purchasing.supplier.phone') }}</label>
          <CFormInput v-model="form.phone" :invalid="!!errs.phone" placeholder="+255712345678" />
          <div v-if="errs.phone" class="text-danger small">{{ errs.phone }}</div>
        </CCol>
        <CCol md="6">
          <label class="form-label">{{ t('purchasing.supplier.altPhone') }}</label>
          <CFormInput v-model="form.alt_phone" :invalid="!!errs.alt_phone" />
        </CCol>
        <CCol md="6">
          <label class="form-label">{{ t('purchasing.supplier.email') }}</label>
          <CFormInput v-model="form.email" type="email" :invalid="!!errs.email" />
          <div v-if="errs.email" class="text-danger small">{{ errs.email }}</div>
        </CCol>
        <CCol md="6"><label class="form-label">{{ t('purchasing.supplier.address') }}</label><CFormInput v-model="form.address" /></CCol>
        <CCol md="6"><label class="form-label">{{ t('purchasing.supplier.region') }}</label><CFormInput v-model="form.region" /></CCol>
        <CCol md="6"><label class="form-label">{{ t('purchasing.supplier.district') }}</label><CFormInput v-model="form.district" /></CCol>
      </CRow>

      <h6 class="text-uppercase text-muted small">{{ t('purchasing.supplier.sections.tax') }}</h6>
      <CRow class="g-3 mb-3">
        <CCol md="4">
          <label class="form-label">{{ t('purchasing.supplier.tin') }}</label>
          <CFormInput v-model="form.tin" :invalid="!!errs.tin" placeholder="123-456-789" />
          <div v-if="errs.tin" class="text-danger small">{{ errs.tin }}</div>
        </CCol>
        <CCol md="4"><label class="form-label">{{ t('purchasing.supplier.vrn') }}</label><CFormInput v-model="form.vrn" /></CCol>
        <CCol md="4"><label class="form-label">{{ t('purchasing.supplier.businessRegNo') }}</label><CFormInput v-model="form.business_reg_no" /></CCol>
        <CCol md="12"><CFormCheck v-model="form.vat_registered" :label="t('purchasing.supplier.vatRegistered')" /></CCol>
        <CCol md="8"><CFormCheck v-model="form.wht_applicable" :label="t('purchasing.supplier.whtApplicable')" /></CCol>
        <CCol v-if="form.wht_applicable" md="4">
          <CFormSelect v-model="form.wht_type" :aria-label="t('purchasing.supplier.whtType')">
            <option value="goods">{{ t('purchasing.supplier.whtGoods') }}</option>
            <option value="services">{{ t('purchasing.supplier.whtServices') }}</option>
          </CFormSelect>
        </CCol>
      </CRow>

      <h6 class="text-uppercase text-muted small">{{ t('purchasing.supplier.sections.payment') }}</h6>
      <CRow class="g-3 mb-3">
        <CCol md="4"><label class="form-label">{{ t('purchasing.supplier.bankName') }}</label><CFormInput v-model="form.bank_name" /></CCol>
        <CCol md="4"><label class="form-label">{{ t('purchasing.supplier.bankAccountName') }}</label><CFormInput v-model="form.bank_account_name" /></CCol>
        <CCol md="4"><label class="form-label">{{ t('purchasing.supplier.bankAccountNumber') }}</label><CFormInput v-model="form.bank_account_number" /></CCol>
        <CCol md="4">
          <label class="form-label">{{ t('purchasing.supplier.mobileProvider') }}</label>
          <CFormSelect v-model="form.mobile_money_provider">
            <option value="">—</option>
            <option v-for="m in ['mpesa', 'tigo_pesa', 'airtel_money', 'halopesa', 'other']" :key="m" :value="m">{{ t('purchasing.methods.' + m) }}</option>
          </CFormSelect>
        </CCol>
        <CCol md="4"><label class="form-label">{{ t('purchasing.supplier.mobileNumber') }}</label><CFormInput v-model="form.mobile_money_number" /></CCol>
        <CCol md="4"><label class="form-label">{{ t('purchasing.supplier.mobileName') }}</label><CFormInput v-model="form.mobile_money_name" /></CCol>
        <CCol md="6">
          <label class="form-label">{{ t('purchasing.supplier.preferredMethod') }}</label>
          <CFormSelect v-model="form.preferred_method">
            <option value="">—</option>
            <option v-for="m in methods" :key="m" :value="m">{{ t('purchasing.methods.' + m) }}</option>
          </CFormSelect>
        </CCol>
      </CRow>

      <h6 class="text-uppercase text-muted small">{{ t('purchasing.supplier.sections.terms') }}</h6>
      <CRow class="g-3">
        <CCol md="4"><label class="form-label">{{ t('purchasing.supplier.paymentTermsDays') }}</label><CFormInput v-model="form.payment_terms_days" type="number" min="0" /></CCol>
        <CCol md="4"><label class="form-label">{{ t('purchasing.supplier.creditLimit') }}</label><CFormInput v-model="form.credit_limit" type="number" min="0" /></CCol>
        <CCol md="4">
          <label class="form-label">{{ t('purchasing.supplier.rating') }}</label>
          <CFormSelect v-model="form.rating">
            <option value="">—</option>
            <option v-for="n in 5" :key="n" :value="n">{{ '★'.repeat(n) }}</option>
          </CFormSelect>
        </CCol>
        <CCol v-if="!supplier" md="12">
          <label class="form-label">{{ t('purchasing.supplier.openingBalance') }}</label>
          <CFormInput v-model="form.opening_balance" type="number" min="0" />
          <div class="form-text">{{ t('purchasing.supplier.openingBalanceHelp') }}</div>
        </CCol>
        <CCol md="12"><label class="form-label">{{ t('purchasing.supplier.notes') }}</label><CFormTextarea v-model="form.notes" rows="2" /></CCol>
      </CRow>
    </CModalBody>
    <CModalFooter class="gap-2">
      <CButton color="secondary" @click="close">{{ t('purchasing.common.cancel') }}</CButton>
      <CButton v-if="duplicates.length" color="warning" :disabled="saving" @click="save(true)">{{ t('purchasing.supplier.duplicate.saveAnyway') }}</CButton>
      <CButton v-else color="primary" :disabled="saving" @click="save(false)">
        <CSpinner v-if="saving" size="sm" class="me-1" />{{ t('purchasing.common.save') }}
      </CButton>
    </CModalFooter>
  </CModal>
</template>

<script setup>
import { ref, reactive, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { purchasing, apiError, toCents, toTzs } from '@/services/purchasing'

const props = defineProps({
  visible: Boolean,
  supplier: { type: Object, default: null },
  categories: { type: Array, default: () => [] },
})
const emit = defineEmits(['update:visible', 'saved'])
const { t } = useI18n()

const methods = ['cash', 'bank', 'mpesa', 'tigo_pesa', 'airtel_money', 'halopesa', 'cheque', 'other']

const blank = () => ({
  name: '', supplier_category_id: '', contact_name: '', contact_title: '', phone: '', alt_phone: '', email: '',
  address: '', region: '', district: '', tin: '', vrn: '', business_reg_no: '', vat_registered: false,
  wht_applicable: false, wht_type: 'goods', bank_name: '', bank_account_name: '', bank_account_number: '',
  mobile_money_provider: '', mobile_money_number: '', mobile_money_name: '', preferred_method: '',
  payment_terms_days: '', credit_limit: '', opening_balance: '', rating: '', notes: '',
})

const form = reactive(blank())
const errs = reactive({})
const formError = ref('')
const duplicates = ref([])
const saving = ref(false)

watch(() => props.visible, (open) => {
  if (!open) return
  Object.assign(form, blank())
  Object.keys(errs).forEach(k => delete errs[k])
  formError.value = ''
  duplicates.value = []
  const s = props.supplier
  if (s) {
    for (const k of Object.keys(form)) {
      if (s[k] !== undefined && s[k] !== null) form[k] = s[k]
    }
    form.supplier_category_id = s.supplier_category_id ? String(s.supplier_category_id) : ''
    form.credit_limit = s.credit_limit_cents ? toTzs(s.credit_limit_cents) : ''
    form.vat_registered = !!s.vat_registered
    form.wht_applicable = !!s.wht_applicable
    form.wht_type = s.wht_type || 'goods'
  }
})

function validate() {
  Object.keys(errs).forEach(k => delete errs[k])
  if (!form.name.trim()) errs.name = t('purchasing.supplier.errors.nameRequired')
  const phoneRx = /^\+?[0-9\s-]{7,20}$/
  if (form.phone && !phoneRx.test(form.phone.trim())) errs.phone = t('purchasing.supplier.errors.phoneInvalid')
  if (form.alt_phone && !phoneRx.test(form.alt_phone.trim())) errs.alt_phone = t('purchasing.supplier.errors.phoneInvalid')
  if (form.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email.trim())) errs.email = t('purchasing.supplier.errors.emailInvalid')
  if (form.tin && !/^[0-9-]{9,15}$/.test(form.tin.trim())) errs.tin = t('purchasing.supplier.errors.tinInvalid')
  return !Object.keys(errs).length
}

function payload(confirmDuplicate) {
  const body = {}
  for (const [k, v] of Object.entries(form)) {
    if (['credit_limit', 'opening_balance'].includes(k)) continue
    body[k] = v === '' ? null : v
  }
  body.name = form.name.trim()
  body.vat_registered = !!form.vat_registered
  body.wht_applicable = !!form.wht_applicable
  body.wht_type = form.wht_applicable ? form.wht_type : null
  body.credit_limit_cents = form.credit_limit === '' ? 0 : toCents(form.credit_limit)
  if (!props.supplier) body.opening_balance_cents = form.opening_balance === '' ? 0 : toCents(form.opening_balance)
  if (confirmDuplicate) body.confirm_duplicate = true

  return body
}

async function save(confirmDuplicate) {
  if (!validate()) return
  formError.value = ''
  saving.value = true
  try {
    const body = payload(confirmDuplicate)
    if (props.supplier) await purchasing.updateSupplier(props.supplier.id, body)
    else await purchasing.createSupplier(body)
    emit('saved')
    close()
  } catch (e) {
    if (e?.response?.status === 409) {
      duplicates.value = e.response.data.duplicates || []
    } else if (e?.response?.data?.errors) {
      for (const [k, v] of Object.entries(e.response.data.errors)) errs[k] = v[0]
      formError.value = t('purchasing.common.fixErrors')
    } else {
      formError.value = apiError(e, t('purchasing.common.saveFailed'))
    }
  } finally {
    saving.value = false
  }
}

function close() { emit('update:visible', false) }
</script>
