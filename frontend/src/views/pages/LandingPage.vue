<template>
  <div class="landing-page">

    <!-- Navbar -->
    <nav class="landing-nav">
      <div class="landing-container landing-nav-inner">
        <div class="landing-brand">
          <div class="landing-logo">SP</div>
          <span class="landing-brand-name">ShulepayPlus</span>
        </div>
        <div class="landing-nav-actions">
          <router-link to="/login" class="btn-nav-login">{{ t('landing.login') }}</router-link>
          <button class="btn-nav-register" @click="showRegisterModal = true">{{ t('landing.register') }}</button>
        </div>
      </div>
    </nav>

    <!-- Hero -->
    <section class="landing-hero">
      <div class="landing-container">
        <h1 class="hero-title">{{ t('landing.heroTitle') }}</h1>
        <p class="hero-subtitle">{{ t('landing.heroSubtitle') }}</p>
        <button class="btn-hero" @click="showRegisterModal = true">{{ t('landing.getStarted') }}</button>
      </div>
    </section>

    <!-- Pricing -->
    <section class="landing-section">
      <div class="landing-container">
        <h2 class="section-title">{{ t('landing.pricingTitle') }}</h2>
        <p class="section-subtitle">{{ t('landing.pricingSubtitle') }}</p>

        <div v-if="tiersLoading" class="tiers-loading">{{ t('common.loading') }}</div>

        <div v-else class="plans-grid">
          <div
            v-for="plan in plans"
            :key="plan.key"
            :class="['plan-card', plan.featured ? 'plan-card--featured' : '']"
          >
            <div v-if="plan.featured" class="plan-badge">{{ t('landing.popular') }}</div>
            <h3 class="plan-name">{{ plan.key.charAt(0).toUpperCase() + plan.key.slice(1) }}</h3>
            <p class="plan-desc">{{ t('landing.plan_' + plan.key + '_desc') }}</p>

            <!-- Live pricing tiers table -->
            <div v-if="tiersByPlan[plan.key]?.length" class="tier-table">
              <div class="tier-table-head">
                <span>{{ t('landing.tierStudents') }}</span>
                <span>{{ t('landing.tierPrice') }}</span>
              </div>
              <div
                v-for="tier in tiersByPlan[plan.key]"
                :key="tier.id"
                class="tier-row"
              >
                <span class="tier-range">
                  {{ tier.min_students.toLocaleString() }}
                  {{ tier.max_students ? '– ' + tier.max_students.toLocaleString() : '+' }}
                  {{ t('landing.tierStudentsUnit') }}
                </span>
                <span class="tier-price">
                  {{ tier.currency }} {{ tier.price_per_student.toLocaleString() }}
                  <span class="tier-price-unit">/{{ t('landing.perStudentMonth') }}</span>
                </span>
              </div>
            </div>

            <!-- Fallback if no tiers configured -->
            <div v-else class="tier-empty">{{ t('landing.tierContact') }}</div>

            <ul class="plan-features">
              <li v-for="feat in plan.features" :key="feat" class="plan-feature">
                <span class="feature-check">✓</span>
                {{ t('landing.feat_' + feat) }}
              </li>
            </ul>

            <div class="plan-offer">
              <strong>{{ t('landing.introOffer') }}</strong>
              {{ plan.key !== 'enterprise' ? t('landing.introOfferDesc') : t('landing.introOfferEnterprise') }}
            </div>

            <button
              :class="['btn-plan', plan.featured ? 'btn-plan--featured' : '']"
              @click="showRegisterModal = true; selectedPlan = plan.key"
            >
              {{ t('landing.choosePlan') }}
            </button>
          </div>
        </div>
      </div>
    </section>

    <!-- Offer Banner -->
    <section class="landing-section">
      <div class="landing-container">
        <div class="offer-banner">
          <div class="offer-banner-title">🎁 {{ t('landing.introOfferBannerTitle') }}</div>
          <p class="offer-banner-desc">{{ t('landing.introOfferBannerDesc') }}</p>
        </div>
      </div>
    </section>

    <!-- Footer -->
    <footer class="landing-footer">
      © {{ new Date().getFullYear() }} ShulepayPlus. {{ t('landing.footerRights') }}
    </footer>

    <!-- Register Modal -->
    <Teleport to="body">
      <div v-if="showRegisterModal" class="modal-overlay" @click.self="showRegisterModal = false">
        <div class="modal-box">
          <div class="modal-header">
            <h2 class="modal-title">{{ t('landing.registerTitle') }}</h2>
            <button class="modal-close" @click="showRegisterModal = false">&times;</button>
          </div>

          <!-- Success -->
          <div v-if="submitSuccess" class="submit-success">
            <div class="success-icon">✅</div>
            <h3>{{ t('landing.submitSuccess') }}</h3>
            <p>{{ t('landing.submitSuccessDesc') }}</p>
            <div class="success-ref">{{ submitReference }}</div>
            <button class="btn-submit" @click="showRegisterModal = false">{{ t('common.close') }}</button>
          </div>

          <form v-else @submit.prevent="submitRegister" class="reg-form">
            <div class="form-row">
              <div class="form-group form-group--full">
                <label>{{ t('landing.fieldSchoolName') }} *</label>
                <input v-model="form.school_name" required />
              </div>
              <div class="form-group">
                <label>{{ t('landing.fieldLevel') }} *</label>
                <select v-model="form.school_level" required>
                  <option value="">{{ t('landing.selectLevel') }}</option>
                  <option value="primary">{{ t('landing.levelPrimary') }}</option>
                  <option value="secondary">{{ t('landing.levelSecondary') }}</option>
                </select>
              </div>
              <div class="form-group">
                <label>{{ t('landing.fieldPlan') }}</label>
                <select v-model="form.preferred_plan">
                  <option value="">{{ t('landing.notSure') }}</option>
                  <option value="basic">Basic</option>
                  <option value="pro">Pro</option>
                  <option value="enterprise">Enterprise</option>
                </select>
              </div>
              <div class="form-group">
                <label>{{ t('landing.fieldContactName') }} *</label>
                <input v-model="form.contact_name" required />
              </div>
              <div class="form-group">
                <label>{{ t('landing.fieldRole') }}</label>
                <input v-model="form.contact_role" :placeholder="t('landing.rolePlaceholder')" />
              </div>
              <div class="form-group">
                <label>{{ t('landing.fieldPhone') }} *</label>
                <input v-model="form.contact_phone" required type="tel" />
              </div>
              <div class="form-group">
                <label>{{ t('landing.fieldEmail') }}</label>
                <input v-model="form.contact_email" type="email" />
              </div>
              <div class="form-group">
                <label>{{ t('landing.fieldRegion') }}</label>
                <input v-model="form.region" />
              </div>
              <div class="form-group">
                <label>{{ t('landing.fieldDistrict') }}</label>
                <input v-model="form.district" />
              </div>
              <div class="form-group">
                <label>{{ t('landing.fieldStudents') }}</label>
                <input v-model.number="form.approx_students" type="number" min="1" />
              </div>
              <div class="form-group form-group--full">
                <label>{{ t('landing.fieldNotes') }}</label>
                <textarea v-model="form.notes" rows="2" :placeholder="t('landing.notesPlaceholder')" />
              </div>
            </div>

            <div v-if="submitError" class="form-error">{{ submitError }}</div>

            <div class="form-actions">
              <button type="button" class="btn-cancel" @click="showRegisterModal = false">{{ t('common.cancel') }}</button>
              <button type="submit" :disabled="submitting" class="btn-submit">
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
import { ref, reactive, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import axios from 'axios'

const { t } = useI18n()

const showRegisterModal = ref(false)
const selectedPlan = ref('')
const submitting = ref(false)
const submitSuccess = ref(false)
const submitReference = ref('')
const submitError = ref('')
const tiersLoading = ref(true)
const tiersByPlan = ref({})

const plans = [
  {
    key: 'basic',
    featured: false,
    features: ['fees', 'students', 'invoices', 'reports', 'sms_basic'],
  },
  {
    key: 'pro',
    featured: true,
    features: ['fees', 'students', 'invoices', 'reports', 'sms_blast', 'exams', 'attendance', 'expenses', 'payroll'],
  },
  {
    key: 'enterprise',
    featured: false,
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
  preferred_plan: '',
  notes: '',
})

const baseUrl = import.meta.env.VITE_API_BASE_URL || '/api'

async function loadTiers() {
  tiersLoading.value = true
  try {
    const { data } = await axios.get(`${baseUrl}/pricing-tiers/public`)
    tiersByPlan.value = data.data ?? {}
  } catch {
    // Non-fatal — show empty state instead of crashing
  } finally {
    tiersLoading.value = false
  }
}

async function submitRegister() {
  submitting.value = true
  submitError.value = ''
  try {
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

onMounted(loadTiers)
</script>

<style scoped>
/* ── Root ─────────────────────────────────────────────────── */
.landing-page {
  min-height: 100vh;
  background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 50%, #312e81 100%);
  color: #fff;
  font-family: inherit;
}
.landing-container {
  max-width: 1100px;
  margin: 0 auto;
  padding: 0 24px;
}

/* ── Navbar ────────────────────────────────────────────────── */
.landing-nav {
  position: sticky;
  top: 0;
  z-index: 100;
  background: rgba(15, 23, 42, 0.85);
  backdrop-filter: blur(8px);
  border-bottom: 1px solid rgba(255,255,255,0.08);
}
.landing-nav-inner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding-top: 14px;
  padding-bottom: 14px;
}
.landing-brand {
  display: flex;
  align-items: center;
  gap: 10px;
}
.landing-logo {
  width: 36px;
  height: 36px;
  background: #60a5fa;
  border-radius: 8px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: 800;
  font-size: 13px;
  color: #1e3a8a;
}
.landing-brand-name {
  font-size: 20px;
  font-weight: 800;
  letter-spacing: -0.5px;
  color: #fff;
}
.landing-nav-actions {
  display: flex;
  gap: 10px;
  align-items: center;
}
.btn-nav-login {
  padding: 8px 18px;
  font-size: 14px;
  border: 1px solid rgba(96,165,250,0.4);
  border-radius: 8px;
  color: #93c5fd;
  background: transparent;
  text-decoration: none;
  transition: border-color 0.2s;
}
.btn-nav-login:hover { border-color: #93c5fd; color: #fff; }
.btn-nav-register {
  padding: 8px 18px;
  font-size: 14px;
  border: none;
  border-radius: 8px;
  background: #60a5fa;
  color: #1e3a8a;
  font-weight: 700;
  cursor: pointer;
  transition: background 0.2s;
}
.btn-nav-register:hover { background: #93c5fd; }

/* ── Hero ──────────────────────────────────────────────────── */
.landing-hero {
  text-align: center;
  padding: 80px 0 60px;
}
.hero-title {
  font-size: clamp(32px, 5vw, 52px);
  font-weight: 900;
  line-height: 1.15;
  margin-bottom: 16px;
  color: #fff;
}
.hero-subtitle {
  font-size: 18px;
  color: #bfdbfe;
  max-width: 600px;
  margin: 0 auto 32px;
  line-height: 1.6;
}
.btn-hero {
  padding: 14px 36px;
  font-size: 18px;
  font-weight: 700;
  background: #60a5fa;
  color: #1e3a8a;
  border: none;
  border-radius: 12px;
  cursor: pointer;
  transition: background 0.2s, transform 0.1s;
}
.btn-hero:hover { background: #93c5fd; transform: translateY(-1px); }

/* ── Sections ──────────────────────────────────────────────── */
.landing-section { padding: 40px 0 60px; }
.section-title {
  text-align: center;
  font-size: 28px;
  font-weight: 800;
  margin-bottom: 8px;
  color: #fff;
}
.section-subtitle {
  text-align: center;
  color: #93c5fd;
  font-size: 15px;
  margin-bottom: 40px;
}

/* ── Loading ───────────────────────────────────────────────── */
.tiers-loading {
  text-align: center;
  padding: 40px;
  color: #93c5fd;
  font-size: 15px;
}

/* ── Plan cards ────────────────────────────────────────────── */
.plans-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  gap: 20px;
  align-items: start;
}
.plan-card {
  background: rgba(255,255,255,0.07);
  border: 1px solid rgba(255,255,255,0.12);
  border-radius: 16px;
  padding: 28px;
  display: flex;
  flex-direction: column;
  transition: transform 0.2s;
}
.plan-card:hover { transform: translateY(-2px); }
.plan-card--featured {
  border-color: #60a5fa;
  background: rgba(96,165,250,0.1);
  box-shadow: 0 0 0 1px #60a5fa;
}
.plan-badge {
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 1.5px;
  text-transform: uppercase;
  color: #60a5fa;
  margin-bottom: 8px;
}
.plan-name {
  font-size: 22px;
  font-weight: 800;
  margin: 0 0 6px;
  color: #fff;
}
.plan-desc {
  font-size: 14px;
  color: #bfdbfe;
  margin-bottom: 20px;
  flex-shrink: 0;
}
.plan-price { margin-bottom: 20px; }
.plan-price-label { font-size: 12px; color: #93c5fd; display: block; margin-bottom: 2px; }
.plan-price-amount { font-size: 22px; font-weight: 800; color: #fff; }
.plan-price-unit { font-size: 13px; font-weight: 400; color: #93c5fd; }
.plan-features {
  list-style: none;
  padding: 0;
  margin: 0 0 20px;
  flex: 1;
}
.plan-feature {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  font-size: 14px;
  color: #dbeafe;
  padding: 3px 0;
}
.feature-check { color: #60a5fa; flex-shrink: 0; font-weight: 700; }
/* ── Tier table ────────────────────────────────────────────── */
.tier-table {
  background: rgba(0,0,0,0.2);
  border-radius: 10px;
  overflow: hidden;
  margin-bottom: 20px;
  border: 1px solid rgba(255,255,255,0.08);
}
.tier-table-head {
  display: flex;
  justify-content: space-between;
  padding: 7px 12px;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.8px;
  text-transform: uppercase;
  color: #93c5fd;
  background: rgba(255,255,255,0.05);
  border-bottom: 1px solid rgba(255,255,255,0.06);
}
.tier-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 9px 12px;
  font-size: 13px;
  border-bottom: 1px solid rgba(255,255,255,0.05);
  transition: background 0.15s;
}
.tier-row:last-child { border-bottom: none; }
.tier-row:hover { background: rgba(255,255,255,0.04); }
.tier-range { color: #dbeafe; }
.tier-price { font-weight: 700; color: #fff; text-align: right; }
.tier-price-unit { font-weight: 400; font-size: 11px; color: #93c5fd; }
.tier-empty {
  font-size: 13px;
  color: #93c5fd;
  font-style: italic;
  margin-bottom: 20px;
  padding: 8px 0;
}

.plan-offer {
  background: rgba(255,255,255,0.06);
  border-radius: 8px;
  padding: 10px 12px;
  font-size: 12px;
  color: #bfdbfe;
  margin-bottom: 20px;
}
.plan-offer strong { color: #93c5fd; }
.btn-plan {
  width: 100%;
  padding: 11px;
  font-size: 14px;
  font-weight: 600;
  border-radius: 10px;
  border: 1px solid rgba(96,165,250,0.4);
  color: #93c5fd;
  background: transparent;
  cursor: pointer;
  transition: background 0.2s, border-color 0.2s;
}
.btn-plan:hover { border-color: #60a5fa; background: rgba(96,165,250,0.1); }
.btn-plan--featured {
  background: #60a5fa;
  border-color: #60a5fa;
  color: #1e3a8a;
}
.btn-plan--featured:hover { background: #93c5fd; border-color: #93c5fd; }

/* ── Offer Banner ──────────────────────────────────────────── */
.offer-banner {
  background: linear-gradient(90deg, rgba(96,165,250,0.15), rgba(99,102,241,0.15));
  border: 1px solid rgba(96,165,250,0.3);
  border-radius: 16px;
  padding: 28px 32px;
  text-align: center;
}
.offer-banner-title { font-size: 22px; font-weight: 800; color: #fff; margin-bottom: 8px; }
.offer-banner-desc { font-size: 15px; color: #bfdbfe; margin: 0; line-height: 1.6; }

/* ── Footer ────────────────────────────────────────────────── */
.landing-footer {
  text-align: center;
  padding: 28px 16px;
  font-size: 13px;
  color: #60a5fa;
  border-top: 1px solid rgba(255,255,255,0.06);
}

/* ── Modal ─────────────────────────────────────────────────── */
.modal-overlay {
  position: fixed;
  inset: 0;
  z-index: 9999;
  background: rgba(0,0,0,0.65);
  display: flex;
  align-items: flex-start;
  justify-content: center;
  padding: 32px 16px;
  overflow-y: auto;
}
.modal-box {
  background: #fff;
  color: #111;
  border-radius: 16px;
  padding: 28px;
  width: 100%;
  max-width: 540px;
  box-shadow: 0 20px 60px rgba(0,0,0,0.4);
}
.modal-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 20px;
}
.modal-title { font-size: 18px; font-weight: 700; margin: 0; }
.modal-close {
  background: none;
  border: none;
  font-size: 26px;
  line-height: 1;
  color: #888;
  cursor: pointer;
  padding: 0 4px;
}
.modal-close:hover { color: #333; }

/* ── Form ──────────────────────────────────────────────────── */
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
.form-group { display: flex; flex-direction: column; gap: 4px; }
.form-group--full { grid-column: 1 / -1; }
.form-group label { font-size: 13px; font-weight: 600; color: #374151; }
.form-group input,
.form-group select,
.form-group textarea {
  border: 1px solid #d1d5db;
  border-radius: 8px;
  padding: 8px 12px;
  font-size: 14px;
  outline: none;
  transition: border-color 0.15s;
  font-family: inherit;
}
.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus { border-color: #3b82f6; box-shadow: 0 0 0 2px rgba(59,130,246,0.15); }
.form-error {
  background: #fef2f2;
  border: 1px solid #fca5a5;
  border-radius: 8px;
  padding: 10px 14px;
  font-size: 13px;
  color: #dc2626;
  margin-top: 8px;
}
.form-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 20px;
}
.btn-cancel {
  padding: 9px 20px;
  font-size: 14px;
  border: 1px solid #d1d5db;
  border-radius: 8px;
  background: #fff;
  color: #374151;
  cursor: pointer;
}
.btn-cancel:hover { background: #f9fafb; }
.btn-submit {
  padding: 9px 24px;
  font-size: 14px;
  font-weight: 600;
  border: none;
  border-radius: 8px;
  background: #2563eb;
  color: #fff;
  cursor: pointer;
  transition: background 0.2s;
}
.btn-submit:hover { background: #1d4ed8; }
.btn-submit:disabled { opacity: 0.5; cursor: default; }

/* ── Success ───────────────────────────────────────────────── */
.submit-success { text-align: center; padding: 16px 0; }
.success-icon { font-size: 48px; margin-bottom: 12px; }
.submit-success h3 { font-size: 20px; font-weight: 700; margin-bottom: 8px; }
.submit-success p { color: #555; margin-bottom: 8px; }
.success-ref { font-family: monospace; font-size: 22px; font-weight: 700; color: #2563eb; margin: 12px 0 20px; }

@media (max-width: 600px) {
  .form-row { grid-template-columns: 1fr; }
  .plans-grid { grid-template-columns: 1fr; }
  .landing-nav-inner { flex-wrap: wrap; gap: 10px; }
}
</style>
