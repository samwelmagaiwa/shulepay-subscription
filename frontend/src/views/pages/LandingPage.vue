<template>
  <div class="min-h-screen bg-gradient-to-br from-blue-950 via-blue-900 to-indigo-900 text-white">

    <!-- Navbar -->
    <nav class="flex items-center justify-between px-6 py-4 max-w-7xl mx-auto">
      <div class="flex items-center gap-2">
        <div class="w-8 h-8 bg-blue-400 rounded-lg flex items-center justify-center font-bold text-blue-900 text-sm">SP</div>
        <span class="text-xl font-bold tracking-tight">ShulepayPlus</span>
      </div>
      <div class="flex items-center gap-3">
        <router-link to="/login" class="px-4 py-2 text-sm rounded-lg border border-blue-400/40 hover:border-blue-300 transition">
          {{ t('landing.login') }}
        </router-link>
        <button
          class="px-4 py-2 text-sm rounded-lg bg-blue-400 text-blue-950 font-semibold hover:bg-blue-300 transition"
          @click="showRegisterModal = true"
        >
          {{ t('landing.register') }}
        </button>
      </div>
    </nav>

    <!-- Hero -->
    <section class="text-center px-6 pt-16 pb-12 max-w-3xl mx-auto">
      <h1 class="text-4xl sm:text-5xl font-extrabold mb-4 leading-tight">
        {{ t('landing.heroTitle') }}
      </h1>
      <p class="text-blue-200 text-lg mb-8">
        {{ t('landing.heroSubtitle') }}
      </p>
      <button
        class="inline-block px-8 py-3 bg-blue-400 text-blue-950 font-bold rounded-xl text-lg hover:bg-blue-300 transition"
        @click="showRegisterModal = true"
      >
        {{ t('landing.getStarted') }}
      </button>
    </section>

    <!-- Plan cards -->
    <section class="px-6 py-12 max-w-6xl mx-auto">
      <h2 class="text-center text-2xl font-bold mb-2">{{ t('landing.pricingTitle') }}</h2>
      <p class="text-center text-blue-300 mb-10 text-sm">{{ t('landing.pricingSubtitle') }}</p>

      <div class="grid sm:grid-cols-3 gap-6">
        <div
          v-for="plan in plans"
          :key="plan.key"
          :class="plan.featured ? 'ring-2 ring-blue-400 scale-105' : 'ring-1 ring-white/10'"
          class="bg-white/10 backdrop-blur rounded-2xl p-6 flex flex-col transition"
        >
          <div v-if="plan.featured" class="text-xs font-bold text-blue-300 uppercase tracking-widest mb-2">{{ t('landing.popular') }}</div>
          <h3 class="text-xl font-bold capitalize mb-1">{{ plan.key }}</h3>
          <p class="text-blue-200 text-sm mb-4">{{ t('landing.plan_' + plan.key + '_desc') }}</p>

          <div class="mb-4">
            <div class="text-sm text-blue-300 mb-1">{{ t('landing.pricingFrom') }}</div>
            <div class="text-2xl font-extrabold">
              TZS {{ formatPrice(plan.startingPrice) }}<span class="text-sm font-normal text-blue-300">/{{ t('landing.perStudentMonth') }}</span>
            </div>
          </div>

          <ul class="flex-1 space-y-2 mb-6">
            <li v-for="feat in plan.features" :key="feat" class="flex items-start gap-2 text-sm">
              <span class="text-blue-400 mt-0.5">✓</span>
              <span class="text-blue-100">{{ t('landing.feat_' + feat) }}</span>
            </li>
          </ul>

          <div class="bg-blue-900/50 rounded-lg p-3 text-xs text-blue-200 mb-4">
            <span class="font-semibold text-blue-300">{{ t('landing.introOffer') }}</span>
            {{ plan.key !== 'enterprise' ? t('landing.introOfferDesc') : t('landing.introOfferEnterprise') }}
          </div>

          <button
            class="w-full py-2 rounded-lg font-semibold text-sm transition"
            :class="plan.featured ? 'bg-blue-400 text-blue-950 hover:bg-blue-300' : 'border border-blue-400/40 hover:border-blue-300'"
            @click="showRegisterModal = true; selectedPlan = plan.key"
          >
            {{ t('landing.choosePlan') }}
          </button>
        </div>
      </div>
    </section>

    <!-- Intro offer banner -->
    <section class="px-6 py-8 max-w-4xl mx-auto">
      <div class="bg-gradient-to-r from-blue-500/20 to-indigo-500/20 border border-blue-400/30 rounded-2xl p-6 text-center">
        <div class="text-2xl font-bold mb-2">🎁 {{ t('landing.introOfferBannerTitle') }}</div>
        <p class="text-blue-200">{{ t('landing.introOfferBannerDesc') }}</p>
      </div>
    </section>

    <!-- Footer -->
    <footer class="text-center text-blue-400 text-xs py-8 px-6">
      © {{ new Date().getFullYear() }} ShulepayPlus. {{ t('landing.footerRights') }}
    </footer>

    <!-- Register modal -->
    <Teleport to="body">
      <div v-if="showRegisterModal" class="fixed inset-0 z-50 flex items-start justify-center bg-black/60 px-4 pt-8 overflow-y-auto" @click.self="showRegisterModal = false">
        <div class="bg-white dark:bg-gray-800 text-gray-900 dark:text-white rounded-2xl shadow-2xl w-full max-w-lg p-6 mb-10">
          <div class="flex items-center justify-between mb-4">
            <h2 class="text-lg font-bold">{{ t('landing.registerTitle') }}</h2>
            <button class="text-gray-400 hover:text-gray-600 text-2xl leading-none" @click="showRegisterModal = false">&times;</button>
          </div>

          <!-- Success state -->
          <div v-if="submitSuccess" class="text-center py-8">
            <div class="text-5xl mb-4">✅</div>
            <h3 class="text-xl font-bold mb-2">{{ t('landing.submitSuccess') }}</h3>
            <p class="text-gray-600 dark:text-gray-300 mb-2">{{ t('landing.submitSuccessDesc') }}</p>
            <p class="font-mono text-blue-600 dark:text-blue-400 text-lg font-bold">{{ submitReference }}</p>
            <button class="mt-6 px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700" @click="showRegisterModal = false">{{ t('common.close') }}</button>
          </div>

          <form v-else @submit.prevent="submitRegister" class="space-y-4">
            <div class="grid grid-cols-2 gap-3">
              <div class="col-span-2">
                <label class="block text-sm font-medium mb-1">{{ t('landing.fieldSchoolName') }} *</label>
                <input v-model="form.school_name" required class="w-full border rounded-lg px-3 py-2 text-sm dark:bg-gray-700 dark:border-gray-600" />
              </div>
              <div>
                <label class="block text-sm font-medium mb-1">{{ t('landing.fieldLevel') }} *</label>
                <select v-model="form.school_level" required class="w-full border rounded-lg px-3 py-2 text-sm dark:bg-gray-700 dark:border-gray-600">
                  <option value="">{{ t('landing.selectLevel') }}</option>
                  <option value="primary">{{ t('landing.levelPrimary') }}</option>
                  <option value="secondary">{{ t('landing.levelSecondary') }}</option>
                </select>
              </div>
              <div>
                <label class="block text-sm font-medium mb-1">{{ t('landing.fieldPlan') }}</label>
                <select v-model="form.preferred_plan" class="w-full border rounded-lg px-3 py-2 text-sm dark:bg-gray-700 dark:border-gray-600">
                  <option value="">{{ t('landing.notSure') }}</option>
                  <option value="basic">Basic</option>
                  <option value="pro">Pro</option>
                  <option value="enterprise">Enterprise</option>
                </select>
              </div>
              <div>
                <label class="block text-sm font-medium mb-1">{{ t('landing.fieldContactName') }} *</label>
                <input v-model="form.contact_name" required class="w-full border rounded-lg px-3 py-2 text-sm dark:bg-gray-700 dark:border-gray-600" />
              </div>
              <div>
                <label class="block text-sm font-medium mb-1">{{ t('landing.fieldRole') }}</label>
                <input v-model="form.contact_role" :placeholder="t('landing.rolePlaceholder')" class="w-full border rounded-lg px-3 py-2 text-sm dark:bg-gray-700 dark:border-gray-600" />
              </div>
              <div>
                <label class="block text-sm font-medium mb-1">{{ t('landing.fieldPhone') }} *</label>
                <input v-model="form.contact_phone" required type="tel" class="w-full border rounded-lg px-3 py-2 text-sm dark:bg-gray-700 dark:border-gray-600" />
              </div>
              <div>
                <label class="block text-sm font-medium mb-1">{{ t('landing.fieldEmail') }}</label>
                <input v-model="form.contact_email" type="email" class="w-full border rounded-lg px-3 py-2 text-sm dark:bg-gray-700 dark:border-gray-600" />
              </div>
              <div>
                <label class="block text-sm font-medium mb-1">{{ t('landing.fieldRegion') }}</label>
                <input v-model="form.region" class="w-full border rounded-lg px-3 py-2 text-sm dark:bg-gray-700 dark:border-gray-600" />
              </div>
              <div>
                <label class="block text-sm font-medium mb-1">{{ t('landing.fieldDistrict') }}</label>
                <input v-model="form.district" class="w-full border rounded-lg px-3 py-2 text-sm dark:bg-gray-700 dark:border-gray-600" />
              </div>
              <div>
                <label class="block text-sm font-medium mb-1">{{ t('landing.fieldStudents') }}</label>
                <input v-model.number="form.approx_students" type="number" min="1" class="w-full border rounded-lg px-3 py-2 text-sm dark:bg-gray-700 dark:border-gray-600" />
              </div>
              <div class="col-span-2">
                <label class="block text-sm font-medium mb-1">{{ t('landing.fieldNotes') }}</label>
                <textarea v-model="form.notes" rows="2" class="w-full border rounded-lg px-3 py-2 text-sm dark:bg-gray-700 dark:border-gray-600" :placeholder="t('landing.notesPlaceholder')" />
              </div>
            </div>

            <div v-if="submitError" class="bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-700 rounded-lg px-3 py-2 text-red-700 dark:text-red-300 text-sm">
              {{ submitError }}
            </div>

            <div class="flex justify-end gap-2 pt-2">
              <button type="button" class="px-4 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600" @click="showRegisterModal = false">{{ t('common.cancel') }}</button>
              <button type="submit" :disabled="submitting" class="px-6 py-2 text-sm rounded-lg bg-blue-600 text-white font-semibold hover:bg-blue-700 disabled:opacity-50">
                {{ submitting ? t('common.saving') : t('landing.submitRegister') }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<script setup>
import { ref, reactive } from 'vue'
import { useI18n } from 'vue-i18n'
import axios from 'axios'

const { t } = useI18n()

const showRegisterModal = ref(false)
const selectedPlan = ref('')
const submitting = ref(false)
const submitSuccess = ref(false)
const submitReference = ref('')
const submitError = ref('')

const plans = [
  {
    key: 'basic',
    featured: false,
    startingPrice: 200,
    features: ['fees', 'students', 'invoices', 'reports', 'sms_basic'],
  },
  {
    key: 'pro',
    featured: true,
    startingPrice: 300,
    features: ['fees', 'students', 'invoices', 'reports', 'sms_blast', 'exams', 'attendance', 'expenses', 'payroll'],
  },
  {
    key: 'enterprise',
    featured: false,
    startingPrice: 450,
    features: ['fees', 'students', 'invoices', 'reports', 'sms_blast', 'exams', 'attendance', 'expenses', 'payroll', 'transport', 'inventory', 'assets', 'budget', 'api'],
  },
]

const form = reactive({
  school_name: '',
  school_level: '',
  contact_name: '',
  contact_phone: '',
  contact_email: '',
  contact_role: '',
  region: '',
  district: '',
  approx_students: '',
  preferred_plan: selectedPlan,
  notes: '',
})

function formatPrice(cents) {
  return (cents * 100).toLocaleString()
}

async function submitRegister() {
  submitting.value = true
  submitError.value = ''
  try {
    const baseUrl = import.meta.env.VITE_API_BASE_URL || '/api'
    const { data } = await axios.post(`${baseUrl}/register-request`, {
      ...form,
      approx_students: form.approx_students || undefined,
      preferred_plan: form.preferred_plan || undefined,
    })
    submitReference.value = data.reference
    submitSuccess.value = true
  } catch (err) {
    submitError.value = err.response?.data?.message || t('landing.submitError')
  } finally {
    submitting.value = false
  }
}
</script>
