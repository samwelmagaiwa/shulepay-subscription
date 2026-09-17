<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()
const code = computed(() => route.query.code || 'EXPIRED')

const messages = {
  TRIAL_EXPIRED: {
    title: 'Trial Imekwisha',
    body: 'Kipindi cha majaribio (trial) kimekwisha. Wasiliana nasi kulipa na kuendelea kutumia ShulePay.',
    icon: '⏳',
  },
  EXPIRED: {
    title: 'Subscription Imekwisha',
    body: 'Subscription yako imekwisha. Lipa sasa ili kufungua tena akaunti yako.',
    icon: '📅',
  },
  GRACE_EXPIRED: {
    title: 'Muda wa Neema Umekwisha',
    body: 'Muda wa neema umekwisha. Tafadhali lipa haraka ili kuendelea.',
    icon: '⚠️',
  },
  SUSPENDED: {
    title: 'Akaunti Imesimamishwa',
    body: 'Akaunti yako imesimamishwa. Wasiliana na msaada wa ShulePay.',
    icon: '🔒',
  },
  NO_SUBSCRIPTION: {
    title: 'Hakuna Subscription',
    body: 'Shule hii haijasajiliwa kwenye subscription. Wasiliana na msaada wa ShulePay.',
    icon: '📋',
  },
}

const info = computed(() => messages[code.value] || messages.EXPIRED)

function logout() {
  localStorage.removeItem('shulepay_token')
  localStorage.removeItem('shulepay_user')
  window.location.href = '/login'
}
</script>

<template>
  <div class="expired-wall">
    <div class="card">
      <div class="icon">{{ info.icon }}</div>
      <h1>{{ info.title }}</h1>
      <p class="body-text">{{ info.body }}</p>

      <div class="contact-block">
        <p class="contact-label">Wasiliana nasi:</p>
        <a href="tel:+255700000000" class="contact-link">
          📞 +255 700 000 000
        </a>
        <a href="https://wa.me/255700000000" target="_blank" class="contact-link whatsapp">
          💬 WhatsApp: +255 700 000 000
        </a>
      </div>

      <p class="data-safe">
        🔐 Data yako iko salama — itafunguliwa mara tu malipo yatakapothibitishwa.
      </p>

      <button class="btn-logout" @click="logout">Toka (Logout)</button>
    </div>
  </div>
</template>

<style scoped>
.expired-wall {
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  background: #0f172a;
  padding: 1rem;
}

.card {
  background: #1e293b;
  border: 1px solid #334155;
  border-radius: 16px;
  padding: 2.5rem 2rem;
  max-width: 480px;
  width: 100%;
  text-align: center;
  color: #e2e8f0;
}

.icon {
  font-size: 3rem;
  margin-bottom: 1rem;
}

h1 {
  font-size: 1.5rem;
  font-weight: 700;
  margin: 0 0 0.75rem;
  color: #f1f5f9;
}

.body-text {
  color: #94a3b8;
  line-height: 1.6;
  margin-bottom: 1.5rem;
}

.contact-block {
  background: #0f172a;
  border-radius: 10px;
  padding: 1rem 1.25rem;
  margin-bottom: 1.25rem;
}

.contact-label {
  font-size: 0.8rem;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: #64748b;
  margin-bottom: 0.5rem;
}

.contact-link {
  display: block;
  color: #38bdf8;
  text-decoration: none;
  font-weight: 600;
  margin: 0.35rem 0;
  font-size: 1rem;
}

.contact-link.whatsapp {
  color: #4ade80;
}

.data-safe {
  font-size: 0.8rem;
  color: #64748b;
  margin: 1rem 0;
}

.btn-logout {
  background: transparent;
  border: 1px solid #475569;
  color: #94a3b8;
  padding: 0.5rem 1.25rem;
  border-radius: 8px;
  cursor: pointer;
  font-size: 0.875rem;
  margin-top: 0.5rem;
  transition: all 0.15s;
}

.btn-logout:hover {
  border-color: #ef4444;
  color: #ef4444;
}
</style>
