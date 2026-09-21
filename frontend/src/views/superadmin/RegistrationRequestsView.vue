<template>
  <div class="p-6 max-w-7xl mx-auto">
    <div class="flex items-center justify-between mb-6">
      <h1 class="text-2xl font-bold text-gray-900 dark:text-white">
        {{ t('regRequests.title') }}
      </h1>
      <span class="bg-amber-100 text-amber-800 text-sm font-medium px-3 py-1 rounded-full dark:bg-amber-900 dark:text-amber-200">
        {{ pendingCount }} {{ t('regRequests.pending') }}
      </span>
    </div>

    <!-- Filters -->
    <div class="flex gap-3 mb-4 flex-wrap">
      <input
        v-model="search"
        type="text"
        :placeholder="t('regRequests.searchPlaceholder')"
        class="border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-gray-700 dark:text-white flex-1 min-w-[200px]"
        @input="load"
      />
      <select
        v-model="statusFilter"
        class="border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-gray-700 dark:text-white"
        @change="load"
      >
        <option value="">{{ t('regRequests.allStatuses') }}</option>
        <option value="pending">{{ t('regRequests.statusPending') }}</option>
        <option value="approved">{{ t('regRequests.statusApproved') }}</option>
        <option value="rejected">{{ t('regRequests.statusRejected') }}</option>
      </select>
    </div>

    <!-- Table -->
    <div class="bg-white dark:bg-gray-800 rounded-xl shadow overflow-hidden">
      <div v-if="loading" class="p-8 text-center text-gray-500">{{ t('common.loading') }}</div>
      <div v-else-if="!requests.length" class="p-8 text-center text-gray-500">{{ t('regRequests.empty') }}</div>
      <table v-else class="w-full text-sm">
        <thead class="bg-gray-50 dark:bg-gray-700 text-gray-600 dark:text-gray-300 text-xs uppercase">
          <tr>
            <th class="px-4 py-3 text-left">{{ t('regRequests.colRef') }}</th>
            <th class="px-4 py-3 text-left">{{ t('regRequests.colSchool') }}</th>
            <th class="px-4 py-3 text-left">{{ t('regRequests.colContact') }}</th>
            <th class="px-4 py-3 text-left">{{ t('regRequests.colPlan') }}</th>
            <th class="px-4 py-3 text-left">{{ t('regRequests.colStudents') }}</th>
            <th class="px-4 py-3 text-left">{{ t('regRequests.colStatus') }}</th>
            <th class="px-4 py-3 text-left">{{ t('regRequests.colDate') }}</th>
            <th class="px-4 py-3 text-left">{{ t('regRequests.colActions') }}</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
          <tr
            v-for="req in requests"
            :key="req.id"
            class="hover:bg-gray-50 dark:hover:bg-gray-750 cursor-pointer"
            @click="openDetail(req)"
          >
            <td class="px-4 py-3 font-mono text-blue-600 dark:text-blue-400 text-xs">{{ req.reference }}</td>
            <td class="px-4 py-3">
              <div class="font-medium text-gray-900 dark:text-white">{{ req.school_name }}</div>
              <div class="text-xs text-gray-500">{{ req.school_level }} · {{ req.region }}</div>
            </td>
            <td class="px-4 py-3">
              <div>{{ req.contact_name }}</div>
              <div class="text-xs text-gray-500">{{ req.contact_phone }}</div>
            </td>
            <td class="px-4 py-3 capitalize">{{ req.preferred_plan }}</td>
            <td class="px-4 py-3">{{ req.approx_students ?? '–' }}</td>
            <td class="px-4 py-3">
              <span :class="statusClass(req.status)" class="px-2 py-0.5 rounded-full text-xs font-medium capitalize">
                {{ t('regRequests.status_' + req.status) }}
              </span>
            </td>
            <td class="px-4 py-3 text-xs text-gray-500">{{ formatDate(req.created_at) }}</td>
            <td class="px-4 py-3" @click.stop>
              <div v-if="req.status === 'pending'" class="flex gap-2">
                <button
                  class="px-3 py-1 bg-green-600 text-white text-xs rounded hover:bg-green-700"
                  @click="openAction(req, 'approve')"
                >{{ t('regRequests.approve') }}</button>
                <button
                  class="px-3 py-1 bg-red-600 text-white text-xs rounded hover:bg-red-700"
                  @click="openAction(req, 'reject')"
                >{{ t('regRequests.reject') }}</button>
              </div>
              <span v-else class="text-gray-400 text-xs">–</span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Detail modal -->
    <Teleport to="body">
      <div v-if="detailReq" class="fixed inset-0 z-50 flex items-start justify-center bg-black/40 pt-10 px-4 overflow-y-auto" @click.self="detailReq = null">
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-xl w-full max-w-lg p-6 mb-10">
          <div class="flex items-center justify-between mb-4">
            <h2 class="text-lg font-semibold dark:text-white">{{ detailReq.reference }}</h2>
            <button class="text-gray-400 hover:text-gray-600 text-2xl leading-none" @click="detailReq = null">&times;</button>
          </div>
          <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
            <dt class="text-gray-500">{{ t('regRequests.fieldSchoolName') }}</dt><dd class="dark:text-white font-medium col-span-1">{{ detailReq.school_name }}</dd>
            <dt class="text-gray-500">{{ t('regRequests.fieldLevel') }}</dt><dd class="dark:text-white capitalize">{{ detailReq.school_level }}</dd>
            <dt class="text-gray-500">{{ t('regRequests.fieldContactName') }}</dt><dd class="dark:text-white">{{ detailReq.contact_name }}</dd>
            <dt class="text-gray-500">{{ t('regRequests.fieldRole') }}</dt><dd class="dark:text-white">{{ detailReq.contact_role || '–' }}</dd>
            <dt class="text-gray-500">{{ t('regRequests.fieldPhone') }}</dt><dd class="dark:text-white">{{ detailReq.contact_phone }}</dd>
            <dt class="text-gray-500">{{ t('regRequests.fieldEmail') }}</dt><dd class="dark:text-white">{{ detailReq.contact_email || '–' }}</dd>
            <dt class="text-gray-500">{{ t('regRequests.fieldRegion') }}</dt><dd class="dark:text-white">{{ detailReq.region || '–' }}</dd>
            <dt class="text-gray-500">{{ t('regRequests.fieldDistrict') }}</dt><dd class="dark:text-white">{{ detailReq.district || '–' }}</dd>
            <dt class="text-gray-500">{{ t('regRequests.fieldAddress') }}</dt><dd class="dark:text-white col-span-1">{{ detailReq.address || '–' }}</dd>
            <dt class="text-gray-500">{{ t('regRequests.fieldStudents') }}</dt><dd class="dark:text-white">{{ detailReq.approx_students ?? '–' }}</dd>
            <dt class="text-gray-500">{{ t('regRequests.fieldPlan') }}</dt><dd class="dark:text-white capitalize">{{ detailReq.preferred_plan }}</dd>
            <dt class="text-gray-500 col-span-2">{{ t('regRequests.fieldNotes') }}</dt>
            <dd class="dark:text-white col-span-2 bg-gray-50 dark:bg-gray-700 rounded p-2 text-xs whitespace-pre-wrap">{{ detailReq.notes || '–' }}</dd>
            <template v-if="detailReq.reviewer">
              <dt class="text-gray-500">{{ t('regRequests.fieldReviewer') }}</dt><dd class="dark:text-white">{{ detailReq.reviewer }}</dd>
              <dt class="text-gray-500 col-span-2">{{ t('regRequests.fieldReviewNotes') }}</dt>
              <dd class="dark:text-white col-span-2 text-xs">{{ detailReq.review_notes || '–' }}</dd>
            </template>
          </dl>
          <div class="mt-4 flex justify-end gap-2" v-if="detailReq.status === 'pending'">
            <button class="px-4 py-2 bg-green-600 text-white text-sm rounded hover:bg-green-700" @click="openAction(detailReq, 'approve')">{{ t('regRequests.approve') }}</button>
            <button class="px-4 py-2 bg-red-600 text-white text-sm rounded hover:bg-red-700" @click="openAction(detailReq, 'reject')">{{ t('regRequests.reject') }}</button>
          </div>
        </div>
      </div>

      <!-- Action confirmation modal -->
      <div v-if="actionModal.show" class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 px-4">
        <div class="bg-white dark:bg-gray-800 rounded-xl shadow-xl w-full max-w-md p-6">
          <h3 class="text-lg font-semibold dark:text-white mb-2">
            {{ actionModal.type === 'approve' ? t('regRequests.approveTitle') : t('regRequests.rejectTitle') }}
          </h3>
          <p class="text-sm text-gray-600 dark:text-gray-300 mb-4">
            {{ actionModal.req?.school_name }}
          </p>
          <label class="block text-sm text-gray-600 dark:text-gray-300 mb-1">{{ t('regRequests.reviewNotes') }}</label>
          <textarea
            v-model="actionModal.notes"
            rows="3"
            class="w-full border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 text-sm bg-white dark:bg-gray-700 dark:text-white"
            :placeholder="t('regRequests.reviewNotesPlaceholder')"
          />
          <div class="flex justify-end gap-2 mt-4">
            <button class="px-4 py-2 text-sm rounded border border-gray-300 dark:border-gray-600 dark:text-white" @click="actionModal.show = false">{{ t('common.cancel') }}</button>
            <button
              :class="actionModal.type === 'approve' ? 'bg-green-600 hover:bg-green-700' : 'bg-red-600 hover:bg-red-700'"
              class="px-4 py-2 text-sm text-white rounded"
              :disabled="actionModal.saving"
              @click="submitAction"
            >{{ actionModal.saving ? t('common.saving') : (actionModal.type === 'approve' ? t('regRequests.approve') : t('regRequests.reject')) }}</button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'

const { t } = useI18n()

const requests = ref([])
const loading = ref(false)
const search = ref('')
const statusFilter = ref('pending')
const detailReq = ref(null)
const actionModal = ref({ show: false, type: '', req: null, notes: '', saving: false })

const pendingCount = computed(() => requests.value.filter(r => r.status === 'pending').length)

async function load() {
  loading.value = true
  try {
    const params = {}
    if (statusFilter.value) params.status = statusFilter.value
    if (search.value.trim()) params.search = search.value.trim()
    const { data } = await api.get('/superadmin/registration-requests', { params })
    requests.value = data.data
  } finally {
    loading.value = false
  }
}

function openDetail(req) {
  detailReq.value = req
}

function openAction(req, type) {
  actionModal.value = { show: true, type, req, notes: '', saving: false }
}

async function submitAction() {
  actionModal.value.saving = true
  try {
    const { req, type, notes } = actionModal.value
    const { data } = await api.post(`/superadmin/registration-requests/${req.id}/${type}`, { review_notes: notes })
    const idx = requests.value.findIndex(r => r.id === req.id)
    if (idx !== -1) requests.value[idx] = data.data
    if (detailReq.value?.id === req.id) detailReq.value = data.data
    actionModal.value.show = false
  } finally {
    actionModal.value.saving = false
  }
}

function statusClass(status) {
  return {
    pending: 'bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-200',
    approved: 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200',
    rejected: 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200',
  }[status] ?? 'bg-gray-100 text-gray-800'
}

function formatDate(dt) {
  if (!dt) return '–'
  return new Date(dt).toLocaleDateString()
}

onMounted(load)
</script>
