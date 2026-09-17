<script setup>
import { ref, computed, onMounted } from 'vue'
import api from '@/services/api'

const status = ref(null)

function isSuperAdmin() {
  try {
    const user = JSON.parse(localStorage.getItem('shulepay_user') || 'null')
    return user?.role === 'superadmin'
  } catch { return false }
}

onMounted(async () => {
  if (isSuperAdmin()) return
  try {
    const res = await api.get('/subscription/status')
    status.value = res.data
  } catch {
    // Not a tenant context or request failed — no banner needed
  }
})

const show = computed(() => {
  if (!status.value) return false
  return status.value.status === 'trial' && status.value.is_active
})

const daysLeft = computed(() => status.value?.days_left ?? 0)

const urgency = computed(() => {
  if (daysLeft.value <= 3) return 'danger'
  if (daysLeft.value <= 7) return 'warning'
  return 'info'
})

const message = computed(() => {
  if (daysLeft.value <= 0) return 'Trial yako inaisha leo!'
  if (daysLeft.value === 1) return 'Trial inaisha kesho — siku 1 imebaki!'
  return `Trial inaisha baada ya siku ${daysLeft.value} (${status.value?.trial_ends_at ?? ''}).`
})
</script>

<template>
  <div v-if="show" :class="['trial-banner', `trial-banner--${urgency}`]">
    <span class="trial-icon">{{ urgency === 'danger' ? '🔴' : urgency === 'warning' ? '🟡' : '⏳' }}</span>
    <span class="trial-message">{{ message }}</span>
    <span class="trial-cta">Wasiliana nasi: <strong>0700-000-000</strong></span>
  </div>
</template>

<style scoped>
.trial-banner {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.6rem 1.25rem;
  font-size: 0.875rem;
  font-weight: 500;
  flex-wrap: wrap;
}

.trial-banner--info {
  background: #1e40af;
  color: #bfdbfe;
}

.trial-banner--warning {
  background: #92400e;
  color: #fde68a;
}

.trial-banner--danger {
  background: #991b1b;
  color: #fecaca;
}

.trial-icon { font-size: 1rem; }

.trial-message { flex: 1; }

.trial-cta {
  white-space: nowrap;
  opacity: 0.9;
}
</style>
