<script setup>
import { ref, computed, onMounted } from 'vue'
import api from '@/services/api'

// ── State ─────────────────────────────────────────────────────────────────────
const users       = ref([])
const schools     = ref([])
const allRoles    = ref([])
const allPermGrps = ref({})
const loading     = ref(false)
const error       = ref('')

// filters
const filterSearch = ref('')
const filterRole   = ref('')
const filterActive = ref('')
const filterSchool = ref('')
const viewMode     = ref('school') // 'school' | 'flat'

// reset password
const showReset   = ref(false)
const resetTarget = ref(null)
const resetPwd    = ref('')
const resetting   = ref(false)

// create / edit
const showForm   = ref(false)
const editTarget = ref(null)
const saving     = ref(false)
const formError  = ref('')
const form       = ref(blankForm())
const formPerms  = ref(new Set())

// deactivate
const showDeactivate   = ref(false)
const deactivateTarget = ref(null)
const deactivateReason = ref('')
const deactivating     = ref(false)

// permissions editor (standalone)
const showPerms     = ref(false)
const permsTarget   = ref(null)
const editorPerms   = ref(new Set())
const savingPerms   = ref(false)

// restrict permissions
const showRestrict    = ref(false)
const restrictTarget  = ref(null)
const restrictedPerms = ref(new Set())   // perms that ARE forbidden
const savingRestrict  = ref(false)

// delete confirm
const confirmDelete = ref(null)

function blankForm() {
  return { name: '', email: '', phone: '', school_id: '', role: '', permissions: [] }
}

// ── Computed ──────────────────────────────────────────────────────────────────
const filtered = computed(() => {
  let list = users.value
  if (filterSearch.value) {
    const q = filterSearch.value.toLowerCase()
    list = list.filter(u => u.name.toLowerCase().includes(q) || u.email.toLowerCase().includes(q))
  }
  if (filterRole.value)   list = list.filter(u => u.roles?.some(r => r.name === filterRole.value))
  if (filterActive.value !== '') list = list.filter(u => String(u.is_active) === filterActive.value)
  if (filterSchool.value) list = list.filter(u => String(u.school_id) === filterSchool.value)
  return list
})

const totalActive   = computed(() => users.value.filter(u => u.is_active).length)
const totalFrozen   = computed(() => users.value.filter(u => !u.is_active).length)

// Group filtered users by school for the school view
const bySchool = computed(() => {
  const map = new Map()
  // "No school" bucket for superadmins etc.
  map.set(null, { school: null, admin: null, staff: [] })

  schools.value.forEach(s => map.set(s.id, { school: s, admin: null, staff: [] }))

  filtered.value.forEach(u => {
    const bucket = map.get(u.school_id) ?? map.get(null)
    const role = u.roles?.[0]?.name
    if (role === 'admin') bucket.admin = u
    else bucket.staff.push(u)
  })

  // Remove empty buckets (no admin and no staff), keep null bucket if it has anyone
  return [...map.values()].filter(b => b.admin || b.staff.length)
})

// ── Load ──────────────────────────────────────────────────────────────────────
async function load() {
  loading.value = true
  error.value   = ''
  try {
    const [usersRes, schoolsRes, rolesRes] = await Promise.all([
      api.get('/superadmin/users', { params: { per_page: 200 } }),
      api.get('/schools'),
      api.get('/superadmin/roles'),
    ])
    users.value    = usersRes.data.data ?? usersRes.data
    schools.value  = schoolsRes.data.data ?? schoolsRes.data
    allRoles.value = rolesRes.data.roles ?? []
    allPermGrps.value = rolesRes.data.all_permissions ?? {}
  } catch (e) {
    error.value = e?.response?.data?.message || 'Failed to load data'
  } finally {
    loading.value = false
  }
}

onMounted(load)

// ── Create / Edit ──────────────────────────────────────────────────────────────
function openCreate() {
  editTarget.value = null
  form.value       = blankForm()
  formPerms.value  = new Set()
  formError.value  = ''
  showForm.value   = true
}

function openEdit(user) {
  editTarget.value = user
  form.value = {
    name:      user.name,
    email:     user.email,
    phone:     user.phone ?? '',
    school_id: user.school_id ?? '',
    role:      user.roles?.[0]?.name ?? '',
    permissions: [],
  }
  formPerms.value = new Set(user.permissions?.map(p => p.name) ?? [])
  formError.value = ''
  showForm.value  = true
}

async function saveUser() {
  saving.value    = true
  formError.value = ''
  try {
    const payload = {
      ...form.value,
      permissions: [...formPerms.value],
    }
    delete payload.password

    if (editTarget.value) {
      await api.put(`/superadmin/users/${editTarget.value.id}`, payload)
    } else {
      await api.post('/superadmin/users', payload)
    }
    showForm.value = false
    await load()
  } catch (e) {
    const errs = e?.response?.data?.errors
    formError.value = errs
      ? Object.values(errs).flat().join(' | ')
      : (e?.response?.data?.message || 'Failed to save')
  } finally {
    saving.value = false
  }
}

function toggleFormPerm(perm) {
  const s = new Set(formPerms.value)
  s.has(perm) ? s.delete(perm) : s.add(perm)
  formPerms.value = s
}

// ── Deactivate ─────────────────────────────────────────────────────────────────
function openDeactivate(user) {
  deactivateTarget.value = user
  deactivateReason.value = ''
  showDeactivate.value   = true
}

async function doDeactivate() {
  if (!deactivateTarget.value) return
  deactivating.value = true
  try {
    await api.post(`/superadmin/users/${deactivateTarget.value.id}/deactivate`, {
      reason: deactivateReason.value || null,
    })
    showDeactivate.value = false
    await load()
  } catch (e) {
    error.value = e?.response?.data?.message || 'Failed to deactivate'
    showDeactivate.value = false
  } finally {
    deactivating.value = false
  }
}

async function doReactivate(user) {
  try {
    await api.post(`/superadmin/users/${user.id}/reactivate`)
    await load()
  } catch (e) {
    error.value = e?.response?.data?.message || 'Failed to reactivate'
  }
}

// ── Standalone permissions editor ─────────────────────────────────────────────
function openPermsEditor(user) {
  permsTarget.value = user
  editorPerms.value = new Set(user.permissions?.map(p => p.name) ?? [])
  showPerms.value   = true
}

function toggleEditorPerm(perm) {
  const s = new Set(editorPerms.value)
  s.has(perm) ? s.delete(perm) : s.add(perm)
  editorPerms.value = s
}

function toggleEditorModule(perms) {
  const s   = new Set(editorPerms.value)
  const all = perms.every(p => s.has(p))
  perms.forEach(p => all ? s.delete(p) : s.add(p))
  editorPerms.value = s
}

async function saveEditorPerms() {
  if (!permsTarget.value) return
  savingPerms.value = true
  try {
    await api.put(`/superadmin/users/${permsTarget.value.id}/permissions`, {
      permissions: [...editorPerms.value],
    })
    showPerms.value = false
    await load()
  } catch (e) {
    error.value = e?.response?.data?.message || 'Failed to save permissions'
  } finally {
    savingPerms.value = false
  }
}

// ── Restrict Permissions ──────────────────────────────────────────────────────
function openRestrict(user) {
  restrictTarget.value  = user
  restrictedPerms.value = new Set(user.forbidden_permissions ?? [])
  showRestrict.value    = true
}

function toggleRestrict(perm) {
  const s = new Set(restrictedPerms.value)
  s.has(perm) ? s.delete(perm) : s.add(perm)
  restrictedPerms.value = s
}

function toggleRestrictModule(perms) {
  const s   = new Set(restrictedPerms.value)
  const all = perms.every(p => s.has(p))
  perms.forEach(p => all ? s.delete(p) : s.add(p))
  restrictedPerms.value = s
}

async function saveRestrict() {
  if (!restrictTarget.value) return
  savingRestrict.value = true
  try {
    await api.put(`/superadmin/users/${restrictTarget.value.id}/restrict`, {
      forbidden_permissions: [...restrictedPerms.value],
    })
    showRestrict.value = false
    await load()
  } catch (e) {
    error.value = e?.response?.data?.message || 'Failed to save restrictions'
    showRestrict.value = false
  } finally {
    savingRestrict.value = false
  }
}

// All permissions a user effectively has (role + direct), used as restrict candidates
function userAllPerms(user) {
  const set = new Set()
  const rolePermsMap = allPermGrps.value
  const role = user.roles?.[0]?.name
  if (role) {
    Object.values(rolePermsMap).flat().forEach(p => set.add(p))
  }
  user.permissions?.forEach(p => set.add(p.name))
  return set
}

// ── Reset Password ────────────────────────────────────────────────────────────
function openReset(user) {
  resetTarget.value = user
  resetPwd.value    = ''
  showReset.value   = true
}

async function doReset() {
  if (!resetTarget.value || !resetPwd.value) return
  resetting.value = true
  try {
    await api.put(`/superadmin/users/${resetTarget.value.id}`, { password: resetPwd.value })
    showReset.value = false
    error.value = ''
  } catch (e) {
    error.value = e?.response?.data?.message || 'Failed to reset password'
  } finally {
    resetting.value = false
  }
}

// ── Delete ────────────────────────────────────────────────────────────────────
async function doDelete() {
  if (!confirmDelete.value) return
  try {
    await api.delete(`/superadmin/users/${confirmDelete.value.id}`)
    confirmDelete.value = null
    await load()
  } catch (e) {
    error.value = e?.response?.data?.message || 'Failed to delete'
    confirmDelete.value = null
  }
}

// ── Helpers ───────────────────────────────────────────────────────────────────
function roleBadgeColor(name) {
  const m = { superadmin:'danger', admin:'success', accountant:'info',
    teacher_pri:'primary', teacher_sec:'primary', head_teacher:'primary', headmaster:'dark',
    academic_pri:'warning', academic_sec:'warning', parent:'secondary' }
  return m[name] ?? 'secondary'
}
function schoolName(id) { return schools.value.find(s => s.id == id)?.name ?? '—' }
function moduleActive(perms, set) { return perms.filter(p => set.has(p)).length }
</script>

<template>
  <CContainer fluid class="py-3">

    <!-- Header -->
    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
      <div>
        <h4 class="mb-0 fw-bold">{{ $t('ui.superadminUsersView.userManagement') }}</h4>
        <p class="text-muted small mb-0">{{ $t('ui.superadminUsersView.createUsersAssignRolesPermissions') }}</p>
      </div>
      <CButton color="success" @click="openCreate" style="min-height:44px;">{{ $t('ui.superadminUsersView.addUser') }}</CButton>
    </div>

    <!-- Summary cards -->
    <CRow class="g-3 mb-3">
      <CCol xs="6" md="3">
        <CCard class="border-0 shadow-sm">
          <CCardBody class="p-3 text-center">
            <div class="fw-bold fs-4">{{ users.length }}</div>
            <div class="text-muted small">{{ $t('ui.superadminUsersView.totalUsers') }}</div>
          </CCardBody>
        </CCard>
      </CCol>
      <CCol xs="6" md="3">
        <CCard class="border-0 shadow-sm" style="border-left:3px solid #198754 !important;">
          <CCardBody class="p-3 text-center">
            <div class="fw-bold fs-4 text-success">{{ totalActive }}</div>
            <div class="text-muted small">{{ $t('common.active') }}</div>
          </CCardBody>
        </CCard>
      </CCol>
      <CCol xs="6" md="3">
        <CCard class="border-0 shadow-sm" style="border-left:3px solid #dc3545 !important;">
          <CCardBody class="p-3 text-center">
            <div class="fw-bold fs-4 text-danger">{{ totalFrozen }}</div>
            <div class="text-muted small">{{ $t('ui.superadminUsersView.frozen') }}</div>
          </CCardBody>
        </CCard>
      </CCol>
      <CCol xs="6" md="3">
        <CCard class="border-0 shadow-sm">
          <CCardBody class="p-3 text-center">
            <div class="fw-bold fs-4">{{ schools.length }}</div>
            <div class="text-muted small">{{ $t('nav.schools') }}</div>
          </CCardBody>
        </CCard>
      </CCol>
    </CRow>

    <!-- Filters + View toggle -->
    <CRow class="g-2 mb-3 align-items-center">
      <CCol md="3">
        <CFormInput v-model="filterSearch" :placeholder="$t('staff.searchPlaceholder')" />
      </CCol>
      <CCol md="2">
        <CFormSelect v-model="filterSchool">
          <option value="">{{ $t('nav.allSchools') }}</option>
          <option v-for="s in schools" :key="s.id" :value="String(s.id)">{{ s.name }}</option>
        </CFormSelect>
      </CCol>
      <CCol md="2">
        <CFormSelect v-model="filterRole">
          <option value="">{{ $t('staff.allRoles') }}</option>
          <option v-for="r in allRoles" :key="r.id" :value="r.name">{{ r.name }}</option>
        </CFormSelect>
      </CCol>
      <CCol md="2">
        <CFormSelect v-model="filterActive">
          <option value="">{{ $t('ui.superadminUsersView.allStatus') }}</option>
          <option value="true">{{ $t('common.active') }}</option>
          <option value="false">{{ $t('ui.superadminUsersView.frozen') }}</option>
        </CFormSelect>
      </CCol>
      <CCol md="3" class="d-flex gap-2 justify-content-end">
        <CButton size="sm" :color="viewMode==='school'?'primary':'light'" @click="viewMode='school'">{{ $t('ui.superadminUsersView.bySchool') }}</CButton>
        <CButton size="sm" :color="viewMode==='flat'?'primary':'light'" @click="viewMode='flat'">{{ $t('ui.superadminUsersView.flatList') }}</CButton>
      </CCol>
    </CRow>

    <CAlert v-if="error" color="danger" dismissible @close="error=''">{{ error }}</CAlert>
    <div v-if="loading" class="text-center py-5"><CSpinner /></div>

    <!-- ── BY SCHOOL VIEW ──────────────────────────────────────────────────── -->
    <div v-else-if="viewMode==='school'">
      <div v-if="!bySchool.length" class="text-center text-muted py-5">{{ $t('ui.superadminUsersView.noUsersFound') }}</div>

      <div v-for="bucket in bySchool" :key="bucket.school?.id ?? 'none'" class="mb-4">
        <!-- School header -->
        <div class="d-flex align-items-center justify-content-between px-3 py-2 rounded-top"
          style="background:linear-gradient(135deg,#1a1a2e,#16213e); color:#fff;">
          <div class="d-flex align-items-center gap-2">
            <span style="font-size:1.1rem;">🏫</span>
            <div>
              <div class="fw-bold">{{ bucket.school?.name ?? $t('ui.rolesPermissionsView.noSchool') }}</div>
              <div style="font-size:.75rem; opacity:.7;">
                {{ bucket.school?.level ?? '' }}
                &nbsp;·&nbsp; {{ (bucket.admin ? 1 : 0) + bucket.staff.length }} user(s)
              </div>
            </div>
          </div>
          <CBadge :color="bucket.admin ? 'success' : 'danger'" style="font-size:.75rem;">
            {{ bucket.admin ? $t('ui.superadminUsersView.adminSet') : $t('ui.superadminUsersView.noAdmin') }}
          </CBadge>
        </div>

        <CCard class="border-0 shadow-sm rounded-top-0">
          <CCardBody class="p-0">
            <CTable hover class="align-middle mb-0">
              <CTableHead style="background:#f8f9fa;">
                <CTableRow>
                  <CTableHeaderCell style="width:30%">{{ $t('audit.user') }}</CTableHeaderCell>
                  <CTableHeaderCell>{{ $t('staff.role') }}</CTableHeaderCell>
                  <CTableHeaderCell class="text-center">{{ $t('common.status') }}</CTableHeaderCell>
                  <CTableHeaderCell class="text-center">{{ $t('ui.superadminUsersView.permissions') }}</CTableHeaderCell>
                  <CTableHeaderCell class="text-center">{{ $t('common.actions') }}</CTableHeaderCell>
                </CTableRow>
              </CTableHead>
              <CTableBody>
                <!-- Admin/Director row first -->
                <CTableRow v-if="bucket.admin"
                  style="background:rgba(25,135,84,.04); border-left:3px solid #198754;">
                  <CTableDataCell>
                    <div class="fw-bold">{{ bucket.admin.name }}</div>
                    <div class="text-muted small">{{ bucket.admin.email }}</div>
                    <div v-if="bucket.admin.phone" class="text-muted" style="font-size:.72rem;">{{ bucket.admin.phone }}</div>
                  </CTableDataCell>
                  <CTableDataCell>
                    <CBadge color="success">{{ $t('ui.superadminUsersView.schoolAdminDirector') }}</CBadge>
                  </CTableDataCell>
                  <CTableDataCell class="text-center">
                    <CBadge :color="bucket.admin.is_active ? 'success' : 'danger'">
                      {{ bucket.admin.is_active ? $t('ui.addStudentModal.active') : $t('ui.superadminUsersView.frozen2') }}
                    </CBadge>
                  </CTableDataCell>
                  <CTableDataCell class="text-center">
                    <CButton size="sm" color="primary" variant="ghost" @click="openPermsEditor(bucket.admin)">
                      🔑 {{ bucket.admin.permissions?.length ?? 0 }}
                    </CButton>
                  </CTableDataCell>
                  <CTableDataCell class="text-center">
                    <div class="d-flex gap-1 justify-content-center">
                      <CButton size="sm" color="warning" variant="ghost" :title="$t('common.edit')" @click="openEdit(bucket.admin)">✏️</CButton>
                      <CButton size="sm" color="info" variant="ghost" :title="$t('ui.superadminUsersView.resetPassword')" @click="openReset(bucket.admin)">🔑</CButton>
                      <CButton v-if="bucket.admin.is_active" size="sm" color="danger" variant="ghost" :title="$t('ui.superadminUsersView.freeze')" @click="openDeactivate(bucket.admin)">🔒</CButton>
                      <CButton v-else size="sm" color="success" variant="ghost" :title="$t('ui.superadminUsersView.unfreeze')" @click="doReactivate(bucket.admin)">🔓</CButton>
                    </div>
                  </CTableDataCell>
                </CTableRow>
                <!-- No admin placeholder -->
                <CTableRow v-else>
                  <CTableDataCell colspan="5" class="text-center py-2">
                    <span class="text-danger small">{{ $t('ui.superadminUsersView.noSchoolAdminSetFor') }}</span>
                    <CButton size="sm" color="success" class="ms-2" @click="() => { form.school_id = bucket.school?.id ?? ''; form.role = 'admin'; showForm = true }">{{ $t('ui.superadminUsersView.addAdmin') }}</CButton>
                  </CTableDataCell>
                </CTableRow>

                <!-- Staff rows -->
                <CTableRow v-for="u in bucket.staff" :key="u.id"
                  :style="!u.is_active ? 'opacity:.6; background:rgba(220,53,69,.03);' : ''">
                  <CTableDataCell>
                    <div class="fw-semibold">{{ u.name }}</div>
                    <div class="text-muted small">{{ u.email }}</div>
                    <div v-if="u.phone" class="text-muted" style="font-size:.72rem;">{{ u.phone }}</div>
                  </CTableDataCell>
                  <CTableDataCell>
                    <CBadge v-for="r in u.roles" :key="r.name" :color="roleBadgeColor(r.name)" class="me-1">{{ r.name }}</CBadge>
                    <span v-if="!u.roles?.length" class="text-muted small">—</span>
                  </CTableDataCell>
                  <CTableDataCell class="text-center">
                    <CBadge :color="u.is_active ? 'success' : 'danger'">
                      {{ u.is_active ? $t('ui.addStudentModal.active') : $t('ui.superadminUsersView.frozen2') }}
                    </CBadge>
                  </CTableDataCell>
                  <CTableDataCell class="text-center">
                    <CButton size="sm" color="primary" variant="ghost" @click="openPermsEditor(u)">
                      🔑 {{ u.permissions?.length ?? 0 }}
                    </CButton>
                    <div v-if="u.forbidden_permissions?.length" class="mt-1">
                      <CBadge color="danger" style="font-size:.65rem;">🚫 {{ u.forbidden_permissions.length }}</CBadge>
                    </div>
                  </CTableDataCell>
                  <CTableDataCell class="text-center">
                    <div class="d-flex gap-1 justify-content-center flex-wrap">
                      <CButton size="sm" color="warning" variant="ghost" :title="$t('common.edit')" @click="openEdit(u)">✏️</CButton>
                      <CButton size="sm" color="info" variant="ghost" :title="$t('ui.superadminUsersView.resetPassword')" @click="openReset(u)">🔑</CButton>
                      <CButton v-if="u.is_active && !u.roles?.some(r=>r.name==='superadmin')" size="sm" color="danger" variant="ghost" :title="$t('ui.superadminUsersView.freeze')" @click="openDeactivate(u)">🔒</CButton>
                      <CButton v-if="!u.is_active" size="sm" color="success" variant="ghost" :title="$t('ui.superadminUsersView.unfreeze')" @click="doReactivate(u)">🔓</CButton>
                      <CButton v-if="!u.roles?.some(r=>r.name==='superadmin')" size="sm" color="warning" variant="ghost" :title="$t('ui.superadminUsersView.restrictPerms')" @click="openRestrict(u)">🚫</CButton>
                      <CButton v-if="!u.roles?.some(r=>r.name==='superadmin')" size="sm" color="danger" variant="ghost" :title="$t('common.delete')" @click="confirmDelete = u">🗑️</CButton>
                    </div>
                  </CTableDataCell>
                </CTableRow>
              </CTableBody>
            </CTable>
          </CCardBody>
        </CCard>
      </div>
    </div>

    <!-- ── FLAT LIST VIEW ──────────────────────────────────────────────────── -->
    <CCard v-else class="border-0 shadow-sm">
      <CCardBody class="p-0">
        <div class="table-responsive">
          <CTable hover class="align-middle mb-0">
            <CTableHead class="table-dark">
              <CTableRow>
                <CTableHeaderCell>{{ $t('audit.user') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ $t('staff.role') }}</CTableHeaderCell>
                <CTableHeaderCell>{{ $t('nav.schoolLife') }}</CTableHeaderCell>
                <CTableHeaderCell class="text-center">{{ $t('ui.superadminUsersView.permissions') }}</CTableHeaderCell>
                <CTableHeaderCell class="text-center">{{ $t('common.status') }}</CTableHeaderCell>
                <CTableHeaderCell class="text-center">{{ $t('common.actions') }}</CTableHeaderCell>
              </CTableRow>
            </CTableHead>
            <CTableBody>
              <CTableRow v-for="u in filtered" :key="u.id"
                :style="!u.is_active ? 'opacity:.65; background:rgba(220,53,69,.04);' : ''">
                <CTableDataCell>
                  <div class="fw-semibold">{{ u.name }}</div>
                  <div class="text-muted small">{{ u.email }}</div>
                  <div v-if="u.phone" class="text-muted" style="font-size:.75rem;">{{ u.phone }}</div>
                </CTableDataCell>
                <CTableDataCell>
                  <CBadge v-for="r in u.roles" :key="r.name" :color="roleBadgeColor(r.name)" class="me-1">{{ r.name }}</CBadge>
                  <span v-if="!u.roles?.length" class="text-muted">—</span>
                </CTableDataCell>
                <CTableDataCell>{{ schoolName(u.school_id) }}</CTableDataCell>
                <CTableDataCell class="text-center">
                  <CButton size="sm" color="primary" variant="ghost" @click="openPermsEditor(u)">
                    🔑 {{ u.permissions?.length ?? 0 }}
                  </CButton>
                  <div v-if="u.forbidden_permissions?.length" class="mt-1">
                    <CBadge color="danger" style="font-size:.68rem;">🚫 {{ u.forbidden_permissions.length }} restricted</CBadge>
                  </div>
                </CTableDataCell>
                <CTableDataCell class="text-center">
                  <CBadge :color="u.is_active ? 'success' : 'danger'" class="px-3 py-1">
                    {{ u.is_active ? $t('ui.addStudentModal.active') : $t('ui.superadminUsersView.frozen2') }}
                  </CBadge>
                </CTableDataCell>
                <CTableDataCell>
                  <div class="d-flex gap-1 justify-content-center flex-wrap">
                    <CButton size="sm" color="warning" variant="ghost" :title="$t('common.edit')" @click="openEdit(u)">✏️</CButton>
                    <CButton size="sm" color="info" variant="ghost" :title="$t('ui.superadminUsersView.resetPassword')" @click="openReset(u)">🔑</CButton>
                    <CButton v-if="u.is_active && !u.roles?.some(r=>r.name==='superadmin')" size="sm" color="danger" variant="ghost" :title="$t('ui.superadminUsersView.freeze')" @click="openDeactivate(u)">🔒</CButton>
                    <CButton v-if="!u.is_active" size="sm" color="success" variant="ghost" :title="$t('ui.superadminUsersView.unfreeze')" @click="doReactivate(u)">🔓</CButton>
                    <CButton v-if="!u.roles?.some(r=>r.name==='superadmin')" size="sm" color="warning" variant="ghost" :title="$t('ui.superadminUsersView.restrictPerms')" @click="openRestrict(u)">🚫</CButton>
                    <CButton v-if="!u.roles?.some(r=>r.name==='superadmin')" size="sm" color="danger" variant="ghost" :title="$t('common.delete')" @click="confirmDelete = u">🗑️</CButton>
                  </div>
                </CTableDataCell>
              </CTableRow>
              <CTableRow v-if="!filtered.length">
                <CTableDataCell colspan="6" class="text-center text-muted py-4">{{ $t('ui.superadminUsersView.noUsersFound') }}</CTableDataCell>
              </CTableRow>
            </CTableBody>
          </CTable>
        </div>
      </CCardBody>
    </CCard>

    <!-- ── Create / Edit User Modal ─────────────────────────────────────────── -->
    <CModal :visible="showForm" @close="showForm=false" size="xl" backdrop="static" scrollable>
      <CModalHeader>
        <CModalTitle>{{ editTarget ? `Edit: ${editTarget.name}` : $t('ui.superadminUsersView.addNewUser') }}</CModalTitle>
      </CModalHeader>
      <CModalBody>
        <CAlert v-if="formError" color="danger" class="small py-2">{{ formError }}</CAlert>

        <CRow class="g-3 mb-3">
          <CCol md="6">
            <CFormLabel class="fw-semibold">{{ $t('common.fullName') }} <span class="text-danger">*</span></CFormLabel>
            <CFormInput v-model="form.name" :placeholder="$t('common.fullName')" />
          </CCol>
          <CCol md="6">
            <CFormLabel class="fw-semibold">{{ $t('common.phone') }}</CFormLabel>
            <CFormInput v-model="form.phone" placeholder="+255 7xx xxx xxx" />
          </CCol>
          <CCol md="6">
            <CFormLabel class="fw-semibold">{{ $t('common.email') }} <span class="text-danger">*</span></CFormLabel>
            <CFormInput v-model="form.email" type="email" />
          </CCol>
          <CCol v-if="!editTarget" md="6">
            <CFormLabel class="fw-semibold">{{ $t('common.password') }}</CFormLabel>
            <CFormInput value="SCHOOL" type="text" readonly class="bg-light text-muted fw-bold" />
            <div class="text-muted small mt-1">{{ $t('ui.superadminUsersView.userWillBePromptedTo') }}</div>
          </CCol>
          <CCol md="6">
            <CFormLabel class="fw-semibold">{{ $t('nav.schoolLife') }}</CFormLabel>
            <CFormSelect v-model="form.school_id">
              <option value="">{{ $t('ui.superadminUsersView.noSchool') }}</option>
              <option v-for="s in schools" :key="s.id" :value="s.id">{{ s.name }}</option>
            </CFormSelect>
          </CCol>
          <CCol md="6">
            <CFormLabel class="fw-semibold">{{ $t('staff.role') }} <span class="text-danger">*</span></CFormLabel>
            <CFormSelect v-model="form.role">
              <option value="">{{ $t('ui.superadminUsersView.selectRole') }}</option>
              <option v-for="r in allRoles" :key="r.id" :value="r.name">{{ r.name }}</option>
            </CFormSelect>
          </CCol>
        </CRow>

        <!-- Direct permissions (optional overrides) -->
        <div class="fw-semibold mb-2">{{ $t('ui.superadminUsersView.directPermissions') }}
          <span class="text-muted fw-normal small ms-1">{{ $t('ui.superadminUsersView.optionalOverridesRoleDefaults') }}</span>
        </div>
        <CRow class="g-2">
          <CCol v-for="(perms, module) in allPermGrps" :key="module" xs="12" sm="6" lg="4">
            <div class="border rounded-3 overflow-hidden">
              <div
                class="d-flex align-items-center justify-content-between px-3 py-2 fw-semibold small"
                style="cursor:pointer; background:#f8f9fa;"
                :style="moduleActive(perms, formPerms) === perms.length ? 'background:#e9f5ee; color:#007f3e;' : ''"
                @click="perms.forEach(p => { const s=new Set(formPerms); const all=perms.every(x=>s.has(x)); perms.forEach(x=>all?s.delete(x):s.add(x)); formPerms=s })"
              >
                {{ module }}
                <span class="text-muted" style="font-size:.72rem;">{{ moduleActive(perms, formPerms) }}/{{ perms.length }}</span>
              </div>
              <div class="p-2">
                <div
                  v-for="perm in perms" :key="perm"
                  class="d-flex align-items-center gap-2 px-2 py-1 rounded mb-1"
                  style="cursor:pointer; font-size:.8rem;"
                  :style="formPerms.has(perm) ? 'background:rgba(0,127,62,.08);' : ''"
                  @click="toggleFormPerm(perm)"
                >
                  <div class="rounded-circle flex-shrink-0"
                    style="width:14px;height:14px;border:2px solid #dee2e6;transition:all .15s;"
                    :style="formPerms.has(perm) ? 'background:#007f3e;border-color:#007f3e;' : ''"
                  />
                  <span :class="formPerms.has(perm) ? 'fw-semibold text-dark' : 'text-muted'">
                    {{ perm.split('.')[1]?.replace(/_/g,' ') }}
                  </span>
                </div>
              </div>
            </div>
          </CCol>
        </CRow>
      </CModalBody>
      <CModalFooter>
        <CButton color="secondary" variant="ghost" @click="showForm=false">{{ $t('common.cancel') }}</CButton>
        <CButton color="success" :disabled="saving || !form.name || !form.email || !form.role" @click="saveUser">
          <CSpinner v-if="saving" size="sm" class="me-1" />
          {{ editTarget ? $t('common.saveChanges') : $t('ui.superadminUsersView.createUser') }}
        </CButton>
      </CModalFooter>
    </CModal>

    <!-- ── Freeze / Deactivate Modal ─────────────────────────────────────────── -->
    <CModal :visible="showDeactivate" @close="showDeactivate=false" size="sm" backdrop="static">
      <CModalHeader style="border-bottom:2px solid #dc3545;">
        <CModalTitle class="text-danger">{{ $t('ui.superadminUsersView.freezeAccount') }}</CModalTitle>
      </CModalHeader>
      <CModalBody>
        <p>{{ $t('ui.superadminUsersView.youAreAboutTo') }} <strong>{{ $t('ui.superadminUsersView.freeze') }}</strong> {{ $t('ui.superadminUsersView.theAccountOf') }} <strong>{{ deactivateTarget?.name }}</strong>.</p>
        <p class="text-danger small mb-3">
          {{ $t('ui.superadminUsersView.allActiveSessionsAndTokens') }}
        </p>
        <CFormLabel class="fw-semibold">{{ $t('common.reason') }} <span class="text-muted fw-normal">{{ $t('ui.superadminUsersView.optional') }}</span></CFormLabel>
        <CFormTextarea v-model="deactivateReason" rows="3" :placeholder="$t('ui.superadminUsersView.eGSuspendedPendingInvestigation')" />
      </CModalBody>
      <CModalFooter>
        <CButton color="secondary" variant="ghost" @click="showDeactivate=false">{{ $t('common.cancel') }}</CButton>
        <CButton color="danger" :disabled="deactivating" @click="doDeactivate">
          <CSpinner v-if="deactivating" size="sm" class="me-1" />
          {{ $t('ui.superadminUsersView.freezeAccount2') }}
        </CButton>
      </CModalFooter>
    </CModal>

    <!-- ── Permissions Editor Modal ───────────────────────────────────────────── -->
    <CModal :visible="showPerms" @close="showPerms=false" size="xl" scrollable>
      <CModalHeader>
        <CModalTitle>🔑 Permissions — {{ permsTarget?.name }}</CModalTitle>
      </CModalHeader>
      <CModalBody>
        <p class="text-muted small mb-3">
          {{ $t('ui.superadminUsersView.directPermissionsAre') }} <em>{{ $t('ui.superadminUsersView.addedOnTopOf') }}</em> {{ $t('ui.superadminUsersView.theUserSRolePermissions') }} <strong>{{ editorPerms.size }}</strong> {{ $t('ui.superadminUsersView.directPermissionSAssigned') }}
        </p>
        <CRow class="g-2">
          <CCol v-for="(perms, module) in allPermGrps" :key="module" xs="12" sm="6" lg="4">
            <div class="border rounded-3 overflow-hidden">
              <div
                class="d-flex align-items-center justify-content-between px-3 py-2 fw-semibold small"
                style="cursor:pointer;"
                :style="moduleActive(perms, editorPerms) === perms.length
                  ? 'background:#007f3e;color:#fff;'
                  : moduleActive(perms, editorPerms) > 0
                    ? 'background:#e9f5ee;color:#007f3e;'
                    : 'background:#f8f9fa;'"
                @click="toggleEditorModule(perms)"
              >
                {{ module }}
                <span style="font-size:.72rem;">{{ moduleActive(perms, editorPerms) }}/{{ perms.length }}</span>
              </div>
              <div class="p-2">
                <div
                  v-for="perm in perms" :key="perm"
                  class="d-flex align-items-center gap-2 px-2 py-1 rounded mb-1"
                  style="cursor:pointer;font-size:.8rem;"
                  :style="editorPerms.has(perm) ? 'background:rgba(0,127,62,.08);' : ''"
                  @click="toggleEditorPerm(perm)"
                >
                  <div class="rounded-circle flex-shrink-0"
                    style="width:14px;height:14px;border:2px solid #dee2e6;"
                    :style="editorPerms.has(perm) ? 'background:#007f3e;border-color:#007f3e;' : ''"
                  />
                  <span :class="editorPerms.has(perm) ? 'fw-semibold text-dark' : 'text-muted'">
                    {{ perm.split('.')[1]?.replace(/_/g,' ') }}
                  </span>
                </div>
              </div>
            </div>
          </CCol>
        </CRow>
      </CModalBody>
      <CModalFooter>
        <CButton color="secondary" variant="ghost" @click="showPerms=false">{{ $t('common.cancel') }}</CButton>
        <CButton color="success" :disabled="savingPerms" @click="saveEditorPerms">
          <CSpinner v-if="savingPerms" size="sm" class="me-1" />
          {{ $t('ui.rolesPermissionsView.savePermissions') }}
        </CButton>
      </CModalFooter>
    </CModal>

    <!-- ── Restrict Permissions Modal ──────────────────────────────────────────── -->
    <CModal :visible="showRestrict" @close="showRestrict=false" size="xl" scrollable backdrop="static">
      <CModalHeader style="border-bottom:2px solid #dc3545;">
        <CModalTitle>🚫 Restrict Permissions — {{ restrictTarget?.name }}</CModalTitle>
      </CModalHeader>
      <CModalBody>
        <CAlert color="warning" class="small py-2 mb-3">
          <strong>Warning:</strong> {{ $t('ui.superadminUsersView.togglingAPermissionHere') }} <em>{{ $t('ui.superadminUsersView.blocks') }}</em> {{ $t('ui.superadminUsersView.theUserFromUsingIt') }} <strong>{{ restrictedPerms.size }}</strong> {{ $t('ui.superadminUsersView.permissionSBlocked') }}
        </CAlert>
        <CRow class="g-2">
          <CCol v-for="(perms, module) in allPermGrps" :key="module" xs="12" sm="6" lg="4">
            <div class="border rounded-3 overflow-hidden">
              <div
                class="d-flex align-items-center justify-content-between px-3 py-2 fw-semibold small"
                style="cursor:pointer;"
                :style="perms.every(p => restrictedPerms.has(p))
                  ? 'background:#dc3545;color:#fff;'
                  : perms.some(p => restrictedPerms.has(p))
                    ? 'background:#fff3f3;color:#dc3545;'
                    : 'background:#f8f9fa;'"
                @click="toggleRestrictModule(perms)"
              >
                {{ module }}
                <span style="font-size:.72rem;">
                  {{ perms.filter(p => restrictedPerms.has(p)).length }}/{{ perms.length }} {{ $t('ui.superadminUsersView.blocked') }}
                </span>
              </div>
              <div class="p-2">
                <div
                  v-for="perm in perms" :key="perm"
                  class="d-flex align-items-center gap-2 px-2 py-1 rounded mb-1"
                  style="cursor:pointer;font-size:.8rem;"
                  :style="restrictedPerms.has(perm) ? 'background:rgba(220,53,69,.08);' : ''"
                  @click="toggleRestrict(perm)"
                >
                  <div class="rounded-circle flex-shrink-0"
                    style="width:14px;height:14px;border:2px solid #dee2e6;transition:all .15s;"
                    :style="restrictedPerms.has(perm) ? 'background:#dc3545;border-color:#dc3545;' : ''"
                  />
                  <span :class="restrictedPerms.has(perm) ? 'fw-semibold text-danger' : 'text-muted'">
                    {{ perm.split('.')[1]?.replace(/_/g,' ') ?? perm }}
                  </span>
                  <CBadge v-if="restrictedPerms.has(perm)" color="danger" class="ms-auto" style="font-size:.65rem;">{{ $t('ui.superadminUsersView.blocked') }}</CBadge>
                </div>
              </div>
            </div>
          </CCol>
        </CRow>
      </CModalBody>
      <CModalFooter>
        <CButton color="secondary" variant="ghost" @click="showRestrict=false">{{ $t('common.cancel') }}</CButton>
        <CButton color="danger" :disabled="savingRestrict" @click="saveRestrict">
          <CSpinner v-if="savingRestrict" size="sm" class="me-1" />
          {{ $t('ui.superadminUsersView.applyRestrictions') }}
        </CButton>
      </CModalFooter>
    </CModal>

    <!-- ── Reset Password Modal ──────────────────────────────────────────────── -->
    <CModal :visible="showReset" @close="showReset=false" size="sm" backdrop="static">
      <CModalHeader style="border-bottom:2px solid #0dcaf0;">
        <CModalTitle>🔑 Reset Password — {{ resetTarget?.name }}</CModalTitle>
      </CModalHeader>
      <CModalBody>
        <p class="text-muted small mb-3">{{ $t('ui.superadminUsersView.setANewTemporaryPassword') }}</p>
        <CFormLabel class="fw-semibold">{{ $t('profile.newPassword') }} <span class="text-danger">*</span></CFormLabel>
        <CFormInput v-model="resetPwd" :placeholder="$t('ui.superadminUsersView.min8Characters')" type="text" />
      </CModalBody>
      <CModalFooter>
        <CButton color="secondary" variant="ghost" @click="showReset=false">{{ $t('common.cancel') }}</CButton>
        <CButton color="info" :disabled="resetting || resetPwd.length < 8" @click="doReset">
          <CSpinner v-if="resetting" size="sm" class="me-1" />
          {{ $t('ui.superadminUsersView.resetPassword') }}
        </CButton>
      </CModalFooter>
    </CModal>

    <!-- ── Delete Confirm Modal ───────────────────────────────────────────────── -->
    <CModal :visible="!!confirmDelete" @close="confirmDelete=null" size="sm">
      <CModalHeader><CModalTitle>{{ $t('ui.superadminUsersView.deleteUser') }}</CModalTitle></CModalHeader>
      <CModalBody>
        {{ $t('ui.superadminUsersView.permanentlyDelete') }} <strong>{{ confirmDelete?.name }}</strong>{{ $t('ui.superadminUsersView.allTheirTokensAndData') }}
      </CModalBody>
      <CModalFooter>
        <CButton color="secondary" variant="ghost" @click="confirmDelete=null">{{ $t('common.cancel') }}</CButton>
        <CButton color="danger" @click="doDelete">{{ $t('ui.schools.deletePermanently') }}</CButton>
      </CModalFooter>
    </CModal>

  </CContainer>
</template>
