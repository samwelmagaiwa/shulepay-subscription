<script setup>
/**
 * The order the exam module must be set up in, shown as one list: academic year,
 * then term, then classes, subjects, class subjects. Only the first unfinished
 * step is actionable, so nobody has to guess where to go next. It disappears once
 * everything is ready.
 */
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'

const props = defineProps({
  /** { steps: [{ key, done, count, locked }], next, ready } from GET /exams/readiness */
  readiness: { type: Object, default: null },
})

const { t } = useI18n()
const router = useRouter()
const auth = useAuthStore()

const OWNER_ROLES = ['accountant', 'admin', 'superadmin', 'academic_pri', 'academic_sec']

const CLASS_KEEPERS = ['admin', 'superadmin', 'academic_pri', 'academic_sec']

// Where each step is done. `owner` steps live on the calendar pages (owner, accountant, academic coordinators).
const TARGETS = {
  academic_year: { to: '/admin/academic-years', owner: true },
  term: { to: '/admin/terms', owner: true },
  classes: { to: '/mitihani/mipangilio?tab=classes', classKeeper: true },
  subjects: { to: '/mitihani/mipangilio?tab=subjects' },
  class_subjects: { to: '/mitihani/mipangilio?tab=classSubjects' },
}

const steps = computed(() => (props.readiness?.steps ?? []).map((step, index) => {
  const target = TARGETS[step.key]
  const isNext = step.key === props.readiness.next
  return {
    ...step,
    index: index + 1,
    isNext,
    to: target && (!target.owner || OWNER_ROLES.includes(auth.role)) && (!target.classKeeper || CLASS_KEEPERS.includes(auth.role)) ? target.to : null,
  }
}))

const visible = computed(() => props.readiness && !props.readiness.ready)
</script>

<template>
  <CCard v-if="visible" class="guide mb-3">
    <CCardBody>
      <h6 class="fw-bold mb-3">🧭 {{ t('exams.guide.title') }}</h6>
      <ol class="list-unstyled mb-0">
        <li v-for="step in steps" :key="step.key" class="guide-step" :class="{ next: step.isNext, done: step.done, locked: step.locked }">
          <span class="guide-dot">{{ step.done ? '✓' : step.index }}</span>
          <div class="flex-grow-1">
            <div class="fw-semibold">{{ t(`exams.guide.steps.${step.key}.name`) }}</div>
            <div class="small text-body-secondary">
              <template v-if="step.done">{{ t('exams.guide.done') }} · {{ step.count }}</template>
              <template v-else-if="step.locked">{{ t('exams.guide.locked') }}</template>
              <template v-else>{{ t(`exams.guide.steps.${step.key}.hint`) }}</template>
            </div>
            <div v-if="step.isNext && !step.to" class="small text-warning">{{ t('exams.guide.askAdmin') }}</div>
          </div>
          <CButton v-if="step.isNext && step.to" size="sm" color="primary" @click="router.push(step.to)">
            {{ t('exams.guide.go') }} ›
          </CButton>
        </li>
      </ol>
    </CCardBody>
  </CCard>
</template>

<style scoped>
.guide { border-left: 6px solid #2563eb; box-shadow: 0 10px 30px rgba(15, 23, 42, .18); }
.guide-step { display: flex; align-items: center; gap: .75rem; padding: .5rem 0; }
.guide-step + .guide-step { border-top: 1px solid var(--cui-border-color, #e5e7eb); }
.guide-dot {
  flex: none; width: 1.9rem; height: 1.9rem; border-radius: 50%;
  display: grid; place-items: center; font-weight: 700; font-size: .85rem;
  background: var(--cui-tertiary-bg, #eef0f4); color: var(--cui-secondary-color, #6b7280);
}
.guide-step.done .guide-dot { background: #16a34a; color: #fff; }
.guide-step.next .guide-dot { background: #2563eb; color: #fff; }
.guide-step.locked { opacity: .55; }
</style>
