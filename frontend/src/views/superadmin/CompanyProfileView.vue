<script setup>
import { ref, computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'

const { t } = useI18n()

const FIELDS = ['company_name', 'address', 'phone', 'email', 'tin', 'payment_due_days']
const form = ref(Object.fromEntries(FIELDS.map(f => [f, ''])))
const defaults = ref({})
const effective = ref({})
const loading = ref(true)
const saving = ref(false)
const msg = ref({ type: '', text: '' })
const errors = ref({})

const preview = computed(() => ({
  name: form.value.company_name || defaults.value.company_name,
  address: form.value.address || defaults.value.address,
  phone: form.value.phone || defaults.value.phone,
  email: form.value.email || defaults.value.email,
  tin: form.value.tin || defaults.value.tin,
}))

function apply(data) {
  defaults.value = data.defaults || {}
  effective.value = data.effective || {}
  form.value = Object.fromEntries(FIELDS.map(f => [f, data.data?.[f] ?? '']))
}

async function load() {
  loading.value = true
  try {
    const { data } = await api.get('/superadmin/platform-settings')
    apply(data)
  } catch (e) {
    msg.value = { type: 'err', text: e.response?.data?.message || t('companyProfile.loadFailed') }
  } finally {
    loading.value = false
  }
}

async function save() {
  saving.value = true
  errors.value = {}
  msg.value = { type: '', text: '' }
  try {
    const body = { ...form.value, payment_due_days: form.value.payment_due_days === '' ? null : Number(form.value.payment_due_days) }
    const { data } = await api.put('/superadmin/platform-settings', body)
    apply(data)
    msg.value = { type: 'ok', text: t('companyProfile.saved') }
  } catch (e) {
    errors.value = e.response?.data?.errors || {}
    msg.value = { type: 'err', text: (Object.values(errors.value).flat()[0]) || e.response?.data?.message || t('companyProfile.saveFailed') }
  } finally {
    saving.value = false
  }
}

const fieldErr = f => errors.value[f]?.[0]
const hint = f => (defaults.value[f] ? t('companyProfile.default', { value: defaults.value[f] }) : t('companyProfile.default', { value: t('companyProfile.none') }))

onMounted(load)
</script>

<template>
  <div class="cp">
    <div class="cp-head">
      <h2>{{ t('companyProfile.title') }}</h2>
      <p>{{ t('companyProfile.subtitle') }}</p>
    </div>

    <div v-if="loading" class="cp-center"><span class="spin"></span></div>
    <div v-else class="cp-grid">
      <form class="cp-card" @submit.prevent="save" novalidate>
        <h3>{{ t('companyProfile.section.identity') }}</h3>
        <div class="row2">
          <label class="f">
            <span>{{ t('companyProfile.name') }}</span>
            <input v-model="form.company_name" maxlength="120" :placeholder="defaults.company_name" />
            <small>{{ t('companyProfile.nameHint') }}</small><em v-if="fieldErr('company_name')">{{ fieldErr('company_name') }}</em>
          </label>
          <label class="f">
            <span>{{ t('companyProfile.tin') }}</span>
            <input v-model="form.tin" maxlength="20" placeholder="123-456-789" autocomplete="off" />
            <small>{{ t('companyProfile.tinHint') }}</small><em v-if="fieldErr('tin')">{{ fieldErr('tin') }}</em>
          </label>
        </div>
        <label class="f">
          <span>{{ t('companyProfile.address') }}</span>
          <input v-model="form.address" maxlength="255" :placeholder="defaults.address" />
          <small>{{ t('companyProfile.addressHint') }} · {{ hint('address') }}</small><em v-if="fieldErr('address')">{{ fieldErr('address') }}</em>
        </label>

        <h3>{{ t('companyProfile.section.contact') }}</h3>
        <div class="row2">
          <label class="f">
            <span>{{ t('companyProfile.phone') }}</span>
            <input v-model="form.phone" maxlength="20" inputmode="tel" placeholder="+255 7XX XXX XXX" />
            <small>{{ t('companyProfile.phoneHint') }}</small><em v-if="fieldErr('phone')">{{ fieldErr('phone') }}</em>
          </label>
          <label class="f">
            <span>{{ t('companyProfile.email') }}</span>
            <input v-model="form.email" type="email" maxlength="120" :placeholder="defaults.email || 'info@example.com'" />
            <small>{{ t('companyProfile.emailHint') }}</small><em v-if="fieldErr('email')">{{ fieldErr('email') }}</em>
          </label>
        </div>

        <h3>{{ t('companyProfile.section.terms') }}</h3>
        <label class="f narrow">
          <span>{{ t('companyProfile.due') }}</span>
          <input v-model="form.payment_due_days" type="number" min="1" max="60" :placeholder="String(defaults.payment_due_days)" />
          <small>{{ t('companyProfile.dueHint') }}</small><em v-if="fieldErr('payment_due_days')">{{ fieldErr('payment_due_days') }}</em>
        </label>

        <p v-if="msg.text" class="msg" :class="msg.type">{{ msg.text }}</p>
        <p class="note">ℹ️ {{ t('companyProfile.note') }}</p>

        <div class="actions">
          <button class="btn-save" type="submit" :disabled="saving">{{ saving ? t('companyProfile.saving') : t('companyProfile.save') }}</button>
        </div>
      </form>

      <aside class="cp-card sheet">
        <h3>{{ t('companyProfile.preview') }}</h3>
        <div class="ph">
          <div class="seal">S</div>
          <div>
            <b>{{ preview.name }}</b>
            <span>ShulePay</span>
            <span v-if="preview.address">{{ preview.address }}</span>
            <span v-if="preview.tin">TIN: {{ preview.tin }}</span>
            <span v-if="preview.phone">{{ preview.phone }}</span>
            <span v-if="preview.email">{{ preview.email }}</span>
          </div>
        </div>
      </aside>
    </div>
  </div>
</template>

<style scoped>
.cp { padding: 1.2rem 1.5rem 3rem; max-width: 1400px; margin: 0 auto; }
.cp-head h2 { margin: 0 0 .25rem; font-size: 1.35rem; } .cp-head p { margin: 0 0 1.2rem; color: #6b7280; }
.cp-center { display: grid; place-items: center; padding: 4rem 0; }
.spin { width: 30px; height: 30px; border: 3px solid #d1fae5; border-top-color: #007f3e; border-radius: 50%; animation: sp .8s linear infinite; } @keyframes sp { to { transform: rotate(360deg); } }
.cp-grid { display: grid; grid-template-columns: minmax(0, 2fr) minmax(280px, 1fr); gap: 1.2rem; align-items: start; }
.cp-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 1.4rem 1.5rem; box-shadow: 0 1px 2px rgba(0,0,0,.04); }
.cp-card h3 { margin: 1.2rem 0 .7rem; padding-bottom: .4rem; border-bottom: 1px solid #f1f5f9; font-size: .72rem; letter-spacing: .12em; text-transform: uppercase; color: #6b7280; }
.cp-card h3:first-child { margin-top: 0; }
.row2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
.f { display: grid; gap: .3rem; margin-bottom: .9rem; } .f.narrow { max-width: 260px; }
.f span { font-size: .78rem; font-weight: 700; color: #374151; }
.f input { padding: .6rem .75rem; border: 1px solid #d1d5db; border-radius: 9px; font: inherit; outline: none; }
.f input:focus { border-color: #007f3e; box-shadow: 0 0 0 3px rgba(0,127,62,.14); }
.f small { color: #9ca3af; font-size: .74rem; } .f em { color: #b91c1c; font-size: .78rem; font-style: normal; }
.msg { padding: .6rem .8rem; border-radius: 9px; font-size: .86rem; margin: .4rem 0; } .msg.ok { background: #dcfce7; color: #166534; } .msg.err { background: #fee2e2; color: #b91c1c; }
.note { color: #6b7280; font-size: .8rem; margin: .5rem 0 1rem; }
.actions { display: flex; justify-content: flex-end; }
.btn-save { background: #007f3e; color: #fff; border: 0; border-radius: 10px; padding: .65rem 1.4rem; font-weight: 700; cursor: pointer; } .btn-save:disabled { opacity: .6; cursor: not-allowed; }
.sheet { background: #fafafa; }
.ph { display: flex; gap: .9rem; font-family: Georgia, serif; }
.ph div:last-child { display: grid; gap: .1rem; font-size: .9rem; color: #374151; } .ph b { font-size: 1rem; color: #111827; }
.seal { flex: none; display: grid; place-items: center; width: 44px; height: 44px; border-radius: 50%; background: linear-gradient(135deg, #007f3e, #00b35a); color: #fff; font: 800 1.2rem system-ui, sans-serif; }
@media (max-width: 900px) { .cp-grid { grid-template-columns: 1fr; } .row2 { grid-template-columns: 1fr; } }
</style>
